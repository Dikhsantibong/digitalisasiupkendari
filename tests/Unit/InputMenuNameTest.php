<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The input menus are named after the report they fill (user, 2026-12-30):
 * "Input Laporan Operasi" for the non project report, "Input Laporan Project"
 * for the Laporan Project. The breadcrumb and the back button of a page say the
 * same as the menu that opens it, and "Pengusahaan" is never shown.
 */
class InputMenuNameTest extends TestCase
{
    private const JS = __DIR__.'/../../resources/js/';

    /** @return array<string, array{0: string, 1: string, 2: string}> folder, hub route => breadcrumb title */
    public static function pages(): array
    {
        return [
            'project operasi' => ['pages/operasi/input', 'operasiInput.index()', 'Input Laporan Project Operasi'],
            'project pemeliharaan' => ['pages/har/input', 'harInput.index()', 'Input Laporan Project Pemeliharaan'],
            'project k3' => ['pages/k3/input', 'k3Input.index()', 'Input Laporan Project K3'],
            'project formulir k3' => ['pages/k3/formulir', 'formulir.index()', 'Formulir Laporan Project K3'],
            'pemeliharaan' => ['pages/pengusahaan/har', "harPengusahaan.index('input')", 'Input Laporan Pemeliharaan'],
            'k3' => ['pages/pengusahaan/k3', "k3Pengusahaan.index('input')", 'Input Laporan K3'],
            'formulir k3' => ['pages/pengusahaan/k3', "k3Pengusahaan.index('formulir')", 'Formulir Laporan K3'],
        ];
    }

    #[DataProvider('pages')]
    public function test_the_breadcrumb_of_a_page_names_the_report_it_fills(string $folder, string $hub, string $title): void
    {
        $found = [];

        foreach ($this->sources($folder) as $path => $source) {
            preg_match_all("/title: '([^']+)',\s*href: ".preg_quote($hub, '/').'/', $source, $matches);

            foreach ($matches[1] as $crumb) {
                $found[$path.': '.$crumb] = $crumb;
            }
        }

        $this->assertNotEmpty($found);
        $this->assertSame([], array_keys(array_filter($found, fn (string $crumb): bool => $crumb !== $title)));
    }

    public function test_the_former_names_and_pengusahaan_are_no_longer_shown(): void
    {
        $former = [];

        foreach (['pages', 'components', 'layouts', 'lib'] as $folder) {
            foreach ($this->sources($folder) as $path => $source) {
                preg_match_all(
                    "/Kembali ke (?:Input|Formulir) (?:Operasi|Pemeliharaan|K3)\\b|(?:title|label|home): '(?:Input (?:Operasi|Pemeliharaan|K3)|Formulir K3)\\b[^']*'|(?:title|label|description)[=:] ?[\"'][^\"']*\\bPengusahaan\\b[^\"']*[\"']/",
                    $source,
                    $matches,
                );

                foreach ($matches[0] as $text) {
                    $former[] = $path.': '.$text;
                }
            }
        }

        $this->assertSame([], $former);
    }

    /** @return array<string, string> path => source of the React files of a folder of resources/js */
    private function sources(string $folder): array
    {
        $sources = [];

        foreach (Finder::create()->files()->in(self::JS.$folder)->name(['*.ts', '*.tsx']) as $file) {
            $sources[$folder.'/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        return $sources;
    }
}
