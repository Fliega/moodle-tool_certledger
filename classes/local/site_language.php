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

/**
 * Documents are the same for everyone, so they are made in the language of the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_language {
    /**
     * Runs work in the language of the site. The session is left as it was, because it may be closed already.
     *
     * @param callable $work
     * @return mixed What the work returns
     */
    public static function run(callable $work): mixed {
        global $CFG, $SESSION;
        $forced = isset($SESSION->forcelang);
        $previous = force_current_language($CFG->lang);
        try {
            return $work();
        } finally {
            force_current_language($previous);
            if (!$forced) {
                unset($SESSION->forcelang);
            }
        }
    }
}
