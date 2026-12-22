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
use tool_certledger\local\pades\signature;
use tool_certledger\local\pades\site_certificates;
use tool_certledger\local\scan;
use tool_certledger\local\verifier;

/**
 * The public result of the check of a PDF file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan_page implements \core\output\renderable, \core\output\templatable {
    /** @var string[] Classes by result */
    private const VERDICTS = [
        scan::ISSUED => 'alert-success',
        scan::EXTENDED => 'alert-danger',
        scan::NOT_ISSUED => 'alert-warning',
        'damaged' => 'alert-danger',
    ];

    /** @var string[] Classes that work in Bootstrap 4 (Moodle 4.5) and 5 */
    private const STATES = [
        signature::VALID => 'bg-success text-white',
        signature::BROKEN => 'bg-danger text-white',
        signature::UNKNOWN => 'bg-secondary text-dark',
    ];

    /**
     * Constructor.
     *
     * @param scan|null $scan Null if nothing was checked
     * @param string|null $problem Why nothing could be checked
     */
    public function __construct(
        /** @var scan|null */
        private readonly ?scan $scan = null,
        /** @var string|null */
        private readonly ?string $problem = null,
    ) {
    }

    /**
     * Data for the template. Contains only what the public may see.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'intro' => !$this->scan,
            'problem' => $this->problem,
            'actionurl' => (new \moodle_url('/admin/tool/certledger/scan.php'))->out(false),
            'maxsize' => display_size(scan::max_size()),
            'verifyurl' => (new \moodle_url('/admin/tool/certledger/verify.php'))->out(false),
            'scan' => $this->scan ? self::result($this->scan) : null,
        ];
    }

    /**
     * What the check said.
     *
     * @param scan $scan
     * @return array
     */
    private static function result(scan $scan): array {
        // The hash that made the file look genuine comes from the same record.
        $verdict = $scan->issue && !verifier::is_intact($scan->issue) ? 'damaged' : $scan->verdict;
        return [
            'verdict' => get_string("scan:{$verdict}", 'tool_certledger'),
            'class' => self::VERDICTS[$verdict],
            'active' => $scan->active && $verdict !== scan::ISSUED,
            'signatures' => array_map(self::signature(...), $scan->signatures),
            'hassignatures' => (bool) $scan->signatures,
            'result' => $scan->issue ? credential_result::export($scan->issue) : null,
        ];
    }

    /**
     * One signature. Names from a certificate are shown only if the signature belongs to it.
     *
     * @param signature $signature
     * @return array
     */
    private static function signature(signature $signature): array {
        $certificate = $signature->is_valid() ? $signature->certificate : null;
        $owner = $certificate && site_certificates::knows($certificate) ? 'site' : 'other';
        $stamp = $signature->timestamp;
        return [
            'label' => get_string("signature:{$signature->state}", 'tool_certledger'),
            'text' => get_string("signature:{$signature->state}_desc", 'tool_certledger'),
            'class' => self::STATES[$signature->state],
            'added' => !$signature->complete,
            'owner' => get_string("signatureowner:{$owner}", 'tool_certledger'),
            'name' => $certificate?->name(),
            'issuer' => $certificate?->issuer(),
            'timestamp' => $stamp ? get_string('timestampby', 'tool_certledger', [
                'time' => userdate($stamp->time, get_string('strftimedatetime', 'langconfig')),
                'authority' => $stamp->authority,
            ]) : null,
            'badtimestamp' => $signature->badtimestamp,
        ];
    }
}
