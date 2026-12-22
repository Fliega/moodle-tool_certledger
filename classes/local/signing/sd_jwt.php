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

use tool_certledger\local\frameworks;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;

/**
 * A credential as SD-JWT (RFC 9901), from which the recipient can leave out personal details.
 *
 * The signed part contains only their digests, the same ones as in the ledger. It does not contain the verification code either,
 * because the public page could show the name.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sd_jwt {
    /** @var string[] Details that can be left out */
    public const CLAIMS = ['recipientname', 'recipientid'];

    /**
     * Makes the credential.
     *
     * @param \stdClass $issue
     * @param string[] $reveal Names of the details to show
     * @param string[]|null $holderkey Public key of a wallet as JSON Web Key. The credential is bound to it, and others can
     *      ask the wallet to prove that it has the key. Null for a file, which anyone can show
     * @return string
     */
    public static function make(\stdClass $issue, array $reveal, ?array $holderkey = null): string {
        global $DB;
        $payload = json_decode($issue->payload);
        $key = key_store::current($holderkey ? signing_key::ES256 : signing_key::EDDSA);
        $alignments = frameworks::alignments($payload->template);
        $claims = [
            'iss' => issuer::id(),
            'iat' => \core\di::get(\core\clock::class)->time(),
            'nbf' => (int) $issue->timeissued,
            'vct' => issuer::credential_type(),
            'issuer_name' => sharing::plain($payload->issuer->name),
            'achievement' => [
                'name' => sharing::plain($payload->template->name),
                'description' => $payload->template->description,
                'credits' => $payload->template->credits,
            ] + ($alignments ? ['alignment' => $alignments] : []),
            'status' => status_list::token_entry(status_list::index((int) $issue->id)),
            '_sd_alg' => 'sha-256',
            '_sd' => $payload->digests,
        ] + ($issue->timeexpires ? ['exp' => (int) $issue->timeexpires] : [])
            + ($holderkey ? ['cnf' => ['jwk' => $holderkey]] : []);

        $parts = [jwt::sign($claims, $key, ['typ' => 'dc+sd-jwt', 'kid' => $key->id()])];
        foreach (array_intersect(self::CLAIMS, $reveal) as $name) {
            $parts[] = $DB->get_field(ledger::CLAIMS, 'disclosure', ['issueid' => $issue->id, 'name' => $name], MUST_EXIST);
        }
        return implode('~', $parts) . '~';
    }
}
