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

use tool_certledger\local\ledger;
use tool_certledger\local\site_language;
use tool_certledger\local\verifier;

/**
 * Signed files of a credential for wallets and verifiers.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export {
    /** @var string[][] Extension and media type by format */
    public const FORMATS = [
        'badge' => ['json', 'application/ld+json'],
        'badgejwt' => ['jwt', 'application/jwt'],
        'sdjwt' => ['sd-jwt', 'application/dc+sd-jwt'],
    ];

    /**
     * Whether signed files can be made. Nothing new is signed for a revoked or erased credential.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function is_available(\stdClass $issue): bool {
        return $issue->userid && $issue->status !== 'revoked' && key_store::is_ready();
    }

    /**
     * Makes a signed file.
     *
     * @param int $issueid
     * @param string $format One of FORMATS
     * @param string[] $reveal Personal details to show, for sdjwt only
     * @return string
     * @throws \moodle_exception
     */
    public static function make(int $issueid, string $format, array $reveal = []): string {
        $issue = self::checked($issueid);
        return site_language::run(fn(): string => match ($format) {
            'badge' => open_badge::json($issue),
            'badgejwt' => open_badge::jwt($issue),
            'sdjwt' => sd_jwt::make($issue, $reveal),
        });
    }

    /**
     * Makes an SD-JWT for a wallet. It has all details, as the wallet asks each time which ones to show.
     *
     * @param int $issueid
     * @param string[] $holderkey Public key of the wallet as JSON Web Key
     * @return string
     * @throws \moodle_exception
     */
    public static function for_wallet(int $issueid, array $holderkey): string {
        $issue = self::checked($issueid);
        return site_language::run(fn(): string => sd_jwt::make($issue, sd_jwt::CLAIMS, $holderkey));
    }

    /**
     * Reads a credential that may be signed.
     *
     * @param int $issueid
     * @return \stdClass
     * @throws \moodle_exception
     */
    private static function checked(int $issueid): \stdClass {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        if (!self::is_available($issue)) {
            throw new \moodle_exception('error:noexport', 'tool_certledger');
        }
        if (!verifier::is_intact($issue)) {
            throw new \moodle_exception('damaged', 'tool_certledger');
        }
        return $issue;
    }
}
