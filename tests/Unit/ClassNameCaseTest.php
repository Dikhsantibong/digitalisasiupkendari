<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The PCs run Windows, where App\Models\HarInspeksiP0p5 finds HarInspeksiP0P5.php;
 * the Linux server answers "Class not found" (Jadwal Kegiatan Pemeliharaan, 2026-12-29).
 */
class ClassNameCaseTest extends TestCase
{
    public function test_every_app_class_is_written_with_the_letter_case_of_its_file(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(...array_map(fn (string $folder): array => $this->phpFiles("{$root}/{$folder}"), ['app', 'config', 'database', 'routes']));

        // Lower case path => the real one, as Linux sees it.
        $classes = [];
        foreach ($files as $file) {
            $path = substr($file, strlen($root) + 1);
            $classes[strtolower($path)] = $path;
        }

        $wrong = [];
        foreach ($files as $file) {
            preg_match_all('/\bApp(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+/', (string) file_get_contents($file), $found);

            foreach (array_unique($found[0]) as $class) {
                $path = 'app/'.str_replace('\\', '/', substr($class, 4)).'.php';
                $real = $classes[strtolower($path)] ?? $path;

                if ($real !== $path) {
                    $wrong[] = substr($file, strlen($root) + 1).": {$class} is {$real}";
                }
            }
        }

        $this->assertGreaterThan(500, count($files));
        $this->assertSame([], $wrong);
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $folder): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }

        return $files;
    }
}
