<?php

namespace App\Services\Canvas;

use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\PlatformApiService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog;

/**
 * Region-neutral style dispatch for the editor's header, footer and section
 * blocks. Header-specific persistence and corporate factory behavior remain
 * owned by HeaderStyleService.
 */
final class RegionStyleService
{
    public function __construct(
        private readonly HeaderStyleService $headers,
        private readonly AssetEntitlementClient $entitlements,
        private readonly PlatformApiService $platform,
    ) {}

    /**
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public function applyStyle(
        string $region,
        array $props,
        string $styleKey,
        ?SiteAssetEntitlements $entitlements = null,
        string $target = 'both',
        bool $fillEmptyWithDemoContent = false,
    ): array {
        $region = $this->normalizeRegion($region);
        if ($region === 'header') {
            return $this->headers->applyStyleToProps($props, $styleKey, $target, $fillEmptyWithDemoContent);
        }

        $catalog = $this->catalogFor($region);
        $style = $catalog::find($styleKey);
        if ($style === null || ! $catalog::isSelectable((string) $style['key'])) {
            throw ValidationException::withMessages([
                'region_style_key' => "این استایل {$region} قابل اعمال نیست یا بازنشسته شده است.",
            ]);
        }

        $key = (string) $style['key'];
        $currentEntitlements = $entitlements ?? $this->entitlements->current(true);
        if (! $catalog::isAllowed($key, $currentEntitlements)) {
            throw new AuthorizationException("این استایل {$region} برای سایت شما فعال نیست.");
        }

        $patch = $this->styleProps($region, $catalog, $key, $target);
        $mode = $catalog::applyMode($key);
        foreach ($patch as $prop => $value) {
            if ($mode === 'overwrite' || ! array_key_exists($prop, $props) || $props[$prop] === null) {
                $props[$prop] = $value;
            }
        }

        $props[$region . '_skin'] = (string) ($style['render_skin'] ?? $catalog::renderSkin($key));
        $props['_preset_slug'] = (string) ($style['asset_slug'] ?? $style['preset_slug'] ?? $key);

        if (($props['custom_render_mode'] ?? null) === 'full_fidelity') {
            $props = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor::normalizeProps($props);
        }

        return $props;
    }

    /** @return array<string,mixed> */
    public function defaultProps(string $region, string $styleKey, string $target = 'both'): array
    {
        $region = $this->normalizeRegion($region);
        if ($region === 'header') {
            return $this->headers->defaultsFor($styleKey, $target)['defaults'] ?? [];
        }

        $catalog = $this->catalogFor($region);
        $style = $catalog::find($styleKey);
        if ($style === null || ! $catalog::isSelectable((string) $style['key'])) {
            throw ValidationException::withMessages([
                'region_style_key' => "این استایل {$region} قابل انتخاب نیست.",
            ]);
        }

        $key = (string) $style['key'];
        if (! $catalog::isAllowed($key, $this->entitlements->current(true))) {
            throw new AuthorizationException("این استایل {$region} برای سایت شما فعال نیست.");
        }

        return $this->styleProps($region, $catalog, $key, $target);
    }

    /** @param array<string,mixed> $props */
    public function normalizeStyleKey(string $region, array $props): string
    {
        $region = $this->normalizeRegion($region);
        if ($region === 'header') {
            return HeaderStyleCatalog::normalizeStyleKey($props);
        }

        $catalog = $this->catalogFor($region);
        $key = trim((string) ($props[$region . '_style_key'] ?? $props[$region . '_skin'] ?? ''));
        $style = $key !== '' ? $catalog::find($key) : null;
        if ($style === null) {
            $preset = trim((string) ($props['_preset_slug'] ?? ''));
            $style = $preset !== '' ? $catalog::find($preset) : null;
        }

        return is_array($style) ? (string) $style['key'] : 'default';
    }

    private function normalizeRegion(string $region): string
    {
        $region = strtolower(trim($region));
        if (! in_array($region, ['header', 'footer', 'section'], true)) {
            throw ValidationException::withMessages(['region' => 'ناحیه استایل معتبر نیست.']);
        }

        return $region;
    }

    /** @return class-string<FooterStyleCatalog|SectionStyleCatalog> */
    private function catalogFor(string $region): string
    {
        return match ($region) {
            'footer' => FooterStyleCatalog::class,
            'section' => SectionStyleCatalog::class,
            default => throw ValidationException::withMessages(['region' => 'ناحیه استایل معتبر نیست.']),
        };
    }

    /** @param class-string<FooterStyleCatalog|SectionStyleCatalog> $catalog
     *  @return array<string,mixed>
     */
    private function styleProps(string $region, string $catalog, string $key, string $target): array
    {
        $policy = $catalog::regionStylePolicy();
        if ($policy->region !== $region) {
            throw ValidationException::withMessages(['region' => 'سیاست استایل با ناحیه درخواست‌شده هم‌خوانی ندارد.']);
        }

        $props = $catalog::defaultPropsForTarget($key, $target);
        $style = $catalog::styles()[$key] ?? [];
        $assetSlug = (string) ($style['asset_slug'] ?? $style['preset_slug'] ?? '');
        if ($assetSlug !== '' && $catalog::isStylePack($key)) {
            $presetProps = $this->presetProps($region, $assetSlug);
            $props = array_merge($props, $catalog::filterPatchForTarget($presetProps, $key, $target));
        }

        $props = $catalog::filterPatchForTarget($props, $key, $target);
        foreach ($policy->contentKeys as $contentKey) {
            unset($props[$contentKey]);
        }

        return $props;
    }

    /** @return array<string,mixed> */
    private function presetProps(string $region, string $slug): array
    {
        $group = match ($region) {
            'footer' => 'footers',
            'section' => 'sections',
            default => '',
        };
        $catalog = $this->platform->canvasMarketplaceAssets();
        foreach (($catalog[$group] ?? []) as $item) {
            if (! is_array($item) || (string) ($item['slug'] ?? '') !== $slug) {
                continue;
            }
            $blocks = $item['blocks'] ?? [];
            if (is_string($blocks)) {
                $decoded = json_decode($blocks, true);
                $blocks = is_array($decoded) ? $decoded : [];
            }
            foreach (is_array($blocks) ? $blocks : [] as $block) {
                if (! is_array($block)) {
                    continue;
                }
                $type = (string) ($block['type'] ?? '');
                $allowedTypes = $region === 'footer' ? ['nav_footer'] : ['section', 'section_base'];
                if (! in_array($type, $allowedTypes, true)) {
                    continue;
                }
                $props = $block['props'] ?? $block['settings'] ?? [];
                if (is_string($props)) {
                    $decoded = json_decode($props, true);
                    $props = is_array($decoded) ? $decoded : [];
                }

                return is_array($props) ? $props : [];
            }
        }

        return [];
    }
}
