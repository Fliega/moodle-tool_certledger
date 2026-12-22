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

namespace tool_certledger\output;

use tool_certledger\local\oid4vci\offers;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\wallet_page::class)]
/**
 * Tests for the page with wallets.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\output\wallet_page
 */
final class wallet_page_test extends \advanced_testcase {
    /**
     * Only wallets that are set up are offered, and an offer comes with its picture.
     */
    public function test_export(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
        $issue = $generator->create_credential();
        $output = $PAGE->get_renderer('core');
        $card = fn(): array => (new my_page((int) $issue->userid))->export_for_template($output)['credentials'][0];
        $this->assertNull($card()['walleturl']);

        $generator->use_digital_wallets();
        $this->assertStringContainsString("wallet.php?id={$issue->id}", $card()['walleturl']);
        $data = (new wallet_page($issue))->export_for_template($output);
        $this->assertSame([false, false, true, null], [$data['apple'], $data['google'], $data['digital'], $data['offer']]);

        $offer = offers::create($issue);
        $data = (new wallet_page($issue, $offer))->export_for_template($output);
        $this->assertSame($offer + ['minutes' => 10], array_diff_key($data['offer'], ['image' => '']));
        $image = getimagesizefromstring(base64_decode(explode(',', $data['offer']['image'])[1]));
        $this->assertSame('image/png', $image['mime']);
        $this->assertStringContainsString($offer['pin'], $output->render_from_template('tool_certledger/wallet', $data));
    }
}
