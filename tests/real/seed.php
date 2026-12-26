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
 * Creates the data for the test plan on a test site: people, courses, issuers, templates and credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_certledger\local\chain;
use tool_certledger\local\completion_rule;
use tool_certledger\local\ledger;
use tool_certledger\local\template_manager;
use tool_certledger\local\tenant\quota;
use tool_certledger\local\tenant\tenants;
use tool_certledger\local\verifier;

define('CLI_SCRIPT', true);

// In Moodle 5.1 and later, the plugin is one folder deeper.
require(is_file(__DIR__ . '/../../../../../config.php')
    ? __DIR__ . '/../../../../../config.php' : __DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/enrollib.php');

[$options, $unknown] = cli_get_params(
    ['learners' => 300, 'password' => '', 'csv' => '', 'help' => false],
    ['h' => 'help']
);
if ($unknown) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL, $unknown)));
}
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Creates test data for the credential ledger. For test sites only.

--password=TEXT   Password of the new accounts. Required
--learners=300    Number of learners, 10 to 5000
--csv=/path/file  Writes a file for "Import from CSV" with all learners and three rows with mistakes');
    exit($options['help'] ? 0 : 1);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script needs a test site with the debugging level DEVELOPER.');
}
if ($DB->record_exists('user', ['username' => 'clmanager'])) {
    cli_error('The data exists already. Start with a fresh site.');
}
$count = min(5000, max(10, (int) $options['learners']));
\core\session\manager::set_user(get_admin());

$adduser = function (string $username, string $first, string $last, bool $mail = true) use ($CFG, $DB, $options): int {
    $user = (object) [
        'username' => $username,
        'password' => $options['password'],
        'firstname' => 'New',
        'lastname' => 'Person',
        'email' => "{$username}@example.com",
        'emailstop' => (int) !$mail,
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
    ];
    $id = method_exists(\core\user::class, 'create_user') ? \core\user::create_user($user) : user_create_user($user);
    // Straight into the table, as names from other systems may hold what the form removes.
    $DB->update_record('user', (object) ['id' => $id, 'firstname' => $first, 'lastname' => $last]);
    return $id;
};
$addcourse = fn(string $shortname, string $fullname): \stdClass => create_course((object) [
    'shortname' => $shortname,
    'fullname' => $fullname,
    'category' => \core_course_category::get_default()->id,
    'enablecompletion' => 1,
]);
$enrol = function (\stdClass $course, int $userid, string $role) use ($DB): void {
    $roleid = $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    enrol_try_internal_enrol($course->id, $userid, $roleid);
};

$first = $addcourse('CLFIRE', 'Fire safety & first aid');
$second = $addcourse('CLLAB', 'Chemistry laboratory');

$managerid = $adduser('clmanager', 'Mia', 'Manager');
role_assign($DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST), $managerid, SYSCONTEXTID);
$teacherid = $adduser('clteacher', 'Tess', 'Teacher');
$adduser('cloutsider', 'Otto', 'Outsider');

$names = [
    ['<b>Ann</b>', 'O\'Brien'],
    ['Zoë', 'Müller-Łukasiewicz'],
    ['=SUM(1+1)', 'Formula'],
    [str_repeat('Maximiliana ', 7), str_repeat('Wolkenstein-', 7) . 'Trostburg'],
    ['山田', '太郎'],
];
$learners = [];
for ($i = 1; $i <= $count; $i++) {
    [$firstname, $lastname] = $names[$i - 1] ?? ['Learner', sprintf('Number %04d', $i)];
    $learners[$i] = $adduser(sprintf('cl%04d', $i), $firstname, $lastname, $i <= 10);
}
foreach ([$first, $second] as $course) {
    $enrol($course, $teacherid, 'editingteacher');
    foreach ($learners as $userid) {
        $enrol($course, $userid, 'student');
    }
}
cli_writeln("People: {$count} learners cl0001 to " . sprintf('cl%04d', $count) . ', clteacher, clmanager, cloutsider');

$academy = tenants::save((object) ['name' => 'Academy A & B', 'url' => 'https://academy.example', 'color' => '#7a1f3d']);
quota::change($academy, true, $count, 'INV-1');

$long = str_repeat('Knows how to use an extinguisher & when p<0.05 matters. ', 40);
$templates = [
    'Fire safety' => ['description' => $long, 'ceucredits' => 1.5, 'validitydays' => 365, 'gracedays' => 30,
        'renewaldays' => 60, 'resetcourses' => 1, 'courses' => [$first->id]],
    'Laboratory A & B' => ['ceucredits' => 3, 'tenantid' => $academy, 'courses' => [$first->id, $second->id]],
    'Crane operator' => ['ceucredits' => 8, 'validitydays' => 730, 'stages' => [
        $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST),
        $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST),
    ], 'courses' => [$second->id]],
    'Import from a file' => ['ceucredits' => 2],
];
foreach ($templates as $name => $data) {
    $templates[$name] = template_manager::save((object) ($data + ['name' => $name, 'description' => 'For the test plan.',
        'validitydays' => 0]));
    cli_writeln("Template {$templates[$name]}: {$name}");
}

// Only the first ten learners get emails. Everybody has completed the first course, every second one the other course.
$start = microtime(true);
foreach ($learners as $i => $userid) {
    foreach ($i % 2 ? [$first] : [$first, $second] as $course) {
        (new completion_completion(['userid' => $userid, 'course' => $course->id]))->mark_complete();
    }
}
// Cron would do the same. Its tasks find nothing left to do.
foreach ($learners as $userid) {
    foreach (['Fire safety', 'Laboratory A & B', 'Crane operator'] as $name) {
        completion_rule::apply($templates[$name], $userid);
    }
}
cli_writeln(sprintf('Course rules: %.1f s', microtime(true) - $start));

// One credential in every state.
$issue = fn(int $learner): \stdClass => $DB->get_record(ledger::TABLE, [
    'templateid' => $templates['Fire safety'],
    'userid' => $learners[$learner],
], '*', MUST_EXIST);
ledger::revoke((int) $issue(6)->id, 'withdrawn', 'Score <50 % in the check, p<0.05');
\tool_certledger\local\lifecycle\hold::set((int) $issue(7)->id, 'Case 12/2026');

if ($options['csv'] !== '') {
    $rows = array_map(fn(int $i): string => sprintf('cl%04d', $i), array_keys($learners));
    file_put_contents($options['csv'], implode("\n", ['username', ...$rows, 'cl0001', 'nobody', '']) . "\n");
    cli_writeln("File: {$options['csv']}");
}
cli_writeln('Credentials: ' . $DB->count_records(ledger::TABLE));
cli_writeln('Requests: ' . $DB->count_records('tool_certledger_requests'));
cli_writeln('Ledger entries: ' . chain::head()->seq . ', problems: ' . count(verifier::check_ledger()));
