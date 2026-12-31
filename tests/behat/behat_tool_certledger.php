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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Page names of the credential ledger for Behat.
 *
 * @package    tool_certledger
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_certledger extends behat_base {
    /**
     * Turns a page name into an address.
     *
     * @param string $page
     * @return \moodle_url
     * @throws \Exception
     */
    protected function resolve_page_url(string $page): \moodle_url {
        return match (strtolower($page)) {
            'verification' => new \moodle_url('/admin/tool/certledger/verify.php'),
            'alerts' => new \moodle_url('/admin/tool/certledger/alerts.php'),
            'approvals' => new \moodle_url('/admin/tool/certledger/approvals.php'),
            'binder' => new \moodle_url('/admin/tool/certledger/binder.php'),
            'connections' => new \moodle_url('/admin/tool/certledger/connections.php'),
            'cards' => new \moodle_url('/admin/tool/certledger/cards.php'),
            'credits' => new \moodle_url('/admin/tool/certledger/credits.php'),
            'ledger' => new \moodle_url('/admin/tool/certledger/index.php'),
            'tenants' => new \moodle_url('/admin/tool/certledger/tenants.php'),
            'payments' => new \moodle_url('/admin/tool/certledger/payments.php'),
            'prints' => new \moodle_url('/admin/tool/certledger/prints.php'),
            'issue' => new \moodle_url('/admin/tool/certledger/issue.php'),
            'my credentials' => new \moodle_url('/admin/tool/certledger/my.php'),
            default => throw new \Exception("Unknown page: {$page}"),
        };
    }

    /**
     * Enters the PIN of the only credential of a user.
     *
     * @When I set the field :field to the PIN of :username
     * @param string $field
     * @param string $username
     */
    public function i_set_the_field_to_the_pin_of(string $field, string $username): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $issue = $DB->get_record('tool_certledger_issues', ['userid' => $userid], '*', MUST_EXIST);
        $this->execute('behat_forms::i_set_the_field_to', [$field, \tool_certledger\local\pin::get($issue)]);
    }

    /**
     * Opens the page of the only credential of a user, for example to revoke it.
     *
     * @When I open the :page page of the credential of :username
     * @param string $page Name of the file without .php
     * @param string $username
     */
    public function i_open_the_page_of_the_credential_of(string $page, string $username): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $issue = $DB->get_record('tool_certledger_issues', ['userid' => $userid], '*', MUST_EXIST);
        $params = match ($page) {
            'verify' => ['code' => $issue->code],
            'template' => ['id' => $issue->templateid],
            default => ['id' => $issue->id],
        };
        $this->execute('behat_general::i_visit', [new \moodle_url("/admin/tool/certledger/{$page}.php", $params)]);
    }

    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends for the credential ledger
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Asks for a page in the background, because a page with an error message ends a scenario.
     *
     * @Then the :page page of the credential ledger is refused without showing :text
     * @param string $page
     * @param string $text What only people with the right may read
     */
    public function the_page_is_refused(string $page, string $text): void {
        $url = json_encode($this->resolve_page_url($page)->out(false));
        $content = (string) $this->evaluate_script("(() => {
            const request = new XMLHttpRequest();
            request.open('GET', {$url}, false);
            request.send();
            return request.responseText;
        })()");
        if (!str_contains($content, get_string('accessdenied', 'admin')) && !str_contains($content, 'nopermissions')) {
            throw new \Behat\Mink\Exception\ExpectationException("{$page} is open.", $this->getSession());
        }
        if (str_contains($content, $text)) {
            throw new \Behat\Mink\Exception\ExpectationException("{$page} shows {$text}.", $this->getSession());
        }
    }

    /**
     * Opens the same page once more, as people do who work with several tabs.
     *
     * @When I open the same page of the credential ledger in a second tab
     */
    public function i_open_the_same_page_in_a_second_tab(): void {
        $this->execute_script("window.open(window.location.href, 'certledgersecond');");
        $this->execute('behat_general::switch_to_window', ['certledgersecond']);
    }

    /**
     * Signs PDF files with a new certificate.
     *
     * @Given PDF files are signed
     */
    public function pdf_files_are_signed(): void {
        testing_util::get_data_generator()->get_plugin_generator('tool_certledger')->sign_documents();
    }

    /**
     * Sets up all kinds of wallets.
     *
     * @Given credentials can be added to wallets
     */
    public function credentials_can_be_added_to_wallets(): void {
        $generator = testing_util::get_data_generator()->get_plugin_generator('tool_certledger');
        $generator->use_apple_wallet();
        $generator->use_google_wallet();
        $generator->use_digital_wallets();
    }

    /**
     * Opens an alert, because the actor in the ledger is always 0 for what Behat does by itself.
     *
     * @Given there is an alert that :username issued :count credentials
     * @param string $username
     * @param int $count
     */
    public function there_is_an_alert(string $username, int $count): void {
        global $DB;
        $userid = (int) $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        \tool_certledger\local\alerts\alerts::raise('issued', (string) $userid, ['count' => $count], $userid);
    }

    /**
     * Chooses the PDF file of the only credential of a user, as if it had been dropped on the field.
     *
     * @When I choose the PDF file of :username
     * @When I choose the PDF file of :username with :text added
     * @param string $username
     * @param string $text
     */
    public function i_choose_the_pdf_file_of(string $username, string $text = ''): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $issueid = $DB->get_field('tool_certledger_issues', 'id', ['userid' => $userid], MUST_EXIST);
        $content = \tool_certledger\local\document::get_or_create((int) $issueid)->get_content() . $text;
        $this->choose_file($content);
    }

    /**
     * Chooses a file with something else in it.
     *
     * @When I choose a file that is not a PDF file
     */
    public function i_choose_a_file_that_is_not_a_pdf_file(): void {
        $this->choose_file('text');
    }

    /**
     * Requests what a button would, because the browser of the test does not show what it has downloaded.
     *
     * @Then the :button button should download a file with :text
     * @param string $button
     * @param string $text Part of the file
     * @throws ExpectationException
     */
    public function the_button_should_download_a_file_with(string $button, string $text): void {
        $label = json_encode($button);
        $url = $this->evaluate_script("(function() {
            const button = [...document.querySelectorAll('form button')].find(b => b.textContent.trim() === {$label});
            const data = new URLSearchParams(new FormData(button.form));
            if (button.name) {
                data.append(button.name, button.value);
            }
            return button.form.getAttribute('action') + '?' + data;
        })()");
        $session = $this->getSession()->getCookie('MoodleSession');
        $content = download_file_content($url, ['Cookie' => "MoodleSession={$session}"]);
        if (!str_contains((string) $content, $text)) {
            $message = "The button \"{$button}\" does not download a file with \"{$text}\"";
            throw new ExpectationException($message, $this->getSession());
        }
    }

    /**
     * Puts a file into the field.
     *
     * @param string $content
     */
    private function choose_file(string $content): void {
        $this->execute_script("(function() {
            const bytes = Uint8Array.from(atob('" . base64_encode($content) . "'), c => c.charCodeAt(0));
            const files = new DataTransfer();
            files.items.add(new File([bytes], 'credential.pdf', {type: 'application/pdf'}));
            const input = document.querySelector('input[type=file][name=pdf]');
            input.files = files.files;
            input.dispatchEvent(new Event('change', {bubbles: true}));
        })();");
    }
}
