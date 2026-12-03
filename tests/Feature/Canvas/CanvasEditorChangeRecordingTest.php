<?php

namespace Tests\Feature\Canvas;

use App\Models\CanvasAssetChangeLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * Phase 2 (Axis 2) — a save in the tenant Canvas editor is a real change and
 * must appear in the asset changelog immediately, narrated in Persian and
 * attributed to the site editor (not the platform admin).
 */
class CanvasEditorChangeRecordingTest extends TestCase
{
    use RefreshDatabase;
    use SeedsValidLicenseWithShop;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedValidLicense();
    }

    private function admin(): User
    {
        self::$seq++;

        return User::factory()->create([
            'mobile' => '0912' . str_pad((string) self::$seq, 7, '0', STR_PAD_LEFT),
            'is_admin' => true,
        ]);
    }

    private function seedDraft(array $themeData): void
    {
        Setting::set('canvas_draft_data', json_encode($themeData, JSON_UNESCAPED_UNICODE), 'theme');
    }

    public function test_header_save_is_recorded_as_a_site_editor_change(): void
    {
        $admin = $this->admin();

        $this->seedDraft([
            'header_blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'قدیمی', 'level' => 1]]],
            'footer_blocks' => [],
            'pages' => [],
            'global_styles' => [],
        ]);

        $response = $this->actingAs($admin)->putJson(route('admin.theme-design.canvas-save-blocks'), [
            'page_key' => '__header__',
            'blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'جدید', 'level' => 1]]],
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $log = CanvasAssetChangeLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(CanvasAssetChangeLog::SOURCE_SITE_EDITOR, $log->source);
        $this->assertSame('header', $log->asset_kind);
        $this->assertSame('__header__', $log->asset_slug);
        $this->assertStringContainsString('قدیمی', $log->summary_fa);
        $this->assertStringContainsString('جدید', $log->summary_fa);
        $this->assertStringNotContainsString('{', $log->summary_fa);
    }

    public function test_identical_header_save_is_not_recorded_again(): void
    {
        $admin = $this->admin();

        $this->seedDraft([
            'header_blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'ثابت', 'level' => 1]]],
            'footer_blocks' => [],
            'pages' => [],
            'global_styles' => [],
        ]);

        $payload = [
            'page_key' => '__header__',
            'blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'ثابت', 'level' => 1]]],
        ];

        $this->actingAs($admin)->putJson(route('admin.theme-design.canvas-save-blocks'), $payload)->assertOk();
        $this->actingAs($admin)->putJson(route('admin.theme-design.canvas-save-blocks'), $payload)->assertOk();

        $this->assertSame(0, CanvasAssetChangeLog::query()->count());
    }

    public function test_global_styles_save_is_recorded_as_a_site_editor_change(): void
    {
        $admin = $this->admin();

        $this->seedDraft([
            'header_blocks' => [],
            'footer_blocks' => [],
            'pages' => [],
            'global_styles' => ['primary_color' => '#111111'],
        ]);

        $response = $this->actingAs($admin)->putJson(route('admin.theme-design.canvas-global-styles'), [
            'primary_color' => '#222222',
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $log = CanvasAssetChangeLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('theme', $log->asset_kind);
        $this->assertSame('global_styles', $log->asset_slug);
        $this->assertSame(CanvasAssetChangeLog::SOURCE_SITE_EDITOR, $log->source);
        $this->assertStringContainsString('#111111', $log->summary_fa);
        $this->assertStringContainsString('#222222', $log->summary_fa);
    }
}
