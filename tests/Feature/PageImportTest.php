<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Every page needs its own entry in the Vite manifest, because app.blade.php
 * preloads it with @vite. A page that a shared component imports is merged into
 * another file by the build and loses that entry: opening or refreshing it then
 * ends in a 500 (Rencana & Realisasi, 2026-12-28).
 */
class PageImportTest extends TestCase
{
    public function test_shared_code_never_imports_a_page(): void
    {
        $importers = collect(File::allFiles(resource_path('js')))
            ->filter(fn ($file): bool => in_array($file->getExtension(), ['ts', 'tsx'], true))
            ->reject(fn ($file): bool => str_starts_with(str_replace('\\', '/', $file->getRelativePathname()), 'pages/'))
            ->filter(fn ($file): bool => preg_match('#from\s+[\'"](?:@|(?:\.{1,2}/)+)/?pages/#', $file->getContents()) === 1)
            ->map(fn ($file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $importers, 'Move the shared part to resources/js/components and import it from the page as well (see .ai/rules/js.md).');
    }

    public function test_rencana_realisasi_and_its_jadwal_pages_share_one_component(): void
    {
        $import = "from '@/components/har/rencana-realisasi-page'";

        $this->assertStringContainsString($import, $this->source('pages/pengusahaan/har/rencana-realisasi/index.tsx'));
        $this->assertStringContainsString($import, $this->source('components/har/pengukuran-jadwal-page.tsx'));
    }

    private function source(string $path): string
    {
        return (string) file_get_contents(resource_path('js/'.$path));
    }
}
