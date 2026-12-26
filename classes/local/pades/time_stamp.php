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

use GuzzleHttp\RequestOptions;

/**
 * Time stamps as in RFC 3161: an authority confirms that a signature existed at a point in time.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class time_stamp {
    /** @var string Kind of content of a token */
    public const TST_INFO = '1.2.840.113549.1.9.16.1.4';

    /** @var int Seconds to wait for the authority */
    private const TIMEOUT = 20;

    /**
     * Constructor.
     *
     * @param int $time
     * @param string $authority
     */
    private function __construct(
        /** @var int */
        public readonly int $time,
        /** @var string Name in the certificate of the authority */
        public readonly string $authority,
    ) {
    }

    /**
     * Whether an authority is set up.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (string) get_config('tool_certledger', 'tsaurl') !== '';
    }

    /**
     * Gets a token for a signature. The authority sees only a hash.
     *
     * @param string $signature
     * @return string
     * @throws signature_exception
     */
    public static function request(string $signature): string {
        $nonce = der::integer("\1" . random_bytes(8));
        $imprint = der::sequence(der::algorithm(cms::SHA256, true), der::octets(hash('sha256', $signature, true)));
        $response = self::send(der::sequence(der::integer("\1"), $imprint, $nonce, der::element(0x01, "\xff")));
        try {
            $response = der_node::parse($response);
            $status = $response->child(0, der::SEQUENCE)->child(0, der::INTEGER)->content;
            if ($status !== "\0" && $status !== "\1") {
                throw new signature_exception(get_string('problem:stamprefused', 'tool_certledger', bin2hex($status)));
            }
            $token = $response->child(1, der::SEQUENCE)->raw;
            if (!self::read($token, $signature)) {
                throw new signature_exception(get_string('problem:stampinvalid', 'tool_certledger'));
            }
            foreach (der_node::parse((new signed_data($token))->content)->children() as $field) {
                if ($field->raw === $nonce) {
                    return $token;
                }
            }
        } catch (\UnexpectedValueException $e) {
            throw new signature_exception(get_string('problem:stampunreadable', 'tool_certledger', $e->getMessage()));
        }
        throw new signature_exception(get_string('problem:stampother', 'tool_certledger'));
    }

    /**
     * Checks a token. Whether the authority deserves trust is up to the reader.
     *
     * @param string $token
     * @param string $signature What was stamped
     * @return self|null Null if the token is not valid
     * @throws \UnexpectedValueException If it cannot be read
     */
    public static function read(string $token, string $signature): ?self {
        $data = new signed_data($token);
        if (!$data->type->is_oid(self::TST_INFO) || $data->content === null || !$data->matches($data->content)) {
            return null;
        }
        $info = der_node::parse($data->content);
        $imprint = $info->child(2, der::SEQUENCE);
        $time = self::parse_time($info->child(4, der::TIME)->content);
        if (
            !$imprint->child(0)->child(0)->is_oid(cms::SHA256)
            || !hash_equals(hash('sha256', $signature, true), $imprint->child(1, der::OCTETS)->content)
            || !$data->certificate->is_for_time_stamps() || !$data->certificate->is_valid_at($time)
        ) {
            return null;
        }
        return new self($time, $data->certificate->name());
    }

    /**
     * Sends a request to the authority.
     *
     * @param string $request
     * @return string
     * @throws signature_exception
     */
    private static function send(string $request): string {
        $options = [
            RequestOptions::BODY => $request,
            RequestOptions::HEADERS => ['Content-Type' => 'application/timestamp-query', 'Accept' => 'application/timestamp-reply'],
            RequestOptions::TIMEOUT => self::TIMEOUT,
        ];
        $user = (string) get_config('tool_certledger', 'tsauser');
        if ($user !== '') {
            $password = (string) get_config('tool_certledger', 'tsapassword');
            $options[RequestOptions::AUTH] = [$user, $password === '' ? '' : \core\encryption::decrypt($password)];
        }
        try {
            $response = \core\di::get(\core\http_client::class)->post(get_config('tool_certledger', 'tsaurl'), $options);
            return (string) $response->getBody();
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw new signature_exception(get_string('problem:nostamp', 'tool_certledger', $e->getMessage()));
        }
    }

    /**
     * Reads a point in time.
     *
     * @param string $text For example 20261222110000Z; fractions of a second are ignored
     * @return int
     * @throws \UnexpectedValueException
     */
    private static function parse_time(string $text): int {
        $utc = new \DateTimeZone('UTC');
        $time = preg_match('/^(\d{14})(\.\d+)?Z$/D', $text, $match)
            ? \DateTimeImmutable::createFromFormat('!YmdHis', $match[1], $utc) : false;
        if (!$time) {
            throw new \UnexpectedValueException('Unknown form of time');
        }
        return $time->getTimestamp();
    }
}
