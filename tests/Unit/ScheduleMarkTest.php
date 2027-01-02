<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * User (2026-12-31), about the schedule sheets: "iconsnya konsisten, jangan
 * campur antara angka dan ceklist", then "jangan pakai icons bulat, kosongkan
 * saja jika datanya tidak ada". A cell shows ✓ or nothing.
 */
class ScheduleMarkTest extends TestCase
{
    public function test_a_schedule_cell_shows_a_tick_or_nothing(): void
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2));
        $files = array_filter(
            array_merge($this->files("{$root}/resources/js"), $this->files("{$root}/resources/views")),
            // Not the Jadwal Shift inside the Laporan Operasi: its dot says "absen di luar jadwal".
            fn (string $file): bool => ! str_contains($file, '/laporan/') && preg_match('#/jadwal|/har/(lembar|rencana-realisasi)-page#', $file) === 1,
        );

        $wrong = [];
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            $name = substr($file, strlen($root) + 1);

            if (preg_match('/[○●]|&#967[59];/u', $code) === 1) {
                $wrong[] = "{$name}: tanda bulat";
            }

            // {isMarked ? '1' : ''} as the text of a cell.
            if (str_ends_with($file, '.tsx') && preg_match('/\{[^{}]*\?\s*[\'"]?1[\'"]?\s*:\s*(\'\'|"")\s*\}/', $code) === 1) {
                $wrong[] = "{$name}: angka 1";
            }
        }

        $this->assertGreaterThan(60, count($files));
        $this->assertSame([], $wrong);
    }

    /** User (2027-01-02): "buat bisa checklist sekaligus, dengan cara di hold cursornya kemudian di geser". */
    public function test_every_patrol_check_sheet_can_be_filled_by_dragging(): void
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2)).'/resources/js';

        foreach ([
            'components/har/lembar-page.tsx' => 1,
            'components/logistik/jadwal-sheet-page.tsx' => 1,
            'components/operasi/patrol-check-checklist-view.tsx' => 3,
            'components/pdm/form-input-page.tsx' => 1,
            'pages/operasi/input/patrol-check-mesin/index.tsx' => 2,
        ] as $file => $cells) {
            $code = (string) file_get_contents("{$root}/{$file}");

            $this->assertStringContainsString('useDragCells(can_write)', $code, $file);
            $this->assertGreaterThanOrEqual($cells, substr_count($code, 'dragCell('), $file);
            $this->assertStringContainsString('DRAG_HINT', $code, $file);
        }
    }

    /** @return list<string> */
    private function files(string $folder): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = str_replace('\\', '/', $file->getPathname());
        }

        return $files;
    }
}
