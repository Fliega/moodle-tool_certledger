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

use tool_certledger\local\pades\der;

/**
 * Test data generator of the credential ledger.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates templates and credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_certledger_generator extends component_generator_base {
    /** @var array Certificate and key of the authority; the same for all tests, as making keys takes long */
    private static array $authority = [];

    /**
     * Creates a template.
     *
     * @param array $record
     * @return int Id
     */
    public function create_template(array $record = []): int {
        return \tool_certledger\local\template_manager::save((object) ($record + [
            'name' => 'Fire safety',
            'description' => 'Knows how to use an extinguisher.',
            'ceucredits' => 1.5,
            'validitydays' => 0,
        ]));
    }

    /**
     * Creates a template with a fee for renewal: valid for 100 days, renewal from day 80.
     *
     * @param array $record
     * @return int Id
     */
    public function create_paid_template(array $record = []): int {
        $payments = $this->datagenerator->get_plugin_generator('core_payment');
        return $this->create_template($record + [
            'validitydays' => 100,
            'renewaldays' => 20,
            'renewalfee' => 25,
            'feecurrency' => 'EUR',
            'feeaccountid' => $payments->create_payment_account(['gateways' => 'paypal'])->get('id'),
        ]);
    }

    /**
     * Pays for the renewal of a credential, as a payment gateway does it.
     *
     * @param \stdClass $issue
     * @return int Id of the payment
     */
    public function pay_renewal(\stdClass $issue): int {
        $item = ['tool_certledger', 'renewal', (int) $issue->id];
        $payable = \core_payment\helper::get_payable(...$item);
        return $this->deliver_payment($issue, $payable);
    }

    /**
     * Pays for the renewal of the latest credential of a person.
     *
     * @param array $record With userid
     * @return int Id of the payment
     */
    public function create_renewal_payment(array $record): int {
        global $DB, $USER;
        $issues = $DB->get_records('tool_certledger_issues', ['userid' => $record['userid']], 'id DESC', '*', 0, 1);
        $actor = $USER;
        // Only the holder can pay.
        \core\session\manager::set_user(\core_user::get_user((int) $record['userid'], '*', MUST_EXIST));
        try {
            return $this->pay_renewal(reset($issues));
        } finally {
            \core\session\manager::set_user($actor);
        }
    }

    /**
     * Stores and delivers a payment without asking whether it is still needed.
     *
     * @param \stdClass $issue
     * @param \core_payment\local\entities\payable $payable
     * @return int Id of the payment
     */
    public function deliver_payment(\stdClass $issue, \core_payment\local\entities\payable $payable): int {
        global $DB;
        $paymentid = \core_payment\helper::save_payment(
            $payable->get_account_id(),
            'tool_certledger',
            'renewal',
            (int) $issue->id,
            (int) $issue->userid,
            $payable->get_amount(),
            $payable->get_currency(),
            'paypal'
        );
        $DB->insert_record('paygw_paypal', (object) ['paymentid' => $paymentid, 'pp_orderid' => "ORDER-{$paymentid}"]);
        \core_payment\helper::deliver_order('tool_certledger', 'renewal', (int) $issue->id, $paymentid, (int) $issue->userid);
        return $paymentid;
    }

    /**
     * Creates a tenant.
     *
     * @param array $record Fields of the tenant; with a quota it is limited to so many credentials
     * @return int Id
     */
    public function create_tenant(array $record = []): int {
        $id = \tool_certledger\local\tenant\tenants::save((object) ($record + ['name' => 'Example Academy']));
        if (isset($record['quota'])) {
            \tool_certledger\local\tenant\quota::change($id, true, (int) $record['quota'], 'Invoice 17');
        }
        return $id;
    }

    /**
     * Gives a tenant a logo.
     *
     * @param int $tenantid
     */
    public function create_logo(int $tenantid): void {
        get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\system::instance()->id,
            'component' => 'tool_certledger',
            'filearea' => \tool_certledger\local\tenant\tenants::FILEAREA,
            'itemid' => $tenantid,
            'filepath' => '/',
            'filename' => 'logo.png',
        ], __DIR__ . '/../fixtures/certificate.png');
    }

    /**
     * Creates a connection to another system.
     *
     * @param array $record
     * @return \stdClass
     */
    public function create_connection(array $record = []): \stdClass {
        global $DB;
        $id = \tool_certledger\local\integration\connections::save((object) ($record + [
            'name' => 'HR system',
            'way' => 'webhook',
            // An address, so that no name has to be looked up.
            'url' => 'https://192.0.2.1/hook',
            'tenantid' => null,
            'personal' => 0,
            'enabled' => 1,
        ]));
        return $DB->get_record('tool_certledger_connections', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Answers requests to other systems without a network.
     *
     * @param int[] $statuses Status of the first answers; 0 for no connection. All others are 200
     * @return \ArrayObject The requests, as they come in
     */
    public function answer_requests(array $statuses = []): \ArrayObject {
        $requests = new \ArrayObject();
        $handler = function (\Psr\Http\Message\RequestInterface $request) use (&$statuses, $requests) {
            $requests[] = $request;
            $status = array_shift($statuses) ?? 200;
            if (!$status) {
                $problem = new \GuzzleHttp\Exception\ConnectException('No connection', $request);
                return \GuzzleHttp\Promise\Create::rejectionFor($problem);
            }
            $headers = $status === 302 ? ['Location' => 'https://192.0.2.2/elsewhere'] : [];
            return \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response($status, $headers));
        };
        \core\di::set(\core\http_client::class, new \core\http_client(['mock' => $handler]));
        return $requests;
    }

    /**
     * Issues a credential; creates template and user if they are not given.
     *
     * @param array $record
     * @return \stdClass
     */
    public function create_credential(array $record = []): \stdClass {
        return \tool_certledger\local\ledger::issue(
            (int) ($record['templateid'] ?? $this->create_template()),
            (int) ($record['userid'] ?? $this->datagenerator->create_user()->id)
        );
    }

    /**
     * Asks for a credential that needs approval; creates a template with one stage for managers if none is given.
     *
     * @param array $record
     * @return \stdClass
     */
    public function create_request(array $record = []): \stdClass {
        return \tool_certledger\local\approval\requests::create(
            (int) ($record['templateid'] ?? $this->create_template(['stages' => [$this->role('manager')]])),
            (int) ($record['userid'] ?? $this->datagenerator->create_user()->id),
            $record['origin'] ?? ['source' => 'csv'],
            $record['details'] ?? []
        );
    }

    /**
     * Creates someone with a role for the whole site.
     *
     * @param string $shortname
     * @return \stdClass
     */
    public function create_approver(string $shortname = 'manager'): \stdClass {
        $user = $this->datagenerator->create_user();
        role_assign($this->role($shortname), $user->id, \core\context\system::instance());
        return $user;
    }

    /**
     * Id of a role.
     *
     * @param string $shortname
     * @return int
     */
    public function role(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }

    /**
     * Adds a stage of approval to a template.
     *
     * @param array $record Name of the template and roleid
     */
    public function create_stage(array $record): void {
        global $DB;
        $id = (int) $DB->get_field('tool_certledger_templates', 'id', ['name' => $record['template']], MUST_EXIST);
        $roles = \tool_certledger\local\approval\stages::roles($id);
        \tool_certledger\local\approval\stages::set($id, [...$roles, (int) $record['roleid']]);
    }

    /**
     * Adds an external credential with a file.
     *
     * @param array $record
     * @return \stdClass
     */
    public function create_external(array $record = []): \stdClass {
        global $USER;
        $userid = (int) ($record['userid'] ?? $this->datagenerator->create_user()->id);
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'certificate.pdf',
        ], '%PDF-1.4 certificate');
        $data = (object) ($record + [
            'name' => 'Crane licence',
            'issuer' => 'Example Institute',
            'reference' => 'K-17',
            'timeissued' => \core\di::get(\core\clock::class)->time() - WEEKSECS,
        ]);
        return \tool_certledger\local\vault::add($userid, $data, $draftitemid);
    }

    /**
     * Creates a key with a certificate from an authority made for this test.
     *
     * @param string $name
     * @param array $options type (OPENSSL_KEYTYPE constant), usage (extended key usage), days, subject (more parts of the name)
     * @return string Content of a .p12 file with the password "secret"
     */
    public function create_p12(string $name = 'Example Academy', array $options = []): string {
        $options += ['type' => OPENSSL_KEYTYPE_RSA, 'usage' => 'emailProtection', 'days' => 365, 'subject' => []];
        $config = make_request_directory() . '/openssl.cnf';
        file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n[ca]\nbasicConstraints = critical,CA:true\n"
            . "subjectKeyIdentifier = hash\n[leaf]\nbasicConstraints = CA:false\nkeyUsage = critical,digitalSignature\n"
            . "subjectKeyIdentifier = hash\nextendedKeyUsage = critical,{$options['usage']}\n");
        $settings = ['config' => $config, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'curve_name' => 'prime256v1'];

        if (!self::$authority) {
            $cakey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA] + $settings);
            $request = openssl_csr_new(['commonName' => 'Example CA'], $cakey, $settings);
            $ca = openssl_csr_sign($request, null, $cakey, 3650, ['x509_extensions' => 'ca'] + $settings, 1);
            self::$authority = [$ca, $cakey];
        }
        [$ca, $cakey] = self::$authority;

        $key = openssl_pkey_new(['private_key_type' => $options['type']] + $settings);
        $request = openssl_csr_new(['commonName' => $name] + $options['subject'], $key, $settings);
        $extensions = ['x509_extensions' => 'leaf'] + $settings;
        $certificate = openssl_csr_sign($request, $ca, $cakey, $options['days'], $extensions, random_int(2, PHP_INT_MAX));
        openssl_pkcs12_export($certificate, $p12, $key, 'secret', ['extracerts' => [$ca]]);
        return $p12;
    }

    /**
     * Signs PDF files from now on.
     *
     * @param string|null $p12 Null for a new one
     */
    public function sign_documents(?string $p12 = null): void {
        $path = make_request_directory() . '/key.p12';
        file_put_contents($path, $p12 ?? $this->create_p12());
        set_config('pdfsigner', 'p12', 'tool_certledger');
        set_config('p12file', $path, 'tool_certledger');
        set_config('p12password', \core\encryption::encrypt('secret'), 'tool_certledger');
    }

    /**
     * Sets up Apple Wallet.
     *
     * @param array $options Of the certificate
     */
    public function use_apple_wallet(array $options = []): void {
        $path = make_request_directory() . '/apple.p12';
        $subject = ['UID' => 'pass.com.example.credentials', 'organizationalUnitName' => 'TEAM123456'];
        file_put_contents($path, $this->create_p12('Pass Type ID: Example', $options + ['subject' => $subject]));
        set_config('applep12file', $path, 'tool_certledger');
        set_config('applep12password', \core\encryption::encrypt('secret'), 'tool_certledger');
    }

    /**
     * Sets up Google Wallet.
     *
     * @return string Public key of the account
     */
    public function use_google_wallet(): string {
        $path = make_request_directory() . '/google.json';
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $account = ['client_email' => 'wallet@example.com', 'private_key' => $pem, 'private_key_id' => 'k1'];
        file_put_contents($path, json_encode($account));
        set_config('googlekeyfile', $path, 'tool_certledger');
        set_config('googleissuerid', '3388000000012345678', 'tool_certledger');
        return openssl_pkey_get_details($key)['key'];
    }

    /**
     * Sets up digital identity wallets, with keys if there are none.
     */
    public function use_digital_wallets(): void {
        set_config('oid4vci', 1, 'tool_certledger');
        if (!\tool_certledger\local\oid4vci\offers::is_enabled()) {
            \tool_certledger\local\signing\key_store::replace();
        }
    }

    /**
     * Sets up an authority for time stamps that answers without a network.
     *
     * @param callable|null $change Gets the fields of the time stamp and returns others, to make a wrong one
     * @param string $usage What its certificate is for
     */
    public function use_time_stamps(?callable $change = null, string $usage = 'timeStamping'): void {
        $p12 = $this->create_p12('Example TSA', ['usage' => $usage]);
        $signer = \tool_certledger\local\pades\p12_signer::from_content($p12, 'secret');
        $handler = function (\Psr\Http\Message\RequestInterface $request) use ($signer, $change) {
            $response = $this->time_stamp_response((string) $request->getBody(), $signer, $change);
            return \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response(200, [], $response));
        };
        \core\di::set(\core\http_client::class, new \core\http_client(['mock' => $handler]));
        // An address, so that no name has to be looked up.
        set_config('tsaurl', 'http://192.0.2.1/tsa', 'tool_certledger');
    }

    /**
     * Answers a request for a time stamp.
     *
     * @param string $request
     * @param \tool_certledger\local\pades\signer $signer
     * @param callable|null $change
     * @return string
     */
    private function time_stamp_response(
        string $request,
        \tool_certledger\local\pades\signer $signer,
        ?callable $change,
    ): string {
        $request = \tool_certledger\local\pades\der_node::parse($request);
        $fields = [
            'version' => der::integer("\1"),
            'policy' => der::oid('1.2.3.4'),
            'imprint' => $request->child(1)->raw,
            'serial' => der::integer("\5"),
            'time' => der::element(der::TIME, gmdate('YmdHis\Z', \core\di::get(\core\clock::class)->time())),
            'nonce' => $request->child(2)->raw,
        ];
        $info = der::sequence(...array_values($change ? $change($fields) : $fields));
        $type = \tool_certledger\local\pades\time_stamp::TST_INFO;
        $token = \tool_certledger\local\pades\cms::make($signer, hash('sha256', $info, true), null, $type, $info);
        return der::sequence(der::sequence(der::integer("\0")), $token);
    }
}
