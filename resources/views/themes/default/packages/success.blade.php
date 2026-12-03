@extends('themes.default.layout')

@section('title', 'سفارش شما ثبت شد')

@section('content')
<div style="max-width:38rem;margin:2rem auto;background:var(--tb-surface,#fff);border:1px solid var(--tb-border,#e5e7eb);border-radius:1.25rem;padding:2rem;text-align:center;box-shadow:0 10px 30px rgba(15,23,42,.08)">
    <div style="width:4rem;height:4rem;margin:0 auto 1rem;border-radius:9999px;background:#dcfce7;color:#166534;display:flex;align-items:center;justify-content:center;font-size:2rem">✓</div>
    <h1 style="margin:0 0 .5rem;font-size:1.5rem;font-weight:900">سفارش شما ثبت شد</h1>
    <p style="color:var(--tb-text-muted,#6b7280);line-height:1.8;margin:0 0 1.25rem">
        {{ ($order['payment_status'] ?? '') === 'paid' ? 'پرداخت شما با موفقیت انجام شد.' : 'درخواست شما دریافت شد و کارشناسان ما برای هماهنگی با شما تماس می‌گیرند.' }}
    </p>

    <div style="background:var(--tb-background,#f8fafc);border:1px dashed var(--tb-border,#cbd5e1);border-radius:1rem;padding:1rem;margin-bottom:1.25rem">
        <div style="font-size:.8rem;color:#64748b;margin-bottom:.35rem">شماره پیگیری سفارش</div>
        <div style="font-size:1.35rem;font-weight:900;font-family:monospace;letter-spacing:.05em">{{ $order['order_number'] ?? '—' }}</div>
        @if(!empty($order['title']))
            <div style="margin-top:.6rem;font-size:.85rem;color:#475569">پکیج: {{ $order['title'] }}</div>
        @endif
        @if(isset($order['amount']))
            <div style="margin-top:.2rem;font-size:.85rem;color:#475569">مبلغ: {{ price_fa((int) $order['amount']) }}</div>
        @endif
        @if(!empty($order['gateway_ref']))
            <div style="margin-top:.2rem;font-size:.8rem;color:#475569;font-family:monospace">کد رهگیری پرداخت: {{ $order['gateway_ref'] }}</div>
        @endif
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:.6rem;justify-content:center">
        <a href="{{ route('packages.index') }}" style="padding:.7rem 1.2rem;border-radius:.75rem;background:var(--tb-primary,#4f46e5);color:#fff;text-decoration:none;font-weight:800">بازگشت به پکیج‌ها</a>
        <a href="{{ route('home') }}" style="padding:.7rem 1.2rem;border-radius:.75rem;border:1px solid var(--tb-border,#d1d5db);color:inherit;text-decoration:none;font-weight:700">صفحه اصلی</a>
    </div>
</div>
@endsection
