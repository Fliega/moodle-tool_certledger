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

/**
 * Label and colour of a status.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status_badge {
    /** @var string[] Classes that work in Bootstrap 4 (Moodle 4.5) and 5 */
    private const CLASSES = [
        'active' => 'bg-success text-white',
        'grace' => 'bg-warning text-dark',
        'expired' => 'bg-warning text-dark',
        'revoked' => 'bg-danger text-white',
        'pending' => 'bg-secondary text-dark',
        'approved' => 'bg-success text-white',
        'accepted' => 'bg-success text-white',
        'rejected' => 'bg-danger text-white',
        'erased' => 'bg-secondary text-dark',
        'damaged' => 'bg-danger text-white',
        'delivered' => 'bg-success text-white',
        'failed' => 'bg-danger text-white',
        'renewed' => 'bg-success text-white',
        'surplus' => 'bg-danger text-white',
        'refunded' => 'bg-secondary text-dark',
        'sent' => 'bg-secondary text-dark',
        'shipped' => 'bg-success text-white',
        'cancelled' => 'bg-secondary text-dark',
    ];

    /**
     * Data for a template.
     *
     * @param string $status
     * @return string[]
     */
    public static function export(string $status): array {
        return ['label' => get_string('status:' . $status, 'tool_certledger'), 'class' => self::CLASSES[$status]];
    }
}
