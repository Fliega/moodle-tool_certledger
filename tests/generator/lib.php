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

/**
 * Test data generator of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates templates and credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_certledger_generator extends component_generator_base {
    /**
     * Creates a template.
     *
     * @param array $record
     * @return int Id
     */
    public function create_template(array $record = []): int {
        return \tool_certledger\local\template_manager::save((object) ($record + [
            'name' => 'Fire safety',
            'description' => 'Knows how to use an extinguisher.',
            'ceucredits' => 1.5,
            'validitydays' => 0,
        ]));
    }

    /**
     * Issues a credential; creates template and user if they are not given.
     *
     * @param array $record
     * @return \stdClass
     */
    public function create_credential(array $record = []): \stdClass {
        return \tool_certledger\local\ledger::issue(
            (int) ($record['templateid'] ?? $this->create_template()),
            (int) ($record['userid'] ?? $this->datagenerator->create_user()->id)
        );
    }
}
