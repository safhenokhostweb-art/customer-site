<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

class PaidTemplatesCatalogTest extends TestCase
{
    use RefreshDatabase, SeedsValidLicenseWithShop;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $license = $this->seedValidLicense(['shop', 'blog']);
        $license->forceFill(['license_key' => 'TEST-KEY-PAID-CATALOG'])->save();
        config([
            'site.platform_url' => 'https://platform.test',
            'platform.api_url' => 'https://platform.test',
        ]);
        Cache::forget(AssetEntitlementClient::CACHE_KEY);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    public function test_ungranted_paid_template_shows_preview_and_price_but_cannot_be_applied(): void
    {
        $paidCatalog = [
            [
                'kind' => 'header',
                'slug' => 'paid-header-pro',
                'title' => 'هدر حرفه‌ای شیشه‌ای',
                'description' => 'توضیح کامل قالب پولی',
                'category_label' => 'هدر',
                'preview_image' => 'https://platform.test/previews/paid-header-pro.png',
                'demo_url' => 'https://platform.test/demo/paid-header-pro',
                'access_type' => 'paid',
                'price' => 450000,
                'discount_price' => 350000,
                'current_version' => '1.0.0',
                'is_granted' => false,
            ],
        ];

        $entitlements = json_decode(json_encode(SiteAssetEntitlements::make(null, [], [])->toPayload()), true);

        Http::fake([
            'platform.test/api/asset-entitlements*' => Http::response(['available' => true] + $entitlements, 200),
            'platform.test/api/canvas-marketplace/paid-templates*' => Http::response([
                'success' => true,
                'templates' => $paidCatalog,
            ], 200),
            'platform.test/api/canvas-marketplace*' => Http::response([
                'success' => true,
                'catalog' => [
                    'buttons' => [],
                    'icons' => [],
                    'headers' => $paidCatalog,
                    'footers' => [],
                    'sections' => [],
                    'motions' => [],
                    'paid_templates' => $paidCatalog,
                ],
            ], 200),
            'platform.test/api/theme-marketplace*' => Http::response([
                'success' => true,
                'themes' => [],
            ], 200),
        ]);

        // Canvas marketplace paid-templates tab shows item + price + locked disabled apply + purchase CTA
        $canvasRes = $this->actingAs($this->admin)->get(route('admin.canvas-marketplace.index', ['tab' => 'paid-templates']));
        $canvasRes->assertOk();
        $canvasRes->assertSee('هدر حرفه‌ای شیشه‌ای');
        $canvasRes->assertSee('350,000');
        $canvasRes->assertSee('خرید / درخواست فعال‌سازی');
        $canvasRes->assertSee('قفل — نیازمند خرید');

        // Theme marketplace also renders the paid templates catalog
        $themeRes = $this->actingAs($this->admin)->get(route('admin.theme-marketplace.index'));
        $themeRes->assertOk();
        $themeRes->assertSee('کاتالوگ قالب‌ها و سکشن‌های پولی');
        $themeRes->assertSee('هدر حرفه‌ای شیشه‌ای');
        $themeRes->assertSee('خرید / درخواست فعال‌سازی');

        // Backend hard-blocks applying ungranted paid template with HTTP 403
        $this->actingAs($this->admin)->postJson(route('admin.canvas-marketplace.apply-template'), [
            'asset_kind' => 'header',
            'asset_key' => 'paid-header-pro',
        ])->assertStatus(403)->assertJsonPath('success', false);
    }

    public function test_granted_paid_template_unlocks_apply_endpoint_and_ui(): void
    {
        $paidCatalog = [
            [
                'kind' => 'section',
                'slug' => 'paid-hero-vip',
                'title' => 'هیرو ویژه فروشگاهی',
                'description' => 'هیرو اختصاصی پولی',
                'category_label' => 'سکشن',
                'preview_image' => 'https://platform.test/previews/paid-hero-vip.png',
                'access_type' => 'paid',
                'price' => 250000,
                'discount_price' => null,
                'current_version' => '1.0.0',
                'is_granted' => true,
            ],
        ];

        $entitlements = json_decode(json_encode(
            SiteAssetEntitlements::make(null, [], ['section:paid-hero-vip'])->toPayload()
        ), true);

        Http::fake([
            'platform.test/api/asset-entitlements*' => Http::response(['available' => true] + $entitlements, 200),
            'platform.test/api/canvas-marketplace/paid-templates*' => Http::response([
                'success' => true,
                'templates' => $paidCatalog,
            ], 200),
            'platform.test/api/canvas-marketplace*' => Http::response([
                'success' => true,
                'catalog' => [
                    'buttons' => [],
                    'icons' => [],
                    'headers' => [],
                    'footers' => [],
                    'sections' => $paidCatalog,
                    'motions' => [],
                    'paid_templates' => $paidCatalog,
                ],
            ], 200),
            'platform.test/api/theme-marketplace*' => Http::response([
                'success' => true,
                'themes' => [],
            ], 200),
        ]);

        $canvasRes = $this->actingAs($this->admin)->get(route('admin.canvas-marketplace.index', ['tab' => 'paid-templates']));
        $canvasRes->assertOk();
        $canvasRes->assertSee('هیرو ویژه فروشگاهی');
        $canvasRes->assertSee('اعمال / استفاده از قالب');
        $canvasRes->assertDontSee('قفل — نیازمند خرید');

        $this->actingAs($this->admin)->postJson(route('admin.canvas-marketplace.apply-template'), [
            'asset_kind' => 'section',
            'asset_key' => 'paid-hero-vip',
        ])->assertOk()->assertJsonPath('success', true);
    }
}
