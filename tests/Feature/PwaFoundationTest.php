<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_file_is_valid_and_references_existing_icons(): void
    {
        $manifestPath = public_path('manifest.webmanifest');

        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        $this->assertIsArray($manifest);
        $this->assertSame('Teach4Free', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertContains('education', $manifest['categories']);

        foreach ($manifest['icons'] as $icon) {
            $iconPath = public_path(ltrim($icon['src'], '/'));

            $this->assertFileExists($iconPath);
            $this->assertNotFalse(getimagesize($iconPath));
        }
    }

    public function test_main_layout_includes_mobile_and_pwa_metadata(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('name="theme-color"', false)
            ->assertSee('name="mobile-web-app-capable" content="yes"', false)
            ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false)
            ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('rel="apple-touch-icon" href="/icons/teach4free-apple-touch-icon.png"', false);
    }
}
