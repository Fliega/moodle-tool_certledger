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

namespace tool_certledger\local\lifecycle;

use tool_certledger\local\approval\requests;
use tool_certledger\local\chain;
use tool_certledger\local\completion_rule;
use tool_certledger\local\ledger;
use tool_certledger\local\tenant\quota;
use tool_certledger\local\verifier;
use tool_certledger\task\issue_on_completion;
use tool_certledger\task\notify_recipient;
use tool_certledger\task\renew_credential;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\renewal::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\lifecycle\course_reset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\task\renew_credential::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\event\courses_reset::class)]
/**
 * Tests for recertification.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\lifecycle\renewal
 * @covers     \tool_certledger\local\lifecycle\course_reset
 * @covers     \tool_certledger\task\renew_credential
 * @covers     \tool_certledger\event\courses_reset
 */
final class renewal_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts with an empty ledger.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * Completes a course.
     *
     * @param int $userid
     * @param int $courseid
     */
    private function complete(int $userid, int $courseid): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/completion_completion.php');
        $time = \core\di::get(\core\clock::class)->time();
        (new \completion_completion(['userid' => $userid, 'course' => $courseid]))->mark_complete($time);
        $this->expectOutputRegex('/.*/');
        $this->runAdhocTasks(issue_on_completion::class);
    }

    /**
     * A credential from a course, issued for 100 days, with renewal from day 80.
     *
     * @param array $template
     * @return array Credential, course, clock
     */
    private function create_renewable(array $template = []): array {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Extinguishers', 'enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $this->generator->create_template($template + [
            'validitydays' => 100,
            'renewaldays' => 20,
            'resetcourses' => 1,
            'courses' => [$course->id],
        ]);
        $this->complete((int) $user->id, (int) $course->id);
        $issue = $DB->get_record(ledger::TABLE, ['userid' => $user->id], '*', MUST_EXIST);
        return [$issue, $course, $clock];
    }

    /**
     * When renewal begins, the course is reset once. Completing it again earns a new credential.
     */
    public function test_cycle(): void {
        global $DB;
        [$issue, $course, $clock] = $this->create_renewable();
        $completion = ['userid' => $issue->userid, 'course' => $course->id];
        $clock->bump(79 * DAYSECS);
        $this->assertSame(0, renewal::queue());
        $this->assertSame('outdated', renewal::run((int) $issue->id));

        $clock->bump(DAYSECS);
        $this->assertSame(1, renewal::queue());
        $this->runAdhocTasks(notify_recipient::class);
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(renew_credential::class);
        $this->runAdhocTasks(notify_recipient::class);
        $this->assertStringContainsString('Extinguishers', $sink->get_messages()[0]->fullmessage);
        $this->assertFalse($DB->record_exists('course_completions', $completion));
        $this->assertSame(['courses' => [(int) $course->id]], json_decode(chain::head()->details, true));
        $this->assertEquals(0, chain::head()->actorid);
        $this->assertSame('active', ledger::status($issue));
        $this->assertSame(0, renewal::queue());

        $clock->bump(DAYSECS);
        $this->complete((int) $issue->userid, (int) $course->id);
        $this->assertSame(2, $DB->count_records(ledger::TABLE, ['userid' => $issue->userid]));
        // The new one is not due, and the old one no longer matters.
        $this->assertSame(0, renewal::queue());
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * If the quota of the tenant is used up, a completed course is not reset but waits for the quota.
     */
    public function test_quota(): void {
        global $DB;
        $this->preventResetByRollback();
        $tenantid = $this->generator->create_tenant(['quota' => 1]);
        [$issue, $course, $clock] = $this->create_renewable(['tenantid' => $tenantid]);
        $completion = ['userid' => $issue->userid, 'course' => $course->id];
        $clock->bump(80 * DAYSECS);
        $DB->set_field('course_completions', 'timecompleted', $clock->time(), $completion);
        $this->assertSame('quota', renewal::run((int) $issue->id));
        $this->assertTrue($DB->record_exists('course_completions', $completion));
        $this->assertSame(1, renewal::queue());

        quota::change($tenantid, true, 1);
        $this->assertSame('renewed', renewal::run((int) $issue->id));
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Without a reset, nothing is deleted. A course completed again before renewal began counts from then on.
     */
    public function test_without_reset(): void {
        global $DB;
        [$issue, $course, $clock] = $this->create_renewable(['resetcourses' => 0]);
        $completion = ['userid' => $issue->userid, 'course' => $course->id];
        $clock->bump(70 * DAYSECS);
        $DB->set_field('course_completions', 'timecompleted', $clock->time(), $completion);
        $this->assertNull(completion_rule::apply((int) $issue->templateid, (int) $issue->userid));
        $clock->bump(10 * DAYSECS);
        $this->assertSame('renewed', renewal::run((int) $issue->id));

        [$issue, , $clock] = $this->create_renewable(['resetcourses' => 0]);
        $clock->bump(80 * DAYSECS);
        $this->assertSame('begun', renewal::run((int) $issue->id));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $issue->userid]));
        $this->assertSame('outdated', renewal::run((int) $issue->id));
    }

    /**
     * While a new credential waits for approval, nothing is deleted.
     */
    public function test_waiting(): void {
        global $DB;
        [$issue, , $clock] = $this->create_renewable();
        $clock->bump(85 * DAYSECS);
        \tool_certledger\local\approval\stages::set((int) $issue->templateid, [$this->generator->role('manager')]);
        requests::create((int) $issue->templateid, (int) $issue->userid, ['source' => 'manual']);
        $this->assertSame('waiting', renewal::run((int) $issue->id));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $issue->userid]));
    }

    /**
     * Under legal hold, results are evidence.
     */
    public function test_held(): void {
        global $DB;
        [$issue, , $clock] = $this->create_renewable();
        // Another credential of the same person is enough.
        $held = $this->generator->create_credential(['userid' => $issue->userid]);
        hold::set((int) $held->id);
        $clock->bump(85 * DAYSECS);
        $this->assertSame('held', renewal::run((int) $issue->id));
        $this->assertTrue($DB->record_exists('course_completions', ['userid' => $issue->userid]));
        $this->assertSame(get_string('message:renewalask', 'tool_certledger'), renewal::hint($issue));
        hold::release((int) $held->id);
        $this->assertSame('reset', renewal::run((int) $issue->id));
    }

    /**
     * A course that two templates share is reset only once, so that nobody loses what they have just begun.
     */
    public function test_shared_course(): void {
        global $DB;
        [$first, $course, $clock] = $this->create_renewable();
        $templateid = $this->generator->create_template([
            'name' => 'Second',
            'validitydays' => 105,
            'renewaldays' => 20,
            'resetcourses' => 1,
            'courses' => [$course->id],
        ]);
        $second = $this->generator->create_credential(['templateid' => $templateid, 'userid' => $first->userid]);
        $clock->bump(80 * DAYSECS);
        $this->assertSame('reset', renewal::run((int) $first->id));
        $params = ['userid' => $first->userid, 'course' => $course->id];
        $DB->insert_record('course_completions', (object) ($params + ['timestarted' => $clock->time()]));
        $clock->bump(5 * DAYSECS);
        $this->assertSame('reset', renewal::run((int) $second->id));
        $this->assertTrue($DB->record_exists('course_completions', $params));
        $this->assertSame(['courses' => []], json_decode(chain::head()->details, true));
    }

    /**
     * The hint says when results are deleted.
     */
    public function test_hint(): void {
        [$issue, , $clock] = $this->create_renewable();
        $date = userdate($clock->time() + 80 * DAYSECS, get_string('strftimedate', 'langconfig'));
        $this->assertStringContainsString($date, renewal::hint($issue));
        $clock->bump(80 * DAYSECS);
        $this->assertStringContainsString('Extinguishers', renewal::hint($issue));
        $this->assertStringNotContainsString($date, renewal::hint($issue));
        $permanent = $this->generator->create_credential();
        $this->assertSame(get_string('message:renewalask', 'tool_certledger'), renewal::hint($permanent));
    }

    /**
     * Only the results of one person are deleted. Contributions for others, exceptions and activities that do not count stay.
     */
    public function test_course_reset(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->setAdminUser();
        $data = $this->getDataGenerator();
        $course = $data->create_course(['enablecompletion' => 1]);
        $user = $data->create_and_enrol($course);
        $other = $data->create_and_enrol($course);
        $track = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];

        $quiz = $data->create_module('quiz', $track + ['sumgrades' => 1, 'grade' => 10]);
        $questions = $data->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \core\context\module::instance($quiz->cmid)->id]);
        quiz_add_quiz_question($questions->create_question('truefalse', null, ['category' => $category->id])->id, $quiz);
        $until = time() + YEARSECS;
        $data->get_plugin_generator('mod_quiz')->create_override(
            ['quiz' => $quiz->id, 'userid' => $user->id, 'timeclose' => $until]
        );
        $assign = $data->create_module('assign', $track);
        $forum = $data->create_module('forum', $track);
        $choice = $data->create_module('choice', ['course' => $course->id]);
        $option = $DB->get_record('choice_options', ['choiceid' => $choice->id], '*', IGNORE_MULTIPLE);
        foreach ([$user, $other] as $person) {
            $data->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $person->id);
            $DB->insert_record('assign_submission', (object) [
                'assignment' => $assign->id, 'userid' => $person->id, 'timecreated' => 1, 'timemodified' => 1,
                'status' => 'submitted', 'latest' => 1,
            ]);
            $DB->insert_record('choice_answers', (object) [
                'choiceid' => $choice->id, 'userid' => $person->id, 'optionid' => $option->id, 'timemodified' => 1,
            ]);
            $data->get_plugin_generator('mod_forum')->create_discussion(
                ['course' => $course->id, 'forum' => $forum->id, 'userid' => $person->id]
            );
            $item = \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'assign', 'iteminstance' => $assign->id]);
            $item->update_final_grade($person->id, 80);
            $completion = new \completion_info($course);
            foreach ([$quiz, $assign, $forum] as $module) {
                $completion->update_state(get_coursemodule_from_id('', $module->cmid), COMPLETION_COMPLETE, $person->id);
            }
        }

        course_reset::run((int) $course->id, (int) $user->id);

        $left = [
            'quiz_attempts' => 1, 'assign_submission' => 1, 'forum_discussions' => 2, 'choice_answers' => 2, 'quiz_overrides' => 1,
        ];
        foreach ($left as $table => $count) {
            $this->assertSame($count, $DB->count_records($table), $table);
        }
        $this->assertFalse($DB->record_exists('quiz_attempts', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('assign_submission', ['userid' => $user->id]));
        $this->assertSame(0, $DB->count_records('course_modules_completion', ['userid' => $user->id]));
        $this->assertSame(3, $DB->count_records('course_modules_completion', ['userid' => $other->id]));
        $this->assertFalse($DB->record_exists_select('grade_grades', 'userid = ? AND finalgrade IS NOT NULL', [$user->id]));
        $this->assertTrue($DB->record_exists_select('grade_grades', 'userid = ? AND finalgrade IS NOT NULL', [$other->id]));
        $this->assertEquals($until, $DB->get_field('event', 'timestart', ['modulename' => 'quiz', 'userid' => $user->id]));
        $cm = get_fast_modinfo($course, $user->id)->get_cm($quiz->cmid);
        $state = (new \completion_info($course))->get_data($cm, false, $user->id)->completionstate;
        $this->assertEquals(COMPLETION_INCOMPLETE, $state);

        // A course that is gone is no problem.
        course_reset::run(999999, (int) $user->id);
    }
}
