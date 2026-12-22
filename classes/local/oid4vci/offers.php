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

namespace tool_certledger\local\oid4vci;

use tool_certledger\local\signing\encoder;
use tool_certledger\local\signing\export;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\signing\signing_key;
use tool_certledger\local\wallet\wallets;

/**
 * Offers of a credential to a wallet.
 *
 * A recipient makes an offer and scans it with the wallet. The wallet exchanges its code and the PIN for a token, and the token
 * for the credential. Each of them works once. Only hashes are stored.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class offers {
    /** @var string */
    public const TABLE = 'tool_certledger_offers';

    /** @var int Seconds for scanning the code and entering the PIN */
    public const LIFETIME = 600;

    /** @var int Seconds for getting the credential after that */
    public const TOKEN_LIFETIME = 300;

    /** @var int Wrong PINs after which an offer ends */
    public const ATTEMPTS = 5;

    /** @var int Length of the PIN */
    public const PIN_LENGTH = 6;

    /** @var int Seconds to wait for another process */
    private const LOCK_TIMEOUT = 10;

    /**
     * Whether wallets can get credentials.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return get_config('tool_certledger', 'oid4vci') && key_store::is_ready() && key_store::has(signing_key::ES256);
    }

    /**
     * Makes an offer. An earlier one for the same credential ends.
     *
     * @param \stdClass $issue
     * @return string[] The address for the wallet and the PIN
     * @throws \moodle_exception
     */
    public static function create(\stdClass $issue): array {
        global $DB;
        if (!self::is_enabled() || !wallets::accept($issue)) {
            throw new \moodle_exception('error:nowallet', 'tool_certledger');
        }
        $code = encoder::base64url(random_bytes(32));
        $pin = sprintf('%0' . self::PIN_LENGTH . 'd', random_int(0, 10 ** self::PIN_LENGTH - 1));
        $now = \core\di::get(\core\clock::class)->time();
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['issueid' => $issue->id]);
        $DB->insert_record(self::TABLE, (object) [
            'issueid' => $issue->id,
            'codehash' => hash('sha256', $code),
            'pinhash' => self::pin_hash($pin, $code),
            'failures' => 0,
            'tokenhash' => null,
            'timeexpires' => $now + self::LIFETIME,
            'timecreated' => $now,
        ]);
        $transaction->allow_commit();
        $offer = [
            'credential_issuer' => metadata::issuer(),
            'credential_configuration_ids' => [metadata::CONFIGURATION],
            'grants' => [metadata::GRANT => [
                'pre-authorized_code' => $code,
                'tx_code' => ['input_mode' => 'numeric', 'length' => self::PIN_LENGTH],
            ]],
        ];
        $json = json_encode($offer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        return ['url' => 'openid-credential-offer://?credential_offer=' . rawurlencode($json), 'pin' => $pin];
    }

    /**
     * Exchanges code and PIN for a token.
     *
     * @param string $code
     * @param string $pin
     * @return string
     * @throws problem
     */
    public static function redeem(string $code, string $pin): string {
        return self::locked(function () use ($code, $pin): string|problem {
            global $DB;
            $offer = self::find('codehash', $code);
            if (!$offer || $offer->tokenhash !== null) {
                return new problem('invalid_grant', 'The code is unknown, was used or has expired');
            }
            if (!hash_equals($offer->pinhash, self::pin_hash($pin, $code))) {
                if ($offer->failures + 1 >= self::ATTEMPTS) {
                    $DB->delete_records(self::TABLE, ['id' => $offer->id]);
                } else {
                    $DB->set_field(self::TABLE, 'failures', $offer->failures + 1, ['id' => $offer->id]);
                }
                return new problem('invalid_grant', 'The transaction code is wrong');
            }
            $token = encoder::base64url(random_bytes(32));
            $DB->update_record(self::TABLE, (object) [
                'id' => $offer->id,
                'tokenhash' => hash('sha256', $token),
                'timeexpires' => \core\di::get(\core\clock::class)->time() + self::TOKEN_LIFETIME,
            ]);
            return $token;
        });
    }

    /**
     * Whether a token is good for a credential.
     *
     * @param string $token
     * @return bool
     */
    public static function is_token(string $token): bool {
        return (bool) self::find('tokenhash', $token);
    }

    /**
     * Exchanges a token for the credential.
     *
     * @param string $token
     * @param string[] $holderkey Public key of the wallet as JSON Web Key
     * @return string SD-JWT
     * @throws problem
     */
    public static function collect(string $token, array $holderkey): string {
        return self::locked(function () use ($token, $holderkey): string|problem {
            global $DB;
            $offer = self::find('tokenhash', $token);
            if (!$offer) {
                return new problem('invalid_token', 'The token is unknown, was used or has expired', 401);
            }
            $issue = $DB->get_record(\tool_certledger\local\ledger::TABLE, ['id' => $offer->issueid], '*', MUST_EXIST);
            // It may have been revoked since the offer was made.
            if (!wallets::accept($issue)) {
                $DB->delete_records(self::TABLE, ['id' => $offer->id]);
                return new problem('credential_request_denied', 'The credential is no longer valid');
            }
            $credential = export::for_wallet((int) $issue->id, $holderkey);
            $DB->delete_records(self::TABLE, ['id' => $offer->id]);
            return $credential;
        });
    }

    /**
     * Deletes offers that nobody has used.
     */
    public static function clean(): void {
        global $DB;
        $DB->delete_records_select(self::TABLE, 'timeexpires < ?', [\core\di::get(\core\clock::class)->time()]);
    }

    /**
     * Finds an offer that has not expired.
     *
     * @param string $field codehash or tokenhash
     * @param string $secret
     * @return \stdClass|null
     */
    private static function find(string $field, string $secret): ?\stdClass {
        global $DB;
        $offer = $DB->get_record(self::TABLE, [$field => hash('sha256', $secret)]);
        return $offer && $offer->timeexpires >= \core\di::get(\core\clock::class)->time() ? $offer : null;
    }

    /**
     * Hash of a PIN. It depends on the code, which is not stored, so nobody can find the PIN by trying.
     *
     * @param string $pin
     * @param string $code
     * @return string
     */
    private static function pin_hash(string $pin, string $code): string {
        return hash_hmac('sha256', $pin, $code);
    }

    /**
     * Runs work on offers, one process at a time, so that nothing can be used twice.
     *
     * @param callable $work Returns a problem instead of throwing it
     * @return string
     * @throws problem
     * @throws \moodle_exception
     */
    private static function locked(callable $work): string {
        $lock = \core\lock\lock_config::get_lock_factory('tool_certledger')->get_lock('offers', self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'tool_certledger');
        }
        try {
            $result = $work();
        } finally {
            $lock->release();
        }
        return $result instanceof problem ? throw $result : $result;
    }
}
