<?php

namespace Tests\Feature\Canvas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanvasEightFixesContractTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeedsValidLicenseWithShop;
    public function test_mobile_bottom_bar_css_prevents_overflow_and_link_blue_override(): void
    {
        $css = file_get_contents(base_path('vendor/saas-platform/modules-theme-runtime/resources/css/theme-runtime-header.css'));
        $this->assertIsString($css);

        $this->assertStringContainsString('overflow-x:hidden;', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item:link', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item:visited', $css);
        $this->assertStringContainsString('var(--tb-mbb-active-color, var(--tb-mbb-color, var(--tb-primary, #4f46e5)))', $css);
    }

    public function test_canvas_live_editor_updates_styles_and_mbb_drag_drop_immediately(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
        $preview = file_get_contents(resource_path('views/admin/theme-design/canvas-live-preview.blade.php'));
        $this->assertIsString($editor);
        $this->assertIsString($preview);

        $this->assertStringContainsString("this.selectedBlock.type !== 'nav_header'", $editor);
        $this->assertStringContainsString('this.schedulePropUpdate(null, null, true)', $editor);
        $this->assertStringContainsString("action: 'syncMbbStyles'", $editor);
        $this->assertStringContainsString('function syncMbbStyles(', $preview);
        $this->assertStringContainsString("notifyParent({ action: 'reorderMbbItems'", $preview);
        $this->assertStringContainsString('html, body { max-width: 100%; overflow-x: clip; }', $preview);
    }

    public function test_marketplace_changelog_starts_collapsed_with_unseen_indicator_and_payment_guard(): void
    {
        $view = file_get_contents(resource_path('views/admin/canvas-marketplace/index.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/CanvasMarketplaceController.php'));
        $sync = file_get_contents(app_path('Services/Canvas/CanvasAssetChangeSyncService.php'));
        $this->assertIsString($view);
        $this->assertIsString($controller);
        $this->assertIsString($sync);

        $this->assertStringContainsString('openChanges: false', $view);
        $this->assertStringContainsString('x-data="canvasMarketplacePage()"', $view);
        $this->assertStringContainsString('hasUnseenChanges', $view);
        $this->assertStringContainsString('markChangesSeen()', $view);
        $this->assertStringContainsString('setTab(', $view);
        $this->assertStringContainsString('$isFreeAsset($item)', $view);
        $this->assertStringContainsString('function markChangesSeen', $controller);
        $this->assertStringContainsString('دارایی‌های قیمت‌دار بدون تکمیل پرداخت امکان افزودن به سایت را ندارند', $controller);
        $this->assertStringContainsString('sha1(\'version|\' . $kind . \'|\' . $slug . \'|\' . $verStr)', $sync);

        $compiled = \Illuminate\Support\Facades\Blade::compileString($view);
        $this->assertStringNotContainsString('{{--', $compiled);
        $this->assertStringNotContainsString('--}}', $compiled);
        $this->assertStringNotContainsString('@if(', $compiled);
        $this->assertStringNotContainsString('@forelse(', $compiled);
        $this->assertStringNotContainsString('@php(', $compiled);
    }

    public function test_marketplace_index_handles_platform_failure_and_malformed_catalog_without_500(): void
    {
        $this->seedValidLicense();
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        config(['platform.api_url' => 'https://platform.test']);

        $platform = \Mockery::mock(\App\Services\PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andThrow(new \RuntimeException('connection timeout'));
        $platform->shouldReceive('canvasMarketplaceChanges')->andReturn([]);
        $this->app->instance(\App\Services\PlatformApiService::class, $platform);

        $resp = $this->actingAs($admin)->get(route('admin.canvas-marketplace.index'));
        $resp->assertOk();
        $resp->assertSee('ارتباط با سرور مارکت‌پلیس پلتفرم برقرار نشد');
    }

    public function test_marketplace_mirror_catalog_populates_changelog_for_all_asset_kinds_safely(): void
    {
        /** @var \App\Services\Canvas\CanvasAssetChangeSyncService $sync */
        $sync = app(\App\Services\Canvas\CanvasAssetChangeSyncService::class);

        $written = $sync->mirrorCatalog([
            'buttons' => [[
                'kind' => 'button_pack',
                'slug' => 'btn-test',
                'title' => 'دکمه تست',
                'versions_history' => [['version' => '1.0.0', 'changelog' => 'نسخه اولیه دکمه', 'is_current' => true]],
            ]],
            'headers' => [[
                'kind' => 'header',
                'slug' => 'hdr-test',
                'title' => 'هدر تست',
                'versions_history' => [['version' => '1.0.0', 'changelog' => 'نسخه اولیه هدر', 'is_current' => true]],
            ]],
            'footers' => [[
                'kind' => 'footer',
                'slug' => 'ftr-test',
                'title' => 'فوتر تست',
                'versions_history' => [['version' => '1.0.0', 'changelog' => 'نسخه اولیه فوتر', 'is_current' => true]],
            ]],
        ]);

        $this->assertSame(3, $written);
        $recent = $sync->recent(10);
        $this->assertGreaterThanOrEqual(3, $recent->count());

        // Re-mirroring same catalog must be idempotent and never throw
        $this->assertSame(0, $sync->mirrorCatalog([
            'buttons' => [[
                'kind' => 'button_pack',
                'slug' => 'btn-test',
                'title' => 'دکمه تست',
                'versions_history' => [['version' => '1.0.0', 'changelog' => 'نسخه اولیه دکمه', 'is_current' => true]],
            ]],
        ]));
    }
}
