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

namespace tool_certledger\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_certledger\local\alerts\alerts;
use tool_certledger\local\approval\requests;
use tool_certledger\local\document;
use tool_certledger\local\integration\print_orders;
use tool_certledger\local\ledger;
use tool_certledger\local\lifecycle\notices;
use tool_certledger\local\lifecycle\renewal_fee;
use tool_certledger\local\oid4vci\offers;
use tool_certledger\local\pin;
use tool_certledger\local\vault;
use tool_certledger\local\verifier;

/**
 * Exports and erases personal details.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_payment\privacy\consumer_provider,
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * What is stored about people.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'tool_certledger_alerts' => ['userid', 'kind', 'details', 'timecreated', 'timeclosed', 'closedby'],
            'tool_certledger_issues' => [
                'userid', 'code', 'status', 'payload', 'timeissued', 'timeexpires', 'timerevoked',
                'revocationreason', 'revocationnote', 'filehash', 'statusindex', 'pin', 'pinfailures', 'pinpauseduntil',
                'graceuntil', 'credits', 'legalhold', 'holdnote', 'eraseonrelease',
            ],
            'tool_certledger_notices' => ['kind', 'timecreated'],
            'tool_certledger_claims' => ['name', 'disclosure'],
            'tool_certledger_offers' => ['failures', 'timeexpires', 'timecreated'],
            'tool_certledger_deliveries' => ['action', 'status', 'timecreated'],
            'tool_certledger_payments' => ['paymentid', 'status', 'timecreated'],
            'tool_certledger_prints' => [
                'recipient', 'address', 'copies', 'status', 'tracking', 'problem', 'timecreated', 'timeclosed',
            ],
            'tool_certledger_log' => ['actorid', 'action', 'timecreated'],
            'tool_certledger_requests' => [
                'userid', 'status', 'requesterid', 'origin', 'claims', 'timecreated', 'timeclosed',
            ],
            'tool_certledger_signoffs' => ['userid', 'decision', 'note', 'timecreated'],
            'tool_certledger_external' => [
                'userid', 'name', 'issuer', 'reference', 'timeissued', 'timeexpires', 'status', 'reviewerid', 'message',
                'disclosure', 'timecreated', 'timereviewed',
            ],
        ];
        foreach ($tables as $table => $fields) {
            $strings = [];
            foreach ($fields as $field) {
                $strings[$field] = "privacy:metadata:{$table}:{$field}";
            }
            $collection->add_database_table($table, $strings, "privacy:metadata:{$table}");
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_subsystem_link('core_payment', [], 'privacy:metadata:core_payment');
        $collection->add_external_location_link('linkedin', [
            'code' => 'privacy:metadata:linkedin:code',
            'credential' => 'privacy:metadata:linkedin:credential',
        ], 'privacy:metadata:linkedin');
        $collection->add_external_location_link('googlewallet', [
            'person' => 'privacy:metadata:googlewallet:person',
            'credential' => 'privacy:metadata:googlewallet:credential',
        ], 'privacy:metadata:googlewallet');
        $collection->add_external_location_link('wallet', [
            'person' => 'privacy:metadata:wallet:person',
            'credential' => 'privacy:metadata:wallet:credential',
        ], 'privacy:metadata:wallet');
        $collection->add_external_location_link('timestamp', [
            'hash' => 'privacy:metadata:timestamp:hash',
        ], 'privacy:metadata:timestamp');
        $collection->add_external_location_link('webhook', [
            'person' => 'privacy:metadata:webhook:person',
            'contact' => 'privacy:metadata:webhook:contact',
            'credential' => 'privacy:metadata:webhook:credential',
        ], 'privacy:metadata:webhook');
        $collection->add_external_location_link('regulator', [
            'person' => 'privacy:metadata:regulator:person',
            'credential' => 'privacy:metadata:regulator:credential',
        ], 'privacy:metadata:regulator');
        $collection->add_external_location_link('printservice', [
            'recipient' => 'privacy:metadata:printservice:recipient',
            'address' => 'privacy:metadata:printservice:address',
            'credential' => 'privacy:metadata:printservice:credential',
        ], 'privacy:metadata:printservice');
        return $collection;
    }

    /**
     * Everything is stored in the system context.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :level
                   AND (EXISTS (SELECT 1 FROM {tool_certledger_issues} i WHERE i.userid = :userid)
                        OR EXISTS (SELECT 1 FROM {tool_certledger_requests} r WHERE r.userid = :recipientid)
                        OR EXISTS (SELECT 1 FROM {tool_certledger_external} e WHERE e.userid = :holderid)
                        OR EXISTS (SELECT 1 FROM {tool_certledger_alerts} a WHERE a.userid = :aboutid OR a.closedby = :closerid)
                        OR EXISTS (SELECT 1 FROM {tool_certledger_log} l WHERE l.actorid = :actorid))";
        $contextlist->add_from_sql($sql, [
            'level' => CONTEXT_SYSTEM,
            'userid' => $userid,
            'recipientid' => $userid,
            'holderid' => $userid,
            'aboutid' => $userid,
            'closerid' => $userid,
            'actorid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * People with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof \core\context\system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_certledger_issues} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_certledger_requests} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_certledger_external}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_certledger_alerts} WHERE userid > 0', []);
        $userlist->add_from_sql('closedby', 'SELECT closedby FROM {tool_certledger_alerts} WHERE closedby > 0', []);
        $userlist->add_from_sql('actorid', 'SELECT actorid FROM {tool_certledger_log} WHERE actorid > 0', []);
    }

    /**
     * Exports the credentials and requests of a person and what the person did in the ledger.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = \core\context\system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $userid = (int) $contextlist->get_user()->id;
        $root = get_string('pluginname', 'tool_certledger');

        foreach ($DB->get_records(ledger::TABLE, ['userid' => $userid], 'id') as $issue) {
            $notices = $DB->get_records(notices::TABLE, ['issueid' => $issue->id], 'id');
            $data = (object) [
                'code' => $issue->code,
                'status' => ledger::status($issue),
                'credential' => json_decode($issue->payload),
                'details' => verifier::claims((int) $issue->id),
                'timeissued' => transform::datetime($issue->timeissued),
                'timeexpires' => $issue->timeexpires ? transform::datetime($issue->timeexpires) : null,
                'graceuntil' => $issue->graceuntil ? transform::datetime($issue->graceuntil) : null,
                'credits' => $issue->credits,
                'legalhold' => transform::yesno($issue->legalhold),
                'holdnote' => $issue->holdnote,
                'eraseonrelease' => transform::yesno($issue->eraseonrelease),
                'notices' => array_values(array_map(fn(\stdClass $notice): array => [
                    'kind' => $notice->kind,
                    'timecreated' => transform::datetime($notice->timecreated),
                ], $notices)),
                'deliveries' => self::deliveries((int) $issue->id),
                'payments' => self::payments((int) $issue->id),
                'prints' => self::prints((int) $issue->id),
                'walletoffers' => array_map(
                    transform::datetime(...),
                    $DB->get_fieldset_select(offers::TABLE, 'timecreated', 'issueid = ?', [$issue->id])
                ),
                'timerevoked' => $issue->timerevoked ? transform::datetime($issue->timerevoked) : null,
                'revocationreason' => $issue->revocationreason,
                'revocationnote' => $issue->revocationnote,
                'filehash' => $issue->filehash,
                'statusindex' => $issue->statusindex,
                'pin' => pin::decrypt($issue),
                'pinfailures' => $issue->pinfailures,
                'pinpauseduntil' => $issue->pinpauseduntil ? transform::datetime($issue->pinpauseduntil) : null,
            ];
            $path = [$root, get_string('ledger', 'tool_certledger'), $issue->id];
            writer::with_context($context)->export_data($path, $data)
                ->export_area_files($path, 'tool_certledger', document::FILEAREA, $issue->id);
            \core_payment\privacy\provider::export_payment_data_for_user_in_context(
                $context,
                $path,
                $userid,
                'tool_certledger',
                renewal_fee::AREA,
                (int) $issue->id
            );
        }
        self::export_requests($userid, $root);
        self::export_external($userid, $root);
        self::export_alerts($userid, $root);

        $actions = [];
        foreach ($DB->get_records('tool_certledger_log', ['actorid' => $userid], 'seq') as $entry) {
            $actions[] = ['action' => $entry->action, 'timecreated' => transform::datetime($entry->timecreated)];
        }
        if ($actions) {
            $path = [$root, get_string('privacy:actions', 'tool_certledger')];
            writer::with_context($context)->export_data($path, (object) ['actions' => $actions]);
        }
    }

    /**
     * Which other systems were told about a credential in the last weeks.
     *
     * @param int $issueid
     * @return array[]
     */
    private static function deliveries(int $issueid): array {
        global $DB;
        $sql = "SELECT d.id, d.action, d.status, d.timecreated, c.name
                  FROM {tool_certledger_deliveries} d
                  JOIN {tool_certledger_connections} c ON c.id = d.connectionid
                 WHERE d.issueid = ?
              ORDER BY d.id";
        return array_values(array_map(fn(\stdClass $delivery): array => [
            'connection' => $delivery->name,
            'action' => $delivery->action,
            'status' => $delivery->status,
            'timecreated' => transform::datetime($delivery->timecreated),
        ], $DB->get_records_sql($sql, [$issueid])));
    }

    /**
     * Payments for the renewal of a credential.
     *
     * @param int $issueid
     * @return array[]
     */
    private static function payments(int $issueid): array {
        global $DB;
        $payments = $DB->get_records(renewal_fee::TABLE, ['issueid' => $issueid], 'id');
        return array_values(array_map(fn(\stdClass $payment): array => [
            'paymentid' => $payment->paymentid,
            'status' => $payment->status,
            'timecreated' => transform::datetime($payment->timecreated),
        ], $payments));
    }

    /**
     * Printed copies of a credential.
     *
     * @param int $issueid
     * @return array[]
     */
    private static function prints(int $issueid): array {
        global $DB;
        $orders = $DB->get_records(print_orders::TABLE, ['issueid' => $issueid], 'id');
        return array_values(array_map(fn(\stdClass $order): array => [
            'recipient' => $order->recipient,
            'address' => $order->address,
            'copies' => $order->copies,
            'status' => $order->status,
            'tracking' => $order->tracking,
            // Before a report of the print service, this is an error of the connection, which may name servers.
            'problem' => $order->status === 'failed' ? $order->problem : null,
            'timecreated' => transform::datetime($order->timecreated),
            'timeclosed' => $order->timeclosed ? transform::datetime($order->timeclosed) : null,
        ], $orders));
    }

    /**
     * Where a payment belongs to.
     *
     * @param string $paymentarea
     * @param int $itemid
     * @return int|null
     */
    public static function get_contextid_for_payment(string $paymentarea, int $itemid): ?int {
        return \core\context\system::instance()->id;
    }

    /**
     * Exports the requests for a person with the notes of the approvers, and the notes the person wrote as an approver.
     *
     * @param int $userid
     * @param string $root
     */
    private static function export_requests(int $userid, string $root): void {
        global $DB;
        $writer = writer::with_context(\core\context\system::instance());
        foreach ($DB->get_records(requests::TABLE, ['userid' => $userid], 'id') as $request) {
            $decisions = $DB->get_records(requests::SIGNOFFS, ['requestid' => $request->id], 'id');
            $path = [$root, get_string('approvals', 'tool_certledger'), $request->id];
            $writer->export_data($path, (object) [
                'status' => $request->status,
                'origin' => json_decode($request->origin),
                'details' => requests::details($request),
                'timecreated' => transform::datetime($request->timecreated),
                'timeclosed' => $request->timeclosed ? transform::datetime($request->timeclosed) : null,
                'decisions' => self::decisions($decisions),
            ]);
        }
        if ($decisions = $DB->get_records(requests::SIGNOFFS, ['userid' => $userid], 'id')) {
            $path = [$root, get_string('privacy:decisions', 'tool_certledger')];
            $writer->export_data($path, (object) ['decisions' => self::decisions($decisions)]);
        }
    }

    /**
     * Decisions of approvers for an export.
     *
     * @param \stdClass[] $signoffs
     * @return array[]
     */
    private static function decisions(array $signoffs): array {
        return array_values(array_map(fn(\stdClass $signoff): array => [
            'decision' => $signoff->decision,
            'note' => $signoff->note,
            'timecreated' => transform::datetime($signoff->timecreated),
        ], $signoffs));
    }

    /**
     * Exports the external credentials of a person.
     *
     * @param int $userid
     * @param string $root
     */
    private static function export_external(int $userid, string $root): void {
        global $DB;
        $writer = writer::with_context(\core\context\system::instance());
        foreach ($DB->get_records(vault::TABLE, ['userid' => $userid], 'id') as $record) {
            $path = [$root, get_string('vault', 'tool_certledger'), $record->id];
            $writer->export_data($path, (object) [
                'name' => $record->name,
                'issuer' => $record->issuer,
                'reference' => $record->reference,
                'timeissued' => transform::datetime($record->timeissued),
                'timeexpires' => $record->timeexpires ? transform::datetime($record->timeexpires) : null,
                'status' => vault::status($record),
                'message' => $record->message,
                'timecreated' => transform::datetime($record->timecreated),
                'timereviewed' => $record->timereviewed ? transform::datetime($record->timereviewed) : null,
            ])->export_area_files($path, 'tool_certledger', vault::FILEAREA, $record->id);
        }
    }

    /**
     * Exports the alerts about a person, and those the person closed.
     *
     * @param int $userid
     * @param string $root
     */
    private static function export_alerts(int $userid, string $root): void {
        global $DB;
        $alerts = $DB->get_records_select(alerts::TABLE, 'userid = ? OR closedby = ?', [$userid, $userid], 'id');
        if (!$alerts) {
            return;
        }
        $path = [$root, get_string('alerts', 'tool_certledger')];
        writer::with_context(\core\context\system::instance())->export_data($path, (object) [
            'alerts' => array_values(array_map(fn(\stdClass $alert): array => [
                'text' => alerts::text($alert),
                'about' => transform::yesno((int) $alert->userid === $userid),
                'timecreated' => transform::datetime($alert->timecreated),
                'timeclosed' => $alert->timeclosed ? transform::datetime($alert->timeclosed) : null,
                'closed' => transform::yesno((int) $alert->closedby === $userid),
            ], $alerts)),
        ]);
    }

    /**
     * Erases the personal details of all credentials.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \core\context\system) {
            self::erase('userid > 0', []);
        }
    }

    /**
     * Erases the personal details of one person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(\core\context\system::instance()->id, $contextlist->get_contextids())) {
            self::erase('userid = :userid', ['userid' => $contextlist->get_user()->id]);
        }
    }

    /**
     * Erases the personal details of several people.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        if ($userlist->get_context() instanceof \core\context\system && $userlist->get_userids()) {
            [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            self::erase("userid $insql", $params);
        }
    }

    /**
     * Erases credentials and requests, and deletes external credentials and alerts.
     *
     * Entries of the chain stay, they contain no more than the id of the person who acted. What is under legal hold is erased
     * after the release.
     *
     * @param string $select
     * @param array $params
     */
    private static function erase(string $select, array $params): void {
        global $DB;
        foreach ($DB->get_fieldset_select(ledger::TABLE, 'id', $select, $params) as $issueid) {
            ledger::erase((int) $issueid);
        }
        foreach ($DB->get_fieldset_select(requests::TABLE, 'id', $select, $params) as $requestid) {
            requests::erase((int) $requestid);
        }
        foreach ($DB->get_fieldset_select(vault::TABLE, 'id', $select, $params) as $id) {
            vault::delete((int) $id);
        }
        $DB->delete_records_select(alerts::TABLE, $select, $params);
        $DB->set_field_select(alerts::TABLE, 'closedby', 0, preg_replace('/^userid/', 'closedby', $select), $params);
    }
}
