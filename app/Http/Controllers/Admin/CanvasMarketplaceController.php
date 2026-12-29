<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\Setting;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\Canvas\CanvasAssetChangeSyncService;
use App\Services\Canvas\HeaderStyleService;
use App\Services\Canvas\RegionStyleService;
use App\Services\PlatformApiService;
use App\Services\ThemeCanvas\ThemeRuntimeDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CanvasMarketplaceController extends Controller
{
    public function __construct(
        protected PlatformApiService $platform,
        protected AssetEntitlementClient $entitlements,
        protected CanvasAssetChangeSyncService $changes,
        protected HeaderStyleService $headerStyles,
        protected RegionStyleService $regionStyles,
    ) {}

    public function index(Request $request): View|\Illuminate\Http\Response
    {
        // Handle return from payment gateway
        if ($request->query('payment') === 'success') {
            $ref = $request->query('ref');
            $successMsg = 'پرداخت با موفقیت انجام شد و دارایی به سایت شما افزوده گردید.' . ($ref ? " (کد پیگیری: {$ref})" : '');
            session()->now('success', $successMsg);
            $this->entitlements->forget();
            $this->entitlements->refresh();
        } elseif ($request->query('payment') === 'failed') {
            $failMsg = $request->query('msg', 'پرداخت لغو شد یا با خطا مواجه گردید.');
            session()->now('error', $failMsg);
        }

        $platformUrl = config('platform.api_url') ?: config('site.platform_url');
        if (empty($platformUrl)) {
            $recentChanges = $this->changes->recent(30);
            $latestFingerprint = (string) ($recentChanges->first()?->fingerprint ?? '');
            $seenKey = 'canvas_changes_seen:' . (auth()->id() ?? 'guest');
            $hasUnseenChanges = $latestFingerprint !== '' && \Illuminate\Support\Facades\Cache::get($seenKey) !== $latestFingerprint;

            return view('admin.canvas-marketplace.index', [
                'error' => 'اتصال به پلتفرم ابری SaaS پیکربندی نشده است.',
                'catalog' => ['buttons' => [], 'icons' => [], 'headers' => [], 'footers' => [], 'sections' => [], 'motions' => [], 'paid_templates' => []],
                'activeTab' => 'buttons',
                'typeFilter' => 'all',
                'statusFilter' => 'all',
                'changeFeed' => $this->changes->groupedByAsset(),
                'recentChanges' => $recentChanges,
                'latestChangeFingerprint' => $latestFingerprint,
                'hasUnseenChanges' => $hasUnseenChanges,
                'isGranted' => false,
                'effectivePrice' => 0,
            ]);
        }

        $activeTab = $request->query('tab', 'buttons');
        $typeFilter = $request->query('type', 'all'); // all, free, paid
        $statusFilter = $request->query('status', 'all'); // all, owned, unowned

        $emptyCatalog = ['buttons' => [], 'icons' => [], 'headers' => [], 'footers' => [], 'sections' => [], 'motions' => [], 'paid_templates' => []];
        $loadError = null;

        try {
            $catalog = $this->platform->canvasMarketplaceAssets();
            if (!is_array($catalog)) {
                $catalog = [];
            }
            if (empty($catalog['paid_templates'])) {
                $catalog['paid_templates'] = $this->platform->paidTemplatesCatalog();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Canvas marketplace catalog load failed: ' . $e->getMessage());
            $catalog = $emptyCatalog;
            $loadError = 'ارتباط با سرور مارکت‌پلیس پلتفرم برقرار نشد. لطفاً لحظاتی دیگر دوباره تلاش کنید.';
        }

        foreach (array_keys($emptyCatalog) as $group) {
            if (!isset($catalog[$group]) || !is_array($catalog[$group])) {
                $alias = match ($group) {
                    'buttons' => $catalog['button_packs'] ?? null,
                    'icons' => $catalog['icon_packs'] ?? null,
                    default => null,
                };
                $catalog[$group] = is_array($alias) ? $alias : [];
            }
        }

        try {
            // The marketplace is where a grant/revoke must show immediately:
            // read the platform's current answer instead of a 5-minute cache.
            $siteEntitlements = $this->entitlements->current(true);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Canvas marketplace entitlements load failed: ' . $e->getMessage());
            $siteEntitlements = SiteAssetEntitlements::empty();
        }

        // Phase 2 (Axis 2) — mirror the platform ledger locally first, then
        // attach the local per-asset history to each item so the modal shows
        // the freshest Persian sentences even if the feed call failed.
        try {
            $this->changes->syncFromPlatform();
            $this->changes->mirrorCatalog($catalog);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Canvas marketplace change sync failed: ' . $e->getMessage());
        }
        $changeFeed = $this->changes->groupedByAsset();

        foreach (array_keys($emptyCatalog) as $group) {
            foreach ($catalog[$group] as &$item) {
                if (!is_array($item)) {
                    $item = [];
                    continue;
                }
                $ref = ($item['kind'] ?? '') . ':' . ($item['slug'] ?? '');
                $local = $changeFeed[$ref] ?? collect();

                $item['change_log'] = $local->map(fn ($log) => [
                    'fingerprint'  => $log->fingerprint,
                    'summary_fa'   => $log->summary_fa,
                    'source'       => $log->source,
                    'source_label' => $log->source_label,
                    'version_from' => $log->version_from,
                    'version_to'   => $log->version_to,
                    'occurred_at'  => $log->occurred_at?->format('Y-m-d H:i'),
                    'occurred_at_jalali' => $log->occurred_at ? \App\Helpers\Jalali::formatFa($log->occurred_at, 'Y/m/d H:i') : '',
                ])->values()->all();

                $item['last_change_at'] = $local->first()?->occurred_at?->format('Y-m-d H:i');
            }
            unset($item);
        }

        $hasAnyGrant = false;
        // Harmonize entitlement status & normalize item shape across catalog
        foreach (array_keys($emptyCatalog) as $group) {
            $catalog[$group] = array_values(array_filter($catalog[$group], static fn ($item): bool => is_array($item) && !empty($item['slug'])));
            foreach ($catalog[$group] as &$item) {
                $kind = (string) ($item['kind'] ?? '');
                $slug = (string) ($item['slug'] ?? '');
                $item['kind'] = $kind;
                $item['slug'] = $slug;
                $item['title'] = (string) ($item['title'] ?? $slug);
                $item['price'] = is_numeric($item['price'] ?? null) ? (int) $item['price'] : 0;
                $item['discount_price'] = is_numeric($item['discount_price'] ?? null) ? (int) $item['discount_price'] : null;
                $item['effective_price'] = is_numeric($item['effective_price'] ?? null)
                    ? (int) $item['effective_price']
                    : (int) ($item['discount_price'] ?? $item['price']);
                $item['presets'] = is_array($item['presets'] ?? null) ? $item['presets'] : [];

                $ref = $kind . ':' . $slug;
                $tplRef = AssetRef::KIND_TEMPLATE . ':' . $slug;
                // An asset is granted if platform reported it or site already holds local grant
                $itemGranted = !empty($item['is_granted'])
                    || $siteEntitlements->hasGrant($ref)
                    || (in_array($kind, [AssetRef::KIND_HEADER, AssetRef::KIND_FOOTER, AssetRef::KIND_SECTION], true) && $siteEntitlements->hasGrant($tplRef));
                $item['is_granted'] = $itemGranted;
                if ($itemGranted) {
                    $hasAnyGrant = true;
                }
            }
            unset($item);
        }

        $recentChanges = $this->changes->recent(30);
        $latestFingerprint = (string) ($recentChanges->first()?->fingerprint ?? '');
        $seenKey = 'canvas_changes_seen:' . (auth()->id() ?? 'guest');
        try {
            $hasUnseenChanges = $latestFingerprint !== '' && \Illuminate\Support\Facades\Cache::get($seenKey) !== $latestFingerprint;
        } catch (\Throwable) {
            $hasUnseenChanges = false;
        }

        $viewData = [
            'catalog' => $catalog,
            'activeTab' => $activeTab,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'error' => $loadError,
            'changeFeed' => $changeFeed,
            'recentChanges' => $recentChanges,
            'latestChangeFingerprint' => $latestFingerprint,
            'hasUnseenChanges' => $hasUnseenChanges,
            'isGranted' => $hasAnyGrant,
            'effectivePrice' => 0,
        ];

        try {
            view('admin.canvas-marketplace.index', $viewData)->render();
            return view('admin.canvas-marketplace.index', $viewData);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Canvas marketplace view render failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);

            $fallbackHtml = '<div dir="rtl" style="font-family:Tahoma,sans-serif;max-width:680px;margin:2rem auto;padding:1.5rem;background:#fef2f2;border:1px solid #fecaca;border-radius:12px;color:#991b1b;">'
                . '<h2 style="margin:0 0 .5rem;font-size:1rem;">خطا در بارگذاری مارکت‌پلیس دارایی‌های Canvas</h2>'
                . '<p style="margin:0;font-size:.875rem;line-height:1.7;">' . e($e->getMessage()) . '</p>'
                . '</div>';

            return response($fallbackHtml, 200)->header('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    public function markChangesSeen(Request $request): JsonResponse
    {
        try {
            $fingerprint = trim((string) $request->input('fingerprint', ''));
            if ($fingerprint === '') {
                $fingerprint = (string) ($this->changes->recent(1)->first()?->fingerprint ?? '');
            }
            if ($fingerprint !== '') {
                $seenKey = 'canvas_changes_seen:' . (auth()->id() ?? 'guest');
                \Illuminate\Support\Facades\Cache::forever($seenKey, $fingerprint);
            }

            return response()->json(['success' => true, 'fingerprint' => $fingerprint]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function claim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => 'required|string',
            'asset_key' => 'required|string',
        ]);

        $kind = $data['asset_kind'];
        $key = $data['asset_key'];

        // Server-side guard: never allow priced assets to be claimed without payment.
        try {
            $catalog = $this->platform->canvasMarketplaceAssets();
            foreach (['buttons', 'icons', 'headers', 'footers', 'sections', 'motions', 'paid_templates'] as $group) {
                foreach (($catalog[$group] ?? []) as $item) {
                    if (($item['kind'] ?? '') === $kind && ($item['slug'] ?? '') === $key) {
                        $effectivePrice = (int) ($item['discount_price'] ?? $item['price'] ?? 0);
                        if (($item['access_type'] ?? 'free') !== 'free' || $effectivePrice > 0) {
                            return redirect()->back()
                                ->with('error', 'دارایی‌های قیمت‌دار بدون تکمیل پرداخت امکان افزودن به سایت را ندارند.');
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Platform claim endpoint also enforces server-side price and access checks.
        }

        $result = $this->platform->canvasMarketplaceClaim($kind, $key);

        if (!empty($result['success'])) {
            // Force immediate synchronization of tenant entitlements
            $this->entitlements->forget();
            $this->entitlements->refresh();

            $tab = match ($kind) {
                AssetRef::KIND_BUTTON_PACK => 'buttons',
                AssetRef::KIND_ICON_PACK => 'icons',
                AssetRef::KIND_HEADER => 'headers',
                AssetRef::KIND_FOOTER => 'footers',
                AssetRef::KIND_SECTION => 'sections',
                AssetRef::KIND_TEMPLATE => 'paid-templates',
                AssetRef::KIND_MOTION => 'motions',
                default => 'buttons',
            };

            return redirect()->route('admin.canvas-marketplace.index', ['tab' => $tab])
                ->with('success', $result['message'] ?? 'دارایی با موفقیت دریافت و فعال شد.');
        }

        return redirect()->back()
            ->with('error', $result['message'] ?? 'خطا در دریافت دارایی رایگان.');
    }

    public function purchase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => 'required|string',
            'asset_key' => 'required|string',
        ]);

        $kind = $data['asset_kind'];
        $key = $data['asset_key'];

        $tab = match ($kind) {
            AssetRef::KIND_BUTTON_PACK => 'buttons',
            AssetRef::KIND_ICON_PACK => 'icons',
            AssetRef::KIND_HEADER => 'headers',
            AssetRef::KIND_FOOTER => 'footers',
            AssetRef::KIND_SECTION => 'sections',
            AssetRef::KIND_TEMPLATE => 'paid-templates',
            AssetRef::KIND_MOTION => 'motions',
            default => 'buttons',
        };

        $redirectBack = route('admin.canvas-marketplace.index', ['tab' => $tab]);

        $result = $this->platform->canvasMarketplacePurchase($kind, $key, [
            'redirect_back_url' => $redirectBack,
        ]);

        // If gateway returned a redirection URL, forward user directly to the bank payment page
        if (!empty($result['redirect_url'])) {
            return redirect()->away($result['redirect_url']);
        }

        if (!empty($result['success'])) {
            // Invalidate local entitlement cache so new grant is immediately available in Canvas
            $this->entitlements->forget();
            $this->entitlements->refresh();

            return redirect()->route('admin.canvas-marketplace.index', ['tab' => $tab])
                ->with('success', $result['message'] ?? 'خرید با موفقیت انجام شد و دسترسی فعال گردید.');
        }

        return redirect()->back()
            ->with('error', $result['message'] ?? ($result['error'] ?? 'خطا در انجام خرید دارایی.'));
    }

    /**
     * Band 5: Backend enforcement for applying/using a paid template from marketplace.
     * Strictly blocks any ungranted template with HTTP 403.
     */
    public function applyTemplate(Request $request)
    {
        $data = $request->validate([
            'asset_kind' => 'required|string|in:header,footer,section,template',
            'asset_key' => 'required|string|max:120',
        ]);

        $kind = $data['asset_kind'];
        $key = $data['asset_key'];
        $entitlements = $this->entitlements->current(true);

        $hasGrant = $entitlements->hasGrant(AssetRef::make($kind, $key))
            || $entitlements->hasGrant(AssetRef::make(AssetRef::KIND_TEMPLATE, $key));

        if (! $hasGrant) {
            $message = 'این قالب پولی هنوز خریداری یا برای سایت شما فعال نشده است و امکان اعمال آن وجود ندارد.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 403);
            }

            return response($message, 403);
        }

        $redirectUrl = route('admin.theme-design.canvas-edit');
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'redirect_url' => $redirectUrl]);
        }

        return redirect($redirectUrl)
            ->with('success', 'قالب در ویرایشگر Canvas آماده اعمال و استفاده است.');
    }

    /**
     * GET /admin/canvas-marketplace/preview
     *
     * Live, read-only preview of one header asset in the same canonical
     * renderer and CSS as the customer site. Nothing is persisted; a paid
     * ungranted header is rendered with a watermark and cannot be applied.
     */
    public function previewHeader(Request $request)
    {
        $data = $request->validate([
            'kind' => 'required|string|in:header',
            'slug' => 'required|string|max:120',
            'device' => 'nullable|string|in:desktop,tablet,mobile',
            'theme' => 'nullable|string|in:light,dark',
        ]);

        $device = $data['device'] ?? 'desktop';
        $theme = $data['theme'] ?? 'light';
        $slug = (string) $data['slug'];
        $item = $this->headerStyles->catalogHeader($slug);
        $style = HeaderStyleCatalog::find($slug);
        if ($item === null && $style !== null) {
            $item = [
                'kind' => AssetRef::KIND_HEADER,
                'slug' => $slug,
                'title' => (string) ($style['label'] ?? $slug),
                'access_type' => HeaderStyleCatalog::grantFor((string) $style['key']) !== null ? 'paid' : 'free',
                'blocks' => [],
            ];
        }
        if ($item === null) {
            abort(404, 'دارایی هدر در کاتالوگ پلتفرم یافت نشد.');
        }

        $styleKey = is_array($style) ? (string) $style['key'] : null;
        $granted = $styleKey !== null
            ? HeaderStyleCatalog::isAllowed($styleKey, $this->entitlements->current(true))
            : (($item['access_type'] ?? 'free') !== 'paid');
        $watermark = ! $granted && (
            ($item['access_type'] ?? 'free') === 'paid'
            || ($styleKey !== null && HeaderStyleCatalog::grantFor($styleKey) !== null)
        );

        try {
            // A preview must show the real purchased skin even before the grant is
            // active. The watermark and the 403 on apply remain the enforcement.
            app()->instance(SiteAssetEntitlements::class, SiteAssetEntitlements::platformDesigner());

            $blocks = $this->headerStyles->preparePreviewBlocks($item, $theme);
            $themeData = $this->previewThemeData($blocks, $item, $slug);
            $useAdapterForPreview = $styleKey === 'corporate_v1' || $slug === 'header-corporate-v1';
            $previewRuntimeContext = $useAdapterForPreview ? $this->buildTrustedPreviewContext() : [];

            /** @var ThemeRuntimeDocument $document */
            $document = app(ThemeRuntimeDocument::class);
            $viewData = $document->build(
                $themeData,
                [],
                (string) ($item['title'] ?? 'پیش‌نمایش هدر'),
                'marketplace-header-preview',
                editorPreview: false,
                renderChrome: true,
                extraRendererContext: $previewRuntimeContext,
                useHeaderTemplateAdapter: $useAdapterForPreview,
            );

            // Host Layout (layouts/canvas-theme.blade.php:621) owns cart.js delivery
            // for full-page marketplace previews. Strip any Adapter-emitted copy from
            // headerHtml so the final HTML ships exactly one cart.js script.
            if ($useAdapterForPreview && ! empty($previewRuntimeContext['cart_assets_host_owned']) && isset($viewData['headerHtml']) && is_string($viewData['headerHtml'])) {
                $viewData['headerHtml'] = (string) preg_replace(
                    '#<script data-tb-block-asset="cart">.*?</script>#s',
                    '',
                    $viewData['headerHtml'],
                    1
                );
            }

            $viewData['contentHtml'] = view('admin.canvas-marketplace.partials.header-demo', [
                'watermark' => $watermark,
                'theme' => $theme,
                'device' => $device,
            ])->render();
            $viewData['pageTitle'] = 'پیش‌نمایش ' . (string) ($item['title'] ?? 'هدر');
            $viewData['themeName'] = (string) ($item['title'] ?? 'پیش‌نمایش هدر');
            $viewData['chromeOwner'] = 'theme';
            $viewData['showBuilderEditBar'] = false;
            $viewData['canvasEditorPreview'] = false;
            $viewData['previewTheme'] = $theme;
            $viewData['previewDevice'] = $device;

            return response()
                ->view('layouts.canvas-theme', $viewData)
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Canvas marketplace header preview failed', [
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);

            return response(
                '<div dir="rtl" style="font-family:Tahoma,sans-serif;padding:2rem;text-align:center;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:12px;margin:1rem;">خطا در بارگذاری پیش‌نمایش هدر: ' . e($e->getMessage()) . '</div>',
                200
            )->header('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    /**
     * Build trusted, read-only runtime context for Corporate V1 marketplace
     * preview via the shared HostRuntimeContextBuilder. Never reads
     * operational values from block props or client request parameters.
     *
     * @return array<string, mixed>
     */
    private function buildTrustedPreviewContext(): array
    {
        return app(\App\Services\ThemeCanvas\HostRuntimeContextBuilder::class)->build(
            cartAssetsHostOwned: true,
            cartCount: 0,
        );
    }

    /**
     * POST /admin/canvas-marketplace/apply-header-style
     *
     * Applies the purchased style to the canonical nav_header in the draft,
     * preserving authored content and creating a restorable draft snapshot.
     */
    public function applyHeaderStyle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'asset_kind' => 'required|string|in:header',
            'asset_key' => 'required|string|max:120',
            'target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
        ]);

        // Strict real-boolean check: never coerce strings ("true"/"false"),
        // integers (1/0), null, arrays, or objects into an opt-in.
        $allInput = $request->all();
        $fillEmptyWithDemoContent = false;
        if (array_key_exists('fill_empty_with_demo_content', $allInput)) {
            $rawOptIn = $allInput['fill_empty_with_demo_content'];
            if (! is_bool($rawOptIn)) {
                return response()->json([
                    'success' => false,
                    'message' => 'پارامتر fill_empty_with_demo_content باید فقط مقدار boolean واقعی (true یا false) باشد.',
                    'errors' => [
                        'fill_empty_with_demo_content' => ['فقط مقدار boolean واقعی پذیرفته می‌شود.'],
                    ],
                ], 422);
            }
            $fillEmptyWithDemoContent = $rawOptIn;
        }

        $target = (string) ($data['target'] ?? HeaderStyleCatalog::TARGET_BOTH);

        try {
            $result = $this->headerStyles->apply(
                (string) $data['asset_key'],
                auth()->id(),
                $target,
                $fillEmptyWithDemoContent,
            );

            $targetMessage = match ($target) {
                HeaderStyleCatalog::TARGET_TOP_HEADER => 'پوسته با موفقیت روی منوی بالا اعمال شد.',
                HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR => 'پوسته با موفقیت روی منوی پایین موبایل اعمال شد.',
                default => 'پوسته با موفقیت روی هدر پایه (منوی بالا و پایین موبایل) اعمال شد.',
            };

            return response()->json([
                'success' => true,
                'message' => $targetMessage,
                'redirect_url' => $result['editor_url'],
            ] + $result);
        } catch (AuthorizationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'این پوسته هنوز خریداری یا برای سایت شما فعال نشده است.',
            ], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (NotFoundHttpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('applyHeaderStyle failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در اعمال استایل هدر: ' . $e->getMessage(),
            ], 422);
        }
    }

    /** POST /admin/canvas-marketplace/header-style-defaults */
    public function headerStyleDefaults(Request $request): JsonResponse
    {
        $data = $request->validate([
            'style' => 'required|string|max:120',
            'target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
        ]);

        $target = (string) ($data['target'] ?? HeaderStyleCatalog::TARGET_BOTH);

        try {
            return response()->json([
                'success' => true,
            ] + $this->headerStyles->defaultsFor((string) $data['style'], $target));
        } catch (AuthorizationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'این پوسته برای سایت شما فعال نیست.',
            ], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('headerStyleDefaults failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در دریافت تنظیمات پیش‌فرض پوسته.',
            ], 422);
        }
    }

    /**
     * Generic editor defaults endpoint. Legacy header-style-defaults remains
     * untouched so existing clients retain its exact response contract.
     */
    public function regionStyleDefaults(Request $request): JsonResponse
    {
        $data = $request->validate([
            'region' => 'nullable|string|in:header,footer,section',
            'style' => 'nullable|string|max:120',
            'header_style_key' => 'nullable|string|max:120',
            'region_style_key' => 'nullable|string|max:120',
            'target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
            'header_style_target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
            'region_style_target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
        ]);
        $region = (string) ($data['region'] ?? 'header');
        $styleKey = (string) ($data['region_style_key'] ?? $data['header_style_key'] ?? $data['style'] ?? '');
        if ($styleKey === '') {
            return response()->json(['success' => false, 'message' => 'کلید استایل الزامی است.'], 422);
        }
        $target = (string) ($data['region_style_target'] ?? $data['header_style_target'] ?? $data['target'] ?? 'both');

        try {
            $defaults = $this->regionStyles->defaultProps($region, $styleKey, $target);

            return response()->json([
                'success' => true,
                'region' => $region,
                'style' => $this->regionStyles->normalizeStyleKey($region, [$region . '_skin' => $styleKey]),
                'target' => $target,
                'defaults' => $defaults,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => 'این استایل برای سایت شما فعال نیست.'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('regionStyleDefaults failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'خطا در دریافت تنظیمات استایل.'], 422);
        }
    }

    /** Apply an allow-listed region style to client-held editor props. */
    public function applyRegionStyle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'region' => 'required|string|in:header,footer,section',
            'style' => 'nullable|string|max:120',
            'header_style_key' => 'nullable|string|max:120',
            'region_style_key' => 'nullable|string|max:120',
            'props' => 'required|array',
            'target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
            'header_style_target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
            'region_style_target' => 'nullable|string|in:both,top_header,mobile_bottom_bar',
        ]);
        $region = (string) $data['region'];
        $styleKey = (string) ($data['region_style_key'] ?? $data['header_style_key'] ?? $data['style'] ?? '');
        if ($styleKey === '') {
            return response()->json(['success' => false, 'message' => 'کلید استایل الزامی است.'], 422);
        }
        $target = (string) ($data['region_style_target'] ?? $data['header_style_target'] ?? $data['target'] ?? 'both');

        try {
            $props = $this->regionStyles->applyStyle($region, $data['props'], $styleKey, null, $target);

            return response()->json([
                'success' => true,
                'region' => $region,
                'style' => $this->regionStyles->normalizeStyleKey($region, $props),
                'target' => $target,
                'props' => $props,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => 'این استایل برای سایت شما فعال نیست.'], 403);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('applyRegionStyle failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'خطا در اعمال استایل.'], 422);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function previewThemeData(array $blocks, array $item, string $slug): array
    {
        $raw = Setting::get('canvas_draft_data') ?: Setting::get('active_canvas_theme_data');
        $themeData = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($themeData)) {
            $themeData = [];
        }

        $themeData['pages'] = is_array($themeData['pages'] ?? null) ? $themeData['pages'] : [];
        $themeData['global_styles'] = is_array($themeData['global_styles'] ?? null) ? $themeData['global_styles'] : [];
        $themeData['theme_assets'] = is_array($themeData['theme_assets'] ?? null) ? $themeData['theme_assets'] : [];
        $themeData['header_variants'] = [[
            'key' => 'marketplace-preview',
            'label' => 'پیش‌نمایش',
            'is_default' => true,
            'blocks' => $blocks,
        ]];
        $themeData['header_blocks'] = $blocks;
        $themeData['footer_variants'] = [];
        $themeData['footer_blocks'] = [];
        $themeData['preview_meta'] = [
            'asset_slug' => $slug,
            'asset_title' => (string) ($item['title'] ?? ''),
        ];

        return $themeData;
    }

    /** POST /admin/canvas-marketplace/save-as-asset */
    public function saveHeaderAsAsset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100',
            'base_skin' => ['required', 'string', Rule::in(['default', 'glass_nimbus', 'curved'])],
            'blocks' => 'required|array|min:1',
            'access_type' => ['sometimes', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'scope' => ['sometimes', Rule::in(['general', 'solar_industry', 'safhenokhost'])],
        ]);

        try {
            $result = $this->headerStyles->saveAsAsset($data);
            return response()->json($result);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت قالب هدر: ' . $e->getMessage(),
            ], 500);
        }
    }
}
