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

namespace tool_certledger\form;

use tool_certledger\local\design;
use tool_certledger\local\design_store;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The studio. The browser keeps the design in a hidden field.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class design_form extends \moodleform {
    /** @var array Options of the field for images */
    public const IMAGE_OPTIONS = [
        'subdirs' => 0,
        'maxfiles' => 20,
        'maxbytes' => 5 * 1024 * 1024,
        'accepted_types' => design_store::IMAGETYPES,
    ];

    /**
     * Fields of the form.
     */
    protected function definition(): void {
        global $OUTPUT;
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'design', '', ['id' => 'certledger-design']);
        // Checked by the class design, which accepts only what it knows.
        $mform->setType('design', PARAM_RAW);

        $studio = new \tool_certledger\output\studio($this->_customdata['template'], $this->_customdata['designid']);
        $mform->addElement('html', $OUTPUT->render_from_template(
            'tool_certledger/studio',
            $studio->export_for_template($OUTPUT)
        ));

        $mform->addElement('filemanager', 'images', get_string('images', 'tool_certledger'), null, self::IMAGE_OPTIONS);
        $mform->addHelpButton('images', 'images', 'tool_certledger');

        $newwindow = ['formtarget' => '_blank'];
        $mform->addGroup([
            $mform->createElement('submit', 'submitbutton', get_string('savechanges')),
            $mform->createElement('submit', 'preview', get_string('preview', 'tool_certledger'), $newwindow, false),
            $mform->createElement('submit', 'previewprint', get_string('previewprint', 'tool_certledger'), $newwindow, false),
            $mform->createElement('cancel'),
        ], 'buttons', '', [' '], false);
        $mform->closeHeaderBefore('buttons');
    }

    /**
     * Checks images and design.
     *
     * @param array $data
     * @param array $files
     * @return string[] Errors by field
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $images = design_store::draft_images((int) $data['images']);
        foreach ($images as $name => $image) {
            $info = getimagesizefromstring($image->get_content());
            if (!in_array($info[2] ?? null, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                $errors['images'] = get_string('error:image', 'tool_certledger', $name);
                return $errors;
            }
        }
        try {
            design::from_json($data['design'], design_store::hashes($images));
        } catch (\moodle_exception $e) {
            // The hidden field cannot show a message.
            $errors['images'] = $e->getMessage();
        }
        return $errors;
    }
}
