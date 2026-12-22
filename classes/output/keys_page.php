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

namespace tool_certledger\output;

use core\output\renderer_base;
use tool_certledger\local\oid4vci\metadata;
use tool_certledger\local\pades\signature_exception;
use tool_certledger\local\pades\signer;
use tool_certledger\local\pades\time_stamp;
use tool_certledger\local\signing\issuer;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\signing\signing_key;
use tool_certledger\local\wallet\apple_certificate;
use tool_certledger\local\wallet\google_pass;
use tool_certledger\local\wallet\wallet_exception;
use tool_certledger\local\wallet\wallets;

/**
 * The signing keys of the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keys_page implements \core\output\renderable, \core\output\templatable {
    /** @var int How long before its end a certificate is pointed out */
    private const WARNING_TIME = 30 * DAYSECS;

    /** @var string[] Classes that work in Bootstrap 4 (Moodle 4.5) and 5 */
    private const CLASSES = [
        'active' => 'bg-success text-white',
        'retired' => 'bg-secondary text-dark',
        'withdrawn' => 'bg-danger text-white',
    ];

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $CFG;
        $keys = array_values(array_map(self::row(...), key_store::all()));
        return [
            'actionurl' => (new \moodle_url('/admin/tool/certledger/keys.php'))->out(false),
            'sesskey' => sesskey(),
            'keys' => $keys,
            'haskeys' => (bool) $keys,
            'ready' => key_store::is_ready(),
            'issuerurl' => issuer::id(),
            'insecure' => !str_starts_with($CFG->wwwroot, 'https://'),
            'pdf' => self::pdf_signature(),
            'walletkeymissing' => $keys && !key_store::has(signing_key::ES256),
            'wallets' => self::wallets(),
        ];
    }

    /**
     * How PDF files are signed.
     *
     * @return array
     */
    private static function pdf_signature(): array {
        $problem = null;
        try {
            $certificate = signer::selected()?->certificate;
        } catch (signature_exception $e) {
            $certificate = null;
            $problem = $e->debuginfo;
        }
        $now = \core\di::get(\core\clock::class)->time();
        return [
            'signed' => (bool) $certificate,
            'problem' => $problem,
            'name' => $certificate?->name(),
            'issuer' => $certificate?->issuer(),
            'validuntil' => $certificate ? userdate($certificate->valid_until(), get_string('strftimedate', 'langconfig')) : null,
            'expiring' => $certificate && !$certificate->is_valid_at($now + self::WARNING_TIME),
            'timestamps' => time_stamp::is_enabled() ? get_config('tool_certledger', 'tsaurl') : null,
            'settingsurl' => has_capability('moodle/site:config', \core\context\system::instance())
                ? (new \moodle_url('/admin/settings.php', ['section' => 'tool_certledger_settings']))->out(false) : null,
        ];
    }

    /**
     * What is set up for wallets, and what does not work.
     *
     * @return array
     */
    private static function wallets(): array {
        $enabled = wallets::enabled();
        $certificate = $account = null;
        $problems = [];
        try {
            $certificate = $enabled['apple'] ? apple_certificate::from_settings() : null;
        } catch (wallet_exception $e) {
            $problems[] = ['wallet' => get_string('wallet:apple', 'tool_certledger'), 'problem' => $e->debuginfo];
        }
        try {
            $account = $enabled['google'] ? google_pass::test() : null;
        } catch (wallet_exception $e) {
            $problems[] = ['wallet' => get_string('wallet:google', 'tool_certledger'), 'problem' => $e->debuginfo];
        }
        $until = $certificate?->certificate->valid_until();
        return [
            'problems' => $problems,
            'none' => !wallets::any(),
            'passtype' => $certificate?->passtype,
            'validuntil' => $until ? userdate($until, get_string('strftimedate', 'langconfig')) : null,
            'expiring' => $until && $until < \core\di::get(\core\clock::class)->time() + self::WARNING_TIME,
            'account' => $account,
            'addresses' => $enabled['digital'] ? array_values(metadata::fixed_addresses()) : null,
        ];
    }

    /**
     * One key.
     *
     * @param \stdClass $key
     * @return array
     */
    private static function row(\stdClass $key): array {
        $date = get_string('strftimedatetime', 'langconfig');
        return [
            'id' => (int) $key->id,
            'kid' => $key->kid,
            'algorithm' => $key->algorithm,
            'created' => userdate($key->timecreated, $date),
            'ended' => $key->timeended ? userdate($key->timeended, $date) : null,
            'status' => [
                'label' => get_string("keystatus:{$key->status}", 'tool_certledger'),
                'class' => self::CLASSES[$key->status],
            ],
            'canwithdraw' => $key->status !== 'withdrawn',
        ];
    }
}
