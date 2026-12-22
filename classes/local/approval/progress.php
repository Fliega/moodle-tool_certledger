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

namespace tool_certledger\local\approval;

use tool_certledger\local\template_manager;

/**
 * How far a request is. This follows from the stages of the template and the decisions on its current version.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /**
     * Constructor.
     *
     * @param int $version Current version of the template
     * @param int $stage Stage that is next
     * @param int[] $roles Role ids by stage
     * @param bool $open Whether the request still waits
     */
    private function __construct(
        /** @var int */
        public readonly int $version,
        /** @var int */
        public readonly int $stage,
        /** @var int[] */
        public readonly array $roles,
        /** @var bool */
        public readonly bool $open,
    ) {
    }

    /**
     * Works out how far a request is.
     *
     * @param \stdClass $request
     * @return self
     */
    public static function of(\stdClass $request): self {
        global $DB;
        $version = (int) $DB->get_field(template_manager::TABLE, 'version', ['id' => $request->templateid], MUST_EXIST);
        $done = $DB->count_records(requests::SIGNOFFS, [
            'requestid' => $request->id,
            'version' => $version,
            'decision' => 'approved',
        ]);
        return new self($version, $done + 1, stages::roles((int) $request->templateid), $request->status === 'pending');
    }

    /**
     * Whether the request waits for a decision on this version at this stage.
     *
     * @param int $version
     * @param int $stage
     * @return bool
     */
    public function is_at(int $version, int $stage): bool {
        return $this->open && $this->version === $version && $this->stage === $stage && $this->role();
    }

    /**
     * Whether one more approval is enough.
     *
     * @return bool
     */
    public function is_last(): bool {
        return $this->stage >= count($this->roles);
    }

    /**
     * Role that has to decide next.
     *
     * @return int 0 if there is none
     */
    public function role(): int {
        return $this->open ? $this->roles[$this->stage] ?? 0 : 0;
    }
}
