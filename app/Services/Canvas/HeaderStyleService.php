<?php

namespace App\Services\Canvas;

use App\Helpers\SiteHelper;
use App\Models\Setting;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\BuilderLayoutService;
use App\Services\PlatformApiService;
use App\Services\ThemeCanvas\ThemeInstanceRevisionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * ADR-091: server-side preview and non-destructive style application for
 * header presets purchased or granted from the platform.
 *
 * One service owns both operations so the marketplace iframe, the editor's
 * skin switch and the "apply to base header" action all read the same
 * catalog, the same allow-list and the same merge rules. No client-supplied
 * block tree is ever trusted here.
 */
class HeaderStyleService
{
    public function __construct(
        private readonly PlatformApiService $platform,
        private readonly AssetEntitlementClient $entitlements,
        private readonly BuilderLayoutService $layout,
        private readonly ThemeInstanceRevisionService $revisions,
        private readonly CanvasAssetChangeSyncService $changes,
    ) {}

    /** @return array<string, mixed>|null */
    public function catalogHeader(string $slug): ?array
    {
        $catalog = $this->platform->canvasMarketplaceAssets();
        foreach (($catalog['headers'] ?? []) as $item) {
            if (is_array($item) && (string) ($item['slug'] ?? '') === $slug) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Preview blocks with attractive demo defaults and the purchased style
     * applied in memory only. This method never writes.
     *
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    public function preparePreviewBlocks(array $item, string $theme = 'light'): array
    {
        $slug = (string) ($item['slug'] ?? '');
        $catalogStyle = $slug !== '' ? HeaderStyleCatalog::find($slug) : null;
        $itemStyleKey = is_array($catalogStyle) ? (string) $catalogStyle['key'] : null;

        $rawBlocks = $item['blocks'] ?? null;
        if (is_string($rawBlocks) && trim($rawBlocks) !== '') {
            $decodedBlocks = json_decode($rawBlocks, true);
            $rawBlocks = is_array($decodedBlocks) ? $decodedBlocks : [];
        }
        $blocks = is_array($rawBlocks) ? $rawBlocks : [];
        if ($blocks === []) {
            $blocks = [[
                'id' => 'marketplace-preview-header',
                'type' => 'nav_header',
                'props' => [],
            ]];
        }

        foreach ($blocks as $index => $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (! in_array($type, ['nav_header', 'header_glass_nimbus', 'header_modern_v1'], true)) {
                continue;
            }

            $rawProps = $block['props'] ?? $block['settings'] ?? null;
            if (is_string($rawProps) && trim($rawProps) !== '') {
                $decodedProps = json_decode($rawProps, true);
                $rawProps = is_array($decodedProps) ? $decodedProps : [];
            }
            $props = is_array($rawProps) ? $rawProps : [];
            $styleKey = HeaderStyleCatalog::normalizeStyleKey($props);
            if ($styleKey === 'default' && $itemStyleKey !== null) {
                $styleKey = $itemStyleKey;
            }

            $defaults = HeaderStyleCatalog::fullDefaultProps($styleKey);
            $props = array_merge($defaults, $props);
            $props = $this->withDemoContent($props, $styleKey, $theme);
            $props['header_skin'] = $styleKey;
            if (empty($props['_preset_slug']) && $slug !== '') {
                $props['_preset_slug'] = $slug;
            }

            $blocks[$index]['type'] = 'nav_header';
            $blocks[$index]['props'] = $props;
        }

        return array_values($blocks);
    }

    /**
     * Apply a purchased/granted style to the canonical header block in the
     * customer's draft. Only allow-listed keys are merged; logo, nav links,
     * CTA copy, social links and menu source are preserved.
     *
     * @return array<string, mixed>
     */
    public function apply(
        string $keyOrSlug,
        ?int $actorId = null,
        string $target = HeaderStyleCatalog::TARGET_BOTH,
        bool $fillEmptyWithDemoContent = false,
    ): array {
        $target = HeaderStyleCatalog::normalizeTarget($target);
        $style = HeaderStyleCatalog::find($keyOrSlug);
        if ($style === null || ! HeaderStyleCatalog::isSelectable((string) $style['key'])) {
            throw ValidationException::withMessages([
                'asset_key' => 'این استایل هدر قابل اعمال نیست یا بازنشسته شده است.',
            ]);
        }

        $styleKey = (string) $style['key'];
        // Applying is an authority decision: never act on a cached grant that
        // may already have been revoked on the platform.
        $site = $this->entitlements->current(true);
        if (! HeaderStyleCatalog::isAllowed($styleKey, $site)) {
            throw new AuthorizationException('این استایل برای سایت شما فعال نیست.');
        }

        if (HeaderStyleRegistry::has($styleKey) && ! HeaderStyleRegistry::isCompatible($styleKey, HeaderStyleCatalog::BASE_VERSION)) {
            throw ValidationException::withMessages([
                'asset_key' => 'این استایل هدر با نسخه فعلی هدر پایه سازگار نیست.',
            ]);
        }

        // A catalog skin (e.g. the free `header-sanobar-net`) may have no
        // preset row on the platform; its SharedHeaderSchema defaults are
        // authoritative, so a missing catalog item must not block applying it.
        $item = $this->catalogHeader((string) $style['asset_slug']) ?? [
            'slug' => (string) $style['asset_slug'],
            'title' => (string) $style['title'],
            'blocks' => [],
        ];

        $themeData = $this->currentThemeData();
        if ($themeData === []) {
            throw new NotFoundHttpException('قالب Canvas یافت نشد.');
        }
        $beforeThemeData = $themeData;

        [$blocks, $variantIndex] = $this->headerBlocksForDraft($themeData);
        $beforeBlocks = $blocks;

        $navIndex = $this->navHeaderIndex($blocks);
        $presetProps = $this->presetNavProps($item);
        $defaults = HeaderStyleCatalog::defaultPropsForTarget($styleKey, $target);
        $presetPatch = HeaderStyleCatalog::filterPatchForTarget($presetProps, $styleKey, $target);

        if ($navIndex === null) {
            $props = HeaderStyleCatalog::fullDefaultProps($styleKey);
            $blocks[] = [
                'id' => 'header-style-' . substr(sha1($styleKey . microtime(true)), 0, 10),
                'type' => 'nav_header',
                'props' => $props,
            ];
            $navIndex = array_key_last($blocks);
        } else {
            $existing = $blocks[$navIndex];
            $props = is_array($existing['props'] ?? null) ? $existing['props'] : [];
            $blocks[$navIndex]['type'] = 'nav_header';
        }

        // Skin defaults fill only missing controls — except complete skins
        // whose catalog entry opts into `overwrite` (Sanobar Net): adopting
        // the skin means adopting its palette and feature toggles, while
        // content keys remain excluded and exactly what the customer wrote.
        // The purchased preset then overrides its own allow-listed keys.
        $overwriteDefaults = HeaderStyleCatalog::applyMode($styleKey) === 'overwrite';
        foreach ($defaults as $propKey => $value) {
            $propKeyStr = (string) $propKey;
            if (! HeaderStyleCatalog::isPatchKeyAllowed($propKeyStr, $styleKey) || ! HeaderStyleCatalog::keyMatchesTarget($propKeyStr, $target)) {
                continue;
            }
            if ($overwriteDefaults || ! array_key_exists($propKeyStr, $props) || $props[$propKeyStr] === null) {
                $props[$propKeyStr] = $value;
            }
        }
        foreach ($presetPatch as $propKey => $value) {
            $propKeyStr = (string) $propKey;
            if (! HeaderStyleCatalog::isPatchKeyAllowed($propKeyStr, $styleKey) || ! HeaderStyleCatalog::keyMatchesTarget($propKeyStr, $target)) {
                continue;
            }
            $props[$propKeyStr] = $value;
        }

        if ($fillEmptyWithDemoContent && $target !== HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR && $styleKey === 'corporate_v1') {
            $props = $this->mergeCorporateFactoryContent($props);
        }

        if ($target !== HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR) {
            $props['header_skin'] = $styleKey;
            $props['_preset_slug'] = $styleKey === 'default'
                ? 'header-default'
                : (string) $style['asset_slug'];
            if (! empty($item['current_version'])) {
                $props['asset_version'] = (string) $item['current_version'];
            }
        }

        if ($target === HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR) {
            $hasMbbPatch = false;
            foreach (array_keys($presetPatch) as $pk) {
                if (HeaderStyleCatalog::isMobileBottomBarKey((string) $pk) && $pk !== 'mobile_bottom_bar_enable') {
                    $hasMbbPatch = true;
                    break;
                }
            }
            if (! $hasMbbPatch) {
                foreach (HeaderStyleCatalog::baseStylePropsForTarget(HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR) as $mbbKey => $mbbVal) {
                    $props[$mbbKey] = $mbbVal;
                }
            }
            $props['mobile_bottom_bar_enable'] = true;
            if (empty($props['mobile_bottom_bar_items']) || ! is_array($props['mobile_bottom_bar_items'])) {
                $props['mobile_bottom_bar_items'] = SharedHeaderSchema::defaultMobileBottomBarItems();
            }
        }

        $blocks[$navIndex]['props'] = $props;
        $themeData = $this->writeHeaderBlocks($themeData, $blocks, $variantIndex);

        DB::transaction(function () use ($beforeThemeData, $themeData, $beforeBlocks, $blocks, $style, $styleKey, $target, $actorId) {
            $this->revisions->recordDraftSnapshot($beforeThemeData, [
                'metadata' => [
                    'reason' => 'header_style_apply',
                    'asset_key' => (string) $style['asset_slug'],
                    'style_key' => $styleKey,
                    'target' => $target,
                ],
            ]);

            Setting::set('canvas_draft_data', json_encode($themeData, JSON_UNESCAPED_UNICODE), 'theme');
            Cache::forget('canvas_theme_data');

            $this->changes->recordSiteEdit(
                'header',
                (string) $style['asset_slug'],
                (string) $style['title'],
                ['blocks' => $beforeBlocks],
                ['blocks' => $blocks],
                $actorId,
            );
        });

        return [
            'style' => $styleKey,
            'target' => $target,
            'asset_slug' => (string) $style['asset_slug'],
            'title' => (string) $style['title'],
            'block' => $blocks[$navIndex],
            'previous_blocks' => $beforeBlocks,
            'blocks' => $blocks,
            'editor_url' => route('admin.theme-design.canvas-edit', ['page' => '__header__']),
        ];
    }

    /**
     * Defaults for the editor's live skin switch. Skin entries fill only
     * missing props; style packs overwrite their own visual slice.
     *
     * @return array{style: string, target: string, asset_slug: string, mode: string, defaults: array<string, mixed>}
     */
    public function defaultsFor(string $keyOrSlug, string $target = HeaderStyleCatalog::TARGET_BOTH): array
    {
        $target = HeaderStyleCatalog::normalizeTarget($target);
        $style = HeaderStyleCatalog::find($keyOrSlug);
        if ($style === null || ! HeaderStyleCatalog::isSelectable((string) $style['key'])) {
            throw ValidationException::withMessages([
                'style' => 'این پوسته هدر قابل انتخاب نیست.',
            ]);
        }

        $styleKey = (string) $style['key'];
        if (! HeaderStyleCatalog::isAllowed($styleKey, $this->entitlements->current(true))) {
            throw new AuthorizationException('این پوسته برای سایت شما فعال نیست.');
        }

        $defaults = HeaderStyleCatalog::defaultPropsForTarget($styleKey, $target);
        $mode = HeaderStyleCatalog::applyMode($styleKey);

        if (HeaderStyleCatalog::isStylePack($styleKey)) {
            $item = $this->catalogHeader((string) $style['asset_slug']);
            if ($item !== null) {
                $defaults = array_merge(
                    $defaults,
                    HeaderStyleCatalog::filterPatchForTarget($this->presetNavProps($item), $styleKey, $target)
                );
            }
        }

        if ($target === HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR) {
            $mbbBase = HeaderStyleCatalog::baseStylePropsForTarget(HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR);
            $defaults = array_merge($mbbBase, $defaults);
            $defaults['mobile_bottom_bar_enable'] = true;
            $mode = 'overwrite';
        }

        $contentDefaults = $styleKey === 'corporate_v1' ? $this->corporateContentDefaults() : [];

        return [
            'style' => $styleKey,
            'target' => $target,
            'asset_slug' => (string) $style['asset_slug'],
            'mode' => $mode,
            'defaults' => $defaults,
            'content_defaults' => $contentDefaults,
            'starter_content_defaults' => $contentDefaults !== [] ? $this->starterContentDefaults(array_keys($contentDefaults)) : [],
        ];
    }

    /**
     * Apply the header style payload to a single block without persisting it.
     * The marketplace's persistent apply() path remains unchanged; editor-side
     * region style dispatch uses this method to share the same catalog rules.
     *
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public function applyStyleToProps(
        array $props,
        string $keyOrSlug,
        string $target = HeaderStyleCatalog::TARGET_BOTH,
        bool $fillEmptyWithDemoContent = false,
    ): array {
        $data = $this->defaultsFor($keyOrSlug, $target);
        $overwrite = ($data['mode'] ?? 'fill') === 'overwrite';

        foreach (($data['defaults'] ?? []) as $key => $value) {
            if ($overwrite || ! array_key_exists($key, $props) || $props[$key] === null) {
                $props[$key] = $value;
            }
        }

        $styleKey = (string) $data['style'];
        if ($fillEmptyWithDemoContent && $target !== HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR && $styleKey === 'corporate_v1') {
            $props = $this->mergeCorporateFactoryContent($props);
        }

        if ($target !== HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR) {
            $props['header_skin'] = $styleKey;
            $props['_preset_slug'] = (string) $data['asset_slug'];
        } else {
            $props['mobile_bottom_bar_enable'] = true;
            if (! is_array($props['mobile_bottom_bar_items'] ?? null) || $props['mobile_bottom_bar_items'] === []) {
                $props['mobile_bottom_bar_items'] = SharedHeaderSchema::defaultMobileBottomBarItems();
            }
        }

        if (($props['custom_render_mode'] ?? null) === 'full_fidelity') {
            $props = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor::normalizeProps($props);
        }

        return $props;
    }

    /**
     * Content shipped with the Corporate V1 factory, limited to fields that
     * belong to its editable content surface. Existing customer-authored
     * values are retained; only empty values and untouched base starter copy
     * are adopted when this complete skin is selected.
     *
     * @return array<string, mixed>
     */
    private function corporateContentDefaults(): array
    {
        $defaults = SharedHeaderSchema::corporateDefaults();
        $keys = [
            'logo_text', 'logo_text_accent', 'logo_tagline', 'logo_badge_symbol', 'logo_url', 'logo_image',
            'topbar_text', 'topbar_phone', 'topbar_email', 'topbar_end_text', 'topbar_end_url',
            'topbar_show_phone', 'topbar_show_email', 'nav_links', 'menu_source',
            'search_placeholder', 'cta_text', 'cta_url',
            'corporate_topbar_login_label', 'corporate_topbar_login_url',
            'corporate_lang_active', 'corporate_lang_active_url',
            'corporate_lang_alt', 'corporate_lang_alt_url',
            'corporate_search_title', 'corporate_search_suggestions',
            'corporate_drawer_support_title', 'corporate_drawer_support_phone', 'corporate_drawer_support_text',
        ];

        return array_intersect_key($defaults, array_flip($keys));
    }

    /** @param list<string> $keys
     *  @return array<string, mixed>
     */
    private function starterContentDefaults(array $keys): array
    {
        $base = SharedHeaderSchema::defaultProps('nav_header');

        return array_intersect_key($base, array_flip($keys));
    }

    /**
     * Opt-in demo content backfill for Corporate V1.
     *
     * Without reliable per-field ownership metadata, this method MUST NEVER
     * overwrite existing keys — including intentional empty strings, nulls,
     * empty arrays, or values that happen to match base starter copy. Only
     * keys that are genuinely absent from `$props` are filled.
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    private function mergeCorporateFactoryContent(array $props): array
    {
        $corporate = $this->corporateContentDefaults();
        $menuSource = (string) ($props['menu_source'] ?? 'custom_links');

        foreach ($corporate as $key => $value) {
            if ($key === 'nav_links' && $menuSource !== 'custom_links') {
                continue;
            }

            if (array_key_exists($key, $props)) {
                continue;
            }

            $props[$key] = $value;
        }

        return $props;
    }

    /** @param array<int, mixed> $candidate
     *  @param array<int, mixed> $starter
     */
    private function isStarterNavigation(array $candidate, array $starter): bool
    {
        $signature = static function (array $links): array {
            $out = [];
            foreach ($links as $link) {
                if (! is_array($link)) {
                    continue;
                }
                $columns = is_array($link['mega_columns'] ?? null) ? $link['mega_columns'] : [];
                $out[] = [
                    trim((string) ($link['label'] ?? '')),
                    trim((string) ($link['url'] ?? '')),
                    trim((string) ($link['icon'] ?? '')),
                    ! empty($link['has_mega']) || $columns !== [],
                    count($columns),
                ];
            }

            return $out;
        };

        return $signature($candidate) === $signature($starter);
    }

    /** @return array<string, mixed> */
    private function currentThemeData(): array
    {
        $raw = Setting::get('canvas_draft_data') ?: Setting::get('active_canvas_theme_data');
        if (empty($raw)) {
            return [];
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $themeData
     * @return array{0: list<array<string, mixed>>, 1: ?int}
     */
    private function headerBlocksForDraft(array $themeData): array
    {
        $variants = is_array($themeData['header_variants'] ?? null) ? $themeData['header_variants'] : [];
        $variantKey = $this->layout->resolveActiveHeaderVariantKey($themeData);
        if ($variantKey !== null && $variants !== []) {
            foreach ($variants as $index => $variant) {
                if (($variant['key'] ?? null) === $variantKey) {
                    $blocks = is_array($variant['blocks'] ?? null) ? $variant['blocks'] : [];

                    return [array_values($blocks), (int) $index];
                }
            }
        }

        $blocks = is_array($themeData['header_blocks'] ?? null) ? $themeData['header_blocks'] : [];

        return [array_values($blocks), null];
    }

    /**
     * @param  array<string, mixed>  $themeData
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private function writeHeaderBlocks(array $themeData, array $blocks, ?int $variantIndex): array
    {
        if ($variantIndex !== null && ! empty($themeData['header_variants'][$variantIndex])) {
            $themeData['header_variants'][$variantIndex]['blocks'] = $blocks;
        } else {
            $themeData['header_blocks'] = $blocks;
        }

        return $themeData;
    }

    /** @param list<array<string, mixed>> $blocks */
    private function navHeaderIndex(array $blocks): ?int
    {
        foreach ($blocks as $index => $block) {
            $type = (string) ($block['type'] ?? '');
            if (in_array($type, ['nav_header', 'header_glass_nimbus', 'header_modern_v1'], true)) {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function presetNavProps(array $item): array
    {
        foreach (($item['blocks'] ?? []) as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (in_array($type, ['nav_header', 'header_glass_nimbus', 'header_modern_v1'], true)) {
                $presetBlockProps = $block['props'] ?? $block['settings'] ?? null;

                return is_array($presetBlockProps) ? $presetBlockProps : [];
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withDemoContent(array $props, string $styleKey, string $theme): array
    {
        if (empty($props['logo_text']) && empty($props['logo_image']) && empty($props['logo_url'])) {
            $props['logo_text'] = SiteHelper::siteName() ?: 'برند شما';
        }
        if (empty($props['nav_links'])) {
            $props['nav_links'] = [
                ['label' => 'صفحه اصلی', 'url' => '/', 'icon' => 'home'],
                ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-bag'],
                ['label' => 'تخفیف‌ها', 'url' => '/offers', 'icon' => 'tag'],
                ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => 'book-open'],
                ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => 'phone'],
            ];
        }
        if (empty($props['cta_text'])) {
            $props['cta_text'] = 'شروع خرید';
            $props['cta_url'] = '#';
        }
        if (empty($props['cta2_text'])) {
            $props['cta2_text'] = 'ورود';
            $props['cta2_url'] = '#';
        }
        if (empty($props['social_links'])) {
            $props['social_links'] = [
                ['network' => 'instagram', 'url' => 'https://instagram.com/example', 'label' => 'اینستاگرام'],
                ['network' => 'telegram', 'url' => 'https://t.me/example', 'label' => 'تلگرام'],
                ['network' => 'eitaa', 'url' => 'https://eitaa.com/example', 'label' => 'ایتا'],
            ];
        }

        $props['show_search'] = true;
        $props['show_cart'] = true;
        $props['show_account'] = true;
        $props['sticky'] = true;
        if (empty($props['search_placeholder'])) {
            $props['search_placeholder'] = 'جستجو در محصولات...';
        }
        if (empty($props['topbar_text']) && ($styleKey === 'curved' || ! empty($props['topbar_enable']))) {
            $props['topbar_text'] = 'ارسال رایگان برای سفارش‌های بالای ۵۰۰ هزار تومان';
        }

        if ($theme === 'dark') {
            $background = strtolower(trim((string) ($props['bg_color'] ?? '')));
            if ($background === '' || in_array($background, ['#fff', '#ffffff', 'white'], true)) {
                $props['bg_color'] = '#0f172a';
                $props['text_color'] = '#f8fafc';
            }
        }

        return $props;
    }

    /**
     * Save the current live-editor header style as a grantable CanvasHeaderPreset
     * on the platform.
     *
     * @param array{
     *   title: string,
     *   slug: string,
     *   base_skin: 'default'|'glass_nimbus'|'curved',
     *   blocks: array,
     *   access_type?: 'free'|'paid',
     *   price?: int,
     *   category_label?: string,
     *   preview_image?: string,
     *   scope?: 'general'|'solar_industry'|'safhenokhost'
     * } $data
     * @return array{success: bool, message?: string, preset?: array}
     */
    public function saveAsAsset(array $data): array
    {
        return $this->platform->createHeaderFromEditor($data);
    }
}
