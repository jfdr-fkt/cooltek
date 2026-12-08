<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The QR code for printed flyers: opens the site's home page; only the administrator manages it. */
class FlyerQrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        config(['app.url' => 'https://cooltek.example']);
    }

    public function test_admin_sees_the_flyer_with_the_code_for_the_site_address(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.flyer'))
            ->assertOk()
            ->assertSee('<svg class="h-auto w-full" role="img" aria-label="QR code that opens https://cooltek.example/"', false)
            ->assertSee('https://cooltek.example/')
            ->assertSee('Cleaning · Repair / Troubleshooting · Installation')
            ->assertSee(route('admin.flyer.download', 'svg'), false);
    }

    public function test_admin_downloads_the_code_for_print_and_for_phones(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $svg = $this->get(route('admin.flyer.download', 'svg'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertDownload('booking-qr-code.svg');
        $this->assertStringContainsString('<svg', $svg->getContent());

        $png = $this->get(route('admin.flyer.download', 'png'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertDownload('booking-qr-code.png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());

        $this->get('/admin/flyer/qr.gif')->assertNotFound();
    }

    public function test_only_the_admin_can_open_it(): void
    {
        $this->get(route('admin.flyer'))->assertRedirect(route('login'));
        $this->get(route('admin.flyer.download', 'png'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('admin.flyer'))->assertForbidden();
        $this->get(route('admin.flyer.download', 'svg'))->assertForbidden();
    }
}
