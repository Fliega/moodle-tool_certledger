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

/**
 * Signatures inside a W3C credential, with the cryptosuite eddsa-jcs-2022.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_integrity {
    /**
     * Signs a credential.
     *
     * @param array $document Without a proof
     * @param signing_key $key Ed25519
     * @param string $method Address of the public key
     * @param int $time
     * @return array The document with its proof
     */
    public static function sign(array $document, signing_key $key, string $method, int $time): array {
        $proof = [
            '@context' => $document['@context'],
            'type' => 'DataIntegrityProof',
            'cryptosuite' => 'eddsa-jcs-2022',
            'created' => encoder::datetime($time),
            'verificationMethod' => $method,
            'proofPurpose' => 'assertionMethod',
        ];
        $data = hash('sha256', canonical_json::encode($proof, true), true)
            . hash('sha256', canonical_json::encode($document, true), true);
        return $document + ['proof' => $proof + ['proofValue' => encoder::multibase58($key->sign($data))]];
    }
}
