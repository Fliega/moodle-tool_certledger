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

use tool_certledger\local\vault;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\form\external_form::class)]
/**
 * Tests for the form for a credential from another issuer.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\form\external_form
 */
final class external_form_test extends \advanced_testcase {
    /**
     * Fills in the form as a learner.
     *
     * @param array $change
     * @param bool $withfile
     * @return external_form
     */
    private function submit(array $change = [], bool $withfile = true): external_form {
        global $USER;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $draftitemid = file_get_unused_draft_itemid();
        if ($withfile) {
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => 'licence.pdf',
            ], '%PDF-1.4 licence');
        }
        external_form::mock_submit($change + [
            'name' => 'Crane licence',
            'issuer' => 'Example Institute',
            'reference' => 'K-17',
            'timeissued' => ['day' => 1, 'month' => 3, 'year' => 2026],
            'timeexpires' => ['day' => 1, 'month' => 3, 'year' => 2031, 'enabled' => 1],
            'file' => $draftitemid,
        ]);
        return new external_form();
    }

    /**
     * What a learner types is stored in full and printed as text, up to the message about the review.
     */
    public function test_signs(): void {
        global $DB, $PAGE, $USER;
        $name = 'Crane <5 t & "mobile"';
        $issuer = 'Miller & Sons <b>Ltd</b>';
        $data = $this->submit(['name' => " {$name} ", 'issuer' => $issuer, 'reference' => '<17>'])->get_data();
        $this->assertSame([$name, $issuer, '<17>'], [$data->name, $data->issuer, $data->reference]);

        $record = vault::add((int) $USER->id, $data, (int) $data->file);
        $this->assertSame($name, $DB->get_field(vault::TABLE, 'name', ['id' => $record->id]));
        $renderer = $PAGE->get_renderer('core');
        $page = (new \tool_certledger\output\my_page((int) $USER->id))->export_for_template($renderer);
        $html = $renderer->render_from_template('tool_certledger/my_external', $page);
        $this->assertStringContainsString('Crane &lt;5 t &amp; &quot;mobile&quot;', $html);
        $this->assertStringNotContainsString('<b>Ltd</b>', $html);

        $this->setAdminUser();
        vault::review((int) $record->id, 'accepted');
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(\tool_certledger\task\notify_holder::class);
        [$message] = $sink->get_messages();
        $this->assertStringContainsString($name, $message->subject);
        $this->assertStringContainsString(s($name), $message->fullmessagehtml);
        $this->assertSame([], \tool_certledger\local\verifier::check_ledger());
    }

    /**
     * Mistakes, and the field where the message appears.
     *
     * @return array[]
     */
    public static function mistake_provider(): array {
        $tomorrow = getdate(time() + 2 * DAYSECS);
        return [
            'no name' => [['name' => ' '], 'name'],
            'long name' => [['name' => str_repeat('ü', 256)], 'name'],
            'no issuer' => [['issuer' => ''], 'issuer'],
            'long number' => [['reference' => str_repeat('1', 101)], 'reference'],
            'future' => [
                ['timeissued' => ['day' => $tomorrow['mday'], 'month' => $tomorrow['mon'], 'year' => $tomorrow['year']]],
                'timeissued',
            ],
            'expired before it began' => [
                ['timeexpires' => ['day' => 28, 'month' => 2, 'year' => 2026, 'enabled' => 1]],
                'timeexpires',
            ],
            'expired on the same day' => [
                ['timeexpires' => ['day' => 1, 'month' => 3, 'year' => 2026, 'enabled' => 1]],
                'timeexpires',
            ],
        ];
    }

    /**
     * Each mistake is reported next to its field.
     *
     * @dataProvider mistake_provider
     * @param array $change
     * @param string $field
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mistake_provider')]
    public function test_mistakes(array $change, string $field): void {
        $form = $this->submit($change);
        $this->assertNull($form->get_data());
        $quickform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
        $this->assertNotEmpty($quickform->getElementError($field));
    }

    /**
     * Without a file there is nothing to compare the details with.
     */
    public function test_no_file(): void {
        $this->assertNull($this->submit([], false)->get_data());
    }
}
