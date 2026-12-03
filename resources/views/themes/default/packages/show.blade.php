@extends('themes.default.layout')

@section('title', ($package['title'] ?? 'پکیج طراحی سایت') . ' — سفارش')
@section('meta_description', $package['subtitle'] ?? 'جزئیات پکیج طراحی سایت و ثبت سفارش')

@push('head')
<style>
.pkg-detail{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:1.5rem;align-items:start}
.pkg-detail-card{background:var(--tb-surface,#fff);border:1px solid var(--tb-border,#e5e7eb);border-radius:1.25rem;padding:1.5rem;box-shadow:0 1px 3px rgba(15,23,42,.06)}
.pkg-detail h1{margin:0 0 .5rem;font-size:clamp(1.5rem,3vw,2rem);font-weight:900;line-height:1.35}
.pkg-detail-sub{color:var(--tb-text-muted,#6b7280);line-height:1.8;margin:0 0 1rem}
.pkg-detail-price{display:flex;align-items:baseline;gap:.6rem;flex-wrap:wrap;margin:.5rem 0 1rem}
.pkg-detail-price strong{font-size:1.7rem;color:var(--tb-primary,#4f46e5)}
.pkg-detail-price del{color:#9ca3af}
.pkg-detail-features{list-style:none;padding:0;margin:0;display:grid;gap:.6rem}
.pkg-detail-features li{position:relative;padding-right:1.55rem;line-height:1.7;color:var(--tb-text-muted,#374151)}
.pkg-detail-features li::before{content:"✓";position:absolute;right:0;top:.05rem;color:#16a34a;font-weight:900}
.pkg-form .form-label{display:block;font-size:.85rem;font-weight:700;margin-bottom:.4rem;color:var(--tb-text,#1f2937)}
.pkg-form .form-control{width:100%;padding:.7rem .85rem;border:1px solid var(--tb-border,#d1d5db);border-radius:.65rem;font-size:.95rem;background:var(--tb-surface,#fff);color:var(--tb-text,#111827);box-sizing:border-box}
.pkg-form .form-control:focus{outline:none;border-color:var(--tb-primary,#4f46e5);box-shadow:0 0 0 3px rgba(79,70,229,.16)}
.pkg-form .field{margin-bottom:.85rem}
.pkg-form .pkg-submit{width:100%;padding:.85rem 1rem;border:none;border-radius:.75rem;background:var(--tb-primary,#4f46e5);color:#fff;font-size:1rem;font-weight:800;cursor:pointer;transition:opacity .15s}
.pkg-form .pkg-submit:hover{opacity:.92}
.pkg-note{font-size:.78rem;color:var(--tb-text-muted,#6b7280);line-height:1.7;margin:.75rem 0 0}
.pkg-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:.7rem .9rem;border-radius:.65rem;font-size:.85rem;margin-bottom:.9rem}
@media (max-width:900px){.pkg-detail{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<div style="margin-bottom:1rem;font-size:.85rem;color:#6b7280">
    <a href="{{ route('packages.index') }}" style="color:var(--tb-primary,#4f46e5);text-decoration:none">پکیج‌ها</a>
    <span style="margin:0 .4rem">/</span>
    <span>{{ $package['title'] ?? '' }}</span>
</div>

<div class="pkg-detail">
    <div class="pkg-detail-card">
        @if(!empty($package['badge_text']))
            <span style="display:inline-block;background:#eef2ff;color:#3730a3;font-size:.75rem;font-weight:800;padding:.25rem .7rem;border-radius:9999px;margin-bottom:.6rem">{{ $package['badge_text'] }}</span>
        @endif
        <h1>{{ $package['title'] ?? '' }}</h1>
        @if(!empty($package['subtitle']))
            <p class="pkg-detail-sub">{{ $package['subtitle'] }}</p>
        @endif

        <div class="pkg-detail-price">
            <strong>{{ price_fa((int) ($package['effective_price'] ?? $package['price'] ?? 0)) }}</strong>
            @if(!empty($package['has_discount']))
                <del>{{ price_fa((int) ($package['price'] ?? 0)) }}</del>
                <span class="pkg-discount" style="background:#dcfce7;color:#166534;font-size:.75rem;font-weight:800;padding:.2rem .55rem;border-radius:9999px">{{ (int) ($package['discount_percent'] ?? 0) }}٪ تخفیف</span>
            @endif
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1.1rem">
            <span class="pkg-chip" style="font-size:.75rem;background:#f1f5f9;color:#334155;border-radius:9999px;padding:.25rem .65rem">{{ $package['billing_cycle_label'] ?? 'یک‌باره' }}</span>
            @if(!empty($package['delivery_days']))
                <span class="pkg-chip" style="font-size:.75rem;background:#f1f5f9;color:#334155;border-radius:9999px;padding:.25rem .65rem">تحویل {{ (int) $package['delivery_days'] }} روزه</span>
            @endif
            <span class="pkg-chip" style="font-size:.75rem;background:#f1f5f9;color:#334155;border-radius:9999px;padding:.25rem .65rem">{{ $package['checkout_mode'] === 'direct_payment' ? 'پرداخت آنلاین' : 'ثبت درخواست / پیش‌فاکتور' }}</span>
        </div>

        @if(!empty($package['description']))
            <div style="line-height:1.9;color:var(--tb-text-muted,#374151);margin-bottom:1.25rem">{!! nl2br(e($package['description'])) !!}</div>
        @endif

        @if(!empty($package['features']))
            <h2 style="font-size:1rem;font-weight:800;margin:0 0 .75rem">این پکیج شامل:</h2>
            <ul class="pkg-detail-features">
                @foreach($package['features'] as $feature)
                    <li>{{ $feature }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="pkg-detail-card pkg-form">
        <h2 style="font-size:1rem;font-weight:900;margin:0 0 .9rem">ثبت سفارش</h2>

        @if($errors->any())
            <div class="pkg-error">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="post" action="{{ route('packages.order', $package['slug'] ?? '') }}">
            @csrf
            <div class="field">
                <label class="form-label" for="pkg-name">نام و نام خانوادگی</label>
                <input id="pkg-name" class="form-control" type="text" name="customer_name" value="{{ old('customer_name', auth()->user()?->name) }}" required>
            </div>
            <div class="field">
                <label class="form-label" for="pkg-phone">شماره موبایل</label>
                <input id="pkg-phone" class="form-control" type="tel" name="customer_phone" dir="ltr" value="{{ old('customer_phone', auth()->user()?->mobile) }}" required>
            </div>
            <div class="field">
                <label class="form-label" for="pkg-email">ایمیل (اختیاری)</label>
                <input id="pkg-email" class="form-control" type="email" name="customer_email" dir="ltr" value="{{ old('customer_email', auth()->user()?->email) }}">
            </div>
            <div class="field">
                <label class="form-label" for="pkg-domain">دامنه یا نام کسب‌وکار</label>
                <input id="pkg-domain" class="form-control" type="text" name="domain_or_business" value="{{ old('domain_or_business') }}" placeholder="مثلاً example.ir یا نام شرکت">
            </div>
            <div class="field">
                <label class="form-label" for="pkg-notes">توضیحات (اختیاری)</label>
                <textarea id="pkg-notes" class="form-control" name="notes" rows="3">{{ old('notes') }}</textarea>
            </div>

            <button type="submit" class="pkg-submit">
                {{ $package['checkout_mode'] === 'direct_payment' ? 'پرداخت آنلاین' : 'ثبت درخواست و دریافت پیش‌فاکتور' }}
            </button>

            <p class="pkg-note">
                @if($package['checkout_mode'] === 'direct_payment')
                    پس از ثبت فرم به درگاه پرداخت امن منتقل می‌شوید. پس از پرداخت موفق، شماره سفارش برای شما نمایش داده می‌شود.
                @else
                    درخواست شما بلافاصله ثبت می‌شود و شماره پیگیری برای هماهنگی و ارسال پیش‌فاکتور نمایش داده می‌شود.
                @endif
            </p>
        </form>
    </div>
</div>
@endsection
