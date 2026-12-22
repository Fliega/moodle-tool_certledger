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

/**
 * An answer to a wallet that has asked for something it cannot get.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class problem extends \Exception {
    /**
     * Constructor.
     *
     * @param string $error Code from OAuth 2.0 or OpenID for Verifiable Credential Issuance
     * @param string $description For developers, ASCII only
     * @param int $status HTTP status
     */
    public function __construct(
        /** @var string */
        public readonly string $error,
        /** @var string */
        public readonly string $description,
        /** @var int */
        public readonly int $status = 400,
    ) {
        parent::__construct("{$error}: {$description}");
    }
}
