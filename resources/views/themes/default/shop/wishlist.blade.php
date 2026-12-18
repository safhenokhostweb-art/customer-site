@extends('themes.default.layout')
@section('title', 'علاقه‌مندی‌ها')
@section('breadcrumb')
    <a href="{{ route('home') }}">خانه</a><span class="mx-2">/</span>
    <a href="{{ route('shop.index') }}">فروشگاه</a><span class="mx-2">/</span><span>علاقه‌مندی‌ها</span>
@endsection

@push('head')
<style>
.wl-pg { padding: 0 0 3rem; font-family: Vazirmatn, Tahoma, sans-serif; }
.wl-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; flex-wrap: wrap; }
.wl-title { font-size: 1.4rem; font-weight: 800; color: #12365f; margin: 0; display: flex; align-items: center; gap: .6rem; }
.wl-count { background: #eaf3ff; color: #0867db; font-size: .8rem; font-weight: 700; padding: .25rem .75rem; border-radius: 999px; }
.wl-empty { text-align: center; padding: 3.5rem 1.5rem; background: #fff; border: 1px dashed #cbd5e1; border-radius: 1.25rem; }
.wl-empty p { color: #64748b; margin: 0 0 1.25rem; font-size: .95rem; }
.wl-empty a { display: inline-block; padding: .7rem 1.6rem; background: #0867db; color: #fff; border-radius: .75rem; font-weight: 700; font-size: .9rem; text-decoration: none; }
.wl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 1.25rem; }
.wl-card { background: #fff; border: 1px solid #e7edf4; border-radius: 1rem; overflow: hidden; display: flex; flex-direction: column; transition: transform .18s, box-shadow .18s; }
.wl-card:hover { transform: translateY(-3px); box-shadow: 0 12px 28px rgba(13,42,76,.08); }
.wl-img-wrap { display: block; aspect-ratio: 4 / 3; background: #f8fafc; overflow: hidden; }
.wl-img-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
.wl-body { padding: 1rem; display: flex; flex-direction: column; flex: 1; gap: .65rem; }
.wl-name { font-size: .95rem; font-weight: 700; color: #172b45; text-decoration: none; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.wl-name:hover { color: #0867db; }
.wl-price { font-size: .95rem; font-weight: 800; color: #0867db; margin-top: auto; }
.wl-actions { display: flex; align-items: center; gap: .5rem; padding-top: .5rem; border-top: 1px solid #f1f5f9; }
.wl-btn-view { flex: 1; text-align: center; padding: .5rem .75rem; background: #eaf3ff; color: #0867db; border-radius: .6rem; font-size: .8rem; font-weight: 700; text-decoration: none; }
.wl-btn-del { padding: .5rem .75rem; background: #fff1f2; color: #e83c4d; border: 0; border-radius: .6rem; font-size: .8rem; font-weight: 700; cursor: pointer; }
</style>
@endpush

@section('content')
<div class="wl-pg">
    <div class="wl-head">
        <h1 class="wl-title">علاقه‌مندی‌ها</h1>
        @if(!$items->isEmpty())
            <span class="wl-count">{{ $items->count() }} محصول</span>
        @endif
    </div>

    @if($items->isEmpty())
        <div class="wl-empty">
            <p>لیست علاقه‌مندی‌های شما در حال حاضر خالی است.</p>
            <a href="{{ route('shop.index') }}">مشاهده محصولات فروشگاه</a>
        </div>
    @else
        <div class="wl-grid">
            @foreach($items as $wi)
                @php
                    $p = $wi->product;
                    $rawImg = $p?->image ?? $p?->thumbnail ?? $p?->featured_image ?? null;
                    $img = $rawImg ? \App\Helpers\ImageHelper::url($rawImg) : null;
                @endphp
                @if($p)
                    <article class="wl-card">
                        <a href="{{ route('shop.show', $p->slug) }}" class="wl-img-wrap">
                            @if($img)
                                <img src="{{ $img }}" alt="{{ $p->title }}" loading="lazy">
                            @endif
                        </a>
                        <div class="wl-body">
                            <a href="{{ route('shop.show', $p->slug) }}" class="wl-name">{{ $p->title }}</a>
                            <div class="wl-price">{!! \App\Helpers\CurrencyHelper::formatPrice($p->display_price) !!}</div>
                            <div class="wl-actions">
                                <a href="{{ route('shop.show', $p->slug) }}" class="wl-btn-view">مشاهده محصول</a>
                                <form method="post" action="{{ route('shop.wishlist.toggle', $p) }}">@csrf
                                    <button type="submit" class="wl-btn-del">حذف</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endif
            @endforeach
        </div>
    @endif
</div>
@endsection
