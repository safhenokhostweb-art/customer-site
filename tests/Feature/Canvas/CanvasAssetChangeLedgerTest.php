<?php

namespace Tests\Feature\Canvas;

use App\Models\CanvasAssetChangeLog;
use App\Services\Canvas\CanvasAssetChangeSyncService;
use App\Services\PlatformApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * Phase 2 (Axis 2) — the tenant-side Canvas asset ledger.
 *
 * The customer changelog must show:
 *  - this site's own editor saves immediately (local Persian narration);
 *  - platform admin / theme-update rows mirrored from the dedicated feed,
 *    deduplicated by fingerprint;
 *  - the mirrored version ledger with `is_current`.
 */
class CanvasAssetChangeLedgerTest extends TestCase
{
    use RefreshDatabase;
    use SeedsValidLicenseWithShop;

    public function test_site_editor_save_is_recorded_locally_as_a_plain_persian_sentence(): void
    {
        /** @var CanvasAssetChangeSyncService $ledger */
        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $log = $ledger->recordSiteEdit(
            'header',
            '__header__',
            'هدر سایت',
            ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'قدیمی']]]],
            ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'جدید']]]],
            42,
        );

        $this->assertNotNull($log);
        $this->assertSame(CanvasAssetChangeLog::SOURCE_SITE_EDITOR, $log->source);
        $this->assertSame('header', $log->asset_kind);
        $this->assertSame('__header__', $log->asset_slug);
        $this->assertStringContainsString('قدیمی', $log->summary_fa);
        $this->assertStringContainsString('جدید', $log->summary_fa);
        $this->assertStringNotContainsString('{', $log->summary_fa);
        $this->assertNotEmpty($log->changes);
        $this->assertSame(42, $log->actor_id);

        $this->assertSame(1, $ledger->recent()->count());
    }

    public function test_identical_site_editor_save_records_nothing(): void
    {
        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);
        $snapshot = ['blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'ثابت']]]];

        $this->assertNull($ledger->recordSiteEdit('header', '__header__', 'هدر سایت', $snapshot, $snapshot));
        $this->assertSame(0, CanvasAssetChangeLog::query()->count());
    }

    public function test_platform_feed_is_mirrored_locally_and_deduplicated_by_fingerprint(): void
    {
        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('isConfigured')->andReturn(true);
        $platform->shouldReceive('canvasMarketplaceChanges')->twice()->andReturn([
            [
                'fingerprint' => 'fp-platform-1',
                'asset_kind' => 'header',
                'asset_slug' => 'luxury-header',
                'version_from' => '1.0.0',
                'version_to' => '1.0.1',
                'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                'summary_fa' => 'عنوان از «قدیم» به «جدید» تغییر کرد.',
                'changes' => [['path' => 'title', 'kind' => 'modified', 'old' => 'قدیم', 'new' => 'جدید']],
                'occurred_at' => '2026-12-02 10:30:00',
            ],
        ]);

        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $this->assertSame(1, $ledger->syncFromPlatform());
        $this->assertSame(0, $ledger->syncFromPlatform(), 'the same fingerprint must never duplicate');

        $this->assertSame(1, CanvasAssetChangeLog::query()->count());
        $row = CanvasAssetChangeLog::query()->sole();
        $this->assertSame('fp-platform-1', $row->fingerprint);
        $this->assertSame('1.0.0', $row->version_from);
        $this->assertSame('1.0.1', $row->version_to);
        $this->assertSame('عنوان از «قدیم» به «جدید» تغییر کرد.', $row->summary_fa);
    }

    public function test_catalog_mirror_keeps_versions_and_current_flag_in_sync(): void
    {
        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $written = $ledger->mirrorCatalog([
            'headers' => [[
                'kind' => 'header',
                'slug' => 'mirrored-header',
                'change_log' => [[
                    'fingerprint' => 'fp-catalog-1',
                    'asset_kind' => 'header',
                    'asset_slug' => 'mirrored-header',
                    'summary_fa' => 'تغییر از کاتالوگ',
                    'occurred_at' => '2026-12-01 09:00:00',
                ]],
                'versions_history' => [
                    ['version' => '1.0.0', 'changelog' => 'اول', 'is_current' => false, 'published_at' => '2026-11-01 09:00:00'],
                    ['version' => '1.0.1', 'changelog' => 'دوم', 'is_current' => true, 'published_at' => '2026-12-01 09:00:00'],
                ],
            ]],
        ]);

        $this->assertSame(1, $written);
        $this->assertSame(1, CanvasAssetChangeLog::query()->count());

        $versions = DB::table('canvas_asset_versions')
            ->where('asset_kind', 'header')
            ->where('asset_slug', 'mirrored-header')
            ->orderBy('version')
            ->get();

        $this->assertCount(2, $versions);
        $this->assertSame('1.0.1', $versions->firstWhere('is_current', 1)->version);
        $this->assertSame(0, (int) $versions->firstWhere('version', '1.0.0')->is_current);
    }

    public function test_unconfigured_platform_is_a_silent_no_op(): void
    {
        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('isConfigured')->andReturn(false);
        $platform->shouldReceive('canvasMarketplaceAssets')->andReturn([
            'buttons' => [],
            'icons' => [],
            'headers' => [],
            'footers' => [],
            'sections' => [],
            'motions' => [],
            'paid_templates' => [],
        ]);
        $platform->shouldReceive('paidTemplatesCatalog')->andReturn([]);
        $platform->shouldNotReceive('canvasMarketplaceChanges');

        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $this->assertSame(0, $ledger->syncFromPlatform());
        $this->assertSame(0, CanvasAssetChangeLog::query()->count());
    }

    public function test_dashboard_and_marketplace_render_real_persian_canvas_change_logs(): void
    {
        $this->seedValidLicense();
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);

        CanvasAssetChangeLog::create([
            'asset_kind' => 'header',
            'asset_slug' => 'modern-rtl-header',
            'version_from' => '1.0.0',
            'version_to' => '1.0.1',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'رنگ دکمه اصلی هدر تغییر کرد.',
            'fingerprint' => 'fp-ui-check-1',
            'occurred_at' => now(),
        ]);

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('isConfigured')->andReturn(false);
        $platform->shouldReceive('canvasMarketplaceAssets')->andReturn([
            'buttons' => [],
            'icons' => [],
            'headers' => [],
            'footers' => [],
            'sections' => [],
            'motions' => [],
            'paid_templates' => [],
        ]);
        $platform->shouldReceive('paidTemplatesCatalog')->andReturn([]);

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboard->assertStatus(200);
        $dashboard->assertSee('id="canvas-changelog-modal"', false);
        $dashboard->assertSee('رنگ دکمه اصلی هدر تغییر کرد.');
        $dashboard->assertSee('پنل مدیریت ساس');
        $dashboard->assertSee('v1.0.1');
        $dashboard->assertSee('تاریخچه تغییرات دارایی‌های Canvas');
        $dashboard->assertDontSee('امکانات جدید و تاریخچه بروزرسانی‌ها');
        $dashboard->assertDontSee('id="platform-updates-modal"', false);

        $marketplace = $this->actingAs($admin)->get(route('admin.canvas-marketplace.index'));
        $marketplace->assertStatus(200);
        $marketplace->assertSee('id="all-canvas-changes-modal"', false);
        $marketplace->assertSee('رنگ دکمه اصلی هدر تغییر کرد.');
        $marketplace->assertSee('پنل مدیریت ساس');
    }

    public function test_prune_old_logs_respects_keep_total_keep_days_and_preserves_newest_per_asset(): void
    {
        /** @var CanvasAssetChangeSyncService $ledger */
        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $oldOlder = CanvasAssetChangeLog::create([
            'asset_kind' => 'header',
            'asset_slug' => 'asset-a',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'قدیمی‌تر A',
            'fingerprint' => 'fp-a-1',
            'occurred_at' => now()->subDays(120),
        ]);

        $oldNewestA = CanvasAssetChangeLog::create([
            'asset_kind' => 'header',
            'asset_slug' => 'asset-a',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'جدیدترین A (ولی قدیمی)',
            'fingerprint' => 'fp-a-2',
            'occurred_at' => now()->subDays(100),
        ]);

        $oldOnlyB = CanvasAssetChangeLog::create([
            'asset_kind' => 'footer',
            'asset_slug' => 'asset-b',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'تنها رکورد B',
            'fingerprint' => 'fp-b-1',
            'occurred_at' => now()->subDays(110),
        ]);

        $oldC = CanvasAssetChangeLog::create([
            'asset_kind' => 'section',
            'asset_slug' => 'asset-c',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'قدیمی C',
            'fingerprint' => 'fp-c-1',
            'occurred_at' => now()->subDays(95),
        ]);

        $recentC1 = CanvasAssetChangeLog::create([
            'asset_kind' => 'section',
            'asset_slug' => 'asset-c',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'جدید C1',
            'fingerprint' => 'fp-c-2',
            'occurred_at' => now()->subDays(2),
        ]);

        $recentC2 = CanvasAssetChangeLog::create([
            'asset_kind' => 'section',
            'asset_slug' => 'asset-c',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'جدید C2',
            'fingerprint' => 'fp-c-3',
            'occurred_at' => now()->subDay(),
        ]);

        $deleted = $ledger->pruneOldLogs(keepTotal: 2, keepDays: 90);

        $this->assertSame(2, $deleted);
        $this->assertDatabaseMissing('canvas_asset_change_logs', ['id' => $oldOlder->id]);
        $this->assertDatabaseMissing('canvas_asset_change_logs', ['id' => $oldC->id]);

        // Newest 1 per asset_kind+asset_slug is preserved even when older than keepDays and beyond keepTotal.
        $this->assertDatabaseHas('canvas_asset_change_logs', ['id' => $oldNewestA->id]);
        $this->assertDatabaseHas('canvas_asset_change_logs', ['id' => $oldOnlyB->id]);

        // Newest keepTotal rows are preserved.
        $this->assertDatabaseHas('canvas_asset_change_logs', ['id' => $recentC1->id]);
        $this->assertDatabaseHas('canvas_asset_change_logs', ['id' => $recentC2->id]);
    }

    public function test_recent_and_grouped_queries_exclude_heavy_changes_column_and_have_occurred_id_index(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasIndex('canvas_asset_change_logs', 'canvas_asset_change_logs_occurred_id_idx'),
            'Expected composite (occurred_at, id) index on canvas_asset_change_logs.'
        );

        CanvasAssetChangeLog::create([
            'asset_kind' => 'header',
            'asset_slug' => 'heavy-header',
            'version_from' => '1.0.0',
            'version_to' => '1.0.1',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'changes' => [['path' => 'blocks.0.props.items', 'kind' => 'modified', 'old' => 'A', 'new' => 'B']],
            'summary_fa' => 'تغییر سبک بدون لود ستون سنگین',
            'fingerprint' => 'fp-lightweight-1',
            'occurred_at' => now(),
        ]);

        /** @var CanvasAssetChangeSyncService $ledger */
        $ledger = $this->app->make(CanvasAssetChangeSyncService::class);

        $recent = $ledger->recent(10);
        $this->assertCount(1, $recent);
        $this->assertArrayNotHasKey('changes', $recent->first()->getAttributes());
        $this->assertSame('تغییر سبک بدون لود ستون سنگین', $recent->first()->summary_fa);

        $grouped = $ledger->groupedByAsset(10);
        $this->assertArrayHasKey('header:heavy-header', $grouped);
        $this->assertArrayNotHasKey('changes', $grouped['header:heavy-header']->first()->getAttributes());
    }

    public function test_dashboard_banner_never_mixes_latest_canvas_change_with_platform_update_when_version_to_is_null(): void
    {
        $this->seedValidLicense();
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);

        $occurredAt = now()->subMinutes(5);
        CanvasAssetChangeLog::create([
            'asset_kind' => 'header',
            'asset_slug' => '__header__',
            'version_from' => null,
            'version_to' => null,
            'source' => CanvasAssetChangeLog::SOURCE_SITE_EDITOR,
            'summary_fa' => 'تغییر محلی هدر بدون شماره نسخه',
            'fingerprint' => 'fp-local-no-version-1',
            'occurred_at' => $occurredAt,
        ]);

        $updateService = $this->mock(\App\Services\UpdateCheckService::class);
        $updateService->shouldReceive('getUpdateHistory')->andReturn([
            'latest' => [
                'version' => 'v9.9.9',
                'title' => 'بروزرسانی فرضی پلتفرم',
                'shamsi_date' => '1405/01/01 10:00',
            ],
            'history' => [],
        ]);
        $updateService->shouldReceive('checkModuleUpdates')->andReturn([]);

        $platform = $this->mock(PlatformApiService::class);
        $platform->shouldReceive('isConfigured')->andReturn(false);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertStatus(200);
        $response->assertViewHas('bannerSummary', function (array $banner) use ($occurredAt): bool {
            return $banner['version'] === 'ویرایشگر سایت'
                && $banner['title'] === 'تغییر محلی هدر بدون شماره نسخه'
                && $banner['shamsi_date'] === \App\Helpers\Jalali::formatFa($occurredAt, 'Y/m/d H:i');
        });
        $response->assertDontSee('v9.9.9');
        $response->assertDontSee('بروزرسانی فرضی پلتفرم');
    }
}
