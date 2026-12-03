@extends('admin.layout')
@section('title', 'سفارش‌های پکیج‌ها و خدمات')
@section('header', 'سفارش‌های پکیج‌ها و خدمات')

@section('content')
<div class="admin-page">
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between;margin-bottom:1rem">
        <div style="color:#475569;font-size:.9rem">
            سفارش‌های ثبت‌شده از ویترین این سایت. مدیریت وضعیت و یادداشت در پنل پلتفرم انجام می‌شود.
        </div>
        <a href="{{ route('packages.index') }}" class="btn btn-secondary" style="text-decoration:none">مشاهده ویترین پکیج‌ها</a>
    </div>

    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:1rem;overflow:hidden;box-shadow:0 1px 4px rgba(15,23,42,.05)">
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.85rem;min-width:900px">
                <thead style="background:#f8fafc">
                    <tr style="text-align:right;color:#475569">
                        <th style="padding:.75rem">شماره سفارش</th>
                        <th style="padding:.75rem">پکیج</th>
                        <th style="padding:.75rem">مشتری</th>
                        <th style="padding:.75rem">دامنه / کسب‌وکار</th>
                        <th style="padding:.75rem">مبلغ</th>
                        <th style="padding:.75rem">پرداخت</th>
                        <th style="padding:.75rem">وضعیت</th>
                        <th style="padding:.75rem">تاریخ</th>
                        <th style="padding:.75rem"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr style="border-top:1px solid #eef2f7">
                            <td style="padding:.75rem;font-family:monospace;font-size:.78rem">{{ $order['order_number'] ?? '—' }}</td>
                            <td style="padding:.75rem">{{ $order['package_title'] ?? '—' }}</td>
                            <td style="padding:.75rem">
                                <div style="font-weight:600">{{ $order['customer_name'] ?? '—' }}</div>
                                <div style="color:#64748b;font-size:.75rem;font-family:monospace" dir="ltr">{{ $order['customer_phone'] ?? '' }}</div>
                            </td>
                            <td style="padding:.75rem">{{ $order['domain_or_business'] ?: '—' }}</td>
                            <td style="padding:.75rem">{{ price_fa((int) ($order['amount'] ?? 0)) }}</td>
                            <td style="padding:.75rem">
                                @php($pay = $order['payment_status'] ?? 'unpaid')
                                <span style="display:inline-flex;padding:.15rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;background:{{ $pay === 'paid' ? '#dcfce7' : ($pay === 'failed' ? '#fee2e2' : '#fef9c3') }};color:{{ $pay === 'paid' ? '#166534' : ($pay === 'failed' ? '#991b1b' : '#92400e') }}">
                                    {{ $order['payment_status_label'] ?? $pay }}
                                </span>
                            </td>
                            <td style="padding:.75rem">{{ $order['status_label'] ?? ($order['status'] ?? '—') }}</td>
                            <td style="padding:.75rem;font-size:.75rem">{{ $order['created_at'] ? \Illuminate\Support\Carbon::parse($order['created_at'])->format('Y/m/d H:i') : '—' }}</td>
                            <td style="padding:.75rem">
                                <a href="{{ route('admin.saas-packages.orders.show', $order['order_number'] ?? '') }}" style="color:#4f46e5;text-decoration:none;font-size:.78rem">جزئیات</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" style="padding:2rem;text-align:center;color:#64748b">
                                هنوز سفارشی از ویترین ثبت نشده است.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
