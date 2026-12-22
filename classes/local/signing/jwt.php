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

use tool_certledger\local\canonical_json;

/**
 * Signed JSON in the compact form of RFC 7515.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jwt {
    /**
     * Signs claims.
     *
     * @param array $claims
     * @param signing_key $key
     * @param array $header At least typ and kid
     * @return string
     */
    public static function sign(array $claims, signing_key $key, array $header): string {
        $header['alg'] = $key->algorithm;
        $data = encoder::base64url(canonical_json::encode($header))
            . '.' . encoder::base64url(canonical_json::encode($claims, true));
        return $data . '.' . encoder::base64url($key->sign($data));
    }
}
