{{-- ADR-091: live marketplace preview content. It is intentionally
     self-contained so the header is rendered by the canonical BlockRenderer
     while the page below it still has enough height and detail to exercise
     sticky/shrink, hover, dark mode and mobile layouts. No DB write. --}}
<style>
    .tb-marketplace-demo {
        --tb-demo-card: #ffffff;
        --tb-demo-border: rgba(15, 23, 42, .09);
        --tb-demo-soft: #f8fafc;
        padding: clamp(28px, 5vw, 72px) clamp(18px, 4vw, 48px) 0;
        max-width: 1240px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 22px;
        direction: rtl;
    }
    html[data-theme="dark"] .tb-marketplace-demo {
        --tb-demo-card: #111827;
        --tb-demo-border: rgba(148, 163, 184, .18);
        --tb-demo-soft: #0b1120;
    }
    .tb-marketplace-demo-hero {
        border: 1px solid var(--tb-demo-border);
        background:
            radial-gradient(circle at 12% 15%, rgba(99, 102, 241, .13), transparent 34%),
            radial-gradient(circle at 88% 10%, rgba(16, 185, 129, .12), transparent 30%),
            var(--tb-demo-card);
        border-radius: 26px;
        padding: clamp(26px, 5vw, 58px);
        display: flex;
        flex-direction: column;
        gap: 16px;
        text-align: right;
    }
    html[data-theme="dark"] .tb-marketplace-demo-hero {
        background:
            radial-gradient(circle at 12% 15%, rgba(99, 102, 241, .22), transparent 36%),
            radial-gradient(circle at 88% 10%, rgba(16, 185, 129, .16), transparent 32%),
            var(--tb-demo-card);
    }
    .tb-marketplace-demo-hero small {
        color: var(--tb-primary, #4f46e5);
        font-weight: 800;
        letter-spacing: .02em;
    }
    .tb-marketplace-demo-hero h1 {
        margin: 0;
        font-size: clamp(28px, 4.2vw, 52px);
        line-height: 1.35;
        color: var(--tb-text, #0f172a);
    }
    .tb-marketplace-demo-hero p {
        margin: 0;
        max-width: 64ch;
        line-height: 2;
        opacity: .82;
        color: var(--tb-text, #334155);
    }
    .tb-marketplace-demo-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 6px;
    }
    .tb-marketplace-demo-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 46px;
        padding: 0 22px;
        border-radius: 14px;
        background: var(--tb-primary, #4f46e5);
        color: #fff;
        font-weight: 800;
        text-decoration: none;
        box-shadow: 0 14px 30px rgba(79, 70, 229, .24);
    }
    .tb-marketplace-demo-btn.is-ghost {
        background: transparent;
        color: inherit;
        border: 1.5px solid currentColor;
        box-shadow: none;
    }
    .tb-marketplace-demo-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 18px;
    }
    .tb-marketplace-demo-card {
        background: var(--tb-demo-card);
        border: 1px solid var(--tb-demo-border);
        border-radius: 20px;
        padding: 22px;
        box-shadow: 0 10px 28px rgba(15, 23, 42, .04);
    }
    .tb-marketplace-demo-card h3 {
        margin: 0 0 8px;
        font-size: 17px;
        color: var(--tb-text, #0f172a);
    }
    .tb-marketplace-demo-card p {
        margin: 0;
        line-height: 1.9;
        font-size: 14px;
        opacity: .78;
        color: var(--tb-text, #334155);
    }
    .tb-marketplace-demo-spacer { height: 46vh; }
    .tb-marketplace-preview-watermark {
        position: fixed;
        inset-inline-end: 18px;
        bottom: 18px;
        z-index: 9990;
        max-width: calc(100vw - 24px);
        text-align: center;
        pointer-events: none;
        background: rgba(15, 23, 42, .82);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, .28);
        border-radius: 999px;
        padding: 7px 16px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: .02em;
        backdrop-filter: blur(8px);
    }
</style>

<main class="tb-marketplace-demo" data-tb-marketplace-demo>
    <section class="tb-marketplace-demo-hero">
        <small>پیش‌نمایش زنده در سایت شما</small>
        <h1>همین هدر، با محتوای واقعی و همان رندری که مشتری می‌بیند</h1>
        <p>
            اسکرول کنید تا رفتار چسبیدن و جمع‌شدن هدر را ببینید. اندازه نمایشگر را از نوار ابزار
            تغییر دهید و حالت روشن یا تیره را انتخاب کنید. این پیش‌نمایش هیچ تغییری در سایت ذخیره نمی‌کند.
        </p>
        <div class="tb-marketplace-demo-actions">
            <a class="tb-marketplace-demo-btn" href="#" onclick="return false;">شروع خرید</a>
            <a class="tb-marketplace-demo-btn is-ghost" href="#" onclick="return false;">مشاهده محصولات</a>
        </div>
    </section>

    <section class="tb-marketplace-demo-grid">
        <article class="tb-marketplace-demo-card">
            <h3>ارسال سریع</h3>
            <p>سفارش‌ها در همان روز کاری پردازش و تحویل پست می‌شوند.</p>
        </article>
        <article class="tb-marketplace-demo-card">
            <h3>پشتیبانی واقعی</h3>
            <p>پاسخ‌گویی توسط تیم انسانی، نه ربات؛ در تمام روزهای کاری.</p>
        </article>
        <article class="tb-marketplace-demo-card">
            <h3>ضمانت اصالت</h3>
            <p>همه محصولات با ضمانت اصالت و امکان بازگشت هفت‌روزه ارائه می‌شوند.</p>
        </article>
    </section>

    <section class="tb-marketplace-demo-hero">
        <small>ادامه محتوا برای تست اسکرول</small>
        <h1>هدر باید در تمام طول صفحه درست رفتار کند</h1>
        <p>
            این بخش عمداً بلند است تا حالت چسبیدن، سایه، جابه‌جایی لوگو و منوی موبایل
            در شرایط واقعی صفحه بررسی شود.
        </p>
    </section>
    <div class="tb-marketplace-demo-spacer" aria-hidden="true"></div>
</main>

@if(!empty($watermark))
    <div class="tb-marketplace-preview-watermark" role="status">پیش‌نمایش — برای اعمال، خرید یا دریافت دسترسی لازم است</div>
@endif

<script>
(function () {
    var theme = @json($theme ?? 'light');
    var device = @json($device ?? 'desktop');
    function applyTheme() {
        var resolved = theme === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-theme-pref', resolved);
        document.documentElement.classList.toggle('dark', resolved === 'dark');
        document.documentElement.classList.toggle('tb-dark-mode', resolved === 'dark');
        if (document.body) {
            document.body.classList.toggle('dark', resolved === 'dark');
            document.body.classList.toggle('tb-dark-mode', resolved === 'dark');
            document.body.setAttribute('data-tb-preview-device', device);
        }
    }
    applyTheme();
    document.addEventListener('DOMContentLoaded', applyTheme);
    window.addEventListener('load', applyTheme);
})();
</script>
