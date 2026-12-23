<style>
.tb-wl-drawer { position: fixed; inset: 0; z-index: 10000; display: flex; flex-direction: column; align-items: center; }
.tb-wl-drawer[hidden] { display: none; }
.tb-wl-drawer__backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); backdrop-filter: blur(2px); }
.tb-wl-drawer__panel { position: relative; z-index: 1; width: min(640px, calc(100vw - 24px)); max-height: 80vh; margin-top: 12px; background: #fff; border-radius: 16px; box-shadow: 0 20px 50px rgba(13,42,76,.22); display: flex; flex-direction: column; overflow: hidden; animation: tbWlSlideDown .2s ease; font-family: Vazirmatn, Tahoma, sans-serif; }
@keyframes tbWlSlideDown { from { opacity: 0; transform: translateY(-16px); } to { opacity: 1; transform: none; } }
.tb-wl-drawer__head { padding: 14px 18px; border-bottom: 1px solid #e7edf4; display: flex; align-items: center; justify-content: space-between; }
.tb-wl-drawer__head strong { font-size: 15px; color: #12365f; }
.tb-wl-drawer__close { border: 0; background: #f1f5f9; width: 32px; height: 32px; border-radius: 8px; font-size: 18px; cursor: pointer; color: #475569; }
.tb-wl-drawer__body { padding: 14px 18px; overflow-y: auto; flex: 1; }
.tb-wl-drawer__list { display: grid; gap: 10px; }
.tb-wl-drawer__item { display: flex; align-items: center; gap: 12px; padding: 8px; border: 1px solid #f1f5f9; border-radius: 12px; text-decoration: none; color: inherit; }
.tb-wl-drawer__item:hover { background: #f8fafc; border-color: #dbeafe; }
.tb-wl-drawer__item img { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; background: #f1f5f9; flex-shrink: 0; }
.tb-wl-drawer__info { flex: 1; min-width: 0; }
.tb-wl-drawer__title { font-size: 13px; font-weight: 700; color: #172b45; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tb-wl-drawer__price { font-size: 12px; font-weight: 700; color: #0867db; margin-top: 4px; }
.tb-wl-drawer__empty { text-align: center; padding: 28px 12px; color: #64748b; font-size: 13px; }
.tb-wl-drawer__foot { padding: 12px 18px; border-top: 1px solid #e7edf4; display: flex; gap: 10px; background: #f8fafc; }
.tb-wl-drawer__btn { flex: 1; text-align: center; padding: 10px 14px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; }
.tb-wl-drawer__btn--primary { background: #0867db; color: #fff; }
.tb-wl-drawer__btn--secondary { background: #fff; color: #12365f; border: 1px solid #cbd5e1; }
</style>
<div id="tb-wl-drawer" class="tb-wl-drawer" hidden>
  <div class="tb-wl-drawer__backdrop" data-tb-wl-close></div>
  <div class="tb-wl-drawer__panel" role="dialog" aria-label="لیست علاقه‌مندی‌ها">
    <div class="tb-wl-drawer__head">
      <strong>لیست علاقه‌مندی‌ها</strong>
      <button type="button" class="tb-wl-drawer__close" data-tb-wl-close aria-label="بستن">×</button>
    </div>
    <div class="tb-wl-drawer__body" id="tb-wl-drawer-body">
      <div class="tb-wl-drawer__empty">در حال بارگذاری...</div>
    </div>
    <div class="tb-wl-drawer__foot">
      <a href="{{ route('shop.wishlist') }}" class="tb-wl-drawer__btn tb-wl-drawer__btn--primary">مشاهده همه علاقه‌مندی‌ها</a>
      <a href="{{ route('home') }}" class="tb-wl-drawer__btn tb-wl-drawer__btn--secondary">صفحه اصلی</a>
    </div>
  </div>
</div>
<script>
(function () {
  var drawer = document.getElementById('tb-wl-drawer');
  var body = document.getElementById('tb-wl-drawer-body');
  if (!drawer || !body) return;
  function esc(s) { return String(s || '').replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); }
  function openWl() {
    drawer.hidden = false;
    body.innerHTML = '<div class="tb-wl-drawer__empty">در حال بارگذاری...</div>';
    fetch('/shop/wishlist/mini', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        var items = Array.isArray(data && data.items) ? data.items : [];
        document.querySelectorAll('[data-tb-wishlist-count]').forEach(function (badge) {
          badge.textContent = String(items.length).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; });
          badge.hidden = items.length === 0;
        });
        if (!items.length) {
          body.innerHTML = '<div class="tb-wl-drawer__empty">لیست علاقه‌مندی‌های شما خالی است.</div>';
          return;
        }
        body.innerHTML = '<div class="tb-wl-drawer__list">' + items.map(function (it) {
          return '<a class="tb-wl-drawer__item" href="' + esc(it.url) + '">'
            + (it.image ? '<img src="' + esc(it.image) + '" alt="' + esc(it.title) + '">' : '')
            + '<div class="tb-wl-drawer__info"><div class="tb-wl-drawer__title">' + esc(it.title) + '</div><div class="tb-wl-drawer__price">' + (it.price_html || '') + '</div></div>'
            + '</a>';
        }).join('') + '</div>';
      })
      .catch(function () {
        body.innerHTML = '<div class="tb-wl-drawer__empty">خطا در دریافت اطلاعات.</div>';
      });
  }
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest && e.target.closest('.tb-nav-header-wishlist');
    if (trigger) { e.preventDefault(); openWl(); return; }
    if (e.target.closest && e.target.closest('[data-tb-wl-close]')) { drawer.hidden = true; }
  });
})();
</script>
