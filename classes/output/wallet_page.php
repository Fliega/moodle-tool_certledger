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

use core\output\renderer_base;
use tool_certledger\local\oid4vci\offers;
use tool_certledger\local\wallet\wallets;

/**
 * The page on which recipients add a credential to a wallet.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wallet_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $issue
     * @param string[]|null $offer Address for the wallet and PIN, if an offer was just made
     */
    public function __construct(
        /** @var \stdClass */
        private readonly \stdClass $issue,
        /** @var string[]|null */
        private readonly ?array $offer = null,
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $payload = json_decode($this->issue->payload);
        return [
            'id' => (int) $this->issue->id,
            'name' => format_string($payload->template->name, true, ['escape' => false]),
            'actionurl' => (new \moodle_url('/admin/tool/certledger/wallet.php'))->out(false),
            'backurl' => (new \moodle_url('/admin/tool/certledger/my.php'))->out(false),
            'sesskey' => sesskey(),
            'offer' => $this->offer ? [
                'url' => $this->offer['url'],
                'pin' => $this->offer['pin'],
                'minutes' => intdiv(offers::LIFETIME, MINSECS),
                'image' => 'data:image/png;base64,'
                    . base64_encode((new \core_qrcode($this->offer['url']))->getBarcodePngData(4, 4)),
            ] : null,
        ] + wallets::enabled();
    }
}
