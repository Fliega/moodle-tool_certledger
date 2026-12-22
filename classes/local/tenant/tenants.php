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

use tool_certledger\event\tenant_created;
use tool_certledger\event\tenant_updated;
use tool_certledger\local\design_store;

/**
 * Organisations in whose name the site issues credentials.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tenants {
    /** @var string */
    public const TABLE = 'tool_certledger_tenants';

    /** @var string File area of the logos, by id of the tenant */
    public const FILEAREA = 'tenantlogo';

    /** @var array Options of the field for the logo */
    public const LOGO_OPTIONS = [
        'subdirs' => 0,
        'maxfiles' => 1,
        'maxbytes' => 1024 * 1024,
        'accepted_types' => design_store::IMAGETYPES,
    ];

    /** @var string[] What a user can edit. The quota has its own way, see the class quota */
    private const FIELDS = ['name', 'url', 'domain', 'color'];

    /**
     * Saves a tenant. Credentials already issued keep the name and the address of the website.
     *
     * @param \stdClass $data Fields of the form; with an id an existing tenant is changed. Without logo (id of a draft area)
     *      the logo stays as it is
     * @return int Id of the tenant
     */
    public static function save(\stdClass $data): int {
        global $DB;
        $now = \core\di::get(\core\clock::class)->time();
        $record = (object) array_intersect_key((array) $data, array_flip(self::FIELDS));
        $record->timemodified = $now;
        $isnew = empty($data->id);
        if ($isnew) {
            $record->limited = 0;
            $record->balance = 0;
            $record->timecreated = $now;
            $record->id = (int) $DB->insert_record(self::TABLE, $record);
        } else {
            $record->id = (int) $DB->get_field(self::TABLE, 'id', ['id' => $data->id], MUST_EXIST);
            $DB->update_record(self::TABLE, $record);
        }
        if (isset($data->logo)) {
            file_save_draft_area_files(
                (int) $data->logo,
                \core\context\system::instance()->id,
                'tool_certledger',
                self::FILEAREA,
                $record->id,
                self::LOGO_OPTIONS
            );
        }
        ($isnew ? tenant_created::create_from_id($record->id) : tenant_updated::create_from_id($record->id))->trigger();
        return $record->id;
    }

    /**
     * Names of all tenants, for a menu.
     *
     * @return string[] By id
     */
    public static function menu(): array {
        global $DB;
        $options = ['context' => \core\context\system::instance()];
        return array_map(
            fn(string $name): string => format_string($name, true, $options),
            $DB->get_records_menu(self::TABLE, null, 'name, id', 'id, name')
        );
    }

    /**
     * The issuer, as it is frozen in a credential.
     *
     * @param int $id 0 for the site itself
     * @return array
     */
    public static function issuer(int $id): array {
        global $CFG, $DB, $SITE;
        $tenant = $id ? $DB->get_record(self::TABLE, ['id' => $id], 'id, name, url', MUST_EXIST) : null;
        return [
            'tenant' => $id,
            'name' => $tenant->name ?? $SITE->fullname,
            'url' => ($tenant->url ?? '') !== '' ? $tenant->url : $CFG->wwwroot,
        ];
    }

    /**
     * How public pages show a tenant. This follows the tenant as it is now.
     *
     * @param int $id 0 for the site itself
     * @return array|null Address of the logo and colour, each of them can be null; null if there is nothing to show
     */
    public static function brand(int $id): ?array {
        global $DB;
        $color = $id ? $DB->get_field(self::TABLE, 'color', ['id' => $id]) : false;
        if ($color === false) {
            return null;
        }
        $brand = ['logourl' => self::logo_url($id), 'color' => (string) $color !== '' ? $color : null];
        return array_filter($brand) ? $brand : null;
    }

    /**
     * The domain of a tenant.
     *
     * @param int $id 0 for the site itself
     * @return string Empty if there is none
     */
    public static function domain(int $id): string {
        global $DB;
        return $id ? (string) $DB->get_field(self::TABLE, 'domain', ['id' => $id]) : '';
    }

    /**
     * The logo, for the public. Its address contains the hash of the file, so that nobody can go through the logos of all tenants.
     *
     * @param int $id
     * @param string $contenthash
     * @return \stored_file|null
     */
    public static function public_logo(int $id, string $contenthash): ?\stored_file {
        $logo = self::logo($id);
        return $logo && hash_equals($logo->get_contenthash(), $contenthash) ? $logo : null;
    }

    /**
     * Address of the logo.
     *
     * @param int $id
     * @return string|null
     */
    private static function logo_url(int $id): ?string {
        $logo = self::logo($id);
        return $logo ? \moodle_url::make_pluginfile_url(
            $logo->get_contextid(),
            'tool_certledger',
            self::FILEAREA,
            $id,
            "/{$logo->get_contenthash()}/",
            $logo->get_filename()
        )->out(false) : null;
    }

    /**
     * The file with the logo.
     *
     * @param int $id
     * @return \stored_file|null
     */
    private static function logo(int $id): ?\stored_file {
        $context = \core\context\system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'tool_certledger', self::FILEAREA, $id, 'id', false);
        return reset($files) ?: null;
    }
}
