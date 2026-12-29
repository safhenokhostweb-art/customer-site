<?php

declare(strict_types=1);

namespace Tests\Feature\ThemeCanvas;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

final class HeaderStyleConfigHttpTest extends TestCase
{
    use RefreshDatabase, SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markSiteAsInstalled();
        config(['site.owner_site' => true, 'site.platform_site_id' => 701]);

        $themeData = [
            'name' => 'Isolated Test Theme',
            'slug' => 'isolated-style-config-test',
            'header_blocks' => [[
                'id' => 'hdr-cs-1',
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'corporate_v1',
                    'logo_text' => 'برند واقعی مشتری',
                    'cta_text' => 'شروع کنید',
                    'phone' => '021-12345678',
                    'nav_links' => [['label' => 'خانه', 'url' => '/']],
                    'style_config' => [
                        'panel' => ['accent_color' => '#0d3470'],
                    ],
                ],
            ]],
            'footer_blocks' => [],
            'pages' => [['key' => 'home', 'title' => 'خانه', 'blocks' => []]],
            'global_styles' => [],
        ];

        $json = json_encode($themeData, JSON_UNESCAPED_UNICODE);
        Setting::set('active_canvas_theme_data', $json, 'theme');
        Setting::set('canvas_draft_data', $json, 'theme');
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function currentDraftHeader(): array
    {
        $draft = json_decode((string) Setting::get('canvas_draft_data'), true);

        return $draft['header_blocks'][0];
    }

    private function currentActiveHeader(): array
    {
        $active = json_decode((string) Setting::get('active_canvas_theme_data'), true);

        return $active['header_blocks'][0];
    }

    public function test_valid_declared_style_config_saves_to_draft_without_modifying_active(): void
    {
        $header = $this->currentDraftHeader();
        $header['props']['style_config'] = ['panel' => ['accent_color' => '#1d4ed8']];

        $response = $this->actingAs($this->admin())->putJson(
            route('admin.theme-design.canvas-save-blocks'),
            ['page_key' => '__header__', 'blocks' => [$header]]
        );

        $response->assertOk()->assertJson(['success' => true]);

        // Draft updated and customer content preserved
        $savedDraft = $this->currentDraftHeader();
        $this->assertSame('#1d4ed8', $savedDraft['props']['style_config']['panel']['accent_color']);
        $this->assertSame('برند واقعی مشتری', $savedDraft['props']['logo_text']);
        $this->assertSame('شروع کنید', $savedDraft['props']['cta_text']);
        $this->assertSame('021-12345678', $savedDraft['props']['phone']);
        $this->assertSame('خانه', $savedDraft['props']['nav_links'][0]['label']);

        // Active theme data untouched
        $this->assertSame('#0d3470', $this->currentActiveHeader()['props']['style_config']['panel']['accent_color']);
    }

    public function test_invalid_style_config_returns_422_and_preserves_draft_and_active(): void
    {
        $admin = $this->admin();
        $invalidCases = [
            'undeclared path' => ['panel' => ['undeclared_leaf' => '#fff']],
            'content-owned key' => ['panel' => ['logo_text' => 'hacked']],
            'forbidden __proto__' => ['__proto__' => ['pollute' => 'yes']],
            'invalid value type' => ['panel' => ['accent_color' => ['array-not-allowed']]],
            'non-array style_config' => 'bad-string',
        ];

        foreach ($invalidCases as $label => $badStyleConfig) {
            $header = $this->currentDraftHeader();
            $header['props']['style_config'] = $badStyleConfig;

            $response = $this->actingAs($admin)->putJson(
                route('admin.theme-design.canvas-save-blocks'),
                [
                    'page_key' => '__header__',
                    'blocks' => [$header],
                    // Tampered metadata ignored by server
                    'allowed_paths' => ['style_config.panel.undeclared_leaf'],
                    'ownership' => ['style_config.panel.undeclared_leaf' => 'style_owned'],
                ]
            );

            $response->assertStatus(422, "Failed for case: {$label}");
            $response->assertJsonStructure(['success', 'error', 'style_config_errors']);

            // Both draft & active remain completely intact
            $this->assertSame('#0d3470', $this->currentDraftHeader()['props']['style_config']['panel']['accent_color']);
            $this->assertSame('#0d3470', $this->currentActiveHeader()['props']['style_config']['panel']['accent_color']);
            $this->assertSame('برند واقعی مشتری', $this->currentDraftHeader()['props']['logo_text']);
        }
    }
}
