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

namespace tool_certledger\local\wallet;

use tool_certledger\local\integration\standing;
use tool_certledger\local\sharing;
use tool_certledger\local\tenant\tenants;
use tool_certledger\local\verifier;

/**
 * What a pass shows, whichever wallet it is for.
 *
 * Name and dates are those of the day of issue, logo and colour those of the tenant as it is now.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pass {
    /** @var string Colour of issuers without one */
    private const COLOR = '#0f6cbf';

    /**
     * Constructor.
     *
     * @param \stdClass $issue
     * @param string $credential
     * @param string $description
     * @param string $issuer
     * @param string $recipient
     * @param string $issued Date
     * @param string|null $expires Null for never
     * @param int $until When it stops counting, with the grace period; 0 for never
     * @param string $url Public page
     * @param string $color
     */
    private function __construct(
        /** @var \stdClass */
        public readonly \stdClass $issue,
        /** @var string */
        public readonly string $credential,
        /** @var string */
        public readonly string $description,
        /** @var string */
        public readonly string $issuer,
        /** @var string */
        public readonly string $recipient,
        /** @var string */
        public readonly string $issued,
        /** @var string|null */
        public readonly ?string $expires,
        /** @var int */
        public readonly int $until,
        /** @var string */
        public readonly string $url,
        /** @var string */
        public readonly string $color,
    ) {
    }

    /**
     * Collects what a pass shows, in the current language. Run this in the language of the site.
     *
     * @param \stdClass $issue
     * @return self
     * @throws \moodle_exception If the credential does not count
     */
    public static function from_issue(\stdClass $issue): self {
        if (!wallets::accept($issue)) {
            throw new \moodle_exception('error:nowallet', 'tool_certledger');
        }
        $payload = json_decode($issue->payload);
        $format = get_string('strftimedate', 'langconfig');
        $zone = \core_date::get_server_timezone();
        return new self(
            $issue,
            sharing::plain($payload->template->name),
            (string) $payload->template->description,
            sharing::plain($payload->issuer->name),
            verifier::claims((int) $issue->id)['recipientname'],
            userdate($issue->timeissued, $format, $zone),
            $issue->timeexpires ? userdate($issue->timeexpires, $format, $zone) : null,
            standing::of_credential($issue)->until(),
            sharing::public_url($issue->code, (int) $issue->tenantid)->out(false),
            tenants::brand((int) $issue->tenantid)['color'] ?? self::COLOR,
        );
    }

    /**
     * Whether text on the colour has to be white to be readable.
     *
     * @return bool
     */
    public function needs_white_text(): bool {
        // Relative luminance as in WCAG 2; at 0.179 black and white have the same contrast.
        [$red, $green, $blue] = array_map(function (int $value): float {
            $share = $value / 255;
            return $share <= 0.04045 ? $share / 12.92 : (($share + 0.055) / 1.055) ** 2.4;
        }, $this->rgb());
        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue < 0.179;
    }

    /**
     * The colour as numbers.
     *
     * @return int[]
     */
    public function rgb(): array {
        return array_map(hexdec(...), str_split(ltrim($this->color, '#'), 2));
    }
}
