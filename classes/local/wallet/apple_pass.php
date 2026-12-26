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

use tool_certledger\local\signing\encoder;
use tool_certledger\local\site_language;
use tool_certledger\local\tenant\tenants;

/**
 * A pass for Apple Wallet: a ZIP file with the content, images, their hashes and a signature.
 *
 * It is a copy. A later revocation does not reach it, so the code on it leads to the public page.
 *
 * @package    tool_certledger
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apple_pass {
    /** @var string */
    public const TYPE = 'application/vnd.apple.pkpass';

    /** @var int[] Edge of the icon by name of the file */
    private const ICONS = ['icon.png' => 29, 'icon@2x.png' => 58, 'icon@3x.png' => 87];

    /** @var int[][] Largest width and height of the logo by name of the file */
    private const LOGOS = ['logo.png' => [160, 50], 'logo@2x.png' => [320, 100], 'logo@3x.png' => [480, 150]];

    /**
     * Makes a pass.
     *
     * @param \stdClass $issue
     * @return string
     * @throws \moodle_exception
     */
    public static function make(\stdClass $issue): string {
        $certificate = apple_certificate::from_settings();
        $logos = self::logos((int) $issue->tenantid);
        $content = site_language::run(fn(): array => self::content(pass::from_issue($issue), $certificate, !$logos));
        $files = ['pass.json' => self::json($content)] + self::icons() + $logos;
        // Apple prescribes SHA-1 here. The signature over this list is what protects the pass.
        $files['manifest.json'] = self::json(array_map(sha1(...), $files));
        $files['signature'] = $certificate->sign($files['manifest.json']);
        return self::zip($files);
    }

    /**
     * What the pass shows.
     *
     * @param pass $pass
     * @param apple_certificate $certificate
     * @param bool $withname Whether the name of the issuer takes the place of the logo
     * @return array
     */
    private static function content(pass $pass, apple_certificate $certificate, bool $withname): array {
        $text = $pass->needs_white_text() ? 'rgb(255, 255, 255)' : 'rgb(0, 0, 0)';
        return [
            'formatVersion' => 1,
            'passTypeIdentifier' => $certificate->passtype,
            'teamIdentifier' => $certificate->team,
            'serialNumber' => $pass->issue->code,
            'organizationName' => $pass->issuer,
            'description' => $pass->credential,
            'backgroundColor' => vsprintf('rgb(%d, %d, %d)', $pass->rgb()),
            'foregroundColor' => $text,
            'labelColor' => $text,
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => $pass->url,
                'messageEncoding' => 'iso-8859-1',
            ]],
            'generic' => [
                'primaryFields' => [self::field('recipient', 'recipient', $pass->recipient)],
                'secondaryFields' => [self::field('credential', 'credential', $pass->credential)],
                'auxiliaryFields' => [
                    self::field('issued', 'issuedon', $pass->issued),
                    self::field('expires', 'expireson', $pass->expires ?? get_string('never')),
                ],
                'backFields' => [
                    ...($pass->description === '' ? [] : [self::field('description', 'description', $pass->description)]),
                    self::field('issuer', 'issuer', $pass->issuer),
                    self::field('code', 'code', $pass->issue->code),
                    self::field('check', 'passcheck', $pass->url),
                ],
            ],
        ] + ($withname ? ['logoText' => $pass->issuer] : [])
            + ($pass->until ? ['expirationDate' => encoder::datetime($pass->until)] : []);
    }

    /**
     * One field.
     *
     * @param string $key
     * @param string $label Name of a string of the plugin
     * @param string $value
     * @return string[]
     */
    private static function field(string $key, string $label, string $value): array {
        return ['key' => $key, 'label' => get_string($label, 'tool_certledger'), 'value' => $value];
    }

    /**
     * The icon, which is shown in messages and on the lock screen.
     *
     * @return string[] By name of the file
     */
    private static function icons(): array {
        $directory = \core_component::get_component_directory('tool_certledger') . '/pix/wallet';
        return array_map(fn(int $edge): string => (string) file_get_contents("{$directory}/icon-{$edge}.png"), self::ICONS);
    }

    /**
     * The logo of the tenant in the sizes for a pass.
     *
     * @param int $tenantid 0 for the site itself
     * @return string[] By name of the file; empty if there is no logo or it cannot be read
     */
    private static function logos(int $tenantid): array {
        $logo = $tenantid ? tenants::logo($tenantid) : null;
        $image = $logo ? @imagecreatefromstring($logo->get_content()) : false;
        return $image ? array_map(fn(array $size): string => self::resize($image, ...$size), self::LOGOS) : [];
    }

    /**
     * Makes an image fit, without changing its proportions.
     *
     * @param \GdImage $image
     * @param int $maxwidth
     * @param int $maxheight
     * @return string PNG
     */
    private static function resize(\GdImage $image, int $maxwidth, int $maxheight): string {
        $factor = min($maxwidth / imagesx($image), $maxheight / imagesy($image));
        $width = max(1, (int) round(imagesx($image) * $factor));
        $height = max(1, (int) round(imagesy($image) * $factor));
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        ob_start();
        imagepng($target);
        return (string) ob_get_clean();
    }

    /**
     * Encodes data.
     *
     * @param array $data
     * @return string
     */
    private static function json(array $data): string {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Puts files into a ZIP file.
     *
     * @param string[] $files Contents by name
     * @return string
     * @throws wallet_exception
     */
    private static function zip(array $files): string {
        $path = make_request_directory() . '/pass.zip';
        $zip = new \ZipArchive();
        $done = $zip->open($path, \ZipArchive::CREATE) === true;
        foreach ($files as $name => $content) {
            $done = $done && $zip->addFromString($name, $content);
        }
        if (!$done || !$zip->close()) {
            throw new wallet_exception(get_string('problem:zip', 'tool_certledger'));
        }
        return (string) file_get_contents($path);
    }
}
