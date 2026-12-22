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
 * A PDF file and how it was signed.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signed_pdf {
    /**
     * Constructor.
     *
     * @param string $content
     * @param certificate|null $certificate Null if it is not signed
     * @param time_stamp|null $timestamp
     */
    public function __construct(
        /** @var string */
        public readonly string $content,
        /** @var certificate|null */
        public readonly ?certificate $certificate = null,
        /** @var time_stamp|null */
        public readonly ?time_stamp $timestamp = null,
    ) {
    }

    /**
     * What the ledger records about the signature.
     *
     * @return array
     */
    public function details(): array {
        return ($this->certificate ? ['certificate' => $this->certificate->fingerprint()] : [])
            + ($this->timestamp ? ['timestamp' => $this->timestamp->time] : []);
    }
}
