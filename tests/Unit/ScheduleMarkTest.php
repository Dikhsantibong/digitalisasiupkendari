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
