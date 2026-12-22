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

namespace tool_certledger\local\credits;

/**
 * A year in which credits are counted. It can start in any month; time zone is that of the site.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credit_year {
    /**
     * Constructor.
     *
     * @param int $year Calendar year in which it starts
     */
    public function __construct(
        /** @var int */
        public readonly int $year,
    ) {
    }

    /**
     * The year a point in time belongs to.
     *
     * @param int $time
     * @return self
     */
    public static function of(int $time): self {
        $date = (new \DateTimeImmutable("@{$time}"))->setTimezone(\core_date::get_server_timezone_object());
        return new self((int) $date->format('Y') - ((int) $date->format('n') < self::first_month() ? 1 : 0));
    }

    /**
     * First second of the year.
     *
     * @return int
     */
    public function start(): int {
        $date = sprintf('%04d-%02d-01 00:00:00', $this->year, self::first_month());
        return (new \DateTimeImmutable($date, \core_date::get_server_timezone_object()))->getTimestamp();
    }

    /**
     * First second after the year.
     *
     * @return int
     */
    public function end(): int {
        return (new self($this->year + 1))->start();
    }

    /**
     * Name of the year, such as 2026 or 2026/27.
     *
     * @return string
     */
    public function label(): string {
        return self::first_month() === 1 ? (string) $this->year
            : sprintf('%d/%02d', $this->year, ($this->year + 1) % 100);
    }

    /**
     * Month in which years start.
     *
     * @return int 1 to 12
     */
    private static function first_month(): int {
        return min(12, max(1, (int) get_config('tool_certledger', 'yearstart')));
    }
}
