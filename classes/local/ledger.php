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

namespace tool_certledger\local;

use tool_certledger\event\credential_issued;
use tool_certledger\event\credential_revoked;
use tool_certledger\local\approval\stages;
use tool_certledger\local\integration\outbox;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\lifecycle\notices;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\oid4vci\offers;
use tool_certledger\local\tenant\quota;
use tool_certledger\local\tenant\tenants;

/**
 * Issues and revokes credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ledger {
    /** @var string */
    public const TABLE = 'tool_certledger_issues';

    /** @var string */
    public const CLAIMS = 'tool_certledger_claims';

    /** @var string[] Reasons for a revocation */
    public const REASONS = ['error', 'fraud', 'superseded', 'withdrawn', 'other'];

    /**
     * Issues a credential at once. Template and personal details are frozen as they are now.
     *
     * Use issuing::start(), unless the template is known to need no approval.
     *
     * @param int $templateid
     * @param int $userid
     * @param array $origin Goes into the chain: source is manual, completion, payment, csv or webservice. No personal details
     * @param string[] $details More personal details by name
     * @return \stdClass The new record
     * @throws \moodle_exception
     */
    public static function issue(
        int $templateid,
        int $userid,
        array $origin = ['source' => 'manual'],
        array $details = [],
    ): \stdClass {
        global $DB;
        $user = \core_user::get_user($userid, '*', MUST_EXIST);

        $issue = chain::exclusive(function () use ($templateid, $user, $origin, $details, $DB): \stdClass {
            $template = $DB->get_record(template_manager::TABLE, ['id' => $templateid], '*', MUST_EXIST);
            if (stages::roles($templateid)) {
                throw new \moodle_exception('error:needsapproval', 'tool_certledger');
            }
            return self::add($template, $user, $origin, $details);
        });

        credential_issued::create_from_issue($issue)->trigger();
        return $issue;
    }

    /**
     * Adds a credential to the ledger. Only to be called inside chain::exclusive(), by issue() or after the last approval.
     *
     * The caller triggers the event credential_issued when everything is saved.
     *
     * @param \stdClass $template
     * @param \stdClass $user
     * @param array $origin
     * @param string[] $details More personal details by name
     * @return \stdClass The new record
     * @throws \moodle_exception
     */
    public static function add(\stdClass $template, \stdClass $user, array $origin, array $details): \stdClass {
        \core_user::require_active_user($user, true);
        if ($template->archived) {
            throw new \moodle_exception('error:archived', 'tool_certledger');
        }
        if (self::has_valid((int) $template->id, (int) $user->id)) {
            throw new \moodle_exception('error:alreadyissued', 'tool_certledger');
        }
        return self::record($template, $user, $origin, $details);
    }

    /**
     * Revokes a credential.
     *
     * @param int $issueid
     * @param string $reason One of REASONS; visible to the public
     * @param string $note Internal
     * @throws \moodle_exception
     */
    public static function revoke(int $issueid, string $reason, string $note = ''): void {
        global $DB;
        if (!in_array($reason, self::REASONS, true)) {
            throw new \coding_exception('Unknown reason: ' . $reason);
        }
        $issue = chain::exclusive(function () use ($issueid, $reason, $note, $DB): \stdClass {
            $issue = $DB->get_record(self::TABLE, ['id' => $issueid], '*', MUST_EXIST);
            if ($issue->status === 'revoked') {
                throw new \moodle_exception('error:alreadyrevoked', 'tool_certledger');
            }
            $issue->status = 'revoked';
            $issue->timerevoked = \core\di::get(\core\clock::class)->time();
            $issue->revocationreason = $reason;
            $issue->revocationnote = $note;
            $DB->update_record(self::TABLE, $issue);
            chain::append($issueid, 'revoked', ['reason' => $reason, 'time' => $issue->timerevoked]);
            outbox::queue($issueid, (int) $issue->tenantid, 'revoked');
            return $issue;
        });
        credential_revoked::create_from_issue($issue)->trigger();
    }

    /**
     * Deletes the personal details of a credential and its document.
     *
     * The credential can still be verified, but no longer names anyone. Under legal hold, this happens after the release.
     *
     * @param int $issueid
     */
    public static function erase(int $issueid): void {
        global $DB;
        chain::exclusive(function () use ($issueid, $DB): void {
            $issue = $DB->get_record(self::TABLE, ['id' => $issueid], 'id, legalhold, tenantid', MUST_EXIST);
            if ($issue->legalhold) {
                $DB->set_field(self::TABLE, 'eraseonrelease', 1, ['id' => $issueid]);
                return;
            }
            $DB->delete_records(self::CLAIMS, ['issueid' => $issueid]);
            $DB->delete_records(notices::TABLE, ['issueid' => $issueid]);
            $DB->delete_records(offers::TABLE, ['issueid' => $issueid]);
            print_orders::erase($issueid);
            renewal_fee::erase($issueid);
            document::delete($issueid);
            $DB->update_record(self::TABLE, (object) [
                'id' => $issueid,
                'userid' => 0,
                'revocationnote' => null,
                'pin' => null,
                'pinfailures' => 0,
                'pinpauseduntil' => 0,
                'eraseonrelease' => 0,
            ]);
            chain::append($issueid, 'erased');
            // Whoever got personal details has to delete them as well.
            outbox::queue($issueid, (int) $issue->tenantid, 'erased');
        });
    }

    /**
     * Whether a user already holds a valid credential from a template that cannot be renewed yet.
     *
     * @param int $templateid
     * @param int $userid
     * @return bool
     */
    public static function has_valid(int $templateid, int $userid): bool {
        global $DB;
        $renewaldays = (int) $DB->get_field(template_manager::TABLE, 'renewaldays', ['id' => $templateid]);
        return $DB->record_exists_select(
            self::TABLE,
            'templateid = :templateid AND userid = :userid AND status = :status AND (timeexpires = 0 OR timeexpires > :end)',
            [
                'templateid' => $templateid,
                'userid' => $userid,
                'status' => 'active',
                'end' => \core\di::get(\core\clock::class)->time() + $renewaldays * DAYSECS,
            ]
        );
    }

    /**
     * The status as of now.
     *
     * @param \stdClass $issue
     * @return string active, grace, expired or revoked
     */
    public static function status(\stdClass $issue): string {
        $now = \core\di::get(\core\clock::class)->time();
        if ($issue->status === 'active' && $issue->timeexpires > 0 && $issue->timeexpires <= $now) {
            return $issue->graceuntil > $now ? 'grace' : 'expired';
        }
        return $issue->status;
    }

    /**
     * Writes the credential, its claims and the first entry in the chain, and deducts it from the quota of the tenant.
     *
     * @param \stdClass $template
     * @param \stdClass $user
     * @param array $origin
     * @param string[] $details
     * @return \stdClass
     * @throws tenant\quota_exception If the quota is used up
     */
    private static function record(\stdClass $template, \stdClass $user, array $origin, array $details): \stdClass {
        global $DB;
        $origin += quota::charge((int) $template->tenantid);
        $now = \core\di::get(\core\clock::class)->time();
        $claims = [claim::create('recipientname', fullname($user, true)), claim::create('recipientid', (string) $user->id)];
        foreach ($details as $name => $value) {
            $claims[] = claim::create($name, $value);
        }
        $issue = (object) [
            'templateid' => $template->id,
            'tenantid' => $template->tenantid,
            'userid' => $user->id,
            'code' => bin2hex(random_bytes(16)),
            'status' => 'active',
            'timeissued' => $now,
            'timeexpires' => self::expiry($template, $now),
            'graceuntil' => self::grace_end($template, $now),
            'credits' => $template->ceucredits,
            'timerevoked' => 0,
            'filehash' => null,
            'statusindex' => null,
            'pin' => null,
            'legalhold' => 0,
        ];
        $issue->payload = self::payload($issue, $template, $claims, design_store::of_template($template)->hash);
        $issue->id = $DB->insert_record(self::TABLE, $issue);
        foreach ($claims as $claim) {
            $DB->insert_record(self::CLAIMS, (object) [
                'issueid' => $issue->id,
                'name' => $claim->name,
                'disclosure' => $claim->disclosure,
            ]);
        }
        // An entry cannot be deleted, so it must not name the recipient who has just paid. An approver is named.
        $automatic = in_array($origin['source'], ['completion', 'payment'], true) && !isset($origin['request']);
        $details = ['payloadhash' => hash('sha256', $issue->payload)] + $origin;
        chain::append($issue->id, 'issued', $details, $automatic ? 0 : null);
        renewal_fee::spend((int) $template->id, (int) $user->id);
        outbox::queue((int) $issue->id, (int) $issue->tenantid, 'issued');
        return $issue;
    }

    /**
     * When a credential expires.
     *
     * @param \stdClass $template
     * @param int $issued
     * @return int 0 for never
     */
    public static function expiry(\stdClass $template, int $issued): int {
        return $template->validitydays > 0 ? $issued + $template->validitydays * DAYSECS : 0;
    }

    /**
     * When the grace period after the expiry ends.
     *
     * @param \stdClass $template
     * @param int $issued
     * @return int 0 if there is none
     */
    public static function grace_end(\stdClass $template, int $issued): int {
        $expires = self::expiry($template, $issued);
        return $expires && $template->gracedays > 0 ? $expires + $template->gracedays * DAYSECS : 0;
    }

    /**
     * The frozen data of a credential.
     *
     * @param \stdClass $issue
     * @param \stdClass $template
     * @param claim[] $claims
     * @param string $design SHA-256 of the design
     * @return string
     */
    public static function payload(\stdClass $issue, \stdClass $template, array $claims, string $design): string {
        $digests = array_map(fn(claim $claim): string => $claim->digest(), $claims);
        // The order must not show which digest belongs to which detail.
        sort($digests, SORT_STRING);
        return canonical_json::encode([
            'format' => 5,
            'code' => $issue->code,
            'issued' => (int) $issue->timeissued,
            'expires' => (int) $issue->timeexpires,
            'graceuntil' => (int) ($issue->graceuntil ?? 0),
            'issuer' => tenants::issuer((int) $template->tenantid),
            'template' => [
                'id' => (int) $template->id,
                'version' => (int) $template->version,
                'name' => $template->name,
                'description' => (string) $template->description,
                'credits' => number_format((float) $template->ceucredits, 2, '.', ''),
                'design' => $design,
                'skills' => frameworks::parse($template->skills ?? null),
                'eqf' => (int) ($template->eqflevel ?? 0),
            ],
            'digests' => $digests,
        ]);
    }
}
