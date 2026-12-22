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
use tool_certledger\local\sharing;
use tool_certledger\local\signing\encoder;
use tool_certledger\local\verifier;

/**
 * What a webhook says about a credential.
 *
 * It is put together when it is sent, not when it is queued. So it always has the current status, even if messages arrive late or
 * in another order, and no personal details are kept in the queue.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message {
    /**
     * The message.
     *
     * @param \stdClass $connection
     * @param \stdClass $issue
     * @param string $action What has happened: issued, grace, expired, revoked or erased
     * @param int $time When it has happened
     * @return string JSON
     */
    public static function make(\stdClass $connection, \stdClass $issue, string $action, int $time): string {
        $payload = json_decode($issue->payload);
        $standing = standing::of_credential($issue);
        return self::encode("credential.{$action}", $time, [
            'code' => $issue->code,
            'url' => sharing::public_url($issue->code, (int) $issue->tenantid)->out(false),
            'status' => $standing->status,
            'granted' => $standing->granted(),
            'template' => ['id' => (int) $issue->templateid, 'name' => sharing::plain($payload->template->name ?? '')],
            'issuer' => ['id' => (int) $issue->tenantid, 'name' => sharing::plain($payload->issuer->name ?? '')],
            'issued' => self::time((int) $issue->timeissued),
            'expires' => self::time((int) $issue->timeexpires),
            'graceuntil' => self::time((int) $issue->graceuntil),
            'revoked' => self::time((int) $issue->timerevoked),
            'reason' => $issue->revocationreason,
            'person' => $issue->userid ? self::person($connection, $issue) : null,
        ]);
    }

    /**
     * A message without a credential, to try out a connection.
     *
     * @return string JSON
     */
    public static function test(): string {
        return self::encode('connection.test', \core\di::get(\core\clock::class)->time(), new \stdClass());
    }

    /**
     * An order for printed copies.
     *
     * @param \stdClass $order
     * @param \stdClass $issue
     * @param string $pdf Print file with bleed and crop marks
     * @return string JSON
     */
    public static function print_order(\stdClass $order, \stdClass $issue, string $pdf): string {
        $payload = json_decode($issue->payload);
        return self::encode('print.ordered', (int) $order->timecreated, [
            'reference' => $order->reference,
            'copies' => (int) $order->copies,
            'recipient' => $order->recipient,
            'address' => $order->address,
            'credential' => [
                'code' => $issue->code,
                'url' => sharing::public_url($issue->code, (int) $issue->tenantid)->out(false),
                'name' => sharing::plain($payload->template->name ?? ''),
                'issuer' => sharing::plain($payload->issuer->name ?? ''),
            ],
            'file' => [
                'name' => "{$order->reference}.pdf",
                'type' => 'application/pdf',
                'sha256' => hash('sha256', $pdf),
                'content' => base64_encode($pdf),
            ],
        ]);
    }

    /**
     * The recipient.
     *
     * @param \stdClass $connection
     * @param \stdClass $issue
     * @return array
     */
    private static function person(\stdClass $connection, \stdClass $issue): array {
        $user = \core_user::get_user((int) $issue->userid);
        $exists = $user && !$user->deleted;
        $person = [
            'id' => (int) $issue->userid,
            'idnumber' => $exists ? $user->idnumber : '',
            // Someone with a renewed credential must not be locked out because the old one has expired.
            'granted' => standing::of_person((int) $issue->templateid, (int) $issue->userid)->granted(),
        ];
        if ($connection->personal) {
            $person['name'] = verifier::claims((int) $issue->id)['recipientname'] ?? '';
            $person['email'] = $exists ? $user->email : '';
        }
        return $person;
    }

    /**
     * Puts the parts together as recommended by Standard Webhooks.
     *
     * @param string $type
     * @param int $time
     * @param array|\stdClass $data
     * @return string
     */
    private static function encode(string $type, int $time, array|\stdClass $data): string {
        return json_encode(
            ['type' => $type, 'timestamp' => encoder::datetime($time), 'data' => $data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * A point in time.
     *
     * @param int $time
     * @return string|null Null for 0
     */
    private static function time(int $time): ?string {
        return $time ? encoder::datetime($time) : null;
    }
}
