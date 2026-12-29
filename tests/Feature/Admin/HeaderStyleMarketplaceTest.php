<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\ThemeInstanceRevision;
use App\Models\User;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\PlatformApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

class HeaderStyleMarketplaceTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\SeedsValidLicenseWithShop;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedValidLicense();
    }

    private function makeAdmin(): User
    {
        self::$seq++;

        return User::factory()->create([
            'mobile' => '0913' . str_pad((string) self::$seq, 7, '0', STR_PAD_LEFT),
            'is_admin' => true,
        ]);
    }

    private function seedDraftHeader(): void
    {
        Setting::set('active_canvas_theme_data', json_encode([
            'global_styles' => [],
            'theme_assets' => [],
            'pages' => ['home' => ['title' => 'خانه', 'slug' => 'home', 'blocks' => []]],
            'header_variants' => [[
                'key' => 'default',
                'label' => 'پیش‌فرض',
                'is_default' => true,
                'blocks' => [[
                    'id' => 'customer-header',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'default',
                        'logo_text' => 'فروشگاه مشتری',
                        'logo_url' => '/',
                        'nav_links' => [
                            ['label' => 'خانه', 'url' => '/'],
                            ['label' => 'محصولات', 'url' => '/shop'],
                        ],
                        'cta_text' => 'تماس با ما',
                        'cta_url' => '/contact',
                        'social_links' => [
                            ['network' => 'telegram', 'url' => 'https://t.me/customer', 'label' => 'تلگرام'],
                        ],
                    ],
                ]],
            ]],
            'footer_blocks' => [],
        ], JSON_UNESCAPED_UNICODE), 'theme');
    }

    /** @return array<string, mixed> */
    private function glassCatalog(): array
    {
        return [
            'headers' => [[
                'kind' => AssetRef::KIND_HEADER,
                'slug' => 'header-glass-nimbus',
                'title' => 'هدر شیشه‌ای مدرن',
                'category_label' => 'هدر',
                'access_type' => 'paid',
                'price' => 490000,
                'current_version' => '1.3.0',
                'is_granted' => false,
                'preview_image' => null,
                'blocks' => [[
                    'id' => 'catalog-glass',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'glass_nimbus',
                        '_preset_slug' => 'header-glass-nimbus',
                        'logo_text' => 'متن کاتالوگ',
                        'cta_text' => 'متن کاتالوگ',
                        'bg_color' => 'rgba(255, 255, 255, 0.52)',
                        'backdrop_blur' => 16,
                    ],
                ]],
            ]],
        ];
    }

    public function test_paid_header_preview_is_live_and_watermarked_before_grant(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn($this->glassCatalog());

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());

        $response = $this->actingAs($admin)->get(route('admin.canvas-marketplace.preview', [
            'kind' => 'header',
            'slug' => 'header-glass-nimbus',
            'device' => 'mobile',
            'theme' => 'dark',
        ]));

        $response->assertOk();
        $response->assertSee('tb-header-skin--glass-nimbus', false);
        $response->assertSee('tb-marketplace-preview-watermark', false);
        $response->assertSee('tb-marketplace-demo', false);
    }

    public function test_apply_header_style_is_forbidden_without_grant(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();
        $before = Setting::get('active_canvas_theme_data');

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldNotReceive('canvasMarketplaceAssets');

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-glass-nimbus',
        ]);

        $response->assertStatus(403);
        $this->assertSame($before, Setting::get('active_canvas_theme_data'));
    }

    public function test_granted_apply_preserves_content_and_records_a_restorable_snapshot(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn($this->glassCatalog());

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT])
        );

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-glass-nimbus',
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $draft = json_decode((string) Setting::get('canvas_draft_data'), true);
        $header = $draft['header_variants'][0]['blocks'][0];
        $this->assertSame('nav_header', $header['type']);
        $this->assertSame('glass_nimbus', $header['props']['header_skin']);
        $this->assertSame('header-glass-nimbus', $header['props']['_preset_slug']);
        $this->assertSame('فروشگاه مشتری', $header['props']['logo_text']);
        $this->assertSame('تماس با ما', $header['props']['cta_text']);
        $this->assertSame('/contact', $header['props']['cta_url']);
        $this->assertCount(2, $header['props']['nav_links']);
        $this->assertSame('telegram', $header['props']['social_links'][0]['network']);
        $this->assertSame(16, $header['props']['backdrop_blur']);

        $snapshot = ThemeInstanceRevision::query()
            ->where('type', ThemeInstanceRevision::TYPE_CUSTOMER_EDIT)
            ->get()
            ->first(fn (ThemeInstanceRevision $revision) => ($revision->metadata['draft_snapshot'] ?? false) === true);
        $this->assertNotNull($snapshot, 'Applying a style must record a restorable draft snapshot.');
    }

    public function test_style_pack_apply_preserves_content_and_sets_its_visual_controls(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn([
            'headers' => [[
                'kind' => AssetRef::KIND_HEADER,
                'slug' => 'header-mega-store',
                'title' => 'هدر فروشگاهی با مگامنو',
                'access_type' => 'free',
                'price' => 0,
                'current_version' => '1.0.0',
                'is_granted' => false,
                'blocks' => [[
                    'id' => 'mega-catalog',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'header-mega-store',
                        'mega_layout' => 'mega-columns',
                        'mega_bg' => '#111827',
                        'logo_text' => 'متن کاتالوگ',
                    ],
                ]],
            ]],
        ]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], ['header:header-mega-store'])
        );

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-mega-store',
        ]);

        $response->assertOk();
        $draft = json_decode((string) Setting::get('canvas_draft_data'), true);
        $props = $draft['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('header-mega-store', $props['header_skin']);
        $this->assertSame('mega-columns', $props['mega_layout']);
        $this->assertSame('#111827', $props['mega_bg']);
        $this->assertSame('فروشگاه مشتری', $props['logo_text']);
        $this->assertSame('تماس با ما', $props['cta_text']);
    }
    public function test_style_defaults_are_available_for_a_granted_skin(): void
    {
        $admin = $this->makeAdmin();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldNotReceive('canvasMarketplaceAssets');

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT])
        );

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.header-style-defaults'), [
            'style' => 'glass_nimbus',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('style', 'glass_nimbus')
            ->assertJsonPath('mode', 'fill');
        $this->assertArrayHasKey('backdrop_blur', $response->json('defaults'));
        $this->assertArrayNotHasKey('logo_text', $response->json('defaults'));
    }

    public function test_sanobar_defaults_are_overwrite_and_free_of_content_keys(): void
    {
        $admin = $this->makeAdmin();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldNotReceive('canvasMarketplaceAssets');

        $entitlements = $this->mock(AssetEntitlementClient::class);
        // Sanobar Net is gated behind `header:header-sanobar-net`.
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net']));

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.header-style-defaults'), [
            'style' => 'header-sanobar-net',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('style', 'header-sanobar-net')
            ->assertJsonPath('mode', 'overwrite')
            ->assertJsonPath('defaults.bg_color', '#FFFDF8')
            ->assertJsonPath('defaults.sanobar_blur', 16);
        $this->assertArrayNotHasKey('logo_text', $response->json('defaults'));
        $this->assertArrayNotHasKey('nav_links', $response->json('defaults'));
    }

    public function test_sanobar_apply_overwrites_its_visuals_but_preserves_customer_content(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        // A pre-existing header with its own colors and hidden actions:
        // adopting the complete Sanobar skin must replace exactly those.
        $draft = json_decode((string) Setting::get('active_canvas_theme_data'), true);
        $draft['header_variants'][0]['blocks'][0]['props']['bg_color'] = '#123456';
        $draft['header_variants'][0]['blocks'][0]['props']['show_search'] = false;
        Setting::set('canvas_draft_data', json_encode($draft, JSON_UNESCAPED_UNICODE), 'theme');

        $platform = $this->mock(PlatformApiService::class);
        // No preset row needed: the package defaults are authoritative.
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn(['headers' => []]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net']));

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-sanobar-net',
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $saved = json_decode((string) Setting::get('canvas_draft_data'), true);
        $props = $saved['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('header-sanobar-net', $props['header_skin']);
        $this->assertSame('header-sanobar-net', $props['_preset_slug']);
        $this->assertSame('#FFFDF8', $props['bg_color']);
        $this->assertTrue((bool) $props['show_search']);
        $this->assertSame(16, $props['sanobar_blur']);
        // Customer-authored content is never overwritten by a style apply.
        $this->assertSame('فروشگاه مشتری', $props['logo_text']);
        $this->assertSame('تماس با ما', $props['cta_text']);
        $this->assertCount(2, $props['nav_links']);
        $this->assertSame('telegram', $props['social_links'][0]['network']);
    }

    public function test_corporate_apply_preserves_starter_menu_by_default_and_exposes_content_defaults(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $starterNav = SharedHeaderSchema::defaultProps('nav_header')['nav_links'];
        $draft = json_decode((string) Setting::get('active_canvas_theme_data'), true);
        $draft['header_variants'][0]['blocks'][0]['props']['nav_links'] = $starterNav;
        Setting::set('canvas_draft_data', json_encode($draft, JSON_UNESCAPED_UNICODE), 'theme');

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn(['headers' => []]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());

        $defaults = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.header-style-defaults'), [
            'style' => 'header-corporate-v1',
            'target' => 'both',
        ]);
        $defaults->assertOk()
            ->assertJsonPath('style', 'corporate_v1')
            ->assertJsonPath('content_defaults.logo_text', 'پارس نوین')
            ->assertJsonPath('content_defaults.nav_links.1.label', 'خدمات');

        // Default Apply (no opt-in flag) is strictly Style-only: even starter nav_links stay untouched.
        $response = $this->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
        ]);
        $response->assertOk()->assertJsonPath('success', true);

        $saved = json_decode((string) Setting::get('canvas_draft_data'), true);
        $props = $saved['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('header-corporate-v1', $props['_preset_slug']);
        $this->assertSame('فروشگاه مشتری', $props['logo_text']);
        $this->assertSame('تماس با ما', $props['cta_text']);
        $this->assertSame($starterNav, $props['nav_links']);
    }

    public function test_corporate_apply_preserves_a_customer_authored_navigation_menu(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn(['headers' => []]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-corporate-v1',
        ]);
        $response->assertOk();

        $saved = json_decode((string) Setting::get('canvas_draft_data'), true);
        $props = $saved['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame([
            ['label' => 'خانه', 'url' => '/'],
            ['label' => 'محصولات', 'url' => '/shop'],
        ], $props['nav_links']);
    }

    public function test_apply_header_style_can_target_top_header_or_mobile_bottom_bar_independently(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        // Seed an existing custom MBB on the draft header
        $draftData = json_decode((string) Setting::get('active_canvas_theme_data'), true);
        $draftData['header_variants'][0]['blocks'][0]['props']['mobile_bottom_bar_enable'] = true;
        $draftData['header_variants'][0]['blocks'][0]['props']['mobile_bottom_bar_bg'] = '#123456';
        $draftData['header_variants'][0]['blocks'][0]['props']['mobile_bottom_bar_items'] = [
            ['label' => 'خانه مشتری', 'url' => '/', 'icon' => 'home'],
        ];
        Setting::set('canvas_draft_data', json_encode($draftData, JSON_UNESCAPED_UNICODE), 'theme');

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->twice()->andReturn($this->glassCatalog());

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT])
        );

        // 1) Apply only to top_header -> MBB stays intact
        $topResponse = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-glass-nimbus',
            'target' => 'top_header',
        ]);
        $topResponse->assertOk()->assertJsonPath('target', 'top_header');
        $afterTop = json_decode((string) Setting::get('canvas_draft_data'), true);
        $topProps = $afterTop['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('glass_nimbus', $topProps['header_skin']);
        $this->assertSame('#123456', $topProps['mobile_bottom_bar_bg']);
        $this->assertSame('خانه مشتری', $topProps['mobile_bottom_bar_items'][0]['label']);

        // 2) Apply only to mobile_bottom_bar -> preset has no MBB style, so MBB falls back to Base Style while top_header stays glass_nimbus
        $mbbResponse = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-header-style'), [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'header-glass-nimbus',
            'target' => 'mobile_bottom_bar',
        ]);
        $mbbResponse->assertOk()->assertJsonPath('target', 'mobile_bottom_bar');
        $afterMbb = json_decode((string) Setting::get('canvas_draft_data'), true);
        $mbbProps = $afterMbb['header_variants'][0]['blocks'][0]['props'];
        $this->assertSame('glass_nimbus', $mbbProps['header_skin']);
        $this->assertSame('', $mbbProps['mobile_bottom_bar_bg']);
        $this->assertSame(56, $mbbProps['mobile_bottom_bar_height']);
        $this->assertSame('خانه مشتری', $mbbProps['mobile_bottom_bar_items'][0]['label']);
    }

    public function test_region_style_apply_preserves_footer_content_and_full_fidelity_section_metadata(): void
    {
        $admin = $this->makeAdmin();
        $this->mock(PlatformApiService::class)->shouldNotReceive('canvasMarketplaceAssets');
        $this->mock(AssetEntitlementClient::class)
            ->shouldReceive('current')
            ->andReturn(SiteAssetEntitlements::none());

        $footer = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-region-style'), [
            'region' => 'footer',
            'region_style_key' => 'default',
            'region_style_target' => 'both',
            'props' => [
                'brand_name' => 'فروشگاه مشتری',
                'menu_source' => 'custom_links',
                'menu_id' => 42,
            ],
        ]);
        $footer->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('region', 'footer')
            ->assertJsonPath('props.brand_name', 'فروشگاه مشتری')
            ->assertJsonPath('props.menu_source', 'custom_links')
            ->assertJsonPath('props.menu_id', 42)
            ->assertJsonPath('props.footer_skin', 'default');

        $section = $this->postJson(route('admin.canvas-marketplace.apply-region-style'), [
            'region' => 'section',
            'style' => 'default',
            'props' => [
                'heading' => 'عنوان نوشته‌شده توسط مشتری',
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<section><h2>Offer</h2></section>',
                'custom_css' => ':root { --section-accent: #123456; }',
                'custom_js' => 'window.sectionReady = true;',
            ],
        ]);
        $section->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('region', 'section')
            ->assertJsonPath('props.heading', 'عنوان نوشته‌شده توسط مشتری')
            ->assertJsonPath('props.custom_render_mode', 'full_fidelity')
            ->assertJsonPath('props.custom_html', '<section><h2>Offer</h2></section>')
            ->assertJsonPath('props.custom_css', ':root { --section-accent: #123456; }')
            ->assertJsonPath('props.custom_js', 'window.sectionReady = true;')
            ->assertJsonPath('props.custom_css_vars.0.name', '--section-accent')
            ->assertJsonPath('props.custom_css_vars.0.value', '#123456');

        $legacyHeaderDefaults = $this->postJson(route('admin.canvas-marketplace.region-style-defaults'), [
            'header_style_key' => 'default',
            'header_style_target' => 'both',
        ]);
        $legacyHeaderDefaults->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('region', 'header')
            ->assertJsonPath('style', 'default');

        $corporateApply = $this->postJson(route('admin.canvas-marketplace.apply-region-style'), [
            'region' => 'header',
            'header_style_key' => 'header-corporate-v1',
            'header_style_target' => 'both',
            'props' => [
                'header_skin' => 'default',
                'logo_text' => 'نام برند مشتری',
                'nav_links' => SharedHeaderSchema::defaultProps('nav_header')['nav_links'],
            ],
        ]);
        $corporateApply->assertOk()
            ->assertJsonPath('props.header_skin', 'corporate_v1')
            ->assertJsonPath('props.logo_text', 'نام برند مشتری')
            ->assertJsonCount(count(SharedHeaderSchema::defaultProps('nav_header')['nav_links']), 'props.nav_links');
    }

    public function test_footer_style_pack_requires_a_grant_and_preserves_brand_and_menu_content(): void
    {
        $admin = $this->makeAdmin();
        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->once()->andReturn([
            'footers' => [[
                'slug' => 'footer-minimal',
                'blocks' => [[
                    'type' => 'nav_footer',
                    'props' => [
                        'brand_name' => 'Factory brand',
                        'menu_source' => 'factory_menu',
                        'minimal_background' => '#111827',
                        'columns' => 6,
                    ],
                ]],
            ]],
        ]);
        $this->mock(AssetEntitlementClient::class)
            ->shouldReceive('current')
            ->andReturn(SiteAssetEntitlements::make(null, [], ['footer:footer-minimal']));

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-marketplace.apply-region-style'), [
            'region' => 'footer',
            'style' => 'footer-minimal',
            'props' => [
                'brand_name' => 'فروشگاه خودم',
                'menu_source' => 'custom_links',
                'menu_id' => 9,
                'columns' => 2,
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('props.brand_name', 'فروشگاه خودم')
            ->assertJsonPath('props.menu_source', 'custom_links')
            ->assertJsonPath('props.menu_id', 9)
            ->assertJsonPath('props.columns', 2)
            ->assertJsonPath('props.minimal_background', '#111827');
    }

    public function test_granted_header_asset_appears_in_template_library_and_auto_applies_style(): void
    {
        $admin = $this->makeAdmin();
        $this->seedDraftHeader();

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('canvasMarketplaceAssets')->twice()->andReturn([
            'headers' => [[
                'slug' => 'header-corporate-v1',
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'description' => 'هدر شرکتی پارس نوین',
                'category_label' => 'ناوبری',
                'access_type' => 'free',
                'blocks' => [[
                    'id' => 'corp_1',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'corporate_v1',
                        'custom_render_mode' => 'canonical',
                        'logo_text' => 'پارس نوین',
                        'cta_text' => 'درخواست مشاوره رایگان',
                        'menu_align' => 'start',
                        'nav_links' => [
                            ['label' => 'خانه', 'url' => '/', 'has_mega' => false],
                            [
                                'label' => 'خدمات',
                                'url' => '#',
                                'has_mega' => true,
                                'mega_enabled' => true,
                                'mega_columns' => [[
                                    'title' => 'راهکارها',
                                    'items' => [['label' => 'اتوماسیون', 'url' => '#']],
                                ]],
                            ],
                        ],
                    ],
                ]],
            ]],
        ]);

        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], ['header:header-corporate-v1'])
        );

        $list = $this->actingAs($admin)->getJson(route('admin.theme-design.canvas.templates', [
            'type' => 'header',
            'search' => 'پارس نوین',
        ]));
        $list->assertOk();
        $ids = collect($list->json('templates'))->pluck('id')->all();
        $this->assertContains('remote:header:header-corporate-v1', $ids);

        $insert = $this->actingAs($admin)->postJson(route('admin.theme-design.canvas.insert-template'), [
            'template_id' => 'remote:header:header-corporate-v1',
        ]);
        $insert->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('zone', 'header');

        $props = $insert->json('blocks.0.props');
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('header-corporate-v1', $props['_preset_slug']);
        $this->assertSame('canonical', $props['custom_render_mode']);
        $this->assertSame('فروشگاه مشتری', $props['logo_text']);
        $this->assertSame('تماس با ما', $props['cta_text']);
        $this->assertSame('', $props['custom_css'] ?? '');
        $this->assertSame('خدمات', $props['nav_links'][1]['label']);
        $this->assertTrue($props['nav_links'][1]['has_mega']);
    }
}
