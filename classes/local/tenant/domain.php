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

use tool_certledger\local\signing\issuer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');

/**
 * The domain of a tenant. Its web server only has to redirect to this site, as Moodle itself answers at one address only.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class domain {
    /** @var int Seconds to wait for an answer */
    private const TIMEOUT = 10;

    /**
     * Brings a domain into the form in which it is stored.
     *
     * @param string $domain
     * @return string
     */
    public static function clean(string $domain): string {
        return \core_text::strtolower(trim($domain));
    }

    /**
     * Whether this is the name of a host, without protocol, port and path.
     *
     * @param string $domain
     * @return bool
     */
    public static function is_valid(string $domain): bool {
        $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
        return strlen($domain) <= 253 && (bool) preg_match("/^({$label}\\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])\$/D", $domain);
    }

    /**
     * Whether pages of this site can be opened through the domain.
     *
     * The address goes into PDF files that never change, so it has to work before it is used.
     *
     * @param string $domain
     * @return bool
     */
    public static function leads_here(string $domain): bool {
        $curl = new \curl();
        $answer = $curl->get(self::url($domain, new \moodle_url('/admin/tool/certledger/issuer.php'))->out(false), [], [
            'CURLOPT_FOLLOWLOCATION' => true,
            'CURLOPT_MAXREDIRS' => 5,
            'CURLOPT_CONNECTTIMEOUT' => self::TIMEOUT,
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            // Moodle does not check certificates by itself. Somebody who scans the QR code would get a warning of the browser.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ]);
        $document = $curl->get_errno() ? null : json_decode((string) $answer, true);
        return is_array($document) && ($document['id'] ?? null) === issuer::id();
    }

    /**
     * The address of a page of this site at a domain.
     *
     * @param string $domain
     * @param \moodle_url $page
     * @return \moodle_url
     */
    public static function url(string $domain, \moodle_url $page): \moodle_url {
        return new \moodle_url("https://{$domain}" . $page->out_as_local_url(false));
    }
}
