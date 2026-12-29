<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Canvas\HeaderStyleService;
use App\Services\ThemeCanvas\ThemeRuntimeDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleManifest;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderTemplateAdapterInterface;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\Styles\CorporateV1TemplateAdapter;
use Tests\TestCase;

final class CorporateV1PreviewAdapterTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedValidLicense();
        HeaderStyleRegistry::reset();
        PreviewSpyAdapter::$calls = 0;
        PreviewSpyAdapter::$lastVm = null;
    }

    protected function tearDown(): void
    {
        HeaderStyleRegistry::reset();
        PreviewSpyAdapter::$calls = 0;
        PreviewSpyAdapter::$lastVm = null;
        parent::tearDown();
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'mobile' => '09139990001',
            'is_admin' => true,
        ]);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_preview_corporate_v1_invokes_adapter_with_trusted_host_context(): void
    {
        $this->actingAsAdmin();

        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PreviewSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $beforeActive = DB::table('settings')->where('key', 'active_canvas_theme_data')->value('value');
        $beforeDraft = DB::table('settings')->where('key', 'canvas_draft_data')->value('value');

        $mockStyles = $this->partialMock(HeaderStyleService::class);
        $mockStyles->shouldReceive('catalogHeader')
            ->with('header-corporate-v1')
            ->andReturn([
                'kind' => 'header',
                'slug' => 'header-corporate-v1',
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'access_type' => 'free',
                'blocks' => [[
                    'id' => 'prev-corp-1',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'corporate_v1',
                        'logo_text' => 'پارس نوین',
                        'show_search' => true,
                        'show_cart' => true,
                        'show_account' => true,
                        'header_rows' => [
                            'row1' => ['topbar_msgs'],
                            'row2' => ['logo', 'menu', 'search', 'cart', 'account', 'burger'],
                            'row3' => [],
                        ],
                        // Spoofed props must never override trusted host context:
                        'is_logged_in' => false,
                        'search_action' => 'https://evil.example/search',
                    ],
                ]],
            ]);

        $response = $this->get('/admin/canvas-marketplace/preview?kind=header&slug=header-corporate-v1');
        $response->assertOk();
        $response->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, PreviewSpyAdapter::$calls);
        $this->assertInstanceOf(HeaderViewModel::class, PreviewSpyAdapter::$lastVm);

        $vm = PreviewSpyAdapter::$lastVm;
        $this->assertTrue((bool) $vm->runtime('is_logged_in', false));
        $this->assertSame('/search', $vm->runtime('search_action'));
        $this->assertSame('q', $vm->runtime('search_param'));
        $this->assertSame('/api/search/suggest', $vm->runtime('search_suggest'));
        $this->assertIsArray($vm->runtime('cart'));
        $this->assertSame('/shop/cart', $vm->runtime('cart')['page'] ?? null);
        $this->assertSame(0, $vm->runtime('cart')['count'] ?? null);

        $html = (string) $response->getContent();
        // Host Layout (layouts/canvas-theme.blade.php:621) is the sole owner of cart.js
        // in Marketplace Preview; final HTML must contain EXACTLY ONE cart.js script.
        $this->assertSame(1, substr_count($html, '<script data-tb-block-asset="cart">'));
        $this->assertStringContainsString('href="/account"', $html);
        $this->assertStringContainsString('action="/search"', $html);
        $this->assertStringNotContainsString('action="https://evil.example/search"', $html);

        // Zero DB writes to customer settings
        $this->assertSame($beforeActive, DB::table('settings')->where('key', 'active_canvas_theme_data')->value('value'));
        $this->assertSame($beforeDraft, DB::table('settings')->where('key', 'canvas_draft_data')->value('value'));
    }

    public function test_preview_corporate_v1_uses_real_registered_adapter_end_to_end(): void
    {
        $this->actingAsAdmin();

        // Real Registry, real Manifest, real CorporateV1TemplateAdapter — no spy override!
        HeaderStyleRegistry::reset();
        $manifest = HeaderStyleRegistry::get('corporate_v1');
        $this->assertNotNull($manifest);
        $this->assertSame(CorporateV1TemplateAdapter::class, $manifest->templateAdapter);

        $beforeActive = DB::table('settings')->where('key', 'active_canvas_theme_data')->value('value');
        $beforeDraft = DB::table('settings')->where('key', 'canvas_draft_data')->value('value');

        $mockStyles = $this->partialMock(HeaderStyleService::class);
        $mockStyles->shouldReceive('catalogHeader')
            ->with('header-corporate-v1')
            ->andReturn([
                'kind' => 'header',
                'slug' => 'header-corporate-v1',
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'access_type' => 'free',
                'blocks' => [[
                    'id' => 'real-prev-corp',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'corporate_v1',
                        'logo_text' => 'پارس نوین',
                        'show_search' => true,
                        'show_cart' => true,
                        'show_account' => true,
                        'header_rows' => [
                            'row1' => ['topbar_msgs'],
                            'row2' => ['logo', 'menu', 'search', 'cart', 'account', 'burger'],
                            'row3' => [],
                        ],
                        'nav_links' => [
                            ['label' => 'خانه', 'url' => '/', 'active' => true],
                            [
                                'label' => 'خدمات',
                                'url' => '/services',
                                'has_mega' => true,
                                'mega_columns' => [
                                    ['title' => 'بخش اول', 'links' => [['label' => 'مشاوره', 'url' => '/consulting']]],
                                ],
                            ],
                        ],
                        'is_logged_in' => false,
                        'search_action' => 'https://evil.example/search',
                    ],
                ]],
            ]);

        $response = $this->get('/admin/canvas-marketplace/preview?kind=header&slug=header-corporate-v1');
        $response->assertOk();
        $response->assertHeader('Cache-Control', 'no-store, private');

        $html = (string) $response->getContent();
        $this->assertStringContainsString('tb-corp-topbar', $html);
        $this->assertStringContainsString('tb-corp-mega', $html);
        $this->assertStringContainsString('action="/search"', $html);
        $this->assertStringNotContainsString('action="https://evil.example/search"', $html);
        $this->assertStringContainsString('href="/account"', $html);
        $this->assertStringContainsString('data-tb-cart-open', $html);
        $this->assertStringContainsString('href="/shop/cart"', $html);
        $this->assertSame(1, substr_count($html, '<script data-tb-block-asset="cart">'));

        // Zero DB writes
        $this->assertSame($beforeActive, DB::table('settings')->where('key', 'active_canvas_theme_data')->value('value'));
        $this->assertSame($beforeDraft, DB::table('settings')->where('key', 'canvas_draft_data')->value('value'));
    }

    public function test_theme_runtime_document_default_stays_legacy(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PreviewSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        /** @var ThemeRuntimeDocument $doc */
        $doc = app(ThemeRuntimeDocument::class);
        $doc->build(
            [
                'header_blocks' => [[
                    'id' => 'pub-corp-1',
                    'type' => 'nav_header',
                    'props' => [
                        'header_skin' => 'corporate_v1',
                        'logo_text' => 'Public Brand',
                    ],
                ]],
                'footer_blocks' => [],
                'global_styles' => [],
            ],
            [],
            'Public Page',
            'public-page',
            editorPreview: false,
            renderChrome: true,
        );

        $this->assertSame(0, PreviewSpyAdapter::$calls);
    }

    public function test_preview_non_corporate_style_stays_legacy(): void
    {
        $this->actingAsAdmin();

        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = PreviewSpyAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $mockStyles = $this->partialMock(HeaderStyleService::class);
        $mockStyles->shouldReceive('catalogHeader')
            ->with('header-modern-v1')
            ->andReturn([
                'kind' => 'header',
                'slug' => 'header-modern-v1',
                'title' => 'Modern Header',
                'access_type' => 'free',
                'blocks' => [[
                    'id' => 'prev-mod-1',
                    'type' => 'nav_header',
                    'props' => ['header_skin' => 'modern', 'logo_text' => 'Modern Brand'],
                ]],
            ]);

        $response = $this->get('/admin/canvas-marketplace/preview?kind=header&slug=header-modern-v1');
        $response->assertOk();
        $this->assertSame(0, PreviewSpyAdapter::$calls);
    }
}

final class PreviewSpyAdapter implements HeaderTemplateAdapterInterface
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
