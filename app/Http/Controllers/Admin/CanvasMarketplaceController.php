<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Services\AssetProvisioning\AssetEntitlementClient;
use App\Services\Canvas\CanvasAssetChangeSyncService;
use App\Services\PlatformApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

class CanvasMarketplaceController extends Controller
{
    public function __construct(
        protected PlatformApiService $platform,
        protected AssetEntitlementClient $entitlements,
        protected CanvasAssetChangeSyncService $changes,
    ) {}

    public function index(Request $request): View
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
            return view('admin.canvas-marketplace.index', [
                'error' => 'اتصال به پلتفرم ابری SaaS پیکربندی نشده است.',
                'catalog' => ['buttons' => [], 'icons' => [], 'headers' => [], 'footers' => [], 'sections' => [], 'motions' => [], 'paid_templates' => []],
                'activeTab' => 'buttons',
                'typeFilter' => 'all',
                'statusFilter' => 'all',
                'changeFeed' => $this->changes->groupedByAsset(),
                'recentChanges' => $this->changes->recent(30),
            ]);
        }

        $activeTab = $request->query('tab', 'buttons');
        $typeFilter = $request->query('type', 'all'); // all, free, paid
        $statusFilter = $request->query('status', 'all'); // all, owned, unowned

        $catalog = $this->platform->canvasMarketplaceAssets();
        if (empty($catalog['paid_templates'])) {
            $catalog['paid_templates'] = $this->platform->paidTemplatesCatalog();
        }
        $siteEntitlements = $this->entitlements->current();

        // Phase 2 (Axis 2) — mirror the platform ledger locally first, then
        // attach the local per-asset history to each item so the modal shows
        // the freshest Persian sentences even if the feed call failed.
        $this->changes->syncFromPlatform();
        $this->changes->mirrorCatalog($catalog);
        $changeFeed = $this->changes->groupedByAsset();

        foreach (['buttons', 'icons', 'headers', 'footers', 'sections', 'motions', 'paid_templates'] as $group) {
            if (!isset($catalog[$group]) || !is_array($catalog[$group])) {
                continue;
            }

            foreach ($catalog[$group] as &$item) {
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
                    'occurred_at_jalali' => \App\Helpers\Jalali::formatFa($log->occurred_at, 'Y/m/d H:i'),
                ])->values()->all();

                $item['last_change_at'] = $local->first()?->occurred_at?->format('Y-m-d H:i');
            }
            unset($item);
        }

        // Harmonize entitlement status across catalog
        foreach (['buttons', 'icons', 'headers', 'footers', 'sections', 'motions', 'paid_templates'] as $group) {
            if (!isset($catalog[$group]) || !is_array($catalog[$group])) {
                $catalog[$group] = [];
                continue;
            }

            foreach ($catalog[$group] as &$item) {
                $kind = (string) ($item['kind'] ?? '');
                $slug = (string) ($item['slug'] ?? '');
                $ref = $kind . ':' . $slug;
                $tplRef = AssetRef::KIND_TEMPLATE . ':' . $slug;
                // An asset is granted if platform reported it or site already holds local grant
                $isGranted = !empty($item['is_granted'])
                    || $siteEntitlements->hasGrant($ref)
                    || (in_array($kind, [AssetRef::KIND_HEADER, AssetRef::KIND_FOOTER, AssetRef::KIND_SECTION], true) && $siteEntitlements->hasGrant($tplRef));
                $item['is_granted'] = $isGranted;
            }
            unset($item);

            // Apply filters if requested
            if ($typeFilter !== 'all') {
                $catalog[$group] = array_values(array_filter($catalog[$group], fn ($item) => ($item['access_type'] ?? 'free') === $typeFilter));
            }
            if ($statusFilter === 'owned') {
                $catalog[$group] = array_values(array_filter($catalog[$group], fn ($item) => !empty($item['is_granted'])));
            } elseif ($statusFilter === 'unowned') {
                $catalog[$group] = array_values(array_filter($catalog[$group], fn ($item) => empty($item['is_granted'])));
            }
        }

        return view('admin.canvas-marketplace.index', [
            'catalog' => $catalog,
            'activeTab' => $activeTab,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'error' => null,
            'changeFeed' => $changeFeed,
            'recentChanges' => $this->changes->recent(30),
        ]);
    }

    public function claim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => 'required|string',
            'asset_key' => 'required|string',
        ]);

        $kind = $data['asset_kind'];
        $key = $data['asset_key'];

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
}
