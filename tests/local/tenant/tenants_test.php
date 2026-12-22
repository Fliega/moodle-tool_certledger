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

namespace tool_certledger\local\tenant;

use tool_certledger\event\tenant_created;
use tool_certledger\event\tenant_updated;
use tool_certledger\local\credits\account;
use tool_certledger\local\credits\credit_year;
use tool_certledger\local\credits\report;
use tool_certledger\local\ledger;
use tool_certledger\local\sharing;
use tool_certledger\local\signing\key_store;
use tool_certledger\local\signing\open_badge;
use tool_certledger\local\template_manager;
use tool_certledger\local\verifier;
use tool_certledger\output\credential_result;
use tool_certledger\output\credits_page;
use tool_certledger\output\templates_page;
use tool_certledger\output\tenants_page;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\tenant\tenants::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\output\tenants_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\sharing::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_certledger\local\credits\report::class)]
/**
 * Tests for tenants and how they are shown.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certledger\local\tenant\tenants
 * @covers     \tool_certledger\output\tenants_page
 * @covers     \tool_certledger\local\sharing
 * @covers     \tool_certledger\local\credits\report
 */
final class tenants_test extends \advanced_testcase {
    /** @var \tool_certledger_generator */
    private \tool_certledger_generator $generator;

    /**
     * Every test starts without tenants.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_certledger');
    }

    /**
     * A credential keeps the issuer of the day it was issued.
     */
    public function test_issuer_is_frozen(): void {
        global $CFG, $DB, $SITE;
        $sink = $this->redirectEvents();
        $tenantid = $this->generator->create_tenant(['url' => 'https://academy.example.com']);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        tenants::save((object) ['id' => $tenantid, 'name' => 'New name']);
        template_manager::save((object) ['id' => $templateid, 'tenantid' => 0]);

        $issue = $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $issuer = json_decode($issue->payload, true)['issuer'];
        $expected = ['name' => 'Example Academy', 'tenant' => $tenantid, 'url' => 'https://academy.example.com'];
        $this->assertSame($expected, $issuer);
        $this->assertEquals($tenantid, $issue->tenantid);
        $this->assertTrue(verifier::is_intact($issue));

        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $issuer = json_decode($issue->payload, true)['issuer'];
        $this->assertSame(['name' => $SITE->fullname, 'tenant' => 0, 'url' => $CFG->wwwroot], $issuer);

        $classes = array_map('get_class', $sink->get_events());
        $this->assertContains(tenant_created::class, $classes);
        $this->assertContains(tenant_updated::class, $classes);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * Credentials from before there were tenants belong to the site.
     */
    public function test_older_format(): void {
        global $DB;
        $issue = $this->generator->create_credential();
        $payload = json_decode($issue->payload, true);
        unset($payload['issuer']['tenant']);
        $issue->payload = \tool_certledger\local\canonical_json::encode(['format' => 3] + $payload);
        $DB->update_record(ledger::TABLE, $issue);
        $entry = $DB->get_record('tool_certledger_log', ['issueid' => $issue->id]);
        $entry->details = str_replace(
            json_decode($entry->details)->payloadhash,
            hash('sha256', $issue->payload),
            $entry->details
        );
        $entry->entryhash = \tool_certledger\local\chain::hash($entry);
        $DB->update_record('tool_certledger_log', $entry);
        $this->assertSame([], verifier::check_ledger());
    }

    /**
     * The domain is used in links for people, but not as the identity in signed files.
     */
    public function test_domain(): void {
        global $DB;
        $tenantid = $this->generator->create_tenant(['domain' => 'certificates.example.com']);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $url = 'https://certificates.example.com/admin/tool/certledger/verify.php?code=' . $issue->code;
        $this->assertSame($url, sharing::public_url($issue->code, $tenantid)->out(false));
        $this->assertSame($url, sharing::linkedin_url($issue)->param('certUrl'));

        key_store::replace();
        $badge = json_decode(open_badge::json($issue));
        $this->assertSame(sharing::verify_url($issue)->out(false), $badge->id);
        $this->assertSame('Example Academy', $badge->issuer->name);

        $DB->set_field(tenants::TABLE, 'domain', '', ['id' => $tenantid]);
        $this->assertEquals(sharing::verify_url($issue), sharing::public_url($issue->code, $tenantid));
        $this->assertEquals(sharing::verify_url($issue), sharing::public_url($issue->code, 0));
    }

    /**
     * Logo and colour are shown with a good credential only.
     */
    public function test_brand(): void {
        global $DB;
        $tenantid = $this->generator->create_tenant(['color' => '#0f6cbf']);
        $plain = $this->generator->create_tenant();
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $issue = $this->generator->create_credential(['templateid' => $templateid]);
        $this->assertNull(tenants::brand(0));
        $this->assertNull(tenants::brand($plain));
        $this->assertSame(['logourl' => null, 'color' => '#0f6cbf'], credential_result::export($issue)['brand']);

        $this->generator->create_logo($tenantid);
        $this->assertStringContainsString("/tenantlogo/{$tenantid}/", credential_result::export($issue)['brand']['logourl']);
        $hash = sha1_file(__DIR__ . '/../../fixtures/certificate.png');
        $this->assertNotNull(tenants::public_logo($tenantid, $hash));
        $this->assertNull(tenants::public_logo($tenantid, ''));
        $this->assertNull(tenants::public_logo($plain, $hash));

        $DB->set_field(ledger::TABLE, 'credits', 99, ['id' => $issue->id]);
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issue->id]);
        $this->assertArrayNotHasKey('brand', credential_result::export($issue));
    }

    /**
     * Lists show the tenant, and credits can be limited to one.
     */
    public function test_lists(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $tenantid = $this->generator->create_tenant(['name' => 'A & B', 'quota' => 1]);
        $templateid = $this->generator->create_template(['tenantid' => $tenantid]);
        $this->generator->create_credential(['templateid' => $templateid]);
        $this->generator->create_credential();

        $row = (new tenants_page())->export_for_template($output)['tenants'][0];
        $this->assertSame(['A & B', 1, 0, true], [$row['name'], $row['issued'], $row['balance'], $row['usedup']]);
        $this->assertContains('A & B', array_column((new templates_page())->export_for_template($output)['templates'], 'tenant'));

        $year = credit_year::of(time());
        foreach ([[null, 2], [0, 1], [$tenantid, 1]] as [$filter, $count]) {
            $this->assertSame($count, account::count_users($year, 0, $filter));
            $this->assertCount($count, account::users($year, 0, 0, 10, $filter));
            $this->assertCount($count, iterator_to_array(report::rows($year, 0, $filter), false));
            $this->assertCount($count, (new credits_page($year->year, 0, 0, $filter))->export_for_template($output)['users']);
        }
        $rows = iterator_to_array(report::rows($year, 0, $tenantid), false);
        $this->assertSame('A & B', $rows[0]['issuer']);
        $this->assertSame(array_keys(report::columns()), array_keys($rows[0]));
    }
}
