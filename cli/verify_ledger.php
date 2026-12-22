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
 * Checks the whole ledger for changes made outside of the plugin.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln(get_string('clihelp', 'tool_certledger'));
    exit(0);
}

$problems = \tool_certledger\local\verifier::check_ledger();
foreach ($problems as $problem) {
    cli_writeln($problem);
}
$head = \tool_certledger\local\chain::head();
cli_writeln('Entries: ' . ($head->seq ?? 0));
cli_writeln('Last hash: ' . ($head->entryhash ?? '-'));
cli_writeln($problems ? 'Problems: ' . count($problems) : 'The ledger is intact.');
exit($problems ? 1 : 0);
