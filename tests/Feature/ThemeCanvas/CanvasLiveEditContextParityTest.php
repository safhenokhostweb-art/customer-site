<?php

namespace Tests\Feature\ThemeCanvas;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * Canvas live edit parity: the per-block update endpoint (what the editor
 * calls on every keystroke to update the iframe without saving) must render
 * with the same renderer context as the iframe's first render
 * (ThemeRuntimeDocument::build()). Otherwise a re-rendered nav_header /
 * nav_footer with nav_source=menu loses the real Menu, and the logo/site
 * name/locale/data bindings silently differ until save + refresh.
 */
class CanvasLiveEditContextParityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(storage_path('installed.lock'), '1');
        $this->seedValidLicense(['shop', 'menu']);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    /** @return array{0: User, 1: array<string, mixed>} */
    private function seedCanvas(): array
    {
        $page = Page::create(['title' => 'درباره ما', 'slug' => 'about-us', 'body' => '<p>x</p>', 'is_published' => true]);
        $footerPage = Page::create(['title' => 'تماس با ما', 'slug' => 'contact-us', 'body' => '<p>x</p>', 'is_published' => true]);

        $primary = Menu::create(['name' => 'منوی اصلی', 'location' => Menu::LOCATION_PRIMARY, 'site_id' => null]);
        MenuItem::create([
            'menu_id' => $primary->id, 'title' => 'درباره ما',
            'type' => MenuItem::TYPE_INTERNAL_PAGE, 'reference_id' => $page->id, 'order' => 0,
        ]);
        $footer = Menu::create(['name' => 'منوی فوتر', 'location' => Menu::LOCATION_FOOTER, 'site_id' => null]);
        MenuItem::create([
            'menu_id' => $footer->id, 'title' => 'تماس با ما',
            'type' => MenuItem::TYPE_INTERNAL_PAGE, 'reference_id' => $footerPage->id, 'order' => 0,
        ]);

        $header = ['id' => 'hdr-live', 'type' => 'nav_header', 'props' => [
            'logo_text' => 'برند نخست', 'nav_source' => 'menu',
            'nav_links' => [['label' => 'لینک قدیمی هدر', 'url' => '/old-header-link']],
        ]];
        $footerBlock = ['id' => 'ftr-live', 'type' => 'nav_footer', 'props' => [
            'nav_source' => 'menu',
            'columns' => [['title' => 'ستون قدیمی', 'links' => [['label' => 'لینک قدیمی فوتر', 'url' => '/old-footer-link']]]],
        ]];
        $theme = [
            'name' => 'Parity Theme', 'slug' => 'parity-theme',
            'header_blocks' => [$header],
            'footer_blocks' => [$footerBlock],
            'pages' => [['key' => 'home', 'title' => 'Home', 'blocks' => [
                ['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'خانه']],
            ]]],
            'global_styles' => [],
        ];
        Setting::set('active_canvas_theme_data', json_encode($theme, JSON_UNESCAPED_UNICODE), 'theme');
        Setting::set('active_canvas_theme_name', 'Parity Theme', 'theme');

        return [User::factory()->create(['is_admin' => true]), ['header' => $header, 'footer' => $footerBlock]];
    }

    public function test_live_block_update_keeps_real_menu_logo_like_the_first_preview_render(): void
    {
        [$admin, $blocks] = $this->seedCanvas();

        // The iframe's first render: the real Menu drives the header and footer.
        $preview = $this->actingAs($admin)
            ->get(route('admin.theme-design.canvas-live-preview', ['page' => 'home']))
            ->assertOk();
        $preview->assertSee(route('page.show', 'about-us'), false);
        $preview->assertSee(route('page.show', 'contact-us'), false);
        $preview->assertDontSee('لینک قدیمی هدر');
        $preview->assertDontSee('لینک قدیمی فوتر');

        // A live edit of the header (no save): same menu, edited logo text.
        $editedHeader = $blocks['header'];
        $editedHeader['props']['logo_text'] = 'برند ویرایش‌شده';
        $headerHtml = (string) $this->actingAs($admin)
            ->postJson(route('admin.theme-design.canvas-render-block'), ['block' => $editedHeader])
            ->assertOk()
            ->json('html');
        self::assertStringContainsString('برند ویرایش‌شده', $headerHtml);
        self::assertStringContainsString(route('page.show', 'about-us'), $headerHtml, 'the live edit must keep the real primary Menu');
        self::assertStringNotContainsString('لینک قدیمی هدر', $headerHtml);
        self::assertStringContainsString('data-tb-block-id="hdr-live"', $headerHtml);

        // A live edit of the footer: the real footer Menu stays too.
        $footerHtml = (string) $this->actingAs($admin)
            ->postJson(route('admin.theme-design.canvas-render-block'), ['block' => $blocks['footer']])
            ->assertOk()
            ->json('html');
        self::assertStringContainsString(route('page.show', 'contact-us'), $footerHtml, 'the live edit must keep the real footer Menu');
        self::assertStringNotContainsString('لینک قدیمی فوتر', $footerHtml);
        self::assertStringContainsString('data-tb-block-id="ftr-live"', $footerHtml);
    }

    public function test_live_block_update_runs_in_editor_mode_and_exposes_editor_hooks(): void
    {
        [$admin, $blocks] = $this->seedCanvas();

        $html = (string) $this->actingAs($admin)
            ->postJson(route('admin.theme-design.canvas-render-block'), ['block' => $blocks['header']])
            ->assertOk()
            ->json('html');

        self::assertStringContainsString('data-tb-block-id="hdr-live"', $html);
        self::assertStringContainsString('data-tb-block-type="nav_header"', $html);
        // Editor mode on the host renderer: no public-runtime props payload.
        self::assertStringNotContainsString('data-tb-block-props=', $html);
    }
}
