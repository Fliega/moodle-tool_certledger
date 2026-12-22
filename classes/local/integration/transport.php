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

use GuzzleHttp\RequestOptions;

/**
 * Sends data to the address of a connection. The security settings of Moodle for outgoing requests apply.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transport {
    /**
     * Sends data, signed as in Standard Webhooks.
     *
     * @param \stdClass $connection
     * @param string $id The same when the message is sent again, so that the other side can recognise it
     * @param string $body
     * @param string $type Media type
     * @param int $timeout Seconds to wait for an answer
     * @param string[] $headers More headers
     * @throws delivery_exception
     */
    public static function post(
        \stdClass $connection,
        string $id,
        string $body,
        string $type,
        int $timeout,
        array $headers = [],
    ): void {
        $time = \core\di::get(\core\clock::class)->time();
        try {
            $headers += [
                'Content-Type' => $type,
                'webhook-id' => $id,
                'webhook-timestamp' => (string) $time,
                'webhook-signature' => connections::sign($connection, $id, $time, $body),
            ];
            if ((string) $connection->token !== '') {
                $headers['Authorization'] = 'Bearer ' . \core\encryption::decrypt($connection->token);
            }
            $response = \core\di::get(\core\http_client::class)->post($connection->url, [
                RequestOptions::BODY => $body,
                RequestOptions::HEADERS => $headers,
                RequestOptions::TIMEOUT => $timeout,
                RequestOptions::CONNECT_TIMEOUT => 5,
                RequestOptions::HTTP_ERRORS => false,
                // Personal details must not end up at an address that nobody has entered.
                RequestOptions::ALLOW_REDIRECTS => false,
            ]);
        } catch (\GuzzleHttp\Exception\GuzzleException | \moodle_exception $e) {
            throw new delivery_exception($e->getMessage(), true);
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status > 299) {
            throw new delivery_exception(trim("HTTP {$status} " . $response->getReasonPhrase()), $status >= 500 || $status === 429);
        }
    }
}
