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

namespace tool_certledger\local\pades;

use tool_certledger\local\chain;

/**
 * The certificates with which this site has signed. They are in the ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_certificates {
    /** @var string */
    private const ACTION = 'certificate';

    /**
     * Adds a certificate to the ledger when it is used for the first time. Only to be called inside chain::exclusive().
     *
     * @param certificate $certificate
     */
    public static function record(certificate $certificate): void {
        if (!self::knows($certificate)) {
            chain::append(0, self::ACTION, ['sha256' => $certificate->fingerprint()], 0);
        }
    }

    /**
     * Whether this site has signed with a certificate.
     *
     * @param certificate $certificate
     * @return bool
     */
    public static function knows(certificate $certificate): bool {
        global $DB;
        foreach ($DB->get_records(chain::TABLE, ['issueid' => 0, 'action' => self::ACTION]) as $entry) {
            if (
                json_decode($entry->details)->sha256 === $certificate->fingerprint()
                && hash_equals(chain::hash($entry), $entry->entryhash)
            ) {
                return true;
            }
        }
        return false;
    }
}
