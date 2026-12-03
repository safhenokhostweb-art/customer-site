@extends('admin.layout')
@section('title', 'جزئیات سفارش')
@section('header', 'جزئیات سفارش ' . ($order['order_number'] ?? ''))

@section('content')
<div class="admin-page">
    <div style="margin-bottom:1rem">
        <a href="{{ route('admin.saas-packages.orders.index') }}" class="btn btn-secondary" style="text-decoration:none">بازگشت به سفارش‌ها</a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem">
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:1.25rem">
            <h3 style="margin:0 0 .75rem;font-size:1rem;font-weight:800">اطلاعات سفارش</h3>
            <dl style="display:grid;gap:.6rem;font-size:.85rem;margin:0">
                <div><dt style="color:#64748b">شماره سفارش</dt><dd style="margin:0;font-family:monospace">{{ $order['order_number'] ?? '—' }}</dd></div>
                <div><dt style="color:#64748b">پکیج</dt><dd style="margin:0">{{ $order['package_title'] ?? '—' }}</dd></div>
                <div><dt style="color:#64748b">مبلغ</dt><dd style="margin:0">{{ price_fa((int) ($order['amount'] ?? 0)) }}</dd></div>
                <div><dt style="color:#64748b">حالت فروش</dt><dd style="margin:0">{{ $order['checkout_mode_label'] ?? ($order['checkout_mode'] ?? '—') }}</dd></div>
                <div><dt style="color:#64748b">وضعیت پرداخت</dt><dd style="margin:0">{{ $order['payment_status_label'] ?? ($order['payment_status'] ?? '—') }}</dd></div>
                <div><dt style="color:#64748b">کد رهگیری درگاه</dt><dd style="margin:0;font-family:monospace;font-size:.78rem">{{ $order['gateway_ref'] ?: '—' }}</dd></div>
                <div><dt style="color:#64748b">وضعیت سفارش</dt><dd style="margin:0">{{ $order['status_label'] ?? ($order['status'] ?? '—') }}</dd></div>
                <div><dt style="color:#64748b">تاریخ ثبت</dt><dd style="margin:0">{{ $order['created_at'] ? \Illuminate\Support\Carbon::parse($order['created_at'])->format('Y/m/d H:i') : '—' }}</dd></div>
            </dl>
        </div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:1.25rem">
            <h3 style="margin:0 0 .75rem;font-size:1rem;font-weight:800">اطلاعات مشتری</h3>
            <dl style="display:grid;gap:.6rem;font-size:.85rem;margin:0">
                <div><dt style="color:#64748b">نام</dt><dd style="margin:0">{{ $order['customer_name'] ?? '—' }}</dd></div>
                <div><dt style="color:#64748b">موبایل</dt><dd style="margin:0;font-family:monospace" dir="ltr">{{ $order['customer_phone'] ?? '—' }}</dd></div>
                <div><dt style="color:#64748b">دامنه / کسب‌وکار</dt><dd style="margin:0">{{ $order['domain_or_business'] ?: '—' }}</dd></div>
            </dl>
            <p style="margin-top:1rem;color:#64748b;font-size:.8rem">
                تغییر وضعیت و ثبت یادداشت ادمین در پنل پلتفرم (ساس) انجام می‌شود.
            </p>
        </div>
    </div>
</div>
@endsection
