@extends('admin.layout')

@section('title', 'مارکت‌پلیس دارایی‌های Canvas')

@php
    use SaaSPlatform\ThemeRuntime\Access\AssetRef;
    use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry;
    $catalog = is_array($catalog ?? null) ? $catalog : [];
    $buttons = is_array($catalog['buttons'] ?? null) ? $catalog['buttons'] : [];
    $icons = is_array($catalog['icons'] ?? null) ? $catalog['icons'] : [];
    $headers = is_array($catalog['headers'] ?? null) ? $catalog['headers'] : [];
    $footers = is_array($catalog['footers'] ?? null) ? $catalog['footers'] : [];
    $sections = is_array($catalog['sections'] ?? null) ? $catalog['sections'] : [];
    $motions = is_array($catalog['motions'] ?? null) ? $catalog['motions'] : [];
    $paidTemplates = is_array($catalog['paid_templates'] ?? null) ? $catalog['paid_templates'] : [];
    $activeTab = (string) ($activeTab ?? 'buttons');
    $typeFilter = (string) ($typeFilter ?? 'all');
    $statusFilter = (string) ($statusFilter ?? 'all');
    $recentChanges = ($recentChanges ?? null) instanceof \Illuminate\Support\Collection ? $recentChanges : collect();
    $latestChangeFingerprint = (string) ($latestChangeFingerprint ?? '');
    $hasUnseenChanges = (bool) ($hasUnseenChanges ?? false);
    $isGranted = (bool) ($isGranted ?? false);
    $itemIsGranted = false;
    $effectivePrice = (int) ($effectivePrice ?? 0);
    $isBaseHdr = false;
    $isBaseFtr = false;
    $isBaseSec = false;
    $isFreeAsset = static fn (array $asset): bool => (($asset['access_type'] ?? 'free') === 'free')
        && ((int) ($asset['effective_price'] ?? ($asset['discount_price'] ?? ($asset['price'] ?? 0))) <= 0);
@endphp

