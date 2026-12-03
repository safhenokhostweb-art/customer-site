<?php

declare(strict_types=1);

namespace App\Services\ThemeCanvas;

use App\Models\Setting;
use App\Models\ThemeInstanceRevision;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\ThemeEngine\TenantThemeResolver;
use Illuminate\Support\Facades\Cache;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostCapabilities;
use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostContract;

/**
 * Tenant (customer-site) host adapter for the unified Canvas editor surface.
 */
final class TenantCanvasHost implements CanvasHostContract
{
    public function __construct(
        private readonly TenantThemeResolver $resolver,
        private readonly ThemeInstanceRevisionService $revisions,
        private readonly AssetEntitlementClient $entitlements,
    ) {}

    public function loadDocument(array $context = []): array
    {
        $raw = Setting::get('canvas_draft_data') ?: Setting::get('active_canvas_theme_data');
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        return [
            'document' => $decoded,
            'pages' => $decoded['pages'] ?? [],
            'header_blocks' => $decoded['header_blocks'] ?? [],
            'footer_blocks' => $decoded['footer_blocks'] ?? [],
            'global_styles' => $decoded['global_styles'] ?? [],
            'capabilities' => $this->capabilities(),
            'asset_scope' => $this->assetScope($context),
        ];
    }

    public function saveDocument(array $payload, array $context = []): array
    {
        $doc = $this->loadDocument($context)['document'];
        $target = (string) ($payload['target'] ?? 'page');

        if ($target === 'header' && is_array($payload['blocks'] ?? null)) {
            $doc['header_blocks'] = $payload['blocks'];
        } elseif ($target === 'footer' && is_array($payload['blocks'] ?? null)) {
            $doc['footer_blocks'] = $payload['blocks'];
        } elseif ($target === 'global_styles' && is_array($payload['styles'] ?? null)) {
            $doc['global_styles'] = array_merge($doc['global_styles'] ?? [], $payload['styles']);
        } elseif (isset($payload['page_key'], $payload['blocks']) && is_array($payload['blocks'])) {
            $pageKey = (string) $payload['page_key'];
            $doc['pages'][$pageKey]['blocks'] = $payload['blocks'];
        }

        Setting::set('canvas_draft_data', json_encode($doc, JSON_UNESCAPED_UNICODE), 'theme');
        Cache::forget('canvas_theme_data');

        return [
            'ok' => true,
            'document' => $doc,
        ];
    }

    public function publishDocument(array $payload = [], array $context = []): array
    {
        $doc = $this->loadDocument($context)['document'];
        $encoded = json_encode($doc, JSON_UNESCAPED_UNICODE);

        Setting::set('active_canvas_theme_data', $encoded, 'theme');
        $this->revisions->record($doc, ThemeInstanceRevision::TYPE_MANUAL_SAVE, [
            'theme_identifier' => (string) ($payload['theme_identifier'] ?? ThemeInstanceRevisionService::DEFAULT_IDENTIFIER),
            'theme_name' => (string) ($payload['theme_name'] ?? Setting::get('active_canvas_theme_name', 'قالب اختصاصی')),
            'active_theme_id' => (string) ($payload['active_theme_id'] ?? 'custom'),
        ]);
        Cache::forget('canvas_theme_data');
        $this->resolver->clearCache();

        return [
            'ok' => true,
            'document' => $doc,
        ];
    }

    public function listRevisions(array $context = []): array
    {
        $revisions = [];
        for ($i = 1; $i <= 5; $i++) {
            $data = Setting::get("canvas_revision_{$i}");
            if (empty($data)) {
                continue;
            }
            $at = Setting::get("canvas_revision_{$i}_at");
            $revisions[] = [
                'slot' => $i,
                'time_ago' => $at ? \App\Helpers\Jalali::diffForHumansFa(\Carbon\Carbon::parse($at)) : null,
                'date' => $at ? \App\Helpers\Jalali::formatFa(\Carbon\Carbon::parse($at), 'Y/m/d H:i') : null,
            ];
        }

        return $revisions;
    }

    public function capabilities(): array
    {
        return CanvasHostCapabilities::tenant();
    }

    public function assetScope(array $context = []): array
    {
        $siteEntitlements = $this->entitlements->current();
        $unlockedScopes = AssetAccessGate::unlockedThemeScopes($siteEntitlements);

        return [
            'entitlements' => $siteEntitlements,
            'unlocked_scopes' => $unlockedScopes,
        ];
    }
}
