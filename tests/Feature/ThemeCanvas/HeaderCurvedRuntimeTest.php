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
}
