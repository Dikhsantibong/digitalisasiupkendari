<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Photos open in one viewer over the page (user, 2026-12-24): a new tab showed
 * the app icon, had no close button and quit the installed app on "back"
 * (components/photo-viewer.tsx, lib/photo-viewer.ts, lib/screen-history.ts).
 */
class PhotoViewerTest extends TestCase
{
    public function test_the_viewer_is_mounted_once_for_every_page(): void
    {
        $app = $this->source('app.tsx');

        $this->assertSame(1, substr_count($app, '<PhotoViewer />'));
        $this->assertStringContainsString('installPhotoLinks()', $this->source('components/photo-viewer.tsx'));
    }

    public function test_back_closes_the_photo_and_inertia_never_sees_it(): void
    {
        $history = $this->source('lib/screen-history.ts');

        $this->assertStringContainsString('openScreen(() =>', $this->source('lib/photo-viewer.ts'));
        $this->assertStringContainsString("window.history.pushState({ overPage: true }, '')", $history);
        $this->assertStringContainsString('event.stopImmediatePropagation()', $history, 'Inertia would build the page again and drop the form being filled in.');
        $this->assertMatchesRegularExpression("/^if \(typeof window !== 'undefined'\) \{\s+window\.addEventListener\('popstate', onPopState, true\)/m", $history, 'Listening while the file loads, so before Inertia.');
    }

    public function test_there_is_a_labelled_way_to_close(): void
    {
        $this->assertStringContainsString('label="Tutup foto"', $this->source('components/photo-viewer.tsx'));
    }

    public function test_no_page_builds_its_own_photo_popup(): void
    {
        $own = collect(File::allFiles(resource_path('js')))
            ->filter(fn ($file): bool => $file->getExtension() === 'tsx' && preg_match('/setPreviewImage|setLightbox|window\.open\((?:photo|foto|image)\b/', $file->getContents()) === 1)
            ->map(fn ($file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $own, 'Use data-photo instead (see .ai/rules/js.md).');
    }

    public function test_a_photo_that_was_just_picked_opens_too(): void
    {
        $this->assertStringContainsString('data-photo', $this->source('components/ui/file-preview-thumb.tsx'));
    }

    private function source(string $path): string
    {
        return (string) file_get_contents(resource_path('js/'.$path));
    }
}
