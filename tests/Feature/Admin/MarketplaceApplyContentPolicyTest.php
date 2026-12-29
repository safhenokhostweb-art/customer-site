<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\PlatformApiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

final class MarketplaceApplyContentPolicyTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedValidLicense();
    }

    private function makeAdmin(): User
    {
        return User::factory()->create([
            'mobile' => '09130001122',
            'is_admin' => true,
        ]);
    }

    private function seedDraftProps(array $props): void
    {
        $theme = [
            'global_styles' => [],
            'theme_assets' => [],
            'pages' => [
                'home' => [
                    'title' => 'خانه تست',
                    'slug' => 'home',
                    'blocks' => [],
                ],
            ],
            'header_variants' => [[
                'key' => 'default',
                'label' => 'پیش‌فرض',
                'is_default' => true,
                'blocks' => [[
                    'id' => 'hdr-policy-1',
                    'type' => 'nav_header',
                    'props' => $props,
                ]],
            ]],
            'footer_blocks' => [],
        ];
        $encoded = json_encode($theme, JSON_UNESCAPED_UNICODE);
        Setting::set('active_canvas_theme_data', $encoded, 'theme');
        Setting::set('canvas_draft_data', $encoded, 'theme');
    }

    private function mockMarketplace(): void
    {
        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->andReturn(['headers' => []]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());
    }

    private function savedProps(): array
    {
        $saved = json_decode((string) Setting::get('canvas_draft_data'), true);

        return $saved['header_variants'][0]['blocks'][0]['props'] ?? [];
    }

    public function test_scenario_a_default_apply_without_parameter_is_style_only(): void
    {
        $admin = $this->makeAdmin();
        $this->mockMarketplace();
        $this->seedDraftProps([
            'header_skin' => 'modern',
            'logo_text' => 'شرکت تست الف',
            'topbar_phone' => '',
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $props = $this->savedProps();
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('شرکت تست الف', $props['logo_text']);
        $this->assertSame('', $props['topbar_phone']);
        $this->assertArrayNotHasKey('corporate_search_title', $props);
        $this->assertArrayNotHasKey('nav_links', $props);
    }

    public function test_scenario_b_explicit_false_preserves_all_content(): void
    {
        $admin = $this->makeAdmin();
        $this->mockMarketplace();
        $this->seedDraftProps([
            'header_skin' => 'modern',
            'logo_text' => 'برند من',
            'topbar_phone' => '',
            'nav_links' => [],
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
            'fill_empty_with_demo_content' => false,
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $props = $this->savedProps();
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('برند من', $props['logo_text']);
        $this->assertSame('', $props['topbar_phone']);
        $this->assertSame([], $props['nav_links']);
        $this->assertArrayNotHasKey('corporate_search_title', $props);
    }

    public function test_scenario_c_explicit_true_fills_only_missing_keys_and_preserves_existing(): void
    {
        $admin = $this->makeAdmin();
        $this->mockMarketplace();
        $this->seedDraftProps([
            'header_skin' => 'modern',
            'logo_text' => 'برند مشتری',
            'menu_source' => 'custom_links',
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
            'fill_empty_with_demo_content' => true,
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $props = $this->savedProps();
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('برند مشتری', $props['logo_text']);
        $this->assertArrayHasKey('topbar_phone', $props);
        $this->assertNotSame('', $props['topbar_phone']);
        $this->assertArrayHasKey('nav_links', $props);
        $this->assertIsArray($props['nav_links']);
        $this->assertNotEmpty($props['nav_links']);
    }

    public function test_scenario_d_intentional_empty_values_are_preserved_even_with_opt_in_true(): void
    {
        $admin = $this->makeAdmin();
        $this->mockMarketplace();
        $this->seedDraftProps([
            'header_skin' => 'modern',
            'topbar_phone' => '',
            'logo_tagline' => null,
            'nav_links' => [],
            'menu_source' => 'custom_links',
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
            'fill_empty_with_demo_content' => true,
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $props = $this->savedProps();
        $this->assertSame('', $props['topbar_phone']);
        $this->assertNull($props['logo_tagline']);
        $this->assertSame([], $props['nav_links']);
    }

    public function test_scenario_e_existing_starter_values_are_never_overwritten_even_with_opt_in_true(): void
    {
        $admin = $this->makeAdmin();
        $this->mockMarketplace();
        $starter = SharedHeaderSchema::defaultProps('nav_header');
        $this->seedDraftProps([
            'header_skin' => 'modern',
            'logo_text' => $starter['logo_text'],
            'nav_links' => $starter['nav_links'],
            'menu_source' => 'custom_links',
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
            'fill_empty_with_demo_content' => true,
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $props = $this->savedProps();
        $this->assertSame($starter['logo_text'], $props['logo_text']);
        $this->assertSame($starter['nav_links'], $props['nav_links']);
    }

    public function test_scenario_f_customer_custom_content_and_mega_menu_preserved_in_both_modes(): void
    {
        $customProps = [
            'header_skin' => 'modern',
            'logo_text' => 'شرکت آریا نوین',
            'brand_name' => 'آریا نوین',
            'logo_tagline' => 'تخصص ما اعتماد شماست',
            'phone' => '021-55443322',
            'topbar_phone' => '021-55443311',
            'cta_text' => 'مشاوره تخصصی',
            'cta_url' => '/consult',
            'cta2_text' => 'نمونه‌کارها',
            'cta2_url' => '/portfolio',
            'menu_source' => 'custom_links',
            'nav_links' => [
                [
                    'label' => 'راهکارها',
                    'url' => '/solutions',
                    'has_mega' => true,
                    'mega_columns' => [
                        [
                            'title' => 'سازمانی',
                            'links' => [
                                ['label' => 'ERP اختصاصی', 'url' => '/erp'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $admin = $this->makeAdmin();
        $this->mockMarketplace();

        foreach ([false, true] as $optIn) {
            $this->seedDraftProps($customProps);
            $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
                'asset_kind' => AssetRef::KIND_HEADER,
                'asset_key' => 'header-corporate-v1',
                'fill_empty_with_demo_content' => $optIn,
            ]);
            $response->assertOk()->assertJsonPath('success', true);

            $props = $this->savedProps();
            foreach (['logo_text', 'brand_name', 'logo_tagline', 'phone', 'topbar_phone', 'cta_text', 'cta_url', 'cta2_text', 'cta2_url', 'nav_links'] as $key) {
                $this->assertSame($customProps[$key], $props[$key], "Failed preserving {$key} with optIn=" . ($optIn ? 'true' : 'false'));
            }
        }
    }

    public function test_scenario_g_malformed_opt_in_values_are_rejected_with_422(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftProps(['header_skin' => 'modern', 'logo_text' => 'برند']);

        $malformed = [
            'string_true' => 'true',
            'string_false' => 'false',
            'int_one' => 1,
            'int_zero' => 0,
            'null_value' => null,
            'array_value' => [true],
            'object_value' => ['enabled' => true],
            'empty_string' => '',
        ];

        foreach ($malformed as $label => $badValue) {
            $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
                'asset_kind' => AssetRef::KIND_HEADER,
                'asset_key' => 'header-corporate-v1',
                'fill_empty_with_demo_content' => $badValue,
            ]);
            $response->assertStatus(422, "Expected 422 for malformed input: {$label}");
        }
    }
}
