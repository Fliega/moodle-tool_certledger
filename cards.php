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
 * Downloads the data for smartcards.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\cards;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_certledger_cards');

$form = new \tool_certledger\form\cards_form();
if ($data = $form->get_data()) {
    core_php_time_limit::raise();
    \core\session\manager::write_close();
    \tool_certledger\event\cards_exported::create_from_template((int) $data->templateid, $data->dataformat)->trigger();
    $rows = cards::rows((int) $data->templateid, (int) $data->since);
    \core\dataformat::download_data("cards-{$data->templateid}", $data->dataformat, cards::columns(), $rows);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('cards', 'tool_certledger'));
echo html_writer::tag('p', get_string('cardsintro', 'tool_certledger'));
$form->display();
echo $OUTPUT->footer();
