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
 * Answers wallets that collect a credential (OpenID for Verifiable Credential Issuance).
 *
 * See the README for the addresses that the web server has to lead here.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// Wallets have no account. What they get depends on a code, a PIN and a token that the recipient has asked for.
// phpcs:ignore moodle.Files.RequireLogin.Missing
require_once(__DIR__ . '/../../../config.php');

use tool_certledger\local\oid4vci\endpoint;
use tool_certledger\local\oid4vci\problem;

/** Longest request that is read, in bytes. */
const TOOL_CERTLEDGER_MAX_REQUEST = 65536;

header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    // Wallets in a browser ask first whether they may send these.
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Authorization, Content-Type');
    http_response_code(204);
    die;
}

// Some web servers pass the header on under another name, and the PHP module of Apache only here.
$headers = array_change_key_case(getallheaders());
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? $headers['authorization'] ?? '';
$body = (string) file_get_contents('php://input', false, null, 0, TOOL_CERTLEDGER_MAX_REQUEST);

try {
    $answer = endpoint::answer(optional_param('action', '', PARAM_ALPHA), $method, $body, $authorization);
} catch (problem $e) {
    http_response_code($e->status);
    if ($e->status === 401) {
        header('WWW-Authenticate: Bearer error="invalid_token"');
    }
    $answer = ['error' => $e->error, 'error_description' => $e->description];
} catch (\Throwable $e) {
    debugging($e->getMessage(), DEBUG_NORMAL, $e->getTrace());
    http_response_code(500);
    $answer = ['error' => 'server_error', 'error_description' => 'Please try again later'];
}
header('Content-Type: application/json');
echo json_encode($answer, JSON_UNESCAPED_SLASHES);
