<?php

declare(strict_types=1);

namespace Tests\Feature\ThemeCanvas;

use App\Models\Setting;
use App\Models\User;
use App\Services\ThemeCanvas\HostRuntimeContextBuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleManifest;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderTemplateAdapterInterface;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\Styles\CorporateV1TemplateAdapter;
use Tests\TestCase;

final class HostRuntimeContextAndPublicFlagTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedValidLicense();
        HeaderStyleRegistry::reset();
        PublicSpyAdapter::$calls = 0;
        PublicSpyAdapter::$lastVm = null;
        config(['theme_runtime.corporate_v1_public_adapter' => false]);
        Cache::forget('canvas_theme_data');
    }

    protected function tearDown(): void
    {
        HeaderStyleRegistry::reset();
        PublicSpyAdapter::$calls = 0;
        PublicSpyAdapter::$lastVm = null;
        config(['theme_runtime.corporate_v1_public_adapter' => false]);
        Cache::forget('canvas_theme_data');
        parent::tearDown();
    }

    private function seedPublicTheme(string $skin, array $extraProps = []): void
    {
        $theme = [
            'global_styles' => [],
            'theme_assets' => [],
            'pages' => [
                'home' => [
                    'title' => 'خانه تست',
                    'slug' => 'home',
                    'blocks' => [
                        ['id' => 'home-txt-1', 'type' => 'text', 'props' => ['content' => '<p>Home</p>']],
                    ],
                ],
            ],
            'header_blocks' => [[
                'id' => 'pub-flag-hdr',
                'type' => 'nav_header',
                'props' => array_replace([
                    'header_skin' => $skin,
                    'logo_text' => 'پارس نوین تست',
                    'show_search' => true,
                    'show_cart' => true,
                    'show_account' => true,
                    'header_rows' => [
                        'row1' => ['topbar_msgs'],
                        'row2' => ['logo', 'menu', 'search', 'cart', 'account', 'burger'],
                        'row3' => [],
                    ],
                ], $extraProps),
            ]],
            'footer_blocks' => [],
        ];
        Setting::set('active_canvas_theme_data', json_encode($theme, JSON_UNESCAPED_UNICODE), 'theme');
        Cache::forget('canvas_theme_data');
    }

    public function test_builder_returns_trusted_guest_and_auth_context_and_locale_digits(): void
    {
        $builder = app(HostRuntimeContextBuilder::class);

        app()->setLocale('fa');
        $guestCtx = $builder->build(cartAssetsHostOwned: true, cartCount: 0);
        $this->assertFalse($guestCtx['is_logged_in']);
        $this->assertSame('/search', $guestCtx['search_action']);
        $this->assertSame('q', $guestCtx['search_param']);
        $this->assertSame('/api/search/suggest', $guestCtx['search_suggest']);
        $this->assertSame('/shop/cart', $guestCtx['site_endpoints']['cart']['page'] ?? null);
        $this->assertTrue($guestCtx['cart_assets_host_owned']);
        $this->assertNull($guestCtx['digits']);

        $user = User::factory()->create(['mobile' => '09137776655', 'is_admin' => false]);
        $this->actingAs($user);
        app()->setLocale('en');
        $authCtx = $builder->build(cartAssetsHostOwned: false, cartCount: 3);
        $this->assertTrue($authCtx['is_logged_in']);
        $this->assertFalse($authCtx['cart_assets_host_owned']);
        $this->assertSame(3, $authCtx['site_endpoints']['cart']['count'] ?? null);
        $this->assertSame('latin', $authCtx['digits']);
    }

    public function test_feature_flag_defaults_to_off(): void
    {
        $cfg = require base_path('config/theme_runtime.php');
        $this->assertFalse($cfg['corporate_v1_public_adapter']);
    }

    public function test_public_render_with_flag_off_stays_legacy_even_with_spoofed_props_or_query(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PublicSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $this->seedPublicTheme('corporate_v1', [
            'corporate_v1_public_adapter' => true,
            'use_header_template_adapter' => true,
        ]);

        $response = $this->get('/?corporate_v1_public_adapter=1&use_adapter=1');
        $response->assertOk();
        $this->assertSame(0, PublicSpyAdapter::$calls);
    }

    public function test_public_render_with_flag_on_uses_adapter_for_corporate_v1_and_dedupes_cart_script(): void
    {
        config(['theme_runtime.corporate_v1_public_adapter' => true]);

        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PublicSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $this->seedPublicTheme('corporate_v1', [
            'is_logged_in' => true, // spoofed: host is guest!
            'search_action' => 'https://evil.example/search',
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $this->assertSame(1, PublicSpyAdapter::$calls);
        $this->assertInstanceOf(HeaderViewModel::class, PublicSpyAdapter::$lastVm);
        $this->assertFalse((bool) PublicSpyAdapter::$lastVm->runtime('is_logged_in', true));
        $this->assertSame('/search', PublicSpyAdapter::$lastVm->runtime('search_action'));
        $this->assertSame('/api/search/suggest', PublicSpyAdapter::$lastVm->runtime('search_suggest'));
        $this->assertSame('/shop/cart', PublicSpyAdapter::$lastVm->runtime('cart')['page'] ?? null);

        $html = (string) $response->getContent();
        $this->assertSame(1, substr_count($html, '<script data-tb-block-asset="cart">'));
        $this->assertStringContainsString('href="/auth"', $html);
        $this->assertStringNotContainsString('action="https://evil.example/search"', $html);
    }

    public function test_public_render_with_flag_on_keeps_non_corporate_skin_legacy(): void
    {
        config(['theme_runtime.corporate_v1_public_adapter' => true]);

        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PublicSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $this->seedPublicTheme('modern');

        $response = $this->get('/');
        $response->assertOk();
        $this->assertSame(0, PublicSpyAdapter::$calls);
    }
}

final class PublicSpyAdapter implements HeaderTemplateAdapterInterface
{
    public static int $calls = 0;

    public static ?HeaderViewModel $lastVm = null;

    public function render(HeaderViewModel $viewModel): string
    {
        self::$calls++;
        self::$lastVm = $viewModel;

        return (new CorporateV1TemplateAdapter())->render($viewModel);
    }

    public function supportedCapabilities(): array
    {
        return (new CorporateV1TemplateAdapter())->supportedCapabilities();
    }
}
