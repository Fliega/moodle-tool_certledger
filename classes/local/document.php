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

use tool_certledger\event\document_created;
use tool_certledger\local\pades\pdf_signer;
use tool_certledger\local\pades\signed_pdf;
use tool_certledger\local\pades\site_certificates;
use tool_certledger\local\pdf\layout;
use tool_certledger\local\pdf\renderer;

/**
 * The PDF file of a credential. It is made once; its SHA-256 is in the chain.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class document {
    /** @var string File area, by id of the credential */
    public const FILEAREA = 'document';

    /**
     * Whether a credential has a document or can get one. Nothing new is made for a revoked credential.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function is_available(\stdClass $issue): bool {
        return $issue->userid && ($issue->filehash || $issue->status !== 'revoked');
    }

    /**
     * Address of the document.
     *
     * @param \stdClass $issue
     * @param array $params
     * @return string|null Null if there is none
     */
    public static function url(\stdClass $issue, array $params = []): ?string {
        if (!self::is_available($issue)) {
            return null;
        }
        return (new \moodle_url('/admin/tool/certledger/document.php', ['id' => $issue->id] + $params))->out(false);
    }

    /**
     * Returns the document, and makes it if this has not happened yet.
     *
     * @param int $issueid
     * @return \stored_file
     * @throws \moodle_exception
     */
    public static function get_or_create(int $issueid): \stored_file {
        global $DB;
        $issue = self::usable($issueid);
        if (!$issue->filehash) {
            // Drawing, signing and the time stamp can take seconds, so the ledger is not locked in the meantime.
            $payload = json_decode($issue->payload);
            $record = design_store::of_payload($payload);
            $pdf = pdf_signer::apply(self::render($record, $payload, self::recipient($issue), false));
            self::store($issueid, $pdf, $record->hash);
            $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        }
        $file = self::stored($issueid);
        if (!$file || !self::is_intact($issue)) {
            throw new \moodle_exception('error:documentchanged', 'tool_certledger');
        }
        return $file;
    }

    /**
     * Makes a file for a print shop, with bleed and crop marks. It is neither stored nor in the ledger.
     *
     * @param int $issueid
     * @return string
     * @throws \moodle_exception
     */
    public static function print_file(int $issueid): string {
        $issue = self::usable($issueid);
        $payload = json_decode($issue->payload);
        return self::render(design_store::of_payload($payload), $payload, self::recipient($issue), true);
    }

    /**
     * Shows what a document would look like, with the person who is logged in as the recipient.
     *
     * @param \stdClass $template
     * @param design $design
     * @param \stored_file[] $images
     * @param bool $print With bleed and crop marks
     * @return string
     */
    public static function preview(\stdClass $template, design $design, array $images, bool $print): string {
        global $USER;
        $now = \core\di::get(\core\clock::class)->time();
        $issue = (object) [
            'code' => str_repeat('0', 32),
            'timeissued' => $now,
            'timeexpires' => ledger::expiry($template, $now),
        ];
        $payload = json_decode(ledger::payload($issue, $template, [], ''));
        return self::render_design($design, $images, $payload, fullname($USER, true), $print);
    }

    /**
     * Whether the stored file is the one in the ledger. After erasure there must be none.
     *
     * @param \stdClass $issue
     * @return bool
     */
    public static function is_intact(\stdClass $issue): bool {
        $file = self::stored((int) $issue->id);
        if (!$issue->filehash || !$issue->userid) {
            return !$file;
        }
        return $file && hash_equals($issue->filehash, self::content_hash($file));
    }

    /**
     * Hash of what is in a file.
     *
     * @param \stored_file $file
     * @return string Empty if the file is missing on the disk
     */
    public static function content_hash(\stored_file $file): string {
        $readable = get_file_storage()->get_file_system()->is_file_readable_locally_by_storedfile($file, true);
        return $readable ? hash('sha256', $file->get_content()) : '';
    }

    /**
     * The document of a credential, if there is one and it is the one in the ledger.
     *
     * @param \stdClass $issue
     * @return \stored_file|null
     */
    public static function find(\stdClass $issue): ?\stored_file {
        return $issue->filehash && self::is_intact($issue) ? self::stored((int) $issue->id) : null;
    }

    /**
     * Deletes the file. Its hash stays.
     *
     * @param int $issueid
     */
    public static function delete(int $issueid): void {
        $context = \core\context\system::instance();
        get_file_storage()->delete_area_files($context->id, 'tool_certledger', self::FILEAREA, $issueid);
    }

    /**
     * A credential from which a document can be made.
     *
     * @param int $issueid
     * @return \stdClass
     * @throws \moodle_exception
     */
    private static function usable(int $issueid): \stdClass {
        global $DB;
        $issue = $DB->get_record(ledger::TABLE, ['id' => $issueid], '*', MUST_EXIST);
        if (!self::is_available($issue)) {
            throw new \moodle_exception('error:nodocument', 'tool_certledger');
        }
        if (!verifier::is_intact($issue)) {
            throw new \moodle_exception('damaged', 'tool_certledger');
        }
        return $issue;
    }

    /**
     * Name of the recipient on the day of issue.
     *
     * @param \stdClass $issue
     * @return string
     */
    private static function recipient(\stdClass $issue): string {
        return verifier::claims((int) $issue->id)['recipientname'];
    }

    /**
     * Stores the file and adds it to the chain, unless another process was faster or the credential was erased or revoked.
     *
     * @param int $issueid
     * @param signed_pdf $pdf
     * @param string $designhash
     */
    private static function store(int $issueid, signed_pdf $pdf, string $designhash): void {
        $created = chain::exclusive(function () use ($issueid, $pdf, $designhash): ?\stdClass {
            global $DB;
            $issue = self::usable($issueid);
            if ($issue->filehash) {
                return null;
            }
            $issue->filehash = hash('sha256', $pdf->content);
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\system::instance()->id,
                'component' => 'tool_certledger',
                'filearea' => self::FILEAREA,
                'itemid' => $issueid,
                'filepath' => '/',
                'filename' => 'credential.pdf',
            ], $pdf->content);
            $DB->update_record(ledger::TABLE, (object) ['id' => $issueid, 'filehash' => $issue->filehash]);
            // Entries stay after erasure, so this one must not name the recipient who happened to open the file first.
            if ($pdf->certificate) {
                site_certificates::record($pdf->certificate);
            }
            $details = ['sha256' => $issue->filehash, 'design' => $designhash] + $pdf->details();
            chain::append($issueid, 'document', $details, 0);
            return $issue;
        });
        if ($created) {
            document_created::create_from_issue($created)->trigger();
        }
    }

    /**
     * The stored file.
     *
     * @param int $issueid
     * @return \stored_file|null
     */
    private static function stored(int $issueid): ?\stored_file {
        $context = \core\context\system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'tool_certledger', self::FILEAREA, $issueid, 'id', false);
        return reset($files) ?: null;
    }

    /**
     * Makes a PDF with a stored design.
     *
     * @param \stdClass $record
     * @param \stdClass $payload
     * @param string $recipient
     * @param bool $print
     * @return string
     */
    private static function render(\stdClass $record, \stdClass $payload, string $recipient, bool $print): string {
        $images = design_store::images((int) $record->id);
        return self::render_design(design::from_stored($record->content), $images, $payload, $recipient, $print);
    }

    /**
     * Makes a PDF.
     *
     * @param design $design
     * @param \stored_file[] $images
     * @param \stdClass $payload
     * @param string $recipient
     * @param bool $print
     * @return string
     */
    private static function render_design(
        design $design,
        array $images,
        \stdClass $payload,
        string $recipient,
        bool $print,
    ): string {
        return site_language::run(
            fn(): string => renderer::selected()->render(new layout($design, $images, $payload, $recipient, $print))
        );
    }
}
