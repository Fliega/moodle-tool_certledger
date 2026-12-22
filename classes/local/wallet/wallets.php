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

namespace tool_certledger\local\wallet;

use tool_certledger\local\integration\standing;
use tool_certledger\local\oid4vci\offers;

/**
 * Which wallets the site offers, and for which credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wallets {
    /**
     * Whether a credential can be added to a wallet: it counts now, and there is a person it belongs to.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function accept(\stdClass $issue): bool {
        return $issue->userid && standing::of_credential($issue)->granted();
    }

    /**
     * The wallets that are set up.
     *
     * @return bool[] By kind: apple, google and digital (OID4VCI)
     */
    public static function enabled(): array {
        return [
            'apple' => apple_certificate::is_enabled(),
            'google' => google_pass::is_enabled(),
            'digital' => offers::is_enabled(),
        ];
    }

    /**
     * Whether any wallet is set up.
     *
     * @return bool
     */
    public static function any(): bool {
        return in_array(true, self::enabled(), true);
    }
}
