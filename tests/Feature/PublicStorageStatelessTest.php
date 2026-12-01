<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStorageStatelessTest extends TestCase
{
    /**
     * Public files are sent with Cache-Control: public. A session or XSRF
     * cookie on the same response could be stored by a shared cache and
     * replayed to other visitors.
     */
    public function test_public_file_responses_do_not_set_cookies(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('settings/logo.png', 'png-bytes');

        foreach (['/storage/settings/logo.png', '/public-files/settings/logo.png', '/portal/storage/settings/logo.png'] as $url) {
            $response = $this->get($url);

            $response->assertOk();
            $this->assertSame([], $response->headers->getCookies(), "{$url} must not set cookies");
            $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        }
    }

    public function test_missing_public_file_still_returns_404(): void
    {
        Storage::fake('public');

        $this->get('/storage/settings/missing.png')->assertNotFound();
        $this->get('/storage/../.env')->assertNotFound();
    }
}
