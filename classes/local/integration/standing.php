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

namespace tool_certledger\local\integration;

use tool_certledger\local\ledger;
use tool_certledger\local\verifier;

/**
 * Whether a credential, or a person, counts right now. For access control and other systems that need a plain answer.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class standing {
    /** @var string[] Status with which a credential counts */
    private const GRANTED = ['active', 'grace'];

    /**
     * Constructor.
     *
     * @param string $status active, grace, expired, revoked, damaged, or none if there is no credential
     * @param \stdClass|null $issue
     */
    private function __construct(
        /** @var string */
        public readonly string $status,
        /** @var \stdClass|null */
        public readonly ?\stdClass $issue = null,
    ) {
    }

    /**
     * Of a credential. A record that was changed in the database does not count.
     *
     * @param \stdClass|null $issue
     * @return self
     */
    public static function of_credential(?\stdClass $issue): self {
        if (!$issue) {
            return new self('none');
        }
        return new self(verifier::is_intact($issue) ? ledger::status($issue) : 'damaged', $issue);
    }

    /**
     * Of a person: the credential from a template that counts, or else the latest one.
     *
     * @param int $templateid
     * @param int $userid
     * @return self
     */
    public static function of_person(int $templateid, int $userid): self {
        global $DB;
        $latest = null;
        $issues = $DB->get_records(ledger::TABLE, ['templateid' => $templateid, 'userid' => $userid], 'timeissued DESC, id DESC');
        foreach ($issues as $issue) {
            $standing = self::of_credential($issue);
            if ($standing->granted()) {
                return $standing;
            }
            $latest ??= $standing;
        }
        return $latest ?? new self('none');
    }

    /**
     * Whether it counts.
     *
     * @return bool
     */
    public function granted(): bool {
        return in_array($this->status, self::GRANTED, true);
    }

    /**
     * Until when it counts, if nobody revokes it.
     *
     * @return int 0 if it never expires or does not count
     */
    public function until(): int {
        return $this->granted() ? max((int) $this->issue->timeexpires, (int) $this->issue->graceuntil) : 0;
    }
}
