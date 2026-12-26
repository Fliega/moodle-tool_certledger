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

namespace tool_certledger\local\wallet;

use Firebase\JWT\JWT;
use tool_certledger\local\signing\encoder;
use tool_certledger\local\site_language;
use tool_certledger\local\tenant\tenants;

/**
 * A pass for Google Wallet: a link that contains the whole pass, signed with the key of a service account.
 *
 * The site sends nothing itself. Google gets the data when the recipient opens the link.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class google_pass {
    /** @var string */
    private const ADDRESS = 'https://pay.google.com/gp/v/save/';

    /** @var int Longest text, as browsers and Google limit the length of the link */
    private const MAX_TEXT = 80;

    /**
     * Whether an account is set up.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return settings_file::is_set('googlekeyfile') && (string) get_config('tool_certledger', 'googleissuerid') !== '';
    }

    /**
     * The link that adds a credential to the wallet.
     *
     * @param \stdClass $issue
     * @return \moodle_url
     * @throws \moodle_exception
     */
    public static function url(\stdClass $issue): \moodle_url {
        global $CFG;
        $account = self::account();
        $class = get_config('tool_certledger', 'googleissuerid') . '.certledger';
        $content = site_language::run(fn(): array => self::content(pass::from_issue($issue), $class));
        $token = self::sign([
            'iss' => $account->client_email,
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => \core\di::get(\core\clock::class)->time(),
            'origins' => [$CFG->wwwroot],
            'payload' => ['genericClasses' => [['id' => $class]], 'genericObjects' => [$content]],
        ], $account);
        return new \moodle_url(self::ADDRESS . $token);
    }

    /**
     * Reads the key and tries it.
     *
     * @return string Address of the account
     * @throws wallet_exception
     */
    public static function test(): string {
        $account = self::account();
        self::sign([], $account);
        return $account->client_email;
    }

    /**
     * What the pass shows.
     *
     * @param pass $pass
     * @param string $class
     * @return array
     */
    private static function content(pass $pass, string $class): array {
        $logo = tenants::brand((int) $pass->issue->tenantid)['logourl'] ?? null;
        // Google fetches the logo by itself, so it has to be public.
        $logo = $logo && str_starts_with($logo, 'https://') && get_config('tool_certledger', 'publicverify') ? $logo : null;
        return [
            'id' => get_config('tool_certledger', 'googleissuerid') . ".{$pass->issue->code}",
            'classId' => $class,
            'cardTitle' => self::text($pass->issuer),
            'header' => self::text($pass->credential),
            'textModulesData' => [
                self::field('recipient', 'recipient', $pass->recipient),
                self::field('issued', 'issuedon', $pass->issued),
                self::field('expires', 'expireson', $pass->expires ?? get_string('never')),
            ],
            'barcode' => ['type' => 'QR_CODE', 'value' => $pass->url],
            'hexBackgroundColor' => $pass->color,
        ] + ($logo ? ['logo' => ['sourceUri' => ['uri' => $logo]]] : [])
            + ($pass->until ? ['validTimeInterval' => ['end' => ['date' => encoder::datetime($pass->until)]]] : []);
    }

    /**
     * A text with its language.
     *
     * @param string $value
     * @return array
     */
    private static function text(string $value): array {
        global $CFG;
        $language = str_replace('_', '-', $CFG->lang);
        return ['defaultValue' => ['language' => $language, 'value' => \core_text::substr($value, 0, self::MAX_TEXT)]];
    }

    /**
     * One field.
     *
     * @param string $id
     * @param string $label Name of a string of the plugin
     * @param string $value
     * @return string[]
     */
    private static function field(string $id, string $label, string $value): array {
        return [
            'id' => $id,
            'header' => get_string($label, 'tool_certledger'),
            'body' => \core_text::substr($value, 0, self::MAX_TEXT),
        ];
    }

    /**
     * The service account from the settings.
     *
     * @return \stdClass
     * @throws wallet_exception
     */
    private static function account(): \stdClass {
        $account = json_decode(settings_file::read('googlekeyfile'));
        if (!is_string($account->client_email ?? null) || !is_string($account->private_key ?? null)) {
            throw new wallet_exception(get_string('problem:serviceaccount', 'tool_certledger'));
        }
        return $account;
    }

    /**
     * Signs data.
     *
     * @param array $claims
     * @param \stdClass $account
     * @return string
     * @throws wallet_exception
     */
    private static function sign(array $claims, \stdClass $account): string {
        $key = openssl_pkey_get_private($account->private_key);
        if (!$key) {
            throw new wallet_exception(get_string('problem:serviceaccountkey', 'tool_certledger', openssl_error_string()));
        }
        return JWT::encode($claims, $key, 'RS256', $account->private_key_id ?? null);
    }
}
