<?php

namespace App\Services\Canvas;

use App\Models\CanvasAssetChangeLog;
use App\Services\PlatformApiService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Canvas\AssetChangeDiff;
use SaaSPlatform\ThemeRuntime\Canvas\PersianChangeNarrator;

/**
 * Phase 2 (Axis 2) — the tenant-side Canvas asset change ledger.
 *
 * Two sources feed the same local table:
 *  1. the platform (admin asset edits + theme updates), pulled from
 *     `/api/canvas-marketplace/changes` and mirrored by `fingerprint`;
 *  2. this site's own Canvas editor, recorded locally the moment a save
 *     happens, so a site edit shows up in the changelog with no network
 *     round-trip at all.
 *
 * Both paths use the shared theme-runtime diff engine + Persian narrator, so
 * the sentences a customer reads are identical no matter where the change
 * came from.
 */
class CanvasAssetChangeSyncService
{
    /**
     * Columns needed for UI display & grouping, excluding the heavy `changes`
     * JSON payload so MySQL `ORDER BY occurred_at DESC, id DESC` never hits
     * `1038 Out of sort memory`.
     *
     * @var array<int, string>
     */
    private const DISPLAY_COLUMNS = [
        'id',
        'asset_kind',
        'asset_slug',
        'version_from',
        'version_to',
        'source',
        'summary_fa',
        'fingerprint',
        'occurred_at',
    ];

    public function __construct(
        private readonly PlatformApiService $platform,
        private readonly AssetChangeDiff $differ,
        private readonly PersianChangeNarrator $narrator,
    ) {}

