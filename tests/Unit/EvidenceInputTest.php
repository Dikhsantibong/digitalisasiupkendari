<?php

namespace Tests\Unit;

use App\Enums\EvidenceInput;
use PHPUnit\Framework\TestCase;

/**
 * Pengaturan Eviden (user, 2027-01-02): a foto eviden has one name on the server
 * and on the page, else the red marks and the check would follow another setting.
 */
class EvidenceInputTest extends TestCase
{
    private const JS = __DIR__.'/../../resources/js/';

    public function test_the_pages_know_exactly_the_inputs_of_the_server(): void
    {
        $hook = (string) file_get_contents(self::JS.'hooks/use-evidence-required.ts');
        preg_match('/export type EvidenceInput =(.*?);/s', $hook, $type);
        preg_match_all("/'([a-z0-9-]+)'/", $type[1], $names);

        $this->assertSame(array_column(EvidenceInput::cases(), 'value'), $names[1]);
    }

    public function test_every_input_has_its_own_line_on_the_page(): void
    {
        $lines = array_map(fn (EvidenceInput $input): string => $input->division().' · '.$input->label(), EvidenceInput::cases());

        $this->assertSame($lines, array_values(array_unique($lines)));
        foreach (EvidenceInput::cases() as $input) {
            $this->assertNotSame('', $input->condition());
            $this->assertStringNotContainsStringIgnoringCase('pengusahaan', $input->label().$input->condition());
        }
    }

    /** No page marks a photo as wajib by itself any more. */
    public function test_no_page_writes_a_required_photo_without_asking_the_setting(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::JS, \FilesystemIterator::SKIP_DOTS));
        $shared = ['evidence-photo-field.tsx', 'photo-field.tsx', 'kegiatan-photos.tsx', 'row-editor.tsx', 'required-mark.ts'];
        $wrong = [];
        foreach ($files as $file) {
            $code = str_ends_with($file->getFilename(), '.tsx') ? (string) file_get_contents($file->getPathname()) : '';
            if (in_array($file->getFilename(), $shared, true) || ! preg_match('/REQUIRED_(MARK|BOX)|<KegiatanPhotos/', $code)) {
                continue;
            }
            if (! str_contains($code, 'useEvidenceRequired(')) {
                $wrong[] = $file->getFilename();
            }
            preg_match_all('/<(?:EvidencePhotoField|K3PhotoField|EvidenCell)\b.*?\/>/s', $code, $fields);
            foreach ($fields[0] as $field) {
                if (preg_match('/\n\s+required\n/', $field)) {
                    $wrong[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $wrong);
    }
}
