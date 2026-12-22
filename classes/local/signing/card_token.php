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

namespace tool_certledger\local\signing;

use tool_certledger\local\integration\standing;

/**
 * A short signed text for the chip of a card, with which a reader can check the card without a connection.
 *
 * It has no name, and it knows nothing of a later revocation.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_token {
    /**
     * Makes the text.
     *
     * @param \stdClass $issue
     * @return string A JWT, empty if the site has no key for it
     */
    public static function make(\stdClass $issue): string {
        if (!key_store::has(signing_key::ES256)) {
            return '';
        }
        $key = key_store::current(signing_key::ES256);
        $until = standing::of_credential($issue)->until();
        return jwt::sign([
            'iss' => issuer::id(),
            'jti' => $issue->code,
            'template' => (int) $issue->templateid,
            'nbf' => (int) $issue->timeissued,
        ] + ($until ? ['exp' => $until] : []), $key, ['typ' => 'certledger-card+jwt', 'kid' => $key->id()]);
    }
}
