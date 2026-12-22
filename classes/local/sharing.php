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

namespace tool_certledger\local;

use tool_certledger\local\tenant\domain;
use tool_certledger\local\tenant\tenants;

/**
 * Addresses with which people show their credentials to others.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sharing {
    /**
     * The public page of a credential at the address of the site. Signed files use it as the identity of the credential, so it
     * does not depend on the tenant.
     *
     * @param \stdClass $issue
     * @return \moodle_url
     */
    public static function verify_url(\stdClass $issue): \moodle_url {
        return new \moodle_url('/admin/tool/certledger/verify.php', ['code' => $issue->code]);
    }

    /**
     * The public page of a credential as people see it: at the domain of the tenant, if there is one.
     *
     * @param string $code
     * @param int $tenantid 0 for the site itself
     * @return \moodle_url
     */
    public static function public_url(string $code, int $tenantid): \moodle_url {
        $url = self::verify_url((object) ['code' => $code]);
        $domain = tenants::domain($tenantid);
        return $domain === '' ? $url : domain::url($domain, $url);
    }

    /**
     * The LinkedIn page to add a credential to the own profile. Nothing is sent before the person opens it.
     *
     * @param \stdClass $issue
     * @return \moodle_url
     */
    public static function linkedin_url(\stdClass $issue): \moodle_url {
        $payload = json_decode($issue->payload);
        $issued = usergetdate((int) $issue->timeissued);
        $params = [
            'startTask' => 'CERTIFICATION_NAME',
            'name' => self::plain($payload->template->name),
            'organizationName' => self::plain($payload->issuer->name),
            'issueYear' => $issued['year'],
            'issueMonth' => $issued['mon'],
            'certId' => $issue->code,
            'certUrl' => self::public_url($issue->code, (int) $issue->tenantid)->out(false),
        ];
        if ($issue->timeexpires) {
            $expires = usergetdate((int) $issue->timeexpires);
            $params['expirationYear'] = $expires['year'];
            $params['expirationMonth'] = $expires['mon'];
        }
        return new \moodle_url('https://www.linkedin.com/profile/add', $params);
    }

    /**
     * A name as plain text.
     *
     * @param string $name
     * @return string
     */
    public static function plain(string $name): string {
        return format_string($name, true, ['context' => \core\context\system::instance(), 'escape' => false]);
    }
}
