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
 * Issues credentials to the people in a CSV file.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv_importer {
    /** @var int Rows in one file */
    public const MAX_ROWS = 5000;

    /** @var string Type of the reader */
    public const TYPE = 'tool_certledger';

    /** @var int Position of the column with the recipients */
    private readonly int $column;

    /** @var int[] Positions of the columns on proctoring, by name; not every file has them */
    private readonly array $proctoring;

    /** @var string What the recipients are found by */
    public readonly string $field;

    /**
     * Constructor.
     *
     * @param \csv_import_reader $reader With a loaded file
     * @param int $templateid
     * @throws \moodle_exception If no column names the recipients
     */
    public function __construct(
        /** @var \csv_import_reader */
        private readonly \csv_import_reader $reader,
        /** @var int */
        private readonly int $templateid,
    ) {
        $columns = array_map(
            fn($column): string => \core_text::strtolower(trim((string) $column)),
            $reader->get_columns() ?: []
        );
        $found = array_intersect($columns, recipient_finder::FIELDS);
        if (!$found) {
            throw new \moodle_exception('error:csvcolumn', 'tool_certledger', '', implode(', ', recipient_finder::FIELDS));
        }
        $this->column = array_key_first($found);
        $this->field = $found[$this->column];
        $this->proctoring = array_flip(array_intersect($columns, proctoring::FIELDS));
    }

    /**
     * Finds out what would happen, without issuing anything.
     *
     * @return array Number of recipients (count), and rows that cannot be used (problems)
     */
    public function check(): array {
        return $this->each_row(function (\stdClass $user): void {
            if ($obstacle = issuing::obstacle($this->templateid, (int) $user->id)) {
                throw new \moodle_exception($obstacle, 'tool_certledger');
            }
        });
    }

    /**
     * Issues the credentials, or asks for approval. Rows with a problem are left out and reported.
     *
     * @return array Number of credentials issued or requested (count), and rows that were left out (problems)
     */
    public function run(): array {
        return $this->each_row(function (\stdClass $user, array $details): void {
            issuing::start($this->templateid, (int) $user->id, ['source' => 'csv'], $details);
        });
    }

    /**
     * Goes through the file.
     *
     * @param callable $work Gets a user and more personal details, throws an exception if there is a problem
     * @return array
     */
    private function each_row(callable $work): array {
        $count = 0;
        $problems = [];
        $seen = [];
        $this->reader->init();
        for ($row = 2; $values = $this->reader->next(); $row++) {
            $value = trim((string) ($values[$this->column] ?? ''));
            try {
                $user = recipient_finder::find($this->field, $value);
                if (isset($seen[$user->id])) {
                    throw new \moodle_exception('error:csvduplicate', 'tool_certledger', '', $seen[$user->id]);
                }
                $seen[$user->id] = $row;
                $cells = array_map(fn(int $column): string => (string) ($values[$column] ?? ''), $this->proctoring);
                $work($user, proctoring::details($cells['proctoringreference'] ?? '', $cells['proctoringhash'] ?? ''));
                $count++;
            } catch (\moodle_exception $e) {
                if ($e instanceof \dml_exception || $e instanceof \coding_exception) {
                    throw $e;
                }
                $problems[] = ['row' => $row, 'value' => $value, 'problem' => $e->getMessage()];
            }
        }
        $this->reader->close();
        return ['count' => $count, 'problems' => $problems];
    }
}
