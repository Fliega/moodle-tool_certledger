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

namespace tool_certledger\local;

/**
 * A personal detail that is kept apart from the ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim {
    /**
     * Constructor.
     *
     * @param string $name
     * @param string $value
     * @param string $disclosure Encoded salt, name and value
     */
    private function __construct(
        /** @var string */
        public readonly string $name,
        /** @var string */
        public readonly string $value,
        /** @var string */
        public readonly string $disclosure,
    ) {
    }

    /**
     * Creates a claim with a new salt. The format is that of a disclosure in SD-JWT.
     *
     * @param string $name
     * @param string $value
     * @return self
     */
    public static function create(string $name, string $value): self {
        $salt = self::base64url(random_bytes(16));
        $json = json_encode([$salt, $name, $value], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return new self($name, $value, self::base64url($json));
    }

    /**
     * Reads a stored claim.
     *
     * @param string $disclosure
     * @return self|null Null if it is damaged
     */
    public static function from_disclosure(string $disclosure): ?self {
        $json = base64_decode(strtr($disclosure, '-_', '+/'), true);
        $parts = $json === false ? null : json_decode($json, true);
        if (!is_array($parts) || !array_is_list($parts) || count($parts) !== 3 || $parts !== array_filter($parts, 'is_string')) {
            return null;
        }
        return new self($parts[1], $parts[2], $disclosure);
    }

    /**
     * The digest that goes into the payload. Without the salt it says nothing about the value.
     *
     * @return string
     */
    public function digest(): string {
        return self::base64url(hash('sha256', $this->disclosure, true));
    }

    /**
     * Base64 for URLs, without padding.
     *
     * @param string $data
     * @return string
     */
    private static function base64url(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
