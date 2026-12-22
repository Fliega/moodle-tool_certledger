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

namespace tool_certledger\local\integration;

/**
 * Another system could not be reached or did not accept what was sent.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delivery_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $reason
     * @param bool $unreachable Whether other messages to this system would fail as well for now
     */
    public function __construct(
        /** @var string */
        public readonly string $reason,
        /** @var bool */
        public readonly bool $unreachable = false,
    ) {
        parent::__construct('error:delivery', 'tool_certledger', '', $reason);
    }
}
