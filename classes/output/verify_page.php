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
use tool_certledger\local\verifier;

/**
 * The public result of a check.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_page implements \core\output\renderable, \core\output\templatable {
    /**
     * Constructor.
     *
     * @param string $code Empty if nothing was entered yet
     * @param string|null $pin PIN that shows the name, null if none was entered
     */
    public function __construct(
        /** @var string */
        private readonly string $code,
        /** @var string|null */
        private readonly ?string $pin = null,
    ) {
    }

    /**
     * Data for the template. Contains only what the public may see.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $issue = verifier::find($this->code);
        return [
            'scanurl' => (new \moodle_url('/admin/tool/certledger/scan.php'))->out(false),
            'actionurl' => (new \moodle_url('/admin/tool/certledger/verify.php'))->out(false),
            'code' => $this->code,
            'notfound' => $this->code !== '' && !$issue,
            'result' => $issue ? credential_result::export($issue, $this->pin) : null,
        ];
    }
}
