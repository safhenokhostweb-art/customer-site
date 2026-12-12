<?php

namespace Tests\Feature\ThemeCanvas;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * Unified Sanobar Net header on the customer canvas: the incremental
 * per-block re-render used by the live editor must return the same
 * editor-wrapped markup the full preview renders, with the edited
 * values already applied (no save + refresh cycle).
 */
class SanobarLiveRenderTest extends TestCase
{
    use RefreshDatabase;
    use SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(storage_path('installed.lock'), '1');
        $this->seedValidLicense(['shop']);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    public function test_incremental_render_reflects_edits_without_save(): void
    {
        $props = SharedHeaderSchema::fullDefaultProps('header-sanobar-net');
        $props['logo_text'] = 'برند ویرایش‌شده مشتری';
        $props['topbar_text'] = 'متن اطلاعیه ویرایش‌شده';

        $block = ['id' => 'sanobar-hdr-1', 'type' => 'nav_header', 'props' => $props];
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->postJson(route('admin.theme-design.canvas-render-block'), ['block' => $block]);
        $response->assertOk();

        $html = (string) $response->json('html');
        self::assertStringContainsString('data-tb-block-id="sanobar-hdr-1"', $html);
        self::assertStringContainsString('sn-root', $html);
        self::assertStringContainsString('برند ویرایش‌شده مشتری', $html);
        self::assertStringContainsString('متن اطلاعیه ویرایش‌شده', $html);
        self::assertStringContainsString('مدیریت مشتریان', $html, 'mega-menu defaults must render incrementally too');
    }
}
