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

use tool_certledger\event\external_added;
use tool_certledger\event\external_deleted;
use tool_certledger\event\external_reviewed;

/**
 * Credentials from other issuers. Holders add them, staff compare them with the file and accept or reject them.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vault {
    /** @var string */
    public const TABLE = 'tool_certledger_external';

    /** @var string File area, by id */
    public const FILEAREA = 'external';

    /** @var string[] What can come out of a review */
    public const DECISIONS = ['accepted', 'rejected'];

    /** @var int Credentials of one person that can wait for a review */
    public const MAX_WAITING = 20;

    /** @var string[] What the holder enters */
    private const FIELDS = ['name', 'issuer', 'reference', 'timeissued', 'timeexpires'];

    /**
     * Options for the file.
     *
     * @return array
     */
    public static function file_options(): array {
        global $CFG;
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => get_user_max_upload_file_size(\core\context\system::instance(), $CFG->maxbytes),
            'accepted_types' => ['.pdf', '.png', '.jpg', '.jpeg'],
        ];
    }

    /**
     * Adds a credential.
     *
     * @param int $userid
     * @param \stdClass $data Fields of the form
     * @param int $draftitemid
     * @return \stdClass The new record
     * @throws \moodle_exception
     */
    public static function add(int $userid, \stdClass $data, int $draftitemid): \stdClass {
        global $DB;
        if (self::count_waiting($userid) >= self::MAX_WAITING) {
            throw new \moodle_exception('error:externalmany', 'tool_certledger', '', self::MAX_WAITING);
        }
        $record = (object) (array_intersect_key((array) $data, array_flip(self::FIELDS)) + [
            'timeexpires' => 0,
            'reference' => null,
            'userid' => $userid,
            'status' => 'pending',
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
        $transaction = $DB->start_delegated_transaction();
        $record->id = $DB->insert_record(self::TABLE, $record);
        $context = \core\context\system::instance();
        $options = self::file_options();
        file_save_draft_area_files($draftitemid, $context->id, 'tool_certledger', self::FILEAREA, $record->id, $options);
        if (!self::file((int) $record->id)) {
            throw new \moodle_exception('error:nofile', 'tool_certledger');
        }
        $transaction->allow_commit();
        external_added::create_from_record($record)->trigger();
        return $record;
    }

    /**
     * Records the result of a review. What was reviewed, and the file, can no longer be changed without this being noticed.
     *
     * @param int $id
     * @param string $decision One of DECISIONS
     * @param string $message To the holder
     * @throws \moodle_exception
     */
    public static function review(int $id, string $decision, string $message = ''): void {
        global $DB;
        if (!in_array($decision, self::DECISIONS, true)) {
            throw new \coding_exception('Unknown decision: ' . $decision);
        }
        $record = chain::exclusive(function () use ($id, $decision, $message, $DB): \stdClass {
            $record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
            if ($record->status !== 'pending') {
                throw new \moodle_exception('error:externalreviewed', 'tool_certledger');
            }
            if ((int) $record->userid === chain::actor()) {
                throw new \moodle_exception('error:externalown', 'tool_certledger');
            }
            $claim = claim::create('external', self::content($record));
            $record->status = $decision;
            $record->reviewerid = chain::actor();
            $record->message = $message;
            $record->disclosure = $claim->disclosure;
            $record->timereviewed = \core\di::get(\core\clock::class)->time();
            $DB->update_record(self::TABLE, $record);
            $details = ['external' => $id, 'digest' => $claim->digest()];
            chain::append(0, 'external' . $decision, $details, null, $record->timereviewed);
            return $record;
        });
        external_reviewed::create_from_record($record)->trigger();
    }

    /**
     * Deletes a credential and its file.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $record = chain::exclusive(function () use ($id, $DB): \stdClass {
            $record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
            $context = \core\context\system::instance();
            get_file_storage()->delete_area_files($context->id, 'tool_certledger', self::FILEAREA, $id);
            $DB->delete_records(self::TABLE, ['id' => $id]);
            if ($record->status !== 'pending') {
                chain::append(0, 'externaldeleted', ['external' => $id]);
            }
            return $record;
        });
        external_deleted::create_from_record($record)->trigger();
    }

    /**
     * Whether the holder may delete a credential. One that was accepted may be relied on.
     *
     * @param \stdClass $record
     * @return bool
     */
    public static function can_delete(\stdClass $record): bool {
        return $record->status !== 'accepted';
    }

    /**
     * The status as of now.
     *
     * @param \stdClass $record
     * @return string pending, accepted, rejected or expired
     */
    public static function status(\stdClass $record): string {
        $expired = $record->timeexpires > 0 && $record->timeexpires <= \core\di::get(\core\clock::class)->time();
        return $record->status === 'accepted' && $expired ? 'expired' : $record->status;
    }

    /**
     * How many credentials of a person wait for a review.
     *
     * @param int $userid
     * @return int
     */
    public static function count_waiting(int $userid): int {
        global $DB;
        return $DB->count_records(self::TABLE, ['userid' => $userid, 'status' => 'pending']);
    }

    /**
     * How many credentials someone can review.
     *
     * @param int $reviewerid
     * @return int
     */
    public static function count_reviewable(int $reviewerid): int {
        global $DB;
        return $DB->count_records_select(self::TABLE, "status = 'pending' AND userid <> ?", [$reviewerid]);
    }

    /**
     * The file of a credential.
     *
     * @param int $id
     * @return \stored_file|null
     */
    public static function file(int $id): ?\stored_file {
        $context = \core\context\system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'tool_certledger', self::FILEAREA, $id, 'id', false);
        return reset($files) ?: null;
    }

    /**
     * Address of the file.
     *
     * @param int $id
     * @return string|null
     */
    public static function file_url(int $id): ?string {
        $file = self::file($id);
        return $file ? \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            'tool_certledger',
            self::FILEAREA,
            $id,
            '/',
            $file->get_filename(),
            true
        )->out(false) : null;
    }

    /**
     * Whether a credential is still as it was reviewed.
     *
     * @param \stdClass $record
     * @return bool
     */
    public static function is_intact(\stdClass $record): bool {
        if ($record->status === 'pending') {
            return true;
        }
        return claim::from_disclosure((string) $record->disclosure)?->value === self::content($record);
    }

    /**
     * Compares all credentials that were reviewed with the chain.
     *
     * @return string[] One line per problem
     */
    public static function check(): array {
        global $DB;
        $expected = [];
        $actions = ['externalaccepted', 'externalrejected', 'externaldeleted'];
        [$insql, $params] = $DB->get_in_or_equal($actions);
        $entries = $DB->get_recordset_select(chain::TABLE, "issueid = 0 AND action $insql", $params, 'seq');
        foreach ($entries as $entry) {
            $details = json_decode($entry->details);
            if ($entry->action === 'externaldeleted') {
                unset($expected[$details->external]);
            } else {
                $expected[$details->external] = [
                    $entry->action,
                    (int) $entry->actorid,
                    (int) $entry->timecreated,
                    $details->digest,
                ];
            }
        }
        $entries->close();

        $problems = [];
        $records = $DB->get_recordset(self::TABLE, null, 'id');
        foreach ($records as $record) {
            $digest = claim::from_disclosure((string) $record->disclosure)?->digest();
            $found = $record->status === 'pending' ? null
                : ['external' . $record->status, (int) $record->reviewerid, (int) $record->timereviewed, $digest];
            if ($found !== ($expected[$record->id] ?? null) || !self::is_intact($record)) {
                $problems[] = get_string('ledgerproblem:external', 'tool_certledger', $record->id);
            }
            unset($expected[$record->id]);
        }
        $records->close();
        foreach (array_keys($expected) as $id) {
            $problems[] = get_string('ledgerproblem:externalgone', 'tool_certledger', $id);
        }
        return $problems;
    }

    /**
     * Everything that is reviewed, as one text.
     *
     * @param \stdClass $record
     * @return string
     */
    private static function content(\stdClass $record): string {
        $file = self::file((int) $record->id);
        return canonical_json::encode([
            'user' => (int) $record->userid,
            'name' => $record->name,
            'issuer' => $record->issuer,
            'reference' => (string) $record->reference,
            'issued' => (int) $record->timeissued,
            'expires' => (int) $record->timeexpires,
            'file' => $file ? hash('sha256', $file->get_content()) : '',
        ]);
    }
}
