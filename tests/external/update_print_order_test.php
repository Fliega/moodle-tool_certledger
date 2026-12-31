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

namespace tool_certledger\external;

use core_external\external_api;
use tool_certledger\local\integration\print_orders;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\external\update_print_order::class)]
/**
 * Tests for the reports of a print service.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\external\update_print_order
 */
final class update_print_order_test extends \advanced_testcase {
    /**
     * An order at the print service, and the account of the service.
     *
     * @return \stdClass
     */
    private function create_order(): \stdClass {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $generator->create_connection(['way' => 'print']);
        $generator->answer_requests();
        $order = print_orders::order((int) $generator->create_credential()->id, 'Ada Lovelace', 'London', 1);
        print_orders::send((int) $order->id);
        $roleid = $this->getDataGenerator()->create_role();
        $context = \core\context\system::instance();
        assign_capability('tool/certledger:updateprints', CAP_ALLOW, $roleid, $context);
        $service = $this->getDataGenerator()->create_user();
        role_assign($roleid, $service->id, $context);
        $this->setUser($service);
        return $order;
    }

    /**
     * A report is taken as the service wrote it. If a sign in it were refused, the order would stay open for ever.
     */
    public function test_signs(): void {
        global $DB, $PAGE;
        $order = $this->create_order();
        $_POST['sesskey'] = sesskey();
        $problem = 'Paper <250 g, "A&B" & <b>glossy</b>';
        $result = external_api::call_external_function('tool_certledger_update_print_order', [
            'reference' => $order->reference,
            'status' => 'failed',
            'tracking' => 'DE<17>',
            'problem' => $problem,
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('failed', $result['data']['status']);
        $record = $DB->get_record(print_orders::TABLE, ['id' => $order->id]);
        $this->assertSame([$problem, 'DE<17>'], [$record->problem, $record->tracking]);

        $renderer = $PAGE->get_renderer('core');
        $page = (new \tool_certledger\output\prints_page(0))->export_for_template($renderer);
        $html = $renderer->render_from_template('tool_certledger/prints', $page);
        $this->assertStringContainsString('Paper &lt;250 g', $html);
        $this->assertStringNotContainsString('<b>glossy</b>', $html);
    }

    /**
     * Long texts are cut to what can be stored, also between letters of several bytes.
     */
    public function test_long(): void {
        global $DB;
        $order = $this->create_order();
        update_print_order::execute($order->reference, 'failed', str_repeat('ü', 300), str_repeat('ß', 1100));
        $record = $DB->get_record(print_orders::TABLE, ['id' => $order->id]);
        $this->assertSame(str_repeat('ü', 255), $record->tracking);
        $this->assertSame(str_repeat('ß', 1000), $record->problem);
    }

    /**
     * Status values that a service cannot report.
     *
     * @return array[]
     */
    public static function status_provider(): array {
        return ['sent' => ['sent'], 'cancelled' => ['cancelled'], 'pending' => ['pending'], 'empty' => ['']];
    }

    /**
     * The service cannot put an order into a state that only the site decides on.
     *
     * @dataProvider status_provider
     * @param string $status
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('status_provider')]
    public function test_status(string $status): void {
        global $DB;
        $order = $this->create_order();
        try {
            update_print_order::execute($order->reference, $status);
            $this->fail('Accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:printunknown', $e->errorcode);
        }
        $this->assertSame('sent', $DB->get_field(print_orders::TABLE, 'status', ['id' => $order->id]));
    }

    /**
     * A learner cannot report the own order as shipped, although the reference is known.
     */
    public function test_learner(): void {
        global $DB;
        $order = $this->create_order();
        $this->setUser((int) $DB->get_field('tool_certledger_issues', 'userid', ['id' => $order->issueid]));
        $this->expectException(\required_capability_exception::class);
        update_print_order::execute($order->reference, 'shipped');
    }
}
