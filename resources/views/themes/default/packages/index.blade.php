@extends('themes.default.layout')

@section('title', 'پکیج‌ها و خدمات طراحی سایت')
@section('meta_description', 'پکیج‌های طراحی سایت، خدمات و پشتیبانی؛ انتخاب و ثبت سفارش آنلاین.')

@push('head')
<style>
.pkg-page{max-width:100%;overflow-x:hidden}
.pkg-hero{position:relative;padding:3rem 1.5rem;border-radius:1.25rem;background:linear-gradient(135deg,#1e1b4b,#4338ca 55%,#6366f1);color:#fff;text-align:center;margin-bottom:2rem;overflow:hidden}
.pkg-hero::after{content:"";position:absolute;inset:auto -10% -60% -10%;height:70%;background:radial-gradient(circle at 50% 0,rgba(255,255,255,.22),transparent 65%);pointer-events:none}
.pkg-hero h1{margin:0 0 .6rem;font-size:clamp(1.7rem,4vw,2.5rem);font-weight:900;line-height:1.25}
.pkg-hero p{margin:0 auto;max-width:42rem;opacity:.9;font-size:1.05rem;line-height:1.8}
.pkg-pills{display:flex;flex-wrap:wrap;gap:.5rem;justify-content:center;margin:0 0 1.75rem}
.pkg-pill{padding:.45rem 1rem;border-radius:9999px;font-size:.85rem;text-decoration:none;background:#eef2ff;color:#3730a3;font-weight:700;transition:.15s}
.pkg-pill:hover{background:#e0e7ff}
.pkg-pill.is-active{background:#1e1b4b;color:#fff}
.pkg-grid{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(250px,1fr))}
.pkg-card{display:flex;flex-direction:column;background:var(--tb-surface,#fff);border:1px solid var(--tb-border,#e5e7eb);border-radius:1.25rem;padding:1.5rem;text-decoration:none;color:inherit;box-shadow:0 1px 3px rgba(15,23,42,.06);transition:transform .18s,box-shadow .18s,border-color .18s;position:relative}
.pkg-card:hover{transform:translateY(-4px);box-shadow:0 14px 34px rgba(30,27,75,.14)}
.pkg-card.is-featured{border-width:2px;border-color:var(--pkg-highlight,#4f46e5);box-shadow:0 10px 30px rgba(79,70,229,.18)}
.pkg-badge{position:absolute;top:-.75rem;right:1.25rem;background:var(--pkg-highlight,#4f46e5);color:#fff;font-size:.72rem;font-weight:800;padding:.25rem .7rem;border-radius:9999px}
.pkg-title{margin:.25rem 0 .35rem;font-size:1.15rem;font-weight:800}
.pkg-subtitle{margin:0 0 .75rem;color:var(--tb-text-muted,#6b7280);font-size:.9rem;line-height:1.6}
.pkg-price{display:flex;align-items:baseline;gap:.5rem;flex-wrap:wrap;margin:.25rem 0 .75rem}
.pkg-price-current{font-size:1.35rem;font-weight:900;color:var(--tb-primary,#4f46e5)}
.pkg-price-old{color:#9ca3af;text-decoration:line-through;font-size:.85rem}
.pkg-discount{background:#dcfce7;color:#166534;font-size:.72rem;font-weight:800;padding:.15rem .5rem;border-radius:9999px}
.pkg-features{list-style:none;padding:0;margin:.25rem 0 1.25rem;display:flex;flex-direction:column;gap:.45rem}
.pkg-features li{position:relative;padding-right:1.4rem;font-size:.86rem;color:var(--tb-text-muted,#4b5563);line-height:1.55}
.pkg-features li::before{content:"✓";position:absolute;right:0;top:0;color:#16a34a;font-weight:900}
.pkg-meta{display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem}
.pkg-chip{font-size:.72rem;background:#f1f5f9;color:#334155;border-radius:9999px;padding:.2rem .6rem}
.pkg-cta{margin-top:auto;display:block;text-align:center;padding:.75rem 1rem;border-radius:.75rem;background:var(--pkg-highlight,#4f46e5);color:#fff;text-decoration:none;font-weight:800;transition:opacity .15s}
.pkg-cta:hover{opacity:.92}
.pkg-empty{grid-column:1/-1;text-align:center;padding:3rem 1.5rem;background:var(--tb-background,#f8fafc);border:1px dashed var(--tb-border,#cbd5e1);border-radius:1rem;color:var(--tb-text-muted,#64748b)}
@media (max-width:640px){.pkg-hero{padding:2.25rem 1.1rem}.pkg-grid{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<div class="pkg-page" style="--pkg-highlight:#4f46e5">
    <section class="pkg-hero">
        <h1>پکیج‌ها و خدمات طراحی سایت</h1>
        <p>از سایت شرکتی تا فروشگاه اینترنتی و پشتیبانی سالانه؛ پکیج مناسب کسب‌وکار خود را انتخاب کنید و همین‌جا سفارش دهید.</p>
    </section>

    @if(!empty($allCategories))
        <nav class="pkg-pills" aria-label="دسته‌بندی پکیج‌ها">
            <a class="pkg-pill {{ !$activeCategory ? 'is-active' : '' }}" href="{{ route('packages.index') }}">همه</a>
            @foreach($allCategories as $category)
                <a class="pkg-pill {{ $activeCategory === ($category['slug'] ?? null) ? 'is-active' : '' }}"
                   href="{{ route('packages.index', ['category' => $category['slug'] ?? '']) }}">
                    {{ $category['title'] ?? 'دسته‌بندی' }}
                </a>
            @endforeach
        </nav>
    @endif

    <div class="pkg-grid">
        @php($rendered = 0)
        @foreach($categories as $category)
            @foreach(($category['packages'] ?? []) as $package)
                @php($rendered++)
                @php($highlight = '#4f46e5')
                <article class="pkg-card {{ !empty($package['is_featured']) ? 'is-featured' : '' }}" style="--pkg-highlight:{{ $highlight }}">
                    @if(!empty($package['badge_text']))
                        <span class="pkg-badge">{{ $package['badge_text'] }}</span>
                    @endif

                    <h2 class="pkg-title">{{ $package['title'] ?? '' }}</h2>
                    @if(!empty($package['subtitle']))
                        <p class="pkg-subtitle">{{ $package['subtitle'] }}</p>
                    @endif

                    <div class="pkg-price">
                        <span class="pkg-price-current">{{ price_fa((int) ($package['effective_price'] ?? $package['price'] ?? 0)) }}</span>
                        @if(!empty($package['has_discount']))
                            <span class="pkg-price-old">{{ price_fa((int) ($package['price'] ?? 0)) }}</span>
                            <span class="pkg-discount">{{ (int) ($package['discount_percent'] ?? 0) }}٪ تخفیف</span>
                        @endif
                    </div>

                    <div class="pkg-meta">
                        <span class="pkg-chip">{{ $package['billing_cycle_label'] ?? 'یک‌باره' }}</span>
                        @if(!empty($package['delivery_days']))
                            <span class="pkg-chip">تحویل {{ (int) $package['delivery_days'] }} روزه</span>
                        @endif
                        <span class="pkg-chip">{{ $package['checkout_mode'] === 'direct_payment' ? 'پرداخت آنلاین' : 'ثبت درخواست' }}</span>
                    </div>

                    @if(!empty($package['features']))
                        <ul class="pkg-features">
                            @foreach(array_slice($package['features'], 0, 6) as $feature)
                                <li>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <a class="pkg-cta" href="{{ route('packages.show', $package['slug'] ?? '') }}">
                        {{ $package['checkout_mode'] === 'direct_payment' ? 'خرید و پرداخت آنلاین' : 'ثبت درخواست' }}
                    </a>
                </article>
            @endforeach
        @endforeach

        @if($rendered === 0)
            <div class="pkg-empty">
                <strong>در حال حاضر پکیج فعالی وجود ندارد.</strong>
                <p style="margin:.5rem 0 0">به‌زودی پکیج‌های جدید اضافه می‌شوند.</p>
            </div>
        @endif
    </div>
</div>
@endsection
