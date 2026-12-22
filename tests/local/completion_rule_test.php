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

namespace tool_certledger\local;

use tool_certledger\task\issue_on_completion;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\completion_rule::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\issue_on_completion::class)]
/**
 * Tests for issuing on course completion.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\completion_rule
 * @covers     \tool_certledger\local\grades
 * @covers     \tool_certledger\observer
 * @covers     \tool_certledger\task\issue_on_completion
 */
final class completion_rule_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/completion_completion.php');
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Completes a course and runs cron.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param int $time
     */
    private function complete(\stdClass $user, \stdClass $course, int $time): void {
        global $DB;
        $DB->delete_records('course_completions', ['userid' => $user->id, 'course' => $course->id]);
        \cache::make('core', 'coursecompletion')->purge();
        (new \completion_completion(['userid' => $user->id, 'course' => $course->id]))->mark_complete($time);
        $this->expectOutputRegex('/.*/');
        $this->runAdhocTasks(issue_on_completion::class);
    }

    /**
     * With approval, a completed course leads to a request. After a refusal, the course has to be completed again.
     */
    public function test_approval(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $stages = [$this->generator->role('manager')];
        $templateid = $this->generator->create_template(['courses' => [$course->id], 'stages' => $stages]);
        $this->complete($user, $course, $clock->time());
        $this->assertSame(0, $this->count_credentials($user));
        $request = $DB->get_record(approval\requests::TABLE, ['userid' => $user->id], '*', MUST_EXIST);
        $this->assertEquals(0, $request->requesterid);
        $this->assertNull(completion_rule::apply($templateid, (int) $user->id));

        $approver = $this->generator->create_approver();
        $this->setUser($approver);
        approval\requests::sign((int) $request->id, 1, 1, 'rejected', 'No');
        $this->assertNull(completion_rule::apply($templateid, (int) $user->id));

        $clock->bump(100);
        $this->complete($user, $course, $clock->time());
        $params = ['userid' => $user->id, 'status' => 'pending'];
        $id = $DB->get_field(approval\requests::TABLE, 'id', $params, MUST_EXIST);
        // Cron has changed the user.
        $this->setUser($approver);
        $issue = approval\requests::sign((int) $id, 1, 1, 'approved');
        $details = json_decode($DB->get_field(chain::TABLE, 'details', ['issueid' => $issue->id, 'action' => 'issued']));
        $this->assertEquals([$course->id], $details->courses);
        $this->assertEquals($id, $details->request);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Grades are frozen when the credential is issued or requested, and are no part of the public payload.
     */
    public function test_grades(): void {
        global $CFG;
        require_once($CFG->libdir . '/grade/grade_item.php');
        $user = $this->getDataGenerator()->create_user();
        [$first, $second] = [
            $this->getDataGenerator()->create_course(['fullname' => 'Fire safety 1']),
            $this->getDataGenerator()->create_course(),
        ];
        $test = $this->getDataGenerator()->create_grade_item(['courseid' => $first->id, 'itemname' => 'Test']);
        $grade = function (float $value) use ($user, $test): void {
            \grade_item::fetch(['id' => $test->id])->update_final_grade($user->id, $value);
        };
        $courses = [$first->id, $second->id];
        $templateid = $this->generator->create_template(['courses' => $courses]);
        $stages = [$this->generator->role('manager')];
        $approved = $this->generator->create_template(['courses' => $courses, 'stages' => $stages]);
        $this->assertSame([], grades::details($templateid, (int) $user->id));
        $this->assertNull(grades::text([]));

        $grade(85.5);
        $issue = issuing::start($templateid, (int) $user->id)->issue;
        $request = issuing::start($approved, (int) $user->id)->request;
        $grade(10);
        $this->setUser($this->generator->create_approver());
        $second = approval\requests::sign((int) $request->id, 1, 1, 'approved');
        foreach ([$issue, $second] as $credential) {
            $claims = verifier::claims((int) $credential->id);
            $this->assertSame('Fire safety 1: 85.5 of 100', grades::text($claims));
            $this->assertStringNotContainsString('85.5', $credential->payload);
        }
        $this->assertSame([], verifier::check_ledger());
        ledger::erase((int) $issue->id);
        $this->assertNull(grades::text(verifier::claims((int) $issue->id)));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Number of credentials of a user.
     *
     * @param \stdClass $user
     * @return int
     */
    private function count_credentials(\stdClass $user): int {
        global $DB;
        return $DB->count_records(ledger::TABLE, ['userid' => $user->id]);
    }

    /**
     * A path needs all of its courses, and the chain says why the credential was issued.
     */
    public function test_path(): void {
        $clock = $this->mock_clock_with_frozen();
        [$first, $second, $unrelated] = [
            $this->getDataGenerator()->create_course(),
            $this->getDataGenerator()->create_course(),
            $this->getDataGenerator()->create_course(),
        ];
        $user = $this->getDataGenerator()->create_user();
        $this->generator->create_template(['courses' => [$first->id, $second->id]]);

        $this->complete($user, $first, $clock->time());
        $this->complete($user, $unrelated, $clock->time());
        $this->assertSame(0, $this->count_credentials($user));

        $this->complete($user, $second, $clock->time());
        $this->assertSame(1, $this->count_credentials($user));
        $details = json_decode(chain::head()->details);
        $this->assertSame('completion', $details->source);
        $this->assertEqualsCanonicalizing([(int) $first->id, (int) $second->id], $details->courses);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * A revoked credential does not come back, but completing the course again earns a new one.
     */
    public function test_again(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $templateid = $this->generator->create_template(['courses' => [$course->id]]);
        $this->complete($user, $course, $clock->time() - 10);
        $this->assertSame(1, $this->count_credentials($user));

        ledger::revoke((int) $DB->get_field(ledger::TABLE, 'id', ['userid' => $user->id]), 'error');
        $this->assertNull(completion_rule::apply($templateid, (int) $user->id));

        $clock->bump(100);
        $this->complete($user, $course, $clock->time());
        $this->assertSame(2, $this->count_credentials($user));

        // Still valid, so there is no third one.
        $clock->bump(100);
        $this->complete($user, $course, $clock->time());
        $this->assertSame(2, $this->count_credentials($user));
    }

    /**
     * Archived templates, templates without courses and suspended users get nothing.
     */
    public function test_nothing_to_issue(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $archived = $this->generator->create_template(['courses' => [$course->id]]);
        template_manager::set_archived($archived, true);
        $this->generator->create_template();
        $this->complete($user, $course, time());
        $this->assertSame(0, $this->count_credentials($user));

        template_manager::set_archived($archived, false);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertNull(completion_rule::apply($archived, (int) $user->id));
        $this->assertNull(completion_rule::apply(999999, (int) $user->id));
    }

    /**
     * A deleted course does not make a path shorter.
     */
    public function test_deleted_course(): void {
        [$first, $second] = [$this->getDataGenerator()->create_course(), $this->getDataGenerator()->create_course()];
        $user = $this->getDataGenerator()->create_user();
        $this->generator->create_template(['courses' => [$first->id, $second->id]]);
        delete_course($second, false);
        $this->complete($user, $first, time());
        $this->assertSame(0, $this->count_credentials($user));
    }

    /**
     * Saving without courses keeps them, saving an empty list removes them.
     */
    public function test_set_courses(): void {
        $templateid = $this->generator->create_template(['courses' => ['7', '5', '7', '']]);
        $this->assertSame([5, 7], completion_rule::courses($templateid));
        template_manager::save((object) ['id' => $templateid, 'name' => 'Changed']);
        $this->assertSame([5, 7], completion_rule::courses($templateid));
        template_manager::save((object) ['id' => $templateid, 'courses' => []]);
        $this->assertSame([], completion_rule::courses($templateid));
    }
}
