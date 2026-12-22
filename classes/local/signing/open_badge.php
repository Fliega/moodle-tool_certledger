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

use tool_certledger\local\canonical_json;
use tool_certledger\local\frameworks;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;
use tool_certledger\local\verifier;

/**
 * A credential as Open Badge 3.0. It contains the name of the recipient, so it is made on request and not stored.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class open_badge {
    /**
     * With the signature inside, as W3C credential.
     *
     * @param \stdClass $issue
     * @return string
     */
    public static function json(\stdClass $issue): string {
        $key = key_store::current(signing_key::EDDSA);
        $now = \core\di::get(\core\clock::class)->time();
        return canonical_json::encode(data_integrity::sign(self::build($issue), $key, issuer::method($key), $now), true);
    }

    /**
     * As JWT.
     *
     * @param \stdClass $issue
     * @return string
     */
    public static function jwt(\stdClass $issue): string {
        $key = key_store::current(signing_key::RS256);
        $badge = self::build($issue);
        $claims = $badge + [
            'iss' => $badge['issuer']['id'],
            'jti' => $badge['id'],
            'sub' => $badge['credentialSubject']['id'],
            'nbf' => (int) $issue->timeissued,
        ] + ($issue->timeexpires ? ['exp' => (int) $issue->timeexpires] : []);
        return jwt::sign($claims, $key, ['typ' => 'JWT', 'kid' => issuer::jwk_url($key)]);
    }

    /**
     * The badge without a signature.
     *
     * @param \stdClass $issue
     * @return array
     */
    private static function build(\stdClass $issue): array {
        global $CFG;
        $payload = json_decode($issue->payload);
        $name = sharing::plain($payload->template->name);
        $description = $payload->template->description !== '' ? $payload->template->description : $name;
        $credits = (float) $payload->template->credits;
        $alignments = frameworks::alignments($payload->template);
        $template = "{$CFG->wwwroot}/admin/tool/certledger/template/{$payload->template->id}/{$payload->template->version}";
        return [
            '@context' => [
                'https://www.w3.org/ns/credentials/v2',
                'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json',
            ],
            'id' => sharing::verify_url($issue)->out(false),
            'type' => ['VerifiableCredential', 'OpenBadgeCredential'],
            'name' => $name,
            'issuer' => [
                'id' => issuer::id(),
                'type' => ['Profile'],
                'name' => sharing::plain($payload->issuer->name),
                'url' => $payload->issuer->url,
            ],
            'validFrom' => encoder::datetime((int) $issue->timeissued),
            'credentialSubject' => [
                // Not the same in two credentials of one person, so that they cannot be linked by it.
                'id' => encoder::uuid_urn(sharing::verify_url($issue)->out(false) . '#recipient'),
                'type' => ['AchievementSubject'],
                'identifier' => [[
                    'type' => 'IdentityObject',
                    'hashed' => false,
                    'identityHash' => verifier::claims((int) $issue->id)['recipientname'],
                    'identityType' => 'name',
                ]],
                'achievement' => [
                    'id' => encoder::uuid_urn($template),
                    'type' => ['Achievement'],
                    'name' => $name,
                    'description' => $description,
                    'criteria' => ['narrative' => $description],
                ] + ($credits > 0 ? ['creditsAvailable' => $credits] : []) + ($alignments ? ['alignment' => $alignments] : []),
            ] + ($credits > 0 ? ['creditsEarned' => $credits] : []),
            'credentialStatus' => status_list::w3c_entry(status_list::index((int) $issue->id)),
        ] + ($issue->timeexpires ? ['validUntil' => encoder::datetime((int) $issue->timeexpires)] : []);
    }
}
