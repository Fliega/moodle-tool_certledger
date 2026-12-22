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
 * Runs programs on the server.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class program {
    /**
     * Runs a program without a shell and waits for its end.
     *
     * @param string[] $command
     * @param string $directory For its files
     * @param int $timeout Seconds after which it is stopped
     * @param string $input
     * @return string What it wrote to its output
     * @throws \RuntimeException If it cannot be started, takes too long or reports an error
     */
    public static function run(array $command, string $directory, int $timeout, string $input = ''): string {
        file_put_contents("{$directory}/input", $input);
        $pipes = [
            ['file', "{$directory}/input", 'r'],
            ['file', "{$directory}/output", 'w'],
            ['file', "{$directory}/errors", 'w'],
        ];
        // The web server often has no home directory, but many programs want to write to it.
        $environment = ['HOME' => $directory, 'TMPDIR' => $directory] + getenv();
        $process = proc_open($command, $pipes, $unused, $directory, $environment);
        if (!$process) {
            throw new \RuntimeException('Cannot be started');
        }
        $end = microtime(true) + $timeout;
        while (($status = proc_get_status($process))['running']) {
            if (microtime(true) > $end) {
                proc_terminate($process, 9);
                proc_close($process);
                throw new \RuntimeException('Timeout');
            }
            usleep(20000);
        }
        proc_close($process);
        $output = (string) file_get_contents("{$directory}/output");
        if ($status['exitcode'] !== 0) {
            $errors = file_get_contents("{$directory}/errors") . $output;
            throw new \RuntimeException("Status {$status['exitcode']}: " . fix_utf8(substr($errors, 0, 2000)));
        }
        return $output;
    }
}
