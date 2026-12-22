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

/**
 * Signed list of revoked credentials, for verifiers.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// Verifiers have no account, so there is no login here. The list contains only bits and does not show whose they are.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../config.php');

use tool_certledger\local\canonical_json;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\signing\response;
use tool_certledger\local\signing\signing_key;
use tool_certledger\local\signing\status_list;

$list = optional_param('list', 0, PARAM_INT);
if (!key_store::has(signing_key::EDDSA) || !status_list::exists($list)) {
    response::send(null, '');
} else if (optional_param('format', '', PARAM_ALPHA) === 'jwt') {
    response::send(status_list::token($list), 'application/statuslist+jwt');
} else {
    response::send(canonical_json::encode(status_list::credential($list), true), 'application/vc');
}
