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

namespace tool_certledger\local\lifecycle;

use tool_certledger\event\legal_hold_released;
use tool_certledger\event\legal_hold_set;
use tool_certledger\local\approval\requests;
use tool_certledger\local\chain;
use tool_certledger\local\ledger;

/**
 * Legal hold: the data of a credential must be kept, for example because of a dispute.
 *
 * Nothing is erased, and the learner's results in courses are not deleted for a renewal. An erasure that was asked for in the
 * meantime is made up for after the release.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hold {
    /**
     * Places a credential under legal hold.
     *
     * @param int $issueid
     * @param string $note Internal
     * @throws \moodle_exception
     */
    public static function set(int $issueid, string $note = ''): void {
        global $DB;
        $issue = chain::exclusive(function () use ($issueid, $note, $DB): \stdClass {
            $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
            if ($issue->legalhold || !$issue->userid) {
                throw new \moodle_exception($issue->userid ? 'error:alreadyheld' : 'error:erased', 'tool_certledger');
            }
            $DB->update_record(ledger::TABLE, (object) ['id' => $issueid, 'legalhold' => 1, 'holdnote' => $note]);
            chain::append($issueid, 'held');
            return $issue;
        });
        legal_hold_set::create_from_issue($issue)->trigger();
    }

    /**
     * Ends the legal hold, and erases the personal details if this was asked for in the meantime.
     *
     * @param int $issueid
     * @throws \moodle_exception
     */
    public static function release(int $issueid): void {
        global $DB;
        $issue = chain::exclusive(function () use ($issueid, $DB): \stdClass {
            $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
            if (!$issue->legalhold) {
                throw new \moodle_exception('error:notheld', 'tool_certledger');
            }
            $DB->update_record(ledger::TABLE, (object) ['id' => $issueid, 'legalhold' => 0, 'holdnote' => null]);
            chain::append($issueid, 'released');
            return $issue;
        });
        legal_hold_released::create_from_issue($issue)->trigger();
        self::erase_released();
    }

    /**
     * Whether any credential of a person is under legal hold.
     *
     * @param int $userid
     * @return bool
     */
    public static function covers(int $userid): bool {
        global $DB;
        return $DB->record_exists(ledger::TABLE, ['userid' => $userid, 'legalhold' => 1]);
    }

    /**
     * Makes up for erasures that a legal hold has prevented.
     *
     * @return int Number of credentials
     */
    public static function erase_released(): int {
        global $DB;
        $ids = $DB->get_fieldset_select(ledger::TABLE, 'id', 'eraseonrelease = 1 AND legalhold = 0');
        foreach ($ids as $id) {
            // The requests first: if this fails, the credential is still found the next time.
            foreach ($DB->get_fieldset_select(requests::TABLE, 'id', 'issueid = ?', [$id]) as $requestid) {
                requests::erase((int) $requestid);
            }
            ledger::erase((int) $id);
        }
        return count($ids);
    }
}
