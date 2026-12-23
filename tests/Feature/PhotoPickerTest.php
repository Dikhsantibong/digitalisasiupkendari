<?php

namespace Tests\Feature;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every photo field on a phone offers "Kamera" or "Galeri", and a photo from
 * the camera stays out of the phone's gallery (user, 2026-12-24;
 * components/photo-picker.tsx, lib/photo-picker.ts, lib/camera.ts).
 */
class PhotoPickerTest extends TestCase
{
    public function test_the_picker_is_mounted_once_for_every_page(): void
    {
        $this->assertSame(1, substr_count($this->source('app.tsx'), '<PhotoPicker />'));
        $this->assertStringContainsString('installPhotoPicker()', $this->source('components/photo-picker.tsx'));
    }

    public function test_every_field_that_takes_an_image_also_takes_a_photo_from_the_camera(): void
    {
        $fields = $this->fileFields();
        $images = $fields->filter(fn (string $accept): bool => preg_match('/image|png|webp/i', $accept) === 1);

        $this->assertGreaterThanOrEqual(35, $images->count());

        foreach ($images as $place => $accept) {
            $this->assertMatchesRegularExpression($this->photoPattern(), $accept, "{$place}: the camera makes a JPG.");
        }
    }

    public function test_every_file_field_says_what_it_accepts(): void
    {
        $this->assertSame([], $this->fileFields()->filter(fn (string $accept): bool => $accept === '')->keys()->all(), 'Without accept the field is not recognised as a photo field.');
    }

    public function test_no_page_opens_a_camera_of_its_own(): void
    {
        $own = $this->components()
            ->filter(fn (string $code): bool => preg_match('/\bcapture=|getUserMedia/', $code) === 1)
            ->keys()
            ->all();

        $this->assertSame([], $own, 'A plain <input type="file" accept="image/*"> is enough (see .ai/rules/js.md).');
    }

    /** @return array<string, array{string, bool}> */
    public static function acceptedFiles(): array
    {
        return [
            'photos' => ['image/*', true],
            'photos and PDF' => ['image/*,application/pdf', true],
            'JPG by type' => ['image/png,image/jpeg', true],
            'JPG by extension' => ['.jpg,.jpeg,.png,.webp,.pdf', true],
            'Excel' => ['.xlsx', false],
            'PDF only' => ['application/pdf', false],
            'PNG only' => ['image/png', false],
        ];
    }

    #[DataProvider('acceptedFiles')]
    public function test_only_fields_that_take_a_jpg_get_the_camera(string $accept, bool $expected): void
    {
        $this->assertSame($expected, preg_match($this->photoPattern(), $accept) === 1);
    }

    public function test_the_camera_stops_with_its_screen_and_the_photo_is_given_to_the_field(): void
    {
        $screen = $this->source('components/photo-picker.tsx');
        $picker = $this->source('lib/photo-picker.ts');

        $this->assertStringContainsString('stopCamera(stream.current)', $screen);
        $this->assertStringContainsString("'visibilitychange'", $screen, 'No camera running behind another app.');
        $this->assertStringContainsString("new Event('change', { bubbles: true })", $picker);
        $this->assertStringContainsString('openScreen(() =>', $picker, 'The back button closes the camera, not the page.');
    }

    /** The pattern lib/photo-picker.ts itself uses, so the two cannot drift apart. */
    private function photoPattern(): string
    {
        preg_match('#takesPhotos = .*?\s/(.+)/i\.test\(accept\)#s', $this->source('lib/photo-picker.ts'), $found);

        return '#'.str_replace('\/', '/', $found[1]).'#i';
    }

    /** @return Collection<string, string> the `accept` of every file field, by place */
    private function fileFields(): Collection
    {
        return $this->components()->flatMap(function (string $code, string $path): array {
            preg_match_all('/<(?:input|Input)\b(?:(?!\/>).)*?type="file".*?\/>/s', $code, $fields);

            return collect($fields[0])->mapWithKeys(function (string $field, int $index) use ($path): array {
                preg_match('/accept=(?:"([^"]*)"|\{([^}]*)\})/', $field, $accept);

                return ["{$path} #".($index + 1) => ($accept[1] ?? '') ?: ($accept[2] ?? '')];
            })->all();
        });
    }

    /** @return Collection<string, string> */
    private function components(): Collection
    {
        return collect(File::allFiles(resource_path('js')))
            ->filter(fn ($file): bool => $file->getExtension() === 'tsx')
            ->mapWithKeys(fn ($file): array => [str_replace('\\', '/', $file->getRelativePathname()) => $file->getContents()]);
    }

    private function source(string $path): string
    {
        return (string) file_get_contents(resource_path('js/'.$path));
    }
}
