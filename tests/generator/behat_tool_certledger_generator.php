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
 * Data that Behat can create.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_certledger_generator extends behat_generator_base {
    /**
     * Kinds of data.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'credentials' => [
                'singular' => 'credential',
                'datagenerator' => 'credential',
                'required' => ['user'],
                'switchids' => ['user' => 'userid', 'template' => 'templateid'],
            ],
            'templates' => [
                'singular' => 'template',
                'datagenerator' => 'template',
                'required' => ['name'],
            ],
            'paid templates' => [
                'singular' => 'paid template',
                'datagenerator' => 'paid_template',
                'required' => ['name'],
            ],
            'renewal payments' => [
                'singular' => 'renewal payment',
                'datagenerator' => 'renewal_payment',
                'required' => ['user'],
                'switchids' => ['user' => 'userid'],
            ],
            'tenants' => [
                'singular' => 'tenant',
                'datagenerator' => 'tenant',
                'required' => ['name'],
            ],
            'connections' => [
                'singular' => 'connection',
                'datagenerator' => 'connection',
                'required' => ['name'],
            ],
            'approval stages' => [
                'singular' => 'approval stage',
                'datagenerator' => 'stage',
                'required' => ['template', 'role'],
                'switchids' => ['role' => 'roleid'],
            ],
            'external credentials' => [
                'singular' => 'external credential',
                'datagenerator' => 'external',
                'required' => ['user', 'name'],
                'switchids' => ['user' => 'userid'],
            ],
        ];
    }

    /**
     * Finds a template.
     *
     * @param string $name
     * @return int Id
     */
    protected function get_template_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('tool_certledger_templates', 'id', ['name' => $name], MUST_EXIST);
    }
}