    /**
     * Pulls the platform feed into the local ledger. Never throws: a
     * platform outage must not break the dashboard, and the previously
     * mirrored rows stay readable.
     */
    public function syncFromPlatform(int $limit = 200): int
    {
        try {
            if (!$this->platform->isConfigured()) {
                return 0;
            }

            $rows = $this->platform->canvasMarketplaceChanges(['limit' => $limit]);
            $written = 0;

            foreach ($rows as $row) {
                if ($this->upsertRemote($row)) {
                    $written++;
                }
            }

            $this->maybePruneOldLogs();

            return $written;
        } catch (\Throwable $e) {
            Log::warning('Canvas asset change sync failed: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Mirrors the per-item `change_log` and `versions_history` that already
     * ship with the marketplace catalog. Acts as a fallback for the dedicated
     * feed (older platform builds) and keeps `is_current` accurate.
     *
     * @param array<string, array<int, array<string, mixed>>> $catalog
     */
    public function mirrorCatalog(array $catalog): int
    {
        $written = 0;

        foreach ($catalog as $group) {
            if (!is_array($group)) {
                continue;
            }

            foreach ($group as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $kind = (string) ($item['kind'] ?? '');
                $slug = (string) ($item['slug'] ?? '');
                if ($kind === '' || $slug === '') {
                    continue;
                }

                $hasDirectChanges = false;
                foreach (($item['change_log'] ?? []) as $row) {
                    if (is_array($row) && $this->upsertRemote($row + ['asset_kind' => $kind, 'asset_slug' => $slug])) {
                        $written++;
                        $hasDirectChanges = true;
                    } elseif (is_array($row) && !empty($row['fingerprint'])) {
                        $hasDirectChanges = true;
                    }
                }

                $hasVersionsTable = Schema::hasTable('canvas_asset_versions');
                foreach (($item['versions_history'] ?? []) as $version) {
                    if (!is_array($version) || empty($version['version'])) {
                        continue;
                    }

                    $verStr = (string) $version['version'];
                    if ($hasVersionsTable) {
                        try {
                            DB::table('canvas_asset_versions')->updateOrInsert(
                                [
                                    'asset_kind' => $kind,
                                    'asset_slug' => $slug,
                                    'version'    => $verStr,
                                ],
                                [
                                    'changelog'    => $version['changelog'] ?? null,
                                    'is_current'   => (bool) ($version['is_current'] ?? false),
                                    'published_at' => $this->parseDate($version['published_at'] ?? null),
                                    'updated_at'   => now(),
                                ]
                            );
                        } catch (\Throwable $e) {
                            Log::warning('Canvas asset version mirror skipped: ' . $e->getMessage());
                        }
                    }

                    // Ensure assets with version history (buttons, icons, headers, footers, sections, motions)
                    // also appear in the unified Canvas changelog feed even if no granular diff row exists yet.
                    if (!$hasDirectChanges) {
                        $title = trim((string) ($item['title'] ?? $slug));
                        $changelogText = trim((string) ($version['changelog'] ?? ''));
                        $summaryFa = $changelogText !== ''
                            ? ($title . ': ' . $changelogText)
                            : ('انتشار نسخه ' . $verStr . ' از ' . $title);
                        $verFingerprint = sha1('version|' . $kind . '|' . $slug . '|' . $verStr);

                        if ($this->upsertRemote([
                            'asset_kind'   => $kind,
                            'asset_slug'   => $slug,
                            'version_to'   => $verStr,
                            'source'       => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                            'summary_fa'   => $summaryFa,
                            'fingerprint'  => $verFingerprint,
                            'occurred_at'  => $version['published_at'] ?? null,
                        ])) {
                            $written++;
                        }
                    }
                }
            }
        }

        return $written;
    }

    /**
     * Records a change made in this site's own Canvas editor.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public function recordSiteEdit(
        string $kind,
        string $slug,
        string $title,
        array $before,
        array $after,
        ?int $actorId = null,
    ): ?CanvasAssetChangeLog {
        $items = $this->differ->diff($before, $after);

        if ($items === []) {
            return null;
        }

        $sentences = $this->narrator->narrate($items, $kind, $title, $after);
        $summary = $sentences === [] ? 'تغییر در ' . $title : implode('؛ ', $sentences);
        $occurredAt = Carbon::now();

        $fingerprint = sha1(implode('|', [
            $kind,
            $slug,
            CanvasAssetChangeLog::SOURCE_SITE_EDITOR,
            $occurredAt->format('Y-m-d H:i:s.u'),
            json_encode($items, JSON_UNESCAPED_UNICODE),
        ]));

        $log = CanvasAssetChangeLog::create([
            'asset_kind'  => $kind,
            'asset_slug'  => $slug,
            'source'      => CanvasAssetChangeLog::SOURCE_SITE_EDITOR,
            'actor_id'    => $actorId,
            'changes'     => $items,
            'summary_fa'  => $summary,
            'fingerprint' => $fingerprint,
            'occurred_at' => $occurredAt,
        ]);

        $this->maybePruneOldLogs();

        return $log;
    }

    /**
     * Prunes only rows that are BOTH older than `$keepDays` AND beyond the
     * newest `$keepTotal` rows, while ALWAYS preserving at least the newest
     * 1 row per `(asset_kind, asset_slug)`.
     */
    public function pruneOldLogs(int $keepTotal = 500, int $keepDays = 90): int
    {
        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return 0;
            }

            $cutoff = now()->subDays(max(1, $keepDays));

            $keepTopIds = CanvasAssetChangeLog::query()
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(max(0, $keepTotal))
                ->pluck('id')
                ->all();

            $latestPerAssetIds = [];
            CanvasAssetChangeLog::query()
                ->select(['id', 'asset_kind', 'asset_slug'])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->chunk(500, function ($rows) use (&$latestPerAssetIds): void {
                    foreach ($rows as $row) {
                        $key = $row->asset_kind . ':' . $row->asset_slug;
                        if (!isset($latestPerAssetIds[$key])) {
                            $latestPerAssetIds[$key] = (int) $row->id;
                        }
                    }
                });

            $protectedSet = array_flip(array_merge($keepTopIds, array_values($latestPerAssetIds)));

            $deleteIds = CanvasAssetChangeLog::query()
                ->where('occurred_at', '<', $cutoff)
                ->pluck('id')
                ->reject(fn ($id) => isset($protectedSet[(int) $id]))
                ->values()
                ->all();

            $deleted = 0;
            foreach (array_chunk($deleteIds, 500) as $chunk) {
                $deleted += CanvasAssetChangeLog::query()->whereIn('id', $chunk)->delete();
            }

            return $deleted;
        } catch (\Throwable $e) {
            Log::warning('Canvas asset change log prune failed: ' . $e->getMessage());

            return 0;
        }
    }

    private function maybePruneOldLogs(): void
    {
        try {
            if (Cache::add('canvas_change_log_pruned_recently', true, 86400)) {
                $this->pruneOldLogs();
            }
        } catch (\Throwable $e) {
            Log::warning('Canvas asset change log scheduled prune skipped: ' . $e->getMessage());
        }
    }

    /**
     * Newest-first feed for the changelog modal and the dashboard widget.
     */
    public function recent(int $limit = 50): Collection
    {
        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return collect();
            }

            try {
                return CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get();
            } catch (\Throwable $e) {
                Log::warning('Canvas asset recent changes primary query failed, falling back to id order: ' . $e->getMessage());

                return CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get();
            }
        } catch (\Throwable $e) {
            Log::warning('Canvas asset recent changes query failed: ' . $e->getMessage());
            return collect();
        }
    }

    public function forAsset(string $kind, string $slug, int $limit = 15): Collection
    {
        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return collect();
            }

            try {
                return CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->forAsset($kind, $slug)
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get();
            } catch (\Throwable $e) {
                Log::warning('Canvas asset forAsset primary query failed, falling back to id order: ' . $e->getMessage());

                return CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->forAsset($kind, $slug)
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get();
            }
        } catch (\Throwable $e) {
            Log::warning('Canvas asset forAsset query failed: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * @return array<string, Collection> keyed by `kind:slug`
     */
    public function groupedByAsset(int $perAsset = 15): array
    {
        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return [];
            }

            try {
                $rows = CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit(2000)
                    ->get();
            } catch (\Throwable $e) {
                Log::warning('Canvas asset groupedByAsset primary query failed, falling back to id order: ' . $e->getMessage());

                $rows = CanvasAssetChangeLog::query()
                    ->select(self::DISPLAY_COLUMNS)
                    ->orderByDesc('id')
                    ->limit(2000)
                    ->get();
            }

            return $rows
                ->groupBy(fn (CanvasAssetChangeLog $l) => $l->asset_kind . ':' . $l->asset_slug)
                ->map(fn (Collection $group) => $group->take($perAsset)->values())
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Canvas asset groupedByAsset query failed: ' . $e->getMessage());
            return [];
        }
    }

    public function lastChangeAt(): ?CarbonInterface
    {
        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return null;
            }

            $value = CanvasAssetChangeLog::query()->max('occurred_at');

            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable $e) {
            Log::warning('Canvas asset lastChangeAt query failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function upsertRemote(array $row): bool
    {
        $fingerprint = (string) ($row['fingerprint'] ?? '');
        $kind = (string) ($row['asset_kind'] ?? '');
        $slug = (string) ($row['asset_slug'] ?? '');

        if ($fingerprint === '' || $kind === '' || $slug === '') {
            return false;
        }

        try {
            if (!Schema::hasTable('canvas_asset_change_logs')) {
                return false;
            }

            if (CanvasAssetChangeLog::query()->where('fingerprint', $fingerprint)->exists()) {
                return false;
            }

            CanvasAssetChangeLog::firstOrCreate(
                ['fingerprint' => $fingerprint],
                [
                    'asset_kind'   => $kind,
                    'asset_slug'   => $slug,
                    'version_from' => isset($row['version_from']) ? (string) $row['version_from'] : null,
                    'version_to'   => isset($row['version_to']) ? (string) $row['version_to'] : null,
                    'source'       => (string) ($row['source'] ?? CanvasAssetChangeLog::SOURCE_SAAS_ADMIN),
                    'actor_id'     => null,
                    'changes'      => is_array($row['changes'] ?? null) ? $row['changes'] : null,
                    'summary_fa'   => (string) ($row['summary_fa'] ?? 'تغییر ثبت شد.'),
                    'occurred_at'  => $this->parseDate($row['occurred_at'] ?? null) ?? now(),
                ]
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('Canvas asset change log upsert failed: ' . $e->getMessage());
            return false;
        }
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
