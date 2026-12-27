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

use tool_certledger\event\connection_created;
use tool_certledger\event\connection_deleted;
use tool_certledger\event\connection_updated;
use tool_certledger\local\chain;

/**
 * Other systems that are told about credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connections {
    /** @var string */
    public const TABLE = 'tool_certledger_connections';

    /** @var string A message for each change, at once */
    public const WEBHOOK = 'webhook';

    /** @var string A CSV file with all changes, sent to an address */
    public const UPLOAD = 'upload';

    /** @var string A CSV file with all changes, given to a program on the server */
    public const PROGRAM = 'program';

    /** @var string Orders for printed copies */
    public const PRINT = 'print';

    /** @var string[] What a user can edit */
    private const FIELDS = ['name', 'url', 'tenantid', 'personal', 'enabled'];

    /** @var string Prefix of secrets, as in Standard Webhooks */
    private const SECRET_PREFIX = 'whsec_';

    /**
     * Saves a connection.
     *
     * @param \stdClass $data Fields of the form; with an id an existing connection is changed. The way of a connection cannot be
     *      changed. An empty token stays as it is, unless removetoken is set or the address belongs to another server. With
     *      backlog, a new connection for files starts with the first entry of the ledger instead of the next one
     * @return int Id of the connection
     */
    public static function save(\stdClass $data): int {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $record = (object) array_intersect_key((array) $data, array_flip(self::FIELDS));
        $record->timemodified = $now;
        if (!empty($data->removetoken)) {
            $record->token = null;
        } else if ((string) ($data->token ?? '') !== '') {
            $record->token = \core\encryption::encrypt($data->token);
        }
        if (!empty($data->id)) {
            $stored = $DB->get_record(self::TABLE, ['id' => $data->id], '*', MUST_EXIST);
            $record->id = (int) $stored->id;
            if (!isset($record->token) && isset($record->url) && self::loses_token($stored, $record->url)) {
                $record->token = null;
            }
            $DB->update_record(self::TABLE, $record);
            connection_updated::create_from_id($record->id)->trigger();
            return $record->id;
        }
        if (!in_array($data->way, [self::WEBHOOK, self::UPLOAD, self::PROGRAM, self::PRINT], true)) {
            throw new \coding_exception('Unknown way: ' . $data->way);
        }
        $record->way = $data->way;
        $record->secret = \core\encryption::encrypt(self::make_secret());
        $record->lastentry = empty($data->backlog) ? (int) (chain::head()->seq ?? 0) : 0;
        $record->timecreated = $now;
        $record->id = (int) $DB->insert_record(self::TABLE, $record);
        connection_created::create_from_id($record->id)->trigger();
        return $record->id;
    }

    /**
     * Whether a new address belongs to another server, which must not get the stored token.
     *
     * @param \stdClass $connection As it is stored
     * @param string $url New address
     * @return bool
     */
    public static function loses_token(\stdClass $connection, string $url): bool {
        $server = static function (?string $url): string {
            $parts = parse_url(\core_text::strtolower((string) $url)) ?: [];
            $port = $parts['port'] ?? (($parts['scheme'] ?? '') === 'http' ? 80 : 443);
            return ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . ':' . $port;
        };
        return (string) $connection->token !== '' && $server($connection->url) !== $server($url);
    }

    /**
     * Deletes a connection and what still waits to be sent.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(outbox::TABLE, ['connectionid' => $id]);
        print_orders::abandon($id);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        $transaction->allow_commit();
        connection_deleted::create_from_id($id)->trigger();
    }

    /**
     * The secret that signs what is sent.
     *
     * @param \stdClass $connection
     * @return string With prefix
     */
    public static function secret(\stdClass $connection): string {
        return \core\encryption::decrypt($connection->secret);
    }

    /**
     * Replaces the secret. The old one is no longer used from now on.
     *
     * @param int $id
     */
    public static function replace_secret(int $id): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'secret' => \core\encryption::encrypt(self::make_secret()),
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
        connection_updated::create_from_id($id)->trigger();
    }

    /**
     * Signs a message as in Standard Webhooks.
     *
     * @param \stdClass $connection
     * @param string $id Of the message
     * @param int $time
     * @param string $body
     * @return string
     */
    public static function sign(\stdClass $connection, string $id, int $time, string $body): string {
        $key = base64_decode(substr(self::secret($connection), strlen(self::SECRET_PREFIX)));
        return 'v1,' . base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$body}", $key, true));
    }

    /**
     * Makes a secret.
     *
     * @return string
     */
    private static function make_secret(): string {
        return self::SECRET_PREFIX . base64_encode(random_bytes(32));
    }
}
