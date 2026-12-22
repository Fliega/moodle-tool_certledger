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

/**
 * Reads ASN.1 structures in DER. The data can come from anyone.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class der_node {
    /**
     * Constructor.
     *
     * @param int $tag
     * @param string $content
     * @param string $raw The whole element
     */
    private function __construct(
        /** @var int */
        public readonly int $tag,
        /** @var string */
        public readonly string $content,
        /** @var string */
        public readonly string $raw,
    ) {
    }

    /**
     * Reads the element at the start of the data. Whatever follows is ignored.
     *
     * @param string $data
     * @param int $offset
     * @return self
     * @throws \UnexpectedValueException
     */
    public static function parse(string $data, int $offset = 0): self {
        if ($offset + 2 > strlen($data)) {
            throw new \UnexpectedValueException('Element is cut off');
        }
        $tag = ord($data[$offset]);
        $length = ord($data[$offset + 1]);
        $start = $offset + 2;
        if ($length >= 0x80) {
            $size = $length & 0x7f;
            if ($size < 1 || $size > 4 || $start + $size > strlen($data)) {
                throw new \UnexpectedValueException('Length is not DER');
            }
            $length = (int) hexdec(bin2hex(substr($data, $start, $size)));
            $start += $size;
        }
        if (($tag & 0x1f) === 0x1f || $length > strlen($data) - $start) {
            throw new \UnexpectedValueException('Element is cut off or of an unknown kind');
        }
        return new self($tag, substr($data, $start, $length), substr($data, $offset, $start - $offset + $length));
    }

    /**
     * The elements inside.
     *
     * @return self[]
     * @throws \UnexpectedValueException
     */
    public function children(): array {
        $children = [];
        for ($offset = 0; $offset < strlen($this->content); $offset += strlen($child->raw)) {
            $child = self::parse($this->content, $offset);
            $children[] = $child;
        }
        return $children;
    }

    /**
     * An element inside.
     *
     * @param int $index
     * @param int|null $tag Expected type, null for any
     * @return self
     * @throws \UnexpectedValueException If it is missing or of another type
     */
    public function child(int $index, ?int $tag = null): self {
        $child = $this->children()[$index] ?? null;
        if (!$child || ($tag !== null && $child->tag !== $tag)) {
            throw new \UnexpectedValueException("Element {$index} is missing or of another type");
        }
        return $child;
    }

    /**
     * Whether this is a certain object identifier.
     *
     * @param string $oid
     * @return bool
     */
    public function is_oid(string $oid): bool {
        return $this->raw === der::oid($oid);
    }
}
