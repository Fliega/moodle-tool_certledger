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

namespace tool_certledger\local\approval;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\approval\approvers::class)]
/**
 * Tests for who may decide.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\approval\approvers
 */
final class approvers_test extends \advanced_testcase {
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
     * Compares the check of one request with the list of all, which have to agree.
     *
     * @param bool $expected
     * @param \stdClass $request
     * @param \stdClass $user
     */
    private function assert_can_sign(bool $expected, \stdClass $request, \stdClass $user): void {
        $this->assertSame($expected, approvers::can_sign($request, progress::of($request), (int) $user->id));
        $this->assertSame($expected, array_key_exists($request->id, approvers::waiting((int) $user->id, 0, 0)));
        $this->assertSame(count(approvers::waiting((int) $user->id, 0, 0)), approvers::count_waiting((int) $user->id));
    }

    /**
     * A teacher counts in the courses of the template only, and only while enrolled.
     */
    public function test_course_role(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $stages = [$this->generator->role('editingteacher'), $this->generator->role('manager')];
        $templateid = $this->generator->create_template(['courses' => [$course->id, 999999], 'stages' => $stages]);
        $request = $this->generator->create_request(['templateid' => $templateid]);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $suspended = $dg->create_user();
        $dg->enrol_user($suspended->id, $course->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $manager = $dg->create_user();
        role_assign($stages[1], $manager->id, \core\context\coursecat::instance($course->category));

        $this->assert_can_sign(true, $request, $teacher);
        $this->assert_can_sign(false, $request, $suspended);
        $this->assert_can_sign(false, $request, $dg->create_and_enrol($course, 'student'));
        $this->assert_can_sign(false, $request, $dg->create_and_enrol($dg->create_course(), 'editingteacher'));
        $this->assert_can_sign(false, $request, $manager);
        $this->assert_can_sign(false, $request, get_admin());
        $this->assertTrue(approvers::is_candidate((int) $teacher->id));
        $this->assertFalse(approvers::is_candidate((int) get_admin()->id));
        $this->assertEqualsCanonicalizing([$teacher->id, $suspended->id, $manager->id], approvers::candidates());

        $this->assertTrue(approvers::can_view($request, (int) $teacher->id));
        $this->assertFalse(approvers::can_view($request, (int) $suspended->id));
        $this->setUser($teacher);
        requests::sign((int) $request->id, 1, 1, 'approved');
        $this->assert_can_sign(false, $request, $teacher);
        $this->assertTrue(approvers::can_view($request, (int) $teacher->id));
        $this->assert_can_sign(true, $request, $manager);

        // The capability can be taken away in a course.
        $context = \core\context\course::instance($course->id);
        assign_capability(stages::CAPABILITY, CAP_PROHIBIT, $stages[1], $context, true);
        $this->assert_can_sign(false, $request, $manager);
        $this->assertSame(1, $DB->count_records(requests::SIGNOFFS));
    }

    /**
     * With separate groups, a role in the course counts for the members of the own groups only.
     */
    public function test_separate_groups(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['groupmode' => SEPARATEGROUPS]);
        $other = $dg->create_course();
        $role = $this->generator->role('teacher');
        $templateid = $this->generator->create_template(['courses' => [$course->id], 'stages' => [$role]]);
        $groups = [$dg->create_group(['courseid' => $course->id]), $dg->create_group(['courseid' => $course->id])];
        $elsewhere = $dg->create_group(['courseid' => $other->id]);
        $teacher = $dg->create_and_enrol($course, 'teacher');
        $nogroup = $dg->create_and_enrol($course, 'teacher');
        $requests = [];
        foreach ([$groups[0], $groups[1], null] as $group) {
            $student = $dg->create_and_enrol($course, 'student');
            $dg->enrol_user($student->id, $other->id);
            $dg->create_group_member(['groupid' => $elsewhere->id, 'userid' => $student->id]);
            if ($group) {
                $dg->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            }
            $requests[] = $this->generator->create_request(['templateid' => $templateid, 'userid' => $student->id]);
        }
        $dg->create_group_member(['groupid' => $groups[0]->id, 'userid' => $teacher->id]);
        foreach ([$teacher, $nogroup] as $user) {
            // A common group in another course does not count.
            $dg->enrol_user($user->id, $other->id);
            $dg->create_group_member(['groupid' => $elsewhere->id, 'userid' => $user->id]);
        }

        $this->assert_can_sign(true, $requests[0], $teacher);
        $this->assert_can_sign(false, $requests[1], $teacher);
        $this->assert_can_sign(false, $requests[2], $teacher);
        $this->assertSame(1, approvers::count_waiting((int) $teacher->id));
        $this->assertSame(0, approvers::count_waiting((int) $nogroup->id));
        $this->assertTrue(approvers::exist($requests[0], progress::of($requests[0])));
        $this->assertFalse(approvers::exist($requests[1], progress::of($requests[1])));

        // The role for the whole site, or the right to see all groups, counts for everybody.
        $this->assert_can_sign(true, $requests[1], $this->generator->create_approver('teacher'));
        $this->assertTrue(approvers::exist($requests[1], progress::of($requests[1])));
        $context = \core\context\course::instance($course->id);
        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $role, $context, true);
        $this->assert_can_sign(true, $requests[1], $nogroup);
        assign_capability('moodle/site:accessallgroups', CAP_PREVENT, $role, $context, true);
        $this->assert_can_sign(false, $requests[1], $nogroup);
        update_course((object) ['id' => $course->id, 'groupmode' => VISIBLEGROUPS]);
        $this->assert_can_sign(true, $requests[1], $nogroup);
        $this->assertSame(3, approvers::count_waiting((int) $nogroup->id));
    }

    /**
     * Accounts that cannot log in do not count as people who can approve.
     *
     * @dataProvider closed_accounts_provider
     * @param array $change
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('closed_accounts_provider')]
    public function test_closed_accounts(array $change): void {
        global $DB;
        $request = $this->generator->create_request([]);
        $approver = $this->generator->create_approver();
        $this->assertTrue(approvers::exist($request, progress::of($request)));
        $this->assertSame([(int) $approver->id], array_map('intval', approvers::candidates()));

        $DB->update_record('user', (object) ($change + ['id' => $approver->id]));
        $this->assertFalse(approvers::exist($request, progress::of($request)));
        $this->assertSame([], approvers::candidates());
    }

    /**
     * Ways in which an account is closed.
     *
     * @return array[]
     */
    public static function closed_accounts_provider(): array {
        return ['suspended' => [['suspended' => 1]], 'deleted' => [['deleted' => 1]], 'no login' => [['auth' => 'nologin']]];
    }

    /**
     * Nobody decides on their own credential, or on one they asked for.
     */
    public function test_own(): void {
        $requester = $this->generator->create_approver();
        $recipient = $this->generator->create_approver();
        $this->setUser($requester);
        $request = $this->generator->create_request(['userid' => $recipient->id]);
        $this->assert_can_sign(false, $request, $requester);
        $this->assert_can_sign(false, $request, $recipient);
        $this->assert_can_sign(true, $request, $this->generator->create_approver());
    }

    /**
     * Only roles that may approve are offered, and those already chosen.
     */
    public function test_menu(): void {
        $student = $this->generator->role('student');
        $this->assertArrayNotHasKey($student, stages::menu());
        $this->assertArrayHasKey($this->generator->role('teacher'), stages::menu());
        $this->assertArrayHasKey($student, stages::menu([$student]));
        $this->assertSame(get_string('rolemissing', 'tool_certledger'), stages::name(999999));
    }

    /**
     * A group that exists only for messages does not separate a course, so sharing one opens nothing.
     */
    public function test_messaging_group(): void {
        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['groupmode' => SEPARATEGROUPS]);
        $role = $this->generator->role('teacher');
        $templateid = $this->generator->create_template(['courses' => [$course->id], 'stages' => [$role]]);
        $teacher = $dg->create_and_enrol($course, 'teacher');
        $student = $dg->create_and_enrol($course, 'student');
        $request = $this->generator->create_request(['templateid' => $templateid, 'userid' => $student->id]);

        $chat = $dg->create_group(['courseid' => $course->id, 'participation' => 0, 'enablemessaging' => 1]);
        $secret = $dg->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_NONE, 'participation' => 0]);
        foreach ([$chat, $secret] as $group) {
            groups_add_member($group, $teacher);
            groups_add_member($group, $student);
        }
        $this->assert_can_sign(false, $request, $teacher);
        $this->assertFalse(approvers::exist($request, progress::of($request)));
        $this->assertFalse(approvers::can_view($request, (int) $teacher->id));

        $class = $dg->create_group(['courseid' => $course->id]);
        groups_add_member($class, $teacher);
        groups_add_member($class, $student);
        $this->assert_can_sign(true, $request, $teacher);
        groups_remove_member($class, $student);
        $this->assert_can_sign(false, $request, $teacher);
    }
}
