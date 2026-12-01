<?php

namespace Tests\Unit;

use App\Services\SafePublicAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SafePublicAssetServiceTest extends TestCase
{
    public function test_svg_is_sanitized_and_stored_under_a_generated_name(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent(
            'attacker.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10" /></svg>'
        );

        $url = app(SafePublicAssetService::class)->store($file, 'settings', 'asset');
        $path = str($url)->after('/storage/')->toString();

        Storage::disk('public')->assertExists($path);
        $this->assertStringNotContainsString('<script', Storage::disk('public')->get($path));
        $this->assertStringNotContainsString('attacker', $path);
    }

    public function test_svg_disguised_with_a_raster_extension_is_still_sanitized(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent(
            'logo.png',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="10" height="10" /></svg>'
        );

        $path = app(SafePublicAssetService::class)->storePath($file, 'logos', 'logo');
        $stored = Storage::disk('public')->get($path);

        $this->assertStringEndsWith('.svg', $path);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('onload', $stored);
    }

    public function test_non_image_content_is_rejected(): void
    {
        Storage::fake('public');
        // A real file so the MIME type is sniffed from content, as in production.
        $temporary = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($temporary, '<html><body>phish</body></html>');
        $file = new UploadedFile($temporary, 'logo.png', null, null, true);

        $this->expectException(ValidationException::class);
        app(SafePublicAssetService::class)->storePath($file, 'logos', 'logo');
    }

    public function test_invalid_svg_is_rejected(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('invalid.svg', '<script>alert(1)</script>');

        $this->expectException(ValidationException::class);
        app(SafePublicAssetService::class)->store($file, 'settings', 'asset');
    }
}
