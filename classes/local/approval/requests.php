<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace tool_certledger\local\approval;

use tool_certledger\event\credential_issued;
use tool_certledger\event\request_created;
use tool_certledger\event\request_signed;
use tool_certledger\local\canonical_json;
use tool_certledger\local\chain;
use tool_certledger\local\claim;
use tool_certledger\local\grades;
use tool_certledger\local\ledger;
use tool_certledger\local\proctoring;
use tool_certledger\local\template_manager;

/**
 * Requests for credentials that need approval.
 *
 * A decision counts only for the version of the template it was made on. After a change of the template, approval starts again.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class requests {
    /** @var string */
    public const TABLE = 'tool_certledger_requests';

    /** @var string */
    public const SIGNOFFS = 'tool_certledger_signoffs';

    /** @var string[] */
    public const DECISIONS = ['approved', 'rejected'];

    /**
     * Asks for approval.
     *
     * @param int $templateid
     * @param int $userid
     * @param array $origin As for ledger::issue()
     * @param string[] $details More personal details by name
     * @return \stdClass The new record
     * @throws \moodle_exception
     */
    public static function create(int $templateid, int $userid, array $origin, array $details = []): \stdClass {
        global $DB;
        \core_user::require_active_user(\core_user::get_user($userid, '*', MUST_EXIST), true);

        $request = chain::exclusive(function () use ($templateid, $userid, $origin, $details, $DB): \stdClass {
            $template = self::template($templateid);
            if ($obstacle = \tool_certledger\local\issuing::obstacle($templateid, $userid)) {
                throw new \moodle_exception($obstacle, 'tool_certledger');
            }
            $claims = [claim::create('recipientid', (string) $userid)];
            foreach ($details as $name => $value) {
                $claims[] = claim::create($name, $value);
            }
            $request = (object) [
                'templateid' => $templateid,
                'userid' => $userid,
                'status' => 'pending',
                'issueid' => 0,
                // Nobody asked for it if it comes from a completed course, even if cron runs in the name of someone. A recipient
                // who has paid must not be named in the chain.
                'requesterid' => in_array($origin['source'], ['completion', 'payment'], true) ? 0 : chain::actor(),
                'origin' => canonical_json::encode($origin),
                'claims' => json_encode(array_column($claims, 'disclosure')),
                'timecreated' => \core\di::get(\core\clock::class)->time(),
                'timeclosed' => 0,
            ];
            $request->id = $DB->insert_record(self::TABLE, $request);
            chain::append(0, 'requested', [
                'request' => $request->id,
                'template' => $templateid,
                'version' => (int) $template->version,
                'digests' => self::digests($request),
            ], $request->requesterid, $request->timecreated);
            return $request;
        });
        request_created::create_from_request($request)->trigger();
        return $request;
    }

    /**
     * Records the decision of the person who is logged in. The last approval issues the credential.
     *
     * @param int $requestid
     * @param int $version Version of the template the person has seen
     * @param int $stage Stage the person has seen
     * @param string $decision One of DECISIONS
     * @param string $note Internal
     * @return \stdClass|null The credential, if it was issued
     * @throws \moodle_exception
     */
    public static function sign(int $requestid, int $version, int $stage, string $decision, string $note = ''): ?\stdClass {
        global $DB;
        if (!in_array($decision, self::DECISIONS, true)) {
            throw new \coding_exception('Unknown decision: ' . $decision);
        }
        [$request, $issue] = chain::exclusive(function () use ($requestid, $version, $stage, $decision, $note, $DB): array {
            $request = $DB->get_record(self::TABLE, ['id' => $requestid], '*', MUST_EXIST);
            $progress = progress::of($request);
            if (!$progress->is_at($version, $stage)) {
                throw new \moodle_exception('error:requestchanged', 'tool_certledger');
            }
            if (!approvers::can_sign($request, $progress, chain::actor())) {
                throw new \moodle_exception('error:notapprover', 'tool_certledger');
            }
            self::record($request, $progress, $decision, $note);
            $issue = null;
            if ($decision === 'rejected') {
                self::close($request, $decision);
            } else {
                $template = self::template((int) $request->templateid);
                $issue = $progress->is_last() ? self::issue($request, $template) : null;
            }
            return [$request, $issue];
        });
        request_signed::create_from_decision($request, $decision, $stage)->trigger();
        if ($issue) {
            credential_issued::create_from_issue($issue)->trigger();
        }
        return $issue;
    }

    /**
     * Deletes the personal details of a request. If it was waiting, it ends. If its credential is under legal hold, the details
     * are deleted together with those of the credential.
     *
     * @param int $requestid
     */
    public static function erase(int $requestid): void {
        global $DB;
        chain::exclusive(function () use ($requestid, $DB): void {
            $request = $DB->get_record(self::TABLE, ['id' => $requestid], '*', MUST_EXIST);
            $held = $request->issueid && $DB->record_exists(ledger::TABLE, ['id' => $request->issueid, 'legalhold' => 1]);
            if ($request->claims === null || $held) {
                return;
            }
            if ($request->status === 'pending') {
                self::close($request, 'erased');
            }
            $DB->update_record(self::TABLE, (object) ['id' => $requestid, 'userid' => 0, 'claims' => null]);
            $DB->set_field(self::SIGNOFFS, 'note', null, ['requestid' => $requestid]);
            chain::append(0, 'requesterased', ['request' => $requestid]);
        });
    }

    /**
     * Whether someone already waits for a credential from a template.
     *
     * @param int $templateid
     * @param int $userid
     * @return bool
     */
    public static function is_waiting(int $templateid, int $userid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['templateid' => $templateid, 'userid' => $userid, 'status' => 'pending']);
    }

    /**
     * How many credentials from a template wait for approval.
     *
     * @param int $templateid
     * @return int
     */
    public static function count_waiting(int $templateid): int {
        global $DB;
        return $DB->count_records(self::TABLE, ['templateid' => $templateid, 'status' => 'pending']);
    }

    /**
     * Personal details of a request.
     *
     * @param \stdClass $request
     * @return string[] Values by name; empty after erasure
     */
    public static function details(\stdClass $request): array {
        return array_column(self::claims($request), 'value', 'name');
    }

    /**
     * Digests of the personal details, in an order that says nothing.
     *
     * @param \stdClass $request
     * @return string[]
     */
    public static function digests(\stdClass $request): array {
        $digests = array_map(fn(claim $claim): string => $claim->digest(), self::claims($request));
        sort($digests, SORT_STRING);
        return $digests;
    }

    /**
     * Reads the personal details. Damaged ones are left out, so that the digests no longer match.
     *
     * @param \stdClass $request
     * @return claim[]
     */
    private static function claims(\stdClass $request): array {
        $disclosures = array_filter((array) json_decode($request->claims ?? '[]', true), 'is_string');
        return array_values(array_filter(array_map(claim::from_disclosure(...), $disclosures)));
    }

    /**
     * A template from which credentials can be issued.
     *
     * @param int $templateid
     * @return \stdClass
     * @throws \moodle_exception
     */
    private static function template(int $templateid): \stdClass {
        global $DB;
        $template = $DB->get_record(template_manager::TABLE, ['id' => $templateid], '*', MUST_EXIST);
        if ($template->archived) {
            throw new \moodle_exception('error:archived', 'tool_certledger');
        }
        return $template;
    }

    /**
     * Writes a decision down.
     *
     * @param \stdClass $request
     * @param progress $progress
     * @param string $decision
     * @param string $note
     */
    private static function record(\stdClass $request, progress $progress, string $decision, string $note): void {
        global $DB;
        $signoff = (object) [
            'requestid' => $request->id,
            'version' => $progress->version,
            'stage' => $progress->stage,
            'roleid' => $progress->role(),
            'userid' => chain::actor(),
            'decision' => $decision,
            'note' => $note,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ];
        $DB->insert_record(self::SIGNOFFS, $signoff);
        chain::append(0, $decision, [
            'request' => (int) $request->id,
            'version' => $signoff->version,
            'stage' => $signoff->stage,
            'role' => $signoff->roleid,
        ], null, $signoff->timecreated);
    }

    /**
     * Issues the credential.
     *
     * @param \stdClass $request
     * @param \stdClass $template
     * @return \stdClass
     */
    private static function issue(\stdClass $request, \stdClass $template): \stdClass {
        $user = \core_user::get_user((int) $request->userid, '*', MUST_EXIST);
        $origin = json_decode($request->origin, true) + ['request' => (int) $request->id];
        // Name and id are taken from the user again; everything else is as it was when it was requested.
        $details = array_intersect_key(self::details($request), array_flip([...proctoring::FIELDS, grades::FIELD]));
        $issue = ledger::add($template, $user, $origin, $details);
        self::close($request, 'approved', (int) $issue->id);
        return $issue;
    }

    /**
     * Ends a request.
     *
     * @param \stdClass $request
     * @param string $status
     * @param int $issueid
     */
    private static function close(\stdClass $request, string $status, int $issueid = 0): void {
        global $DB;
        $request->status = $status;
        $request->issueid = $issueid;
        $request->timeclosed = \core\di::get(\core\clock::class)->time();
        $DB->update_record(self::TABLE, $request);
    }
}