@section('content')
<script>
window.__canvasMarketplaceConfig = {!! json_encode([
    'activeTab' => $activeTab,
    'filterType' => $typeFilter,
    'filterStatus' => $statusFilter,
    'hasUnseenChanges' => $hasUnseenChanges,
    'latestChangeFingerprint' => $latestChangeFingerprint,
    'changesSeenUrl' => route('admin.canvas-marketplace.changes-seen'),
    'headerPreviewBase' => route('admin.canvas-marketplace.preview'),
    'applyHeaderStyleUrl' => route('admin.canvas-marketplace.apply-header-style'),
    'canvasHeaderEditUrl' => route('admin.theme-design.canvas-edit', ['page' => '__header__']),
    'csrfToken' => csrf_token(),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};

window.canvasMarketplacePage = function () {
    const cfg = window.__canvasMarketplaceConfig || {};
    return {
        activeTab: cfg.activeTab || 'buttons',
        filterType: cfg.filterType || 'all',
        filterStatus: cfg.filterStatus || 'all',
        setTab(tab) {
            this.activeTab = tab;
            this.syncQuery();
        },
        setFilterType(type) {
            this.filterType = type;
            this.syncQuery();
        },
        setFilterStatus(status) {
            this.filterStatus = status;
            this.syncQuery();
        },
        matchesFilter(isFree, isGranted) {
            if (this.filterType === 'free' && !isFree) return false;
            if (this.filterType === 'paid' && isFree) return false;
            if (this.filterStatus === 'owned' && !isGranted) return false;
            if (this.filterStatus === 'unowned' && isGranted) return false;
            return true;
        },
        syncQuery() {
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', this.activeTab);
                url.searchParams.set('type', this.filterType);
                url.searchParams.set('status', this.filterStatus);
                window.history.replaceState({}, '', url.toString());
            } catch (_) {}
        },
        showChangelogModal: false,
        selectedChangelog: null,
        showAllChangesModal: false,
        openChanges: false,
        hasUnseenChanges: Boolean(cfg.hasUnseenChanges),
        latestChangeFingerprint: cfg.latestChangeFingerprint || '',
        async markChangesSeen() {
            if (!this.hasUnseenChanges) return;
            this.hasUnseenChanges = false;
            try {
                await fetch(cfg.changesSeenUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ fingerprint: this.latestChangeFingerprint })
                });
            } catch (_) {}
        },
        showPreviewModal: false,
        selectedPreview: null,
        showHeaderPreviewModal: false,
        headerPreview: null,
        headerPreviewDevice: 'desktop',
        headerPreviewTheme: 'light',
        headerPreviewUrl: '',
        headerApplyError: '',
        headerApplyTarget: 'both',
        headerApplyFillEmptyDemo: false,
        headerApplyBusy: false,
        headerPreviewBase: cfg.headerPreviewBase || '',
        openChangelog(item) {
            this.selectedChangelog = item;
            this.showChangelogModal = true;
        },
        openPreview(item) {
            this.selectedPreview = item;
            this.showPreviewModal = true;
        },
        openHeaderPreview(item) {
            this.headerPreview = item;
            this.headerPreviewDevice = 'desktop';
            this.headerPreviewTheme = 'light';
            this.headerApplyError = '';
            this.headerApplyFillEmptyDemo = false;
            this.headerApplyBusy = false;
            this.refreshHeaderPreview();
            this.showHeaderPreviewModal = true;
        },
        refreshHeaderPreview() {
            if (!this.headerPreview?.slug) return;
            const params = new URLSearchParams({
                kind: 'header',
                slug: this.headerPreview.slug,
                device: this.headerPreviewDevice,
                theme: this.headerPreviewTheme
            });
            this.headerPreviewUrl = this.headerPreviewBase + '?' + params.toString();
        },
        setHeaderPreviewDevice(device) {
            this.headerPreviewDevice = device;
            this.refreshHeaderPreview();
        },
        setHeaderPreviewTheme(theme) {
            this.headerPreviewTheme = theme;
            this.refreshHeaderPreview();
        },
        scrollHeaderPreview() {
            const frame = document.getElementById('header-preview-frame');
            if (!frame || !frame.contentWindow) return;
            const win = frame.contentWindow;
            win.scrollTo({ top: Math.max(win.innerHeight * 1.15, 640), behavior: 'smooth' });
        },
        async applyHeaderPreview() {
            if (!this.headerPreview?.slug || this.headerApplyBusy) return;
            this.headerApplyBusy = true;
            this.headerApplyError = '';
            const token = document.querySelector('meta[name=csrf-token]')?.content || cfg.csrfToken;
            try {
                const response = await fetch(cfg.applyHeaderStyleUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        asset_kind: 'header',
                        asset_key: this.headerPreview.slug,
                        target: this.headerApplyTarget || 'both',
                        fill_empty_with_demo_content: this.headerApplyFillEmptyDemo === true
                    })
                });
                const data = await response.json();
                if (response.ok && data.success) {
                    window.location = data.redirect_url || cfg.canvasHeaderEditUrl;
                    return;
                }
                this.headerApplyError = data.message || 'اعمال پوسته انجام نشد.';
            } catch (e) {
                this.headerApplyError = 'ارتباط با سرور برقرار نشد.';
            } finally {
                this.headerApplyBusy = false;
            }
        }
    };
};
</script>
<div class="space-y-6" dir="rtl" x-data="canvasMarketplacePage()">

    {{-- Top Header --}}
    <div class="flex items-center justify-between flex-wrap gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">مارکت‌پلیس دارایی‌های Canvas</h1>
            <p class="text-sm text-gray-500 mt-1">کتابخانه‌های دکمه، آیکن‌های SVG اختصاصی، قالب‌های آماده هدر و موشن گرافیک‌ها را بررسی و به ویرایشگر سایت خود اضافه کنید.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" @click="showAllChangesModal = true; markChangesSeen()"
                    class="relative inline-flex items-center gap-2 bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-medium px-4 py-2.5 rounded-xl transition shadow-sm cursor-pointer">
                <span>📋</span>
                <span>تاریخچه تغییرات دارایی‌های Canvas</span>
                <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">{{ ($recentChanges ?? collect())->count() }}</span>
                <span x-show="hasUnseenChanges" x-transition.opacity.duration.300ms
                      class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 animate-pulse">
                    <span>✨</span>
                    <span>جدید</span>
                </span>
            </button>
            <a href="{{ route('admin.theme-design.canvas') }}" target="_blank"
               class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium px-4 py-2.5 rounded-xl transition shadow-sm">
                <x-core-ui::icon name="palette" class="w-4 h-4" />
                <span>ورود به ویرایشگر Canvas</span>
            </a>
        </div>
    </div>

    {{-- Alert Messages --}}
    @if(!empty($error))
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-sm flex items-center gap-2">
            <x-core-ui::icon name="alert-triangle" class="w-5 h-5 text-amber-600 shrink-0" />
            <span>{{ $error }}</span>
        </div>
    @endif
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-sm flex items-center gap-2">
            <x-core-ui::icon name="check-circle" class="w-5 h-5 text-emerald-600 shrink-0" />
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-xl px-4 py-3 text-sm flex items-center gap-2">
            <x-core-ui::icon name="x-circle" class="w-5 h-5 text-rose-600 shrink-0" />
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Phase 2 (Axis 2) — global Canvas asset change feed.
         Every real change (platform admin, theme update, this site's editor)
         is already narrated in plain Persian by the shared theme-runtime
         narrator, so it is rendered verbatim with its source and Jalali time. --}}
    <div class="bg-white rounded-2xl border shadow-sm p-4 space-y-3 transition-all duration-300"
         :class="hasUnseenChanges ? 'border-amber-300 ring-2 ring-amber-100' : 'border-gray-100'">
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div class="flex items-center gap-2.5">
                    <div class="relative w-9 h-9 rounded-xl flex items-center justify-center transition-colors duration-300"
                         :class="hasUnseenChanges ? 'bg-amber-50 text-amber-600' : 'bg-indigo-50 text-indigo-600'">
                        <x-core-ui::icon name="clock" class="w-4 h-4" />
                        <span x-show="hasUnseenChanges" x-transition.scale.duration.300ms
                              class="absolute -top-1 -right-1 flex h-3 w-3">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-3 w-3 bg-amber-500"></span>
                        </span>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-bold text-gray-900">تاریخچه تغییرات دارایی‌های Canvas</h2>
                            <span x-show="hasUnseenChanges" x-transition.opacity.duration.300ms
                                  class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-gradient-to-l from-amber-500 to-orange-500 text-white shadow-sm">
                                <span>🔔</span>
                                <span>تغییرات جدید ثبت شده</span>
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-500">آخرین تغییرات ثبت‌شده در پنل مدیریت، به‌روزرسانی قالب‌ها و ویرایشگر سایت شما.</p>
                    </div>
                </div>
                <button type="button" @click="openChanges = !openChanges; if (openChanges) markChangesSeen()"
                        class="inline-flex items-center gap-1.5 text-xs font-bold px-3.5 py-1.5 rounded-xl transition cursor-pointer"
                        :class="hasUnseenChanges ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200' : 'text-indigo-700 bg-indigo-50 hover:bg-indigo-100'">
                    <span x-text="openChanges ? 'بستن فهرست' : (hasUnseenChanges ? 'مشاهده تغییرات جدید' : 'نمایش فهرست')"></span>
                </button>
            </div>

            <div x-show="openChanges" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-2 max-h-72 overflow-y-auto pr-1">
                @forelse($recentChanges ?? collect() as $log)
                    <div class="p-3 rounded-xl border border-gray-100 bg-gray-50/70 flex items-start justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <p class="text-xs text-gray-800 leading-6">{{ $log->summary_fa }}</p>
                            <p class="text-[11px] text-gray-400" dir="ltr">{{ $log->asset_kind }} / {{ $log->asset_slug }}</p>
                        </div>
                        <div class="text-left shrink-0 space-y-1">
                            <span class="inline-block text-[11px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800">{{ $log->source_label }}</span>
                            <p class="text-[11px] text-gray-400 font-mono" dir="ltr">{{ \App\Helpers\Jalali::formatFa($log->occurred_at, 'Y/m/d H:i') ?: '—' }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-400 text-center py-4">هنوز تغییری برای دارایی‌های Canvas ثبت نشده است.</p>
                @endforelse
            </div>
        </div>

    {{-- Navigation Tabs & Filter Bar --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 flex flex-wrap gap-3 items-center justify-between">
        <div class="flex flex-wrap gap-1.5">
            <button type="button" @click="setTab('buttons')"
               :class="activeTab === 'buttons' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>کتابخانه دکمه‌ها</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'buttons' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($buttons) }}</span>
            </button>

            <button type="button" @click="setTab('icons')"
               :class="activeTab === 'icons' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>آیکن‌های اختصاصی</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'icons' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($icons) }}</span>
            </button>

            <button type="button" @click="setTab('headers')"
               :class="activeTab === 'headers' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>قالب‌های هدر</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'headers' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($headers) }}</span>
            </button>

            <button type="button" @click="setTab('footers')"
               :class="activeTab === 'footers' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>قالب‌های فوتر</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'footers' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($footers) }}</span>
            </button>

            <button type="button" @click="setTab('sections')"
               :class="activeTab === 'sections' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>سکشن‌های آماده</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'sections' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($sections) }}</span>
            </button>

            <button type="button" @click="setTab('motions')"
               :class="activeTab === 'motions' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>موشن گرافیک‌ها</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'motions' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ count($motions) }}</span>
            </button>

            <button type="button" @click="setTab('paid-templates')"
               :class="activeTab === 'paid-templates' ? 'bg-purple-600 text-white shadow-sm' : 'text-purple-700 bg-purple-50 hover:bg-purple-100'"
               class="px-4 py-2 rounded-xl text-sm font-medium transition flex items-center gap-2 cursor-pointer">
                <span>قالب‌های پولی</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'paid-templates' ? 'bg-purple-700 text-purple-100' : 'bg-purple-100 text-purple-700'">{{ count($paidTemplates) }}</span>
            </button>
        </div>

        {{-- Filters (Free/Paid and Ownership) --}}
        <div class="flex items-center gap-2 flex-wrap">
            <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl text-xs">
                <button type="button" @click="setFilterType('all')"
                   :class="filterType === 'all' ? 'bg-white text-gray-900 font-bold shadow-2xs' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">همه</button>
                <button type="button" @click="setFilterType('free')"
                   :class="filterType === 'free' ? 'bg-emerald-600 text-white font-bold' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">رایگان</button>
                <button type="button" @click="setFilterType('paid')"
                   :class="filterType === 'paid' ? 'bg-purple-600 text-white font-bold' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">پولی</button>
            </div>

            <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl text-xs">
                <button type="button" @click="setFilterStatus('all')"
                   :class="filterStatus === 'all' ? 'bg-white text-gray-900 font-bold shadow-2xs' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">همه وضعیت‌ها</button>
                <button type="button" @click="setFilterStatus('owned')"
                   :class="filterStatus === 'owned' ? 'bg-indigo-600 text-white font-bold' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">فعال روی سایت</button>
                <button type="button" @click="setFilterStatus('unowned')"
                   :class="filterStatus === 'unowned' ? 'bg-indigo-600 text-white font-bold' : 'text-gray-500'"
                   class="px-2.5 py-1 rounded-lg transition cursor-pointer">قابل دریافت</button>
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 1: BUTTONS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'buttons'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($buttons as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['category_label'] ?? 'عمومی' }}</span>
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], AssetRef::KIND_BUTTON_PACK . ':' . $item['slug'], BaseStructureRegistry::isBasePresetSlug('button_list', (string) $item['slug'])) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_BUTTON_PACK }}:{{ $item['slug'] }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        @if(!empty($item['description']))
                            <p class="text-xs text-gray-500 line-clamp-2 leading-5">{{ $item['description'] }}</p>
                        @endif

                        {{-- Presets Preview --}}
                        <div class="bg-gray-50 rounded-xl p-3 space-y-2 border border-gray-100">
                            <div class="text-xs text-gray-500 font-medium">پریست‌های آماده ({{ $item['presets_count'] ?? count($item['presets'] ?? []) }}):</div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($item['presets'] ?? [] as $preset)
                                    <span class="inline-flex items-center text-xs px-2 py-1 rounded-lg bg-white border border-gray-200 text-gray-700 shadow-2xs">
                                        {{ $preset['title'] ?? $preset['slug'] }}
                                    </span>
                                @empty
                                    <span class="text-xs text-gray-400 italic">بدون پیش‌نمایش</span>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    {{-- Card Footer / Action Button --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_BUTTON_PACK }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان پکیج</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_BUTTON_PACK }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ پکیج دکمه‌ای با فیلترهای انتخابی یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 2: ICONS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'icons'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($icons as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['category_label'] ?? 'طبیعت و اشیاء' }}</span>
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], AssetRef::KIND_ICON_PACK . ':' . $item['slug'], BaseStructureRegistry::isBasePresetSlug('icon_list', (string) $item['slug'])) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_ICON_PACK }}:{{ $item['slug'] }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        @if(!empty($item['description']))
                            <p class="text-xs text-gray-500 line-clamp-2 leading-5">{{ $item['description'] }}</p>
                        @endif

                        {{-- Icons SVG Preview Grid --}}
                        <div class="bg-gray-50 rounded-xl p-3 space-y-2 border border-gray-100">
                            <div class="text-xs text-gray-500 font-medium">نمونه آیکن‌های پکیج:</div>
                            <div class="flex flex-wrap gap-2 max-h-32 overflow-y-auto">
                                @forelse($item['sample_items'] ?? [] as $icon)
                                    <div class="w-10 h-10 bg-white border border-gray-200 rounded-lg flex items-center justify-center p-1.5 shadow-2xs text-gray-700" title="{{ $icon['title'] ?? '' }}">
                                        {!! $icon['svg_content'] ?? '' !!}
                                    </div>
                                @empty
                                    <span class="text-xs text-gray-400 italic">بدون نمونه</span>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    {{-- Card Footer --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_ICON_PACK }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان پکیج</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_ICON_PACK }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ پکیج آیکنی با فیلترهای انتخابی یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 3: HEADERS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'headers'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($headers as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                @php $isBaseHdr = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_HEADER, (string) $item['slug']); @endphp
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['category_label'] ?? 'هدر' }}</span>
                                @if($isBaseHdr)<span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>@endif
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], $isBaseHdr ? (string) BaseStructureRegistry::baseIdForFamily('header') : (AssetRef::KIND_HEADER . ':' . $item['slug']), $isBaseHdr) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ $isBaseHdr ? BaseStructureRegistry::baseIdForFamily('header') : (AssetRef::KIND_HEADER . ':' . $item['slug']) }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        <div class="bg-gray-50 rounded-xl p-3 border border-gray-100 text-xs text-gray-600 space-y-1">
                            <div>کامپوننت زیربنایی: <code class="text-indigo-600 font-mono">{{ $item['component_alias'] ?? 'nav_header' }}</code></div>
                            <div>امکان استفاده مستقیم در بخش Header تمام صفحات Canvas</div>
                        </div>

                        @php
                            $headerPreviewPayload = [
                                'title' => $item['title'] ?? '',
                                'slug' => $item['slug'] ?? '',
                                'category_label' => $item['category_label'] ?? '',
                                'access_type' => $item['access_type'] ?? 'free',
                                'price' => $item['price'] ?? 0,
                                'discount_price' => $item['discount_price'] ?? null,
                                'is_granted' => !empty($item['is_granted']),
                            ];
                        @endphp
                        <button type="button"
                                @click="openHeaderPreview({{ \Illuminate\Support\Js::from($headerPreviewPayload) }})"
                                class="w-full py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition flex items-center justify-center gap-1.5">
                            <x-core-ui::icon name="eye" class="w-4 h-4" />
                            <span>پیش‌نمایش زنده</span>
                        </button>
                    </div>

                    {{-- Card Footer --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_HEADER }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان قالب هدر</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_HEADER }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ قالب هدری یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 4: FOOTERS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'footers'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($footers as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                @php $isBaseFtr = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_FOOTER, (string) $item['slug']); @endphp
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['category_label'] ?? 'فوتر' }}</span>
                                @if($isBaseFtr)<span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>@endif
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], $isBaseFtr ? (string) BaseStructureRegistry::baseIdForFamily('footer') : (AssetRef::KIND_FOOTER . ':' . $item['slug']), $isBaseFtr) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ $isBaseFtr ? BaseStructureRegistry::baseIdForFamily('footer') : (AssetRef::KIND_FOOTER . ':' . $item['slug']) }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        <div class="bg-gray-50 rounded-xl p-3 border border-gray-100 text-xs text-gray-600 space-y-1">
                            <div>نوع: <span class="text-indigo-600 font-medium">{{ $item['category_label'] ?? 'فوتر استاندارد' }}</span></div>
                            <div>امکان استفاده مستقیم در بخش Footer تمام صفحات Canvas</div>
                        </div>
                    </div>

                    {{-- Card Footer --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_FOOTER }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان قالب فوتر</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_FOOTER }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ قالب فوتری یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 5: SECTIONS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'sections'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($sections as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                @php $isBaseSec = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_SECTION, (string) $item['slug']); @endphp
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['category_label'] ?? 'سکشن' }}</span>
                                @if($isBaseSec)<span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>@endif
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], $isBaseSec ? (string) BaseStructureRegistry::baseIdForFamily('section') : (AssetRef::KIND_SECTION . ':' . $item['slug']), $isBaseSec) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ $isBaseSec ? BaseStructureRegistry::baseIdForFamily('section') : (AssetRef::KIND_SECTION . ':' . $item['slug']) }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        <div class="bg-gray-50 rounded-xl p-3 border border-gray-100 text-xs text-gray-600 space-y-1">
                            <div>دسته‌بندی: <span class="text-indigo-600 font-medium">{{ $item['category_label'] ?? 'بخش عمومی' }}</span></div>
                            <div>امکان درج مستقیم در بدنه صفحات Canvas</div>
                        </div>
                    </div>

                    {{-- Card Footer --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_SECTION }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان سکشن</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_SECTION }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ سکشنی یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 6: MOTIONS --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'motions'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($motions as $item)
                <div x-show="matchesFilter({{ $isFreeAsset($item) ? 'true' : 'false' }}, {{ !empty($item['is_granted']) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $item['engine'] ?? 'Lottie' }}</span>
                                <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName((string) ($item['title'] ?? $item['slug']), AssetRef::KIND_MOTION . ':' . $item['slug'], false) }}</h3>
                                <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_MOTION }}:{{ $item['slug'] }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($isFreeAsset($item))
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format((int) ($item['price'] ?? 0)) }} تومان</span>
                                @endif
                                <button type="button" @click="openChangelog({{ \Illuminate\Support\Js::from($item) }})"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-mono font-bold transition cursor-pointer"
                                        title="مشاهده تاریخچه نسخه‌ها و تغییرات">
                                    <span dir="ltr">v{{ $item['current_version'] ?? '1.0.0' }}</span>
                                    <span class="text-[10px]">📋</span>
                                </button>
                            </div>
                        </div>

                        @if(!empty($item['description']))
                            <p class="text-xs text-gray-500 line-clamp-2 leading-5">{{ $item['description'] }}</p>
                        @endif

                        <div class="bg-gray-50 rounded-xl p-3 border border-gray-100 text-xs text-gray-600">
                            فرمت فایل: <code class="text-indigo-600 font-mono">{{ $item['asset_type'] ?? 'json' }}</code> — قابل استفاده در ویجت موشن گرافیک Canvas
                        </div>
                    </div>

                    {{-- Card Footer --}}
                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        @if(!empty($item['is_granted']))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                        @elseif($isFreeAsset($item))
                            <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_MOTION }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="download" class="w-4 h-4" />
                                    <span>دریافت رایگان موشن</span>
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}" class="w-full">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_MOTION }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید و فعال‌سازی آنی</span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هیچ موشن گرافیکی یافت نشد.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 7: PAID TEMPLATES CATALOG (BAND 5) --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'paid-templates'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($paidTemplates as $item)
                @php
                    $effectivePrice = (int) ($item['effective_price'] ?? ($item['discount_price'] ?? ($item['price'] ?? 0)));
                    $itemIsGranted = !empty($item['is_granted']);
                @endphp
                <div x-show="matchesFilter(false, {{ ($itemIsGranted ?? false) ? 'true' : 'false' }})" class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden flex flex-col justify-between hover:border-purple-200 transition">
                    <div>
                        <div class="relative aspect-video bg-slate-100 overflow-hidden">
                            @if(!empty($item['preview_image']))
                                <img src="{{ $item['preview_image'] }}" alt="{{ $item['title'] }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full flex items-center justify-center bg-linear-to-br from-purple-50 to-indigo-50 text-purple-300 text-xs">
                                    بدون تصویر پیش‌نمایش
                                </div>
                            @endif
                            <span class="absolute top-2 right-2 text-[11px] px-2.5 py-0.5 rounded-full bg-white/95 text-gray-700 font-semibold shadow-xs">
                                {{ $item['category_label'] ?? ($item['type_label'] ?? 'قالب پولی') }}
                            </span>
                            <button type="button" @click="openPreview({{ \Illuminate\Support\Js::from($item) }})"
                                    class="absolute bottom-2 left-2 text-[11px] px-2.5 py-1 rounded-lg bg-slate-900/80 hover:bg-slate-900 text-white font-medium transition cursor-pointer">
                                مشاهده پیش‌نمایش
                            </button>
                        </div>

                        <div class="p-5 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="font-bold text-gray-900 text-base">{{ BaseStructureRegistry::formatDisplayName((string) $item['title'], AssetRef::KIND_TEMPLATE . ':' . $item['slug'], false) }}</h3>
                                    <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_TEMPLATE }}:{{ $item['slug'] }}</div>
                                </div>
                                <span class="text-xs px-2.5 py-1 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-bold shrink-0">
                                    {{ number_format((int) ($effectivePrice ?? 0)) }} تومان
                                </span>
                            </div>
                            @if(!empty($item['description']))
                                <p class="text-xs text-gray-500 leading-5 line-clamp-2">{{ $item['description'] }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="p-5 pt-3 border-t border-gray-100 space-y-2">
                        @if($itemIsGranted ?? ($isGranted ?? false))
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200 font-medium w-full justify-center">
                                <x-core-ui::icon name="check" class="w-4 h-4 text-emerald-600" />
                                <span>فعال روی سایت شما</span>
                            </div>
                            <form method="POST" action="{{ route('admin.canvas-marketplace.apply-template') }}">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ $item['kind'] }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                                    اعمال / استفاده از قالب در Canvas
                                </button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}">
                                @csrf
                                <input type="hidden" name="asset_kind" value="{{ $item['kind'] }}">
                                <input type="hidden" name="asset_key" value="{{ $item['slug'] }}">
                                <button type="submit" class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center justify-center gap-1.5">
                                    <x-core-ui::icon name="shopping-cart" class="w-4 h-4" />
                                    <span>خرید / درخواست فعال‌سازی</span>
                                </button>
                            </form>
                            <button type="button" disabled aria-disabled="true"
                                    title="تا پیش از خرید یا ثبت لایسنس فعال، امکان اعمال این قالب وجود ندارد"
                                    class="w-full py-2 bg-gray-100 text-gray-400 border border-gray-200 rounded-xl text-xs font-semibold cursor-not-allowed flex items-center justify-center gap-1.5">
                                <span>🔒</span>
                                <span>اعمال / استفاده از قالب (قفل — نیازمند خرید)</span>
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">در حال حاضر قالب پولی با فیلترهای انتخابی ثبت نشده است.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- Live Header Preview Modal (ADR-091) --}}
    <div x-show="showHeaderPreviewModal" x-cloak data-testid="header-preview-modal"
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4"
         @keydown.escape.window="showHeaderPreviewModal = false">
        <div class="bg-white rounded-2xl max-w-6xl w-full p-5 shadow-2xl border border-gray-100 space-y-4"
             @click.outside="showHeaderPreviewModal = false">
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900" x-text="headerPreview?.title"></h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        <span x-text="headerPreview?.category_label"></span>
                        <span class="font-mono" dir="ltr" x-text="headerPreview?.slug"></span>
                    </p>
                </div>
                <button type="button" @click="showHeaderPreviewModal = false"
                        class="text-gray-400 hover:text-gray-600 text-lg leading-none cursor-pointer">×</button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 bg-gray-50 border border-gray-100 rounded-xl p-3">
                <div class="flex items-center gap-1 rounded-lg bg-white border border-gray-200 p-1">
                    <button type="button" @click="setHeaderPreviewDevice('desktop')"
                            :class="headerPreviewDevice === 'desktop' ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-md text-xs font-bold transition">دسکتاپ ۱۴۴۰</button>
                    <button type="button" @click="setHeaderPreviewDevice('tablet')"
                            :class="headerPreviewDevice === 'tablet' ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-md text-xs font-bold transition">تبلت ۷۶۸</button>
                    <button type="button" @click="setHeaderPreviewDevice('mobile')" data-testid="header-preview-device-mobile"
                            :class="headerPreviewDevice === 'mobile' ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-md text-xs font-bold transition">موبایل ۳۹۰</button>
                </div>

                <div class="flex items-center gap-1 rounded-lg bg-white border border-gray-200 p-1">
                    <button type="button" @click="setHeaderPreviewTheme('light')"
                            :class="headerPreviewTheme === 'light' ? 'bg-slate-900 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-md text-xs font-bold transition">روشن</button>
                    <button type="button" @click="setHeaderPreviewTheme('dark')" data-testid="header-preview-theme-dark"
                            :class="headerPreviewTheme === 'dark' ? 'bg-slate-900 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="px-3 py-1.5 rounded-md text-xs font-bold transition">تیره</button>
                </div>

                <button type="button" @click="scrollHeaderPreview()"
                        class="px-3 py-2 rounded-lg bg-white border border-gray-200 hover:bg-gray-100 text-gray-700 text-xs font-bold transition">
                    تست اسکرول
                </button>
            </div>

            <div class="rounded-xl overflow-hidden bg-slate-100 border border-gray-200 flex justify-center">
                <iframe id="header-preview-frame" data-testid="header-preview-frame"
                        :src="headerPreviewUrl"
                        :style="'width:' + (headerPreviewDevice === 'mobile' ? '390px' : (headerPreviewDevice === 'tablet' ? '768px' : '100%')) + ';height:70vh;max-width:100%'"
                        class="bg-white"
                        title="پیش‌نمایش زنده هدر"
                        loading="eager"
                        referrerpolicy="same-origin"></iframe>
            </div>

            <p x-show="headerApplyError" x-text="headerApplyError" class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2"></p>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3">
                <div class="space-y-1.5 max-w-xl">
                    <p class="text-xs text-gray-500">
                        پیش‌نمایش فقط‌خواندنی است. حالت پیش‌فرض <strong>فقط استایل</strong> را اعمال می‌کند و تمام محتوای فعلی شما حفظ می‌شود.
                    </p>
                    <template x-if="headerPreview?.is_granted">
                        <label class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 cursor-pointer">
                            <input type="checkbox" x-model="headerApplyFillEmptyDemo"
                                   class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                            <span class="text-xs leading-5 text-gray-700">
                                <span class="font-bold text-gray-900">تکمیل فیلدهای مقداردهی‌نشده با محتوای نمونه</span><br>
                                <span class="text-gray-500">در صورت فعال‌کردن این گزینه، فیلدهایی که هنوز در تنظیمات ذخیره نشده‌اند با محتوای نمونه این هدر تکمیل می‌شوند. مقادیر موجود، حتی اگر عمداً خالی باشند، تغییر نخواهند کرد.</span>
                            </span>
                        </label>
                    </template>
                </div>
                <div class="flex items-center gap-2">
                    <template x-if="headerPreview?.is_granted">
                        <div class="flex flex-wrap items-center gap-2">
                            <select x-model="headerApplyTarget" aria-label="بخش هدف اعمال استایل"
                                    class="px-3 py-2 rounded-xl border border-gray-300 bg-white text-xs text-gray-700 font-medium">
                                <option value="both">اعمال روی هر دو (منوی بالا + پایین موبایل)</option>
                                <option value="top_header">اعمال فقط روی منوی بالا</option>
                                <option value="mobile_bottom_bar">اعمال فقط روی منوی پایین موبایل</option>
                            </select>
                            <button type="button" @click="applyHeaderPreview()" :disabled="headerApplyBusy"
                                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed text-white rounded-xl text-xs font-bold transition">
                                <span x-show="!headerApplyBusy">اعمال روی هدر پایه</span>
                                <span x-show="headerApplyBusy">در حال اعمال...</span>
                            </button>
                        </div>
                    </template>
                    <template x-if="!headerPreview?.is_granted && headerPreview?.access_type === 'free' && Number(headerPreview?.discount_price ?? headerPreview?.price ?? 0) <= 0">
                        <form method="POST" action="{{ route('admin.canvas-marketplace.claim') }}">
                            @csrf
                            <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_HEADER }}">
                            <input type="hidden" name="asset_key" :value="headerPreview?.slug">
                            <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition">
                                دریافت دسترسی
                            </button>
                        </form>
                    </template>
                    <template x-if="!headerPreview?.is_granted && !(headerPreview?.access_type === 'free' && Number(headerPreview?.discount_price ?? headerPreview?.price ?? 0) <= 0)">
                        <form method="POST" action="{{ route('admin.canvas-marketplace.purchase') }}">
                            @csrf
                            <input type="hidden" name="asset_kind" value="{{ AssetRef::KIND_HEADER }}">
                            <input type="hidden" name="asset_key" :value="headerPreview?.slug">
                            <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition">
                                خرید و فعال‌سازی
                            </button>
                        </form>
                    </template>
                    <button type="button" @click="showHeaderPreviewModal = false"
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition">
                        بستن
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Template Preview Modal --}}
    <div x-show="showPreviewModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         @keydown.escape.window="showPreviewModal = false">
        <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-gray-100 space-y-4" @click.outside="showPreviewModal = false">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900" x-text="selectedPreview?.title"></h3>
                    <p class="text-xs text-gray-500 mt-0.5" x-text="selectedPreview?.category_label"></p>
                </div>
                <button type="button" @click="showPreviewModal = false" class="text-gray-400 hover:text-gray-600 text-lg leading-none cursor-pointer">✕</button>
            </div>
            <div class="rounded-xl overflow-hidden bg-slate-100 border border-gray-200 aspect-video flex items-center justify-center">
                <template x-if="selectedPreview?.preview_image">
                    <img :src="selectedPreview.preview_image" :alt="selectedPreview?.title" class="w-full h-full object-cover">
                </template>
                <template x-if="!selectedPreview?.preview_image">
                    <span class="text-xs text-gray-400">تصویر پیش‌نمایش برای این قالب ثبت نشده است.</span>
                </template>
            </div>
            <p class="text-xs text-gray-600 leading-6" x-text="selectedPreview?.description || 'توضیحی ثبت نشده است.'"></p>
            <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                <span class="text-sm font-bold text-purple-700" x-text="(selectedPreview?.effective_price ?? selectedPreview?.price ?? 0).toLocaleString() + ' تومان'"></span>
                <button type="button" @click="showPreviewModal = false"
                        class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition cursor-pointer">
                    بستن
                </button>
            </div>
        </div>
    </div>

    {{-- All Canvas Changes Modal --}}
    <div x-show="showAllChangesModal" x-cloak
         id="all-canvas-changes-modal"
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         @keydown.escape.window="showAllChangesModal = false">
        <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-gray-100 space-y-4" @click.outside="showAllChangesModal = false">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900">لاگ به‌روزرسانی و تغییرات دارایی‌های Canvas</h3>
                    <p class="text-xs text-gray-500 mt-0.5">تمام تغییرات ثبت‌شده از پنل ساس، به‌روزرسانی قالب و ویرایشگر سایت</p>
                </div>
                <button type="button" @click="showAllChangesModal = false" class="text-gray-400 hover:text-gray-600 text-lg leading-none cursor-pointer">✕</button>
            </div>
            <div class="space-y-2.5 max-h-96 overflow-y-auto pr-1">
                @forelse($recentChanges ?? collect() as $log)
                    <div class="p-3 rounded-xl border border-gray-100 bg-gray-50/70 flex items-start justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <p class="text-xs text-gray-800 leading-6">{{ $log->summary_fa }}</p>
                            <p class="text-[11px] text-gray-400" dir="ltr">{{ $log->asset_kind }} / {{ $log->asset_slug }}</p>
                        </div>
                        <div class="text-left shrink-0 space-y-1">
                            <span class="inline-block text-[11px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800">{{ $log->source_label }}</span>
                            <p class="text-[11px] text-gray-400 font-mono" dir="ltr">{{ \App\Helpers\Jalali::formatFa($log->occurred_at, 'Y/m/d H:i') ?: '—' }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-400 text-center py-6">هنوز تغییری برای دارایی‌های Canvas ثبت نشده است.</p>
                @endforelse
            </div>
            <div class="pt-2 border-t border-gray-100 flex justify-end">
                <button type="button" @click="showAllChangesModal = false"
                        class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition cursor-pointer">
                    بستن
                </button>
            </div>
        </div>
    </div>

    {{-- Changelog History Modal --}}
    <div x-show="showChangelogModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         @keydown.escape.window="showChangelogModal = false">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-100 space-y-4" @click.outside="showChangelogModal = false">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-xs">
                        v
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-gray-900" x-text="selectedChangelog?.title"></h3>
                        <p class="text-xs text-gray-500 font-mono" x-text="selectedChangelog?.slug"></p>
                    </div>
                </div>
                <button @click="showChangelogModal = false" class="text-gray-400 hover:text-gray-600 text-lg leading-none cursor-pointer">✕</button>
            </div>

            <div class="space-y-3 max-h-80 overflow-y-auto pr-1">
                {{-- Phase 2 (Axis 2) — the narrated change ledger comes first:
                     plain Persian sentences with old/new values, source and
                     Jalali date-time, exactly as recorded. --}}
                <template x-if="selectedChangelog?.change_log && selectedChangelog.change_log.length">
                    <div class="space-y-3">
                        <template x-for="(chg, idx) in selectedChangelog.change_log" :key="chg.fingerprint || idx">
                            <div class="p-3.5 rounded-xl border border-indigo-100 bg-indigo-50/40 space-y-2">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800" x-text="chg.source_label || 'نامشخص'"></span>
                                    <span class="text-[11px] text-gray-500 font-mono" dir="ltr" x-text="chg.occurred_at_jalali || chg.occurred_at || ''"></span>
                                </div>
                                <p class="text-xs text-gray-800 leading-6" x-text="chg.summary_fa"></p>
                                <div class="text-[10px] text-gray-400 font-mono" dir="ltr">
                                    <template x-if="chg.version_to">
                                        <span x-text="'v' + (chg.version_from || '—') + ' → v' + chg.version_to"></span>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Fallback: older platform builds that only expose the
                     version history. --}}
                <template x-if="!selectedChangelog?.change_log || selectedChangelog.change_log.length === 0">
                    <div class="space-y-3">
                        <template x-for="(ver, idx) in (selectedChangelog?.versions_history || [])" :key="idx">
                            <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/70 space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-mono font-bold px-2 py-0.5 rounded bg-indigo-100 text-indigo-800" dir="ltr" x-text="'v' + ver.version"></span>
                                    <span class="text-[11px] text-gray-400 font-mono" x-text="ver.published_at || 'نسخه جاری'"></span>
                                </div>
                                <p class="text-xs text-gray-700 leading-5" x-text="ver.changelog || 'تغییرات ثبت نشده است.'"></p>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="(!selectedChangelog?.change_log || selectedChangelog.change_log.length === 0) && (!selectedChangelog?.versions_history || selectedChangelog?.versions_history.length === 0)">
                    <p class="text-xs text-gray-400 text-center py-4">تاریخچه تغییری برای این دارایی ثبت نشده است.</p>
                </template>
            </div>

            <div class="pt-2 border-t border-gray-100 flex justify-end">
                <button type="button" @click="showChangelogModal = false"
                        class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition cursor-pointer">
                    بستن
                </button>
            </div>
        </div>
    </div>

</div>
@endsection
