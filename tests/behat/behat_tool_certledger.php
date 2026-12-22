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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Page names of the credential ledger for Behat.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_certledger extends behat_base {
    /**
     * Turns a page name into an address.
     *
     * @param string $page
     * @return \moodle_url
     * @throws \Exception
     */
    protected function resolve_page_url(string $page): \moodle_url {
        return match (strtolower($page)) {
            'verification' => new \moodle_url('/admin/tool/certledger/verify.php'),
            default => throw new \Exception("Unknown page: {$page}"),
        };
    }

    /**
     * Enters the PIN of the only credential of a user.
     *
     * @When I set the field :field to the PIN of :username
     * @param string $field
     * @param string $username
     */
    public function i_set_the_field_to_the_pin_of(string $field, string $username): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $issue = $DB->get_record('tool_certledger_issues', ['userid' => $userid], '*', MUST_EXIST);
        $this->execute('behat_forms::i_set_the_field_to', [$field, \tool_certledger\local\pin::get($issue)]);
    }
}
