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

/**
 * Answers of the pages for verifiers.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response {
    /**
     * Sends a public document. Programs in a browser may read it from any site.
     *
     * @param string|null $content Null if there is no such document
     * @param string $type Media type
     */
    public static function send(?string $content, string $type): void {
        header('Access-Control-Allow-Origin: *');
        header('X-Content-Type-Options: nosniff');
        if ($content === null) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo '{"error":"not_found"}';
            return;
        }
        header("Content-Type: {$type}");
        header('Cache-Control: public, max-age=' . status_list::TTL);
        header_remove('Pragma');
        header_remove('Expires');
        echo $content;
    }
}
