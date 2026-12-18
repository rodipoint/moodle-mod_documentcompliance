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

namespace mod_documentcompliance\local;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for uploaded_file_check.
 *
 * @package    mod_documentcompliance
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(uploaded_file_check::class)]
final class uploaded_file_check_test extends \advanced_testcase {
    /**
     * Store a file in the system context.
     *
     * @param string $filename File name, which sets its type.
     * @param string $content Content.
     * @return \stored_file
     */
    private function file(string $filename, string $content): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'mod_documentcompliance',
            'filearea' => 'document',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Encode a small image with GD.
     *
     * @param callable $encoder imagepng, imagejpeg or imagegif.
     * @return string
     */
    private static function image(callable $encoder): string {
        ob_start();
        $encoder(imagecreatetruecolor(4, 3));
        return ob_get_clean();
    }

    /**
     * Files and whether each is accepted.
     *
     * @return array
     */
    public static function files(): array {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="3"></svg>';
        return [
            'pdf' => ['card.pdf', '%PDF-1.7' . "\n" . '%âãÏÓ', true],
            'pdf with an upper-case extension' => ['CARD.PDF', '%PDF-2.0', true],
            'text renamed to pdf' => ['card.pdf', 'Certificate of completion', false],
            'pdf signature too late' => ['card.pdf', "junk\n%PDF-1.4", false],
            'truncated signature' => ['card.pdf', '%PDF', false],
            'empty pdf' => ['card.pdf', '', false],
            'png' => ['card.png', self::image('imagepng'), true],
            'jpeg' => ['card.jpg', self::image('imagejpeg'), true],
            'gif' => ['card.gif', self::image('imagegif'), true],
            'jpeg named png' => ['card.png', self::image('imagejpeg'), true],
            'svg' => ['card.svg', $svg, true],
            'broken svg' => ['card.svg', '<svg', false],
            'pdf renamed to png' => ['card.png', '%PDF-1.7', false],
            'script renamed to png' => ['card.png', '<?php echo 1;', false],
            'empty png' => ['card.png', '', false],
            'word document' => ['card.docx', 'anything', true],
        ];
    }

    /**
     * PDFs must start with the PDF signature and images must be readable; other files aren't checked.
     *
     * @param string $filename File name.
     * @param string $content Content.
     * @param bool $expected Whether it is accepted.
     */
    #[DataProvider('files')]
    public function test_is_genuine(string $filename, string $content, bool $expected): void {
        $this->resetAfterTest();
        $this->assertSame($expected, uploaded_file_check::is_genuine($this->file($filename, $content)));
    }

    /**
     * A draft area is refused when it is empty or holds a file that isn't what its name says, and accepted otherwise.
     */
    public function test_draft_problem(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $fs = get_file_storage();
        $draft = function (string $filename, string $content) use ($fs, $user): int {
            $itemid = file_get_unused_draft_itemid();
            $fs->create_file_from_string([
                'contextid' => \context_user::instance($user->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => $filename,
            ], $content);
            return $itemid;
        };

        $this->assertSame('documentfilerequired', uploaded_file_check::draft_problem($user->id, file_get_unused_draft_itemid()));
        $this->assertSame('documentfileinvalid', uploaded_file_check::draft_problem($user->id, $draft('card.pdf', 'not a pdf')));
        $this->assertNull(uploaded_file_check::draft_problem($user->id, $draft('card.pdf', '%PDF-1.7')));

        // Another user's draft area is not the uploader's: it reads as empty.
        $other = $this->getDataGenerator()->create_user();
        $this->assertSame('documentfilerequired', uploaded_file_check::draft_problem($other->id, $draft('card.pdf', '%PDF-1.7')));
    }
}
