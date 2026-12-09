<?php

namespace Tests\Feature\Reports;

use App\Support\PdfPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfPhotoTest extends TestCase
{
    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->cache = storage_path('framework/testing/pdf-photos-'.bin2hex(random_bytes(4)));
        config(['reports.pdf_photo_cache' => $this->cache]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cache);

        parent::tearDown();
    }

    public function test_a_large_photo_is_embedded_as_a_small_copy_that_is_kept_for_the_next_pdf(): void
    {
        $path = UploadedFile::fake()->image('eviden.jpg', 1600, 1200)->store('operasi-abnormal/1', 'public');

        $uri = PdfPhoto::dataUri($path);

        $this->assertStringStartsWith('data:image/jpeg;base64,', $uri);
        [$width, $height] = getimagesizefromstring(base64_decode(substr($uri, strlen('data:image/jpeg;base64,'))));
        $this->assertSame([PdfPhoto::MAX_SIDE, 600], [$width, $height]);
        $this->assertCount(1, File::files($this->cache));

        // The kept copy is served again, without decoding the original.
        $this->assertSame($uri, PdfPhoto::dataUri($path));
        $this->assertCount(1, File::files($this->cache));
    }

    public function test_a_small_photo_is_embedded_unchanged_and_a_missing_one_is_null(): void
    {
        $path = UploadedFile::fake()->image('kecil.png', 300, 200)->store('operasi-flm/1', 'public');

        $this->assertSame('data:image/png;base64,'.base64_encode(Storage::disk('public')->get($path)), PdfPhoto::dataUri($path));
        $this->assertDirectoryDoesNotExist($this->cache);
        $this->assertNull(PdfPhoto::dataUri('operasi-flm/1/hilang.jpg'));
        $this->assertNull(PdfPhoto::dataUri(null));
    }
}
