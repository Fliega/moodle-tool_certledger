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
 * Keeps designs. A stored design never changes, so that a document can be made later with the design of the day of issue.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class design_store {
    /** @var string */
    public const TABLE = 'tool_certledger_designs';

    /** @var string File area of the images, by id of the design */
    public const FILEAREA = 'design';

    /** @var string[] Extensions of the images that can be used */
    public const IMAGETYPES = ['.png', '.jpg', '.jpeg'];

    /**
     * Stores a design, unless there is already one that is exactly the same.
     *
     * @param design $design
     * @param \stored_file[] $images
     * @return \stdClass The record
     */
    public static function store(design $design, array $images = []): \stdClass {
        global $DB;
        $content = $design->to_json();
        $hash = hash('sha256', $content);
        if ($record = $DB->get_record(self::TABLE, ['hash' => $hash])) {
            return $record;
        }
        $transaction = $DB->start_delegated_transaction();
        $record = (object) [
            'hash' => $hash,
            'content' => $content,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        foreach ($images as $image) {
            get_file_storage()->create_file_from_storedfile([
                'contextid' => \core\context\system::instance()->id,
                'component' => 'tool_certledger',
                'filearea' => self::FILEAREA,
                'itemid' => $record->id,
                'filepath' => '/',
                'userid' => null,
            ], $image);
        }
        $transaction->allow_commit();
        return $record;
    }

    /**
     * The design a template has now. The default design is stored when it is first needed.
     *
     * @param \stdClass $template
     * @return \stdClass
     */
    public static function of_template(\stdClass $template): \stdClass {
        global $DB;
        if ($template->designid) {
            return $DB->get_record(self::TABLE, ['id' => $template->designid], '*', MUST_EXIST);
        }
        return self::store(site_language::run(fn(): design => design::default()));
    }

    /**
     * The design a credential was issued with. Credentials from before version 0.3.0 get the default design.
     *
     * @param \stdClass $payload
     * @return \stdClass
     * @throws \moodle_exception If it was changed
     */
    public static function of_payload(\stdClass $payload): \stdClass {
        global $DB;
        if (!isset($payload->template->design)) {
            return self::of_template((object) ['designid' => 0]);
        }
        $record = $DB->get_record(self::TABLE, ['hash' => $payload->template->design], '*', MUST_EXIST);
        if (hash('sha256', $record->content) !== $record->hash) {
            throw new \moodle_exception('error:designchanged', 'tool_certledger');
        }
        return $record;
    }

    /**
     * Images of a design.
     *
     * @param int $id
     * @return \stored_file[] By name
     */
    public static function images(int $id): array {
        return self::by_name(get_file_storage()->get_area_files(
            \core\context\system::instance()->id,
            'tool_certledger',
            self::FILEAREA,
            $id,
            'filename',
            false
        ));
    }

    /**
     * Images in the draft area of the person who is logged in.
     *
     * @param int $draftid
     * @return \stored_file[] By name
     */
    public static function draft_images(int $draftid): array {
        global $USER;
        return self::by_name(get_file_storage()->get_area_files(
            \core\context\user::instance($USER->id)->id,
            'user',
            'draft',
            $draftid,
            'filename',
            false
        ));
    }

    /**
     * Whether a file really is a PNG or JPEG image, whatever its name says.
     *
     * @param \stored_file $file
     * @return bool
     */
    public static function is_image(\stored_file $file): bool {
        $info = getimagesizefromstring($file->get_content());
        return in_array($info[2] ?? null, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true);
    }

    /**
     * SHA-256 of images.
     *
     * @param \stored_file[] $images
     * @return string[] By name
     */
    public static function hashes(array $images): array {
        return array_map(fn(\stored_file $image): string => hash('sha256', $image->get_content()), $images);
    }

    /**
     * Uses the file names as keys.
     *
     * @param \stored_file[] $files
     * @return \stored_file[]
     */
    private static function by_name(array $files): array {
        $named = [];
        foreach ($files as $file) {
            $named[$file->get_filename()] = $file;
        }
        return $named;
    }
}
