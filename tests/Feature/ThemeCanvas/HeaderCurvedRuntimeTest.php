<?php

namespace Tests\Feature\ThemeCanvas;

use App\Models\ThemeInstanceRevision;
use App\Models\User;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\PlatformApiService;
use App\Services\ThemeBuilder\BlockRenderer;
use App\Services\ThemeCanvas\ThemeInstanceRevisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use Tests\TestCase;

class HeaderCurvedRuntimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        @touch(storage_path('installed.lock'));
        config(['site.owner_site' => true]);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    public function test_customer_renderer_renders_curved_header_with_grant_and_demotes_without_grant(): void
    {
        $props = SharedHeaderSchema::defaultProps('curved');
        $props['logo_text'] = 'تست مشتری';

        // Without grant → demoted to default, zero curved markup or variables
        $this->app->instance(SiteAssetEntitlements::class, SiteAssetEntitlements::none());
        $deniedHtml = (new BlockRenderer())->renderBlock([
            'type' => 'nav_header',
            'id' => 'cust_curved_denied',
            'props' => $props,
        ]);
        $deniedMarkup = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $deniedHtml);
        $this->assertStringNotContainsString('tb-header-skin--curved', $deniedMarkup);
        $this->assertStringNotContainsString('tb-hdr-curved-main', $deniedMarkup);
        $this->assertStringNotContainsString('--tb-curved-', $deniedMarkup);

        // With grant → full 3-row curved header
        $this->app->instance(
            SiteAssetEntitlements::class,
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])
        );
        $grantedHtml = (new BlockRenderer())->setContext(['current_url' => '/shop'])->renderBlock([
            'type' => 'nav_header',
            'id' => 'cust_curved_ok',
            'props' => $props,
        ]);
        $this->assertStringContainsString('tb-header-skin--curved', $grantedHtml);
        $this->assertStringContainsString('tb-curved-topbar', $grantedHtml);
        $this->assertStringContainsString('tb-hdr-curved-main', $grantedHtml);
        $this->assertStringContainsString('tb-hdr-curved-ribbon', $grantedHtml);
        $this->assertStringContainsString('ارسال روز', $grantedHtml);
        $this->assertStringContainsString('جستجو کردن...', $grantedHtml);
        $this->assertStringContainsString('ورود / ثبت نام', $grantedHtml);
    }

    public function test_customer_inspector_hides_curved_skin_and_fields_without_grant(): void
    {
        $definition = ['schema' => SharedHeaderSchema::schema()];

        $denied = InspectorFieldRegistry::normalizeDefinition($definition, SiteAssetEntitlements::none());
        $this->assertArrayNotHasKey('curved', $denied['schema']['header_skin']['options']);
        $this->assertArrayNotHasKey('curved_ribbon_bg', $denied['schema']);
        $this->assertArrayNotHasKey('curved_badge_text', $denied['schema']);

        $granted = InspectorFieldRegistry::normalizeDefinition(
            $definition,
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])
        );
        $this->assertArrayHasKey('curved', $granted['schema']['header_skin']['options']);
        $this->assertArrayHasKey('curved_ribbon_bg', $granted['schema']);
        $this->assertArrayHasKey('curved_badge_text', $granted['schema']);
    }

    public function test_canvas_templates_and_save_blocks_enforce_header_curved_grant(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        app(ThemeInstanceRevisionService::class)->record([
            'header_blocks' => [],
            'footer_blocks' => [],
            'header_variants' => [],
            'footer_variants' => [],
            'pages' => ['home' => ['slug' => 'home', 'title' => 'خانه', 'is_home' => true, 'blocks' => []]],
        ], ThemeInstanceRevision::TYPE_INSTALL, ['theme_identifier' => 'curved-test-' . uniqid()]);

        $catalog = [
            'headers' => [
                [
                    'kind' => 'header',
                    'slug' => HeaderSkinPolicy::CURVED_PRESET,
                    'title' => 'هدر منحنی',
                    'access_type' => 'paid',
                    'price' => 490000,
                    'current_version' => '1.3.0',
                    'is_granted' => false,
                    'blocks' => [
                        [
                            'id' => 'hdr_curved_1',
                            'type' => 'nav_header',
                            'props' => SharedHeaderSchema::defaultProps('curved'),
                        ],
                    ],
                ],
            ],
            'footers' => [],
            'sections' => [],
            'buttons' => [],
            'icons' => [],
        ];

        $mockPlatform = Mockery::mock(PlatformApiService::class);
        $mockPlatform->shouldReceive('canvasMarketplaceAssets')->andReturn($catalog);
        $this->app->instance(PlatformApiService::class, $mockPlatform);

        // 1. Without grant: template hidden, insert 403, save-blocks introducing curved 403
        $mockDenied = Mockery::mock(AssetEntitlementClient::class);
        $mockDenied->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());
        $this->app->instance(AssetEntitlementClient::class, $mockDenied);

        $listDenied = $this->actingAs($user)->getJson(route('admin.theme-design.canvas.templates', ['type' => 'header']));
        $listDenied->assertOk();
        $this->assertNotContains('remote:header:header-curved', array_column($listDenied->json('templates'), 'id'));

        $this->actingAs($user)->postJson(route('admin.theme-design.canvas.insert-template'), [
            'template_id' => 'remote:header:header-curved',
        ])->assertStatus(403);

        $this->actingAs($user)->putJson(route('admin.theme-design.canvas-save-blocks'), [
            'page_key' => '__header__',
            'blocks' => [
                [
                    'id' => 'cust_curved_try',
                    'type' => 'nav_header',
                    'props' => ['header_skin' => 'curved', 'logo_text' => 'تست'],
                    'children' => [],
                ],
            ],
        ])->assertStatus(403)->assertJsonPath('locked_skin', 'curved');

        // 2. With grant: template listed, insert 200, save-blocks 200
        $grantedEntitlements = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]);
        $mockGranted = Mockery::mock(AssetEntitlementClient::class);
        $mockGranted->shouldReceive('current')->andReturn($grantedEntitlements);
        $this->app->instance(AssetEntitlementClient::class, $mockGranted);

        $listGranted = $this->actingAs($user)->getJson(route('admin.theme-design.canvas.templates', ['type' => 'header']));
        $listGranted->assertOk();
        $this->assertContains('remote:header:header-curved', array_column($listGranted->json('templates'), 'id'));

        $insertGranted = $this->actingAs($user)->postJson(route('admin.theme-design.canvas.insert-template'), [
            'template_id' => 'remote:header:header-curved',
        ]);
        $insertGranted->assertOk()->assertJsonPath('blocks.0.props.header_skin', 'curved');

        $this->actingAs($user)->putJson(route('admin.theme-design.canvas-save-blocks'), [
            'page_key' => '__header__',
            'blocks' => [
                [
                    'id' => 'cust_curved_ok',
                    'type' => 'nav_header',
                    'props' => ['header_skin' => 'curved', 'logo_text' => 'تست'],
                    'children' => [],
                ],
            ],
        ])->assertOk()->assertJsonPath('success', true);
    }

    // ── ADR-091 follow-up: the curved skin is fed by the shared data model ──

    private function renderCurvedForCustomer(array $overrides = [], array $context = []): string
    {
        $props = array_merge(SharedHeaderSchema::defaultProps('curved'), $overrides);
        $this->app->instance(
            SiteAssetEntitlements::class,
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])
        );
        $renderer = new BlockRenderer();
        $renderer->setContext(array_replace(['current_url' => '/shop'], $context));

        return $renderer->renderBlock(['type' => 'nav_header', 'id' => 'cust_curved_part', 'props' => $props]);
    }

    private function markupOnly(string $html): string
    {
        return (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $html);
    }

    public function test_customer_curved_trigger_is_a_clean_svg_hidden_on_desktop(): void
    {
        $markup = $this->markupOnly($this->renderCurvedForCustomer(['burger_breakpoint' => 'tablet']));
        $visibleText = trim((string) preg_replace('/\s+/u', ' ', strip_tags($markup)));

        $this->assertStringNotContainsString('tablet', $visibleText);
        $this->assertStringNotContainsString('>tablet<', $markup);
        $this->assertStringContainsString('data-tb-burger="tablet"', $markup);
        $this->assertMatchesRegularExpression('/class="tb-nav-header-toggle[^"]*"[^>]*>\s*<svg/', $markup);

        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertMatchesRegularExpression(
            '/@media \(min-width: 1025px\)\s*\{[^}]*\.tb-header-skin--curved \.tb-nav-header-toggle[^}]*display: none !important;/s',
            $css
        );
    }

    public function test_customer_curved_parts_carry_inspector_sections_without_switching_tabs(): void
    {
        $markup = $this->markupOnly($this->renderCurvedForCustomer(['show_social_main' => true], ['editor_mode' => true]));

        foreach ([
            'topbar', 'menu', 'curved_main', 'curved_center', 'curved_wing_start', 'curved_wing_end',
            'curved_menu_start', 'curved_menu_end', 'curved_badge', 'search', 'login', 'cart', 'social', 'mobile',
        ] as $section) {
            $this->assertStringContainsString('data-inspector-section="' . $section . '"', $markup, $section);
            $this->assertStringContainsString('data-tb-focus-section="' . $section . '"', $markup, $section);
        }

        $this->assertStringContainsString('data-tb-target-style="curved_circle_bg_image"', $markup);
        $this->assertStringContainsString('data-tb-target-content="curved_badge_text"', $markup);
        $this->assertStringContainsString('data-tb-target-advanced="curved_hide_circle_on_scroll"', $markup);

        $public = $this->markupOnly($this->renderCurvedForCustomer());
        $this->assertStringContainsString('data-inspector-section="curved_center"', $public);
        $this->assertStringNotContainsString('data-tb-target-content=', $public);
    }

    public function test_customer_curved_search_topbar_and_social_follow_the_shared_schema(): void
    {
        $input = $this->markupOnly($this->renderCurvedForCustomer([
            'search_mode' => 'input',
            'search_placeholder' => 'جستجوی محصولات',
        ]));
        $this->assertStringContainsString('tb-hdr-curved-search-inline', $input);
        $this->assertStringContainsString('placeholder="جستجوی محصولات"', $input);

        $icon = $this->markupOnly($this->renderCurvedForCustomer([
            'search_mode' => 'icon',
            'search_placeholder' => 'جستجوی محصولات',
        ]));
        $this->assertStringContainsString('tb-nav-header-search-wrap--icon', $icon);
        $this->assertStringContainsString('tb-nav-header-search-popover', $icon);
        $this->assertStringNotContainsString('tb-hdr-curved-search-inline', $icon);

        $topbar = $this->markupOnly($this->renderCurvedForCustomer([
            'topbar_text' => 'ارسال رایگان برای خرید بالای ۵۰۰ هزار تومان',
            'topbar_end_text' => 'پشتیبانی ۲۴ ساعته',
            'topbar_phone' => '021-12345678',
            'topbar_email' => 'info@shop.test',
            'topbar_bg' => '#123456',
            'topbar_color' => '#FEDCBA',
            'topbar_height' => 96,
            'topbar_links' => [['label' => 'پیگیری سفارش', 'url' => '/track-order']],
        ]));
        foreach (['ارسال رایگان برای خرید بالای ۵۰۰ هزار تومان', 'پشتیبانی ۲۴ ساعته', '021-12345678', 'info@shop.test', 'پیگیری سفارش'] as $text) {
            $this->assertStringContainsString($text, $topbar);
        }
        $this->assertStringContainsString('background:#123456', $topbar);
        $this->assertStringContainsString('color:#FEDCBA', $topbar);
        $this->assertStringContainsString('--tb-curved-topbar-h:96px', $topbar);

        foreach (['both' => [true, true], 'topbar' => [true, false], 'main' => [false, true], 'none' => [false, false]] as $name => [$top, $main]) {
            $social = $this->markupOnly($this->renderCurvedForCustomer([
                'show_social_topbar' => $top,
                'show_social_main' => $main,
            ]));
            preg_match_all('/class="[^"]*\btb-curved-topbar-social\b/', $social, $topbarSocial);
            $this->assertSame($top ? 1 : 0, count($topbarSocial[0]), $name);
            $this->assertSame($main ? 1 : 0, substr_count($social, 'tb-nav-header-social-wrap'), $name);
        }
    }

    public function test_customer_curved_circle_image_overlay_and_logo_toggle(): void
    {
        $html = $this->renderCurvedForCustomer([
            'curved_circle_bg_image' => '/media/headers/circle-pattern.jpg',
            'curved_circle_overlay_color' => '#000000',
            'curved_circle_overlay_opacity' => 40,
            'curved_circle_show_logo' => false,
        ]);
        $this->assertStringContainsString('data-tb-curved-circle="image"', $html);
        $this->assertStringContainsString('data-tb-curved-logo="off"', $html);
        $this->assertStringContainsString('--tb-curved-circle-image:url("/media/headers/circle-pattern.jpg")', $html);
        $this->assertStringContainsString('--tb-curved-circle-overlay:rgba(0, 0, 0, 0.4)', $html);

        $plain = $this->renderCurvedForCustomer();
        $this->assertStringContainsString('data-tb-curved-circle="plain"', $plain);
        $this->assertStringNotContainsString('data-tb-curved-logo="off"', $plain);

        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertStringContainsString('background-size: cover, cover;', $css);
        $this->assertStringContainsString('background-position: center, center;', $css);
        $this->assertStringContainsString('background-repeat: no-repeat, no-repeat;', $css);
        $this->assertStringContainsString('border-radius: 50%;', $css);
        $this->assertStringContainsString('overflow: hidden;', $css);
        $this->assertStringContainsString('[data-tb-curved-logo="off"]', $css);
    }

    public function test_customer_block_registry_for_theme_filters_curved_skin_by_entitlements(): void
    {
        $none = SiteAssetEntitlements::none();
        $granted = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]);

        $registryNone = \App\Services\ThemeCanvas\BlockRegistry::forTheme(null, [], $none);
        $this->assertArrayNotHasKey('curved', $registryNone['nav_header']['schema']['header_skin']['options']);
        $this->assertArrayNotHasKey('option_grants', $registryNone['nav_header']['schema']['header_skin']);
        $this->assertArrayNotHasKey('curved_ribbon_bg', $registryNone['nav_header']['schema']);

        $registryGranted = \App\Services\ThemeCanvas\BlockRegistry::forTheme(null, [], $granted);
        $this->assertArrayHasKey('curved', $registryGranted['nav_header']['schema']['header_skin']['options']);
        $this->assertArrayHasKey('curved_ribbon_bg', $registryGranted['nav_header']['schema']);
    }
}
