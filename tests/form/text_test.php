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

namespace tool_certledger\form;

#[\PHPUnit\Framework\Attributes\CoversClass(approval_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hold_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(print_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(review_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(revoke_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(template_form::class)]
/**
 * Tests that text in the forms is stored as it was written.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\form\approval_form
 * @covers     \tool_certledger\form\hold_form
 * @covers     \tool_certledger\form\print_form
 * @covers     \tool_certledger\form\review_form
 * @covers     \tool_certledger\form\revoke_form
 * @covers     \tool_certledger\form\template_form
 */
final class text_test extends \advanced_testcase {
    /**
     * Forms with a text of several lines.
     *
     * @return array
     */
    public static function form_provider(): array {
        return [
            'approval' => [approval_form::class, 'note', ['approve' => 1]],
            'legal hold' => [hold_form::class, 'note', [], ['held' => false]],
            'print order' => [print_form::class, 'address', ['recipient' => 'Ada', 'copies' => 1]],
            'review' => [review_form::class, 'message', ['reject' => 1]],
            'revocation' => [revoke_form::class, 'note', ['reason' => 'other']],
            'template' => [
                template_form::class,
                'description',
                ['name' => 'Fire safety', 'skills' => ''],
                ['stages' => [], 'currency' => ''],
            ],
        ];
    }

    /**
     * What comes after a less-than sign is not cut off.
     *
     * @dataProvider form_provider
     * @param string $class
     * @param string $field
     * @param array $data
     * @param array|null $customdata
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('form_provider')]
    public function test_less_than(string $class, string $field, array $data, ?array $customdata = null): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $text = 'Score <50 % & p<0.05, so "not passed"';
        $class::mock_submit([$field => " {$text} "] + $data);
        $this->assertSame($text, (new $class(null, $customdata))->get_data()->$field);
    }

    /**
     * The name of a skill reaches the public page, the badge and the next edit without being cut.
     */
    public function test_skill(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $uri = 'http://data.europa.eu/esco/skill/0a1b';
        $line = "{$uri} work on installations <1 kV & \"live\"";
        template_form::mock_submit(['name' => 'Fire safety', 'skills' => $line]);
        $data = (new template_form(null, ['stages' => [], 'currency' => '']))->get_data();
        $this->assertSame($line, $data->skills);

        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        \tool_certledger\local\signing\key_store::replace();
        $templateid = $generator->create_template(['skills' => $data->skills]);
        $issue = $generator->create_credential(['templateid' => $templateid]);
        $renderer = $PAGE->get_renderer('core');
        $page = (new \tool_certledger\output\verify_page($issue->code))->export_for_template($renderer);
        $html = $renderer->render_from_template('tool_certledger/verify', $page);
        $this->assertStringContainsString('installations &lt;1 kV &amp; &quot;live&quot;</a>', $html);
        $badge = json_decode(\tool_certledger\local\signing\export::make((int) $issue->id, 'badge'));
        $this->assertSame('work on installations <1 kV & "live"', $badge->credentialSubject->achievement->alignment[0]->targetName);
    }
}
