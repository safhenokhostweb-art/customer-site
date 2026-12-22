<?php

namespace Tests\Feature\ThemeCanvas;

use App\Models\Setting;
use App\Models\User;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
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

    private function grantSanobar(): void
    {
        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(
            SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net'])
        );
    }

    public function test_incremental_render_reflects_edits_without_save(): void
    {
        $this->grantSanobar();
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

    public function test_unsaved_sanobar_render_keeps_link_owner_field_and_duration(): void
    {
        $this->grantSanobar();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $block = [
            'id' => 'sanobar-owner-test',
            'type' => 'nav_header',
            'props' => SharedHeaderSchema::fullDefaultProps('header-sanobar-net'),
        ];

        foreach ([437, 281] as $duration) {
            $block['props']['sanobar_transition_duration'] = $duration;

            $response = $this->postJson(
                route('admin.theme-design.canvas-render-block'),
                ['block' => $block]
            )->assertOk();

            $doc = new \DOMDocument();
            $doc->loadHTML(
                (string) $response->json('html'),
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
            $xpath = new \DOMXPath($doc);
            $link = $xpath->query(
                '//a[contains(concat(" ", normalize-space(@class), " "), " sn-nav__link ")]'
            )->item(0);

            self::assertInstanceOf(\DOMElement::class, $link, 'Missing menu link');
            self::assertSame('nav_links', $link->getAttribute('data-inspector-field'));
            self::assertSame('menu', $link->getAttribute('data-tb-inspector-target'));
            self::assertSame(
                $block['id'],
                $xpath->evaluate('string(ancestor::*[@data-tb-block-id][1]/@data-tb-block-id)', $link),
                'The visible link is not inside its own editable block'
            );

            $style = $xpath->evaluate(
                'string(ancestor::div[contains(concat(" ", normalize-space(@class), " "), " sn-root ")][1]/@style)',
                $link
            );
            self::assertMatchesRegularExpression(
                '/(?:^|;)\s*--sn-trans-dur\s*:\s*' . $duration . 'ms\s*(?:;|$)/',
                $style
            );
        }
    }

    public function test_unentitled_site_cannot_render_sanobar_header_or_css(): void
    {
        $entitlements = $this->mock(AssetEntitlementClient::class);
        $entitlements->shouldReceive('current')->andReturn(SiteAssetEntitlements::none());

        $admin = User::factory()->create(['is_admin' => true]);
        $block = [
            'id' => 'sanobar-denied',
            'type' => 'nav_header',
            'props' => SharedHeaderSchema::fullDefaultProps('header-sanobar-net'),
        ];

        $response = $this->actingAs($admin)->postJson(
            route('admin.theme-design.canvas-render-block'),
            ['block' => $block]
        )->assertOk();

        $html = (string) $response->json('html');
        self::assertStringNotContainsString('sn-root', $html);
        self::assertStringNotContainsString('data-sn-header-css', $html);
    }

    public function test_mobile_drawer_structure_and_fluid_mobile_header_css_are_present(): void
    {
        $this->grantSanobar();
        $admin = User::factory()->create(['is_admin' => true]);
        $block = [
            'id' => 'sanobar-mobile-test',
            'type' => 'nav_header',
            'props' => SharedHeaderSchema::fullDefaultProps('header-sanobar-net'),
        ];

        $response = $this->actingAs($admin)->postJson(
            route('admin.theme-design.canvas-render-block'),
            ['block' => $block]
        )->assertOk();

        $html = (string) $response->json('html');
        self::assertStringContainsString('max-width:420px', $html);
        self::assertStringContainsString('.sn-mobile__link{justify-content:flex-start;gap:10px', $html);
        self::assertStringContainsString('.sn-brand__name{display:flex;flex-direction:column;min-width:0;white-space:nowrap;line-height:1.2}', $html);
        self::assertStringContainsString('@media (min-width:1161px) and (max-width:1399.98px)', $html);

        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);

        $actions = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " sn-drawer__panel ")]//*[contains(concat(" ", normalize-space(@class), " "), " sn-drawer__actions ")]');
        self::assertSame(1, $actions->length, 'Drawer CTA bar must stay inside .sn-drawer__panel');

        $mobileLinks = $xpath->query('//nav[contains(concat(" ", normalize-space(@class), " "), " sn-mobile ")]//a[contains(concat(" ", normalize-space(@class), " "), " sn-mobile__link ")]');
        self::assertGreaterThan(0, $mobileLinks->length, 'Mobile links must stay inside nav.sn-mobile');
    }
}
