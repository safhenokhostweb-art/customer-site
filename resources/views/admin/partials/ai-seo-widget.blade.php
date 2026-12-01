{{--
  دستیار هوشمند AI برای تولید محتوای SEO-محور
  پارامترها:
    $aiType           — نوع محتوا: article | product_content | blog | product
    $aiWidgetId       — شناسه یکتا (فقط حروف/عدد/خط تیره)
    $aiTitleId        — id فیلد عنوان (اختیاری)
    $aiBodyId         — id textarea یا TinyMCE editor بدنه (اختیاری)
    $aiExcerptId      — id فیلد خلاصه (اختیاری)
    $aiShortDescId    — id فیلد معرفی کوتاه (اختیاری، محصول)
    $aiSlugId         — id فیلد نامک (اختیاری)
    $aiMetaTitleId    — id فیلد meta title (اختیاری)
    $aiMetaDescId     — id فیلد meta description (اختیاری)
    $aiFocusKeywordId — id فیلد focus_keyword (اختیاری)
    $aiTagsId         — id فیلد برچسب‌ها (اختیاری)
    $aiSpecsRootId    — id کانتینر ردیف‌های مشخصات فنی (اختیاری)
    $aiSpecRowSelector — سلکتور ردیف مشخصات (پیش‌فرض "[data-spec-row]")
    $aiSpecAddBtnId   — id دکمهٔ افزودن ردیف مشخصه (اختیاری)
    $aiFaqRootId      — id کانتینر ردیف‌های سؤالات متداول (اختیاری)
    $aiFaqRowSelector — سلکتور ردیف سؤالات متداول (پیش‌فرض "[data-faq-row]")
    $aiFaqAddBtnId    — id دکمهٔ افزودن سؤال (اختیاری)
    $aiNewTagsId      — id فیلد برچسب‌های جدید (محصول: new_tags)
    $aiUseTinymce     — آیا body از TinyMCE استفاده می‌کند؟
    $aiCategorySelector — سلکتور المان دسته‌بندی برای ارسال به‌عنوان زمینه (اختیاری)
--}}
@php
  $wid      = $aiWidgetId    ?? 'ai';
  $fnSafe   = 'aiSeoGen_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $wid);
  $type     = $aiType        ?? 'article';
  $titleId  = $aiTitleId     ?? '';
  $bodyId   = $aiBodyId      ?? '';
  $excId    = $aiExcerptId   ?? '';
  $shortId  = $aiShortDescId ?? '';
  $slugId   = $aiSlugId      ?? '';
  $mtitleId = $aiMetaTitleId ?? '';
  $mdescId  = $aiMetaDescId  ?? '';
  $focusId  = $aiFocusKeywordId ?? '';
  $tagsId   = $aiTagsId      ?? '';
  $specsId  = $aiSpecsRootId    ?? '';
  $specSel  = $aiSpecRowSelector ?? '[data-spec-row]';
  $specAdd  = $aiSpecAddBtnId  ?? '';
  $faqId    = $aiFaqRootId     ?? '';
  $faqSel   = $aiFaqRowSelector ?? '[data-faq-row]';
  $faqAdd   = $aiFaqAddBtnId   ?? '';
  $newTagsId   = $aiNewTagsId     ?? '';
  $catSel   = $aiCategorySelector ?? '';
  $useTmc   = $aiUseTinymce  ?? false;
  $isProduct = in_array($type, ['product', 'product_content'], true);
@endphp

<div id="ai-widget-{{ $wid }}"
     style="background:linear-gradient(135deg,#f0f4ff 0%,#fdf4ff 100%);
            border:1.5px solid #c7d2fe; border-radius:1rem;
            padding:1.25rem 1.5rem; margin-bottom:1.5rem;">

  {{-- هدر --}}
  <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.85rem;">
    <x-core-ui::icon name="spark" style="width:1.35rem;height:1.35rem;flex-shrink:0;color:#6366f1" />
    <span style="font-weight:700;color:#3730a3;font-size:0.95rem;">
      @if($isProduct)
        دستیار هوش مصنوعی — تکمیل خودکار صفحه محصول
      @else
        دستیار هوش مصنوعی — تولید محتوای SEO-محور
      @endif
    </span>
    <span style="font-size:0.72rem;color:#818cf8;margin-right:0.25rem;">
      (GapGPT)
    </span>
  </div>

  {{-- راهنمای فیلدها --}}
  @if($isProduct)
  <div style="font-size:0.78rem;color:#475569;background:#fff;padding:0.55rem 0.85rem;
              border-radius:0.5rem;border:1px solid #e2e8f0;margin-bottom:0.85rem;">
    پس از وارد کردن <strong>عنوان محصول</strong>، این دستیار تمام فیلدهای صفحه را به‌طور خودکار پر می‌کند:
    معرفی کوتاه، توضیحات کامل، مشخصات فنی (۵–۱۰ ردیف)، سؤالات متداول، برچسب‌ها، نامک، عنوان/توضیح متا و کلمهٔ کلیدی کانونی.
  </div>
  @endif

  {{-- ورودی + دکمه --}}
  <div style="display:flex;gap:0.6rem;flex-wrap:wrap;align-items:flex-start;">
    <input id="ai-prompt-{{ $wid }}" type="text"
      placeholder="@if($isProduct) عنوان محصول را بنویسید... مثلاً: کفش ورزشی نایک @else موضوع را بنویسید... مثلاً: کفش ورزشی نایک @endif"
      style="flex:1;min-width:220px;border:1.5px solid #c7d2fe;border-radius:0.6rem;
             padding:0.55rem 0.85rem;font-size:0.875rem;outline:none;
             background:#fff;font-family:inherit;"
      onkeydown="if(event.key==='Enter'){event.preventDefault();window.{{ $fnSafe }}&&window.{{ $fnSafe }}();}">
    <button type="button" id="ai-btn-{{ $wid }}"
      onclick="window.{{ $fnSafe }}&&window.{{ $fnSafe }}()"
      style="padding:0.55rem 1.2rem;background:#4f46e5;color:#fff;border:none;
             border-radius:0.6rem;font-size:0.875rem;font-weight:600;cursor:pointer;
             display:flex;align-items:center;gap:0.4rem;font-family:inherit;"
      onmouseover="this.style.background='#4338ca'"
      onmouseout="this.style.background='#4f46e5'">
      <x-core-ui::icon name="loader" id="ai-spin-{{ $wid }}" style="display:none;width:1rem;height:1rem;animation:_aiSpinKf 1s linear infinite" />
      <span id="ai-btn-label-{{ $wid }}">@if($isProduct) ✨ تکمیل خودکار صفحه محصول @else ✨ تولید محتوا @endif</span>
    </button>
  </div>

  {{-- پیام وضعیت --}}
  <div id="ai-msg-{{ $wid }}"
       style="display:none;margin-top:0.6rem;font-size:0.82rem;
              padding:0.4rem 0.75rem;border-radius:0.4rem;"></div>

  {{-- کلمات کلیدی تصویر --}}
  <div id="ai-img-kw-{{ $wid }}" style="display:none;margin-top:0.75rem;">
    <div style="font-size:0.78rem;color:#6366f1;font-weight:600;margin-bottom:0.3rem;">
      🖼️ کلمات کلیدی پیشنهادی برای جستجوی تصویر:
    </div>
    <div id="ai-img-kw-list-{{ $wid }}" style="display:flex;flex-wrap:wrap;gap:0.35rem;"></div>
    <div style="font-size:0.72rem;color:#9ca3af;margin-top:0.25rem;">
      در Unsplash، Adobe Stock یا سایت‌های مشابه جستجو کنید.
    </div>
  </div>
</div>

{{-- Keyframe CSS (فقط یکبار) --}}
@once
<style>@keyframes _aiSpinKf{to{transform:rotate(360deg)}}</style>
@endonce

{{-- اسکریپت مستقیم (بدون @push تا از مشکل ترتیب Blade جلوگیری شود) --}}
<script>
(function () {
  var WID       = @json($wid);
  var FN        = @json($fnSafe);
  var TYPE      = @json($type);
  var IS_PRODUCT= @json($isProduct);
  var TITLE_ID  = @json($titleId);
  var BODY_ID   = @json($bodyId);
  var EXC_ID    = @json($excId);
  var SHORT_ID  = @json($shortId);
  var SLUG_ID   = @json($slugId);
  var MTITLE_ID = @json($mtitleId);
  var MDESC_ID  = @json($mdescId);
  var FOCUS_ID  = @json($focusId);
  var TAGS_ID   = @json($tagsId);
  var NEW_TAGS_ID = @json($newTagsId);
  var SPECS_ID  = @json($specsId);
  var SPEC_SEL  = @json($specSel);
  var SPEC_ADD  = @json($specAdd);
  var FAQ_ID    = @json($faqId);
  var FAQ_SEL   = @json($faqSel);
  var FAQ_ADD   = @json($faqAdd);
  var CAT_SEL   = @json($catSel);
  var USE_TMC   = @json($useTmc);
  var ENDPOINT  = @json(route('admin.site-content.ai-generate'));
  var CSRF      = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var _pollT    = null;

  function showMsg(txt, kind) {
    var el = document.getElementById('ai-msg-' + WID);
    if (!el) return;
    el.textContent   = txt;
    el.style.display = txt ? 'block' : 'none';
    el.style.background = kind==='error'?'#fee2e2':kind==='ok'?'#d1fae5':'#fef3c7';
    el.style.color      = kind==='error'?'#991b1b':kind==='ok'?'#065f46':'#92400e';
  }

  function setLoading(on) {
    var btn   = document.getElementById('ai-btn-'       + WID);
    var spin  = document.getElementById('ai-spin-'      + WID);
    var label = document.getElementById('ai-btn-label-' + WID);
    if (!btn) return;
    btn.disabled = on;
    if (spin)  spin.style.display = on ? 'block' : 'none';
    if (label) label.textContent  = on ? 'در حال تولید...' : (IS_PRODUCT ? '✨ تکمیل خودکار صفحه محصول' : '✨ تولید محتوا');
  }

  /**
   * Set a value on a form field and trigger 'input' + 'change' so Alpine,
   * Livewire, Vue, and vanilla listeners all see the same update.
   */
  function setField(id, val) {
    if (!id) return;
    var el = document.getElementById(id);
    if (!el) return;
    if (val === null || typeof val === 'undefined') return;
    el.value = String(val);
    el.dispatchEvent(new Event('input',  {bubbles: true}));
    el.dispatchEvent(new Event('change', {bubbles: true}));
  }

  function setBodyHtml(id, html) {
    if (!id || !html) return;
    var isTmc = USE_TMC && typeof tinymce !== 'undefined' && tinymce.get(id);
    if (isTmc) {
      tinymce.get(id).setContent(html);
      try {
        // TinyMCE: trigger native input event too so Alpine/Livewire sync.
        var ed = tinymce.get(id);
        if (ed && ed.targetElm) {
          ed.targetElm.dispatchEvent(new Event('input', {bubbles:true}));
          ed.targetElm.dispatchEvent(new Event('change',{bubbles:true}));
        }
      } catch (e) {}
    } else {
      var el = document.getElementById(id);
      if (el) {
        el.value = html;
        el.dispatchEvent(new Event('input',  {bubbles:true}));
        el.dispatchEvent(new Event('change', {bubbles:true}));
      }
    }
  }

  /**
   * Populate a multi-select by matching text labels (so AI-returned
   * tag/category names are matched even when the user hasn't created them yet).
   * New tags (not matched) are pushed into a sibling "new tags" input so the
   * controller's firstOrCreate path takes over on save.
   */
  function applySelectOptions(id, options) {
    var el = document.getElementById(id);
    if (!el || !Array.isArray(options) || options.length === 0) return;

    // Non-select fields (the post editor uses a plain text input for tags):
    // write a Persian-comma separated value instead of treating it as options.
    if (el.tagName !== 'SELECT' || !el.options) {
      el.value = options.join('، ');
      el.dispatchEvent(new Event('input',  {bubbles:true}));
      el.dispatchEvent(new Event('change', {bubbles:true}));
      return;
    }

    function norm(s) {
      try { s = s ? s.toString().trim() : ''; } catch (_) { s = ''; }
      if (s === '') return '';
      try { s = s.replace(/\u200c/g, ''); } catch (_) {}
      try { s = s.toLocaleLowerCase('fa-IR'); } catch (_) { s = s.toLowerCase(); }
      try { s = s.replace(/\s+/g, ' '); } catch (_) {}
      return s;
    }

    var existingMap = {};
    for (var i = 0; i < el.options.length; i++) {
      existingMap[norm(el.options[i].text.replace(/\s*\(.+\)$/, ''))] = el.options[i].value;
    }

    var matched = [];
    var unmatched = [];
    for (var j = 0; j < options.length; j++) {
      var label = (options[j] || '').toString().trim();
      if (!label) continue;
      var key = norm(label);
      var existing = existingMap[key];
      if (existing !== undefined) {
        matched.push(existing);
      } else {
        unmatched.push(label);
      }
    }

    for (var k = 0; k < el.options.length; k++) {
      var opt = el.options[k];
      opt.selected = matched.indexOf(opt.value) !== -1;
    }
    el.dispatchEvent(new Event('change', {bubbles:true}));

    if (unmatched.length && NEW_TAGS_ID) {
      var nt = document.getElementById(NEW_TAGS_ID);
      if (nt) {
        // Append, do not overwrite — the form already had a value the user typed.
        var existing = (nt.value || '').toString().trim();
        var combined = existing ? (existing + '، ' + unmatched.join('، ')) : unmatched.join('، ');
        nt.value = combined.slice(0, 2000);
        nt.dispatchEvent(new Event('input', {bubbles:true}));
      }
    }
  }

  /**
   * Replace the content of the {key, value} repeater rows inside a root
   * container. The first row is reused; additional rows are added via the
   * root's "add" button (if any) or by cloning the template.
   */
  function resetSpecs(id, list, root_selector, add_btn_id) {
    var root = document.getElementById(id);
    if (!root) return;
    var rows = Array.prototype.slice.call(root.querySelectorAll(root_selector));
    if (rows.length === 0) return;
    var n = Math.max(rows.length, (list && list.length) || 0);

    // Ensure we have at least n rows
    while (rows.length < n) {
      if (add_btn_id) {
        var addBtn = document.getElementById(add_btn_id);
        if (addBtn) { addBtn.click(); }
      } else {
        var tpl = rows[0];
        var cln = tpl.cloneNode(true);
        // Clear its inputs
        var ins = cln.querySelectorAll('input,textarea,select');
        for (var i = 0; i < ins.length; i++) { ins[i].value = ''; }
        root.appendChild(cln);
      }
      rows = Array.prototype.slice.call(root.querySelectorAll(root_selector));
    }

    // First, clear all values
    for (var r = 0; r < rows.length; r++) {
      var inputs = rows[r].querySelectorAll('input,textarea');
      for (var x = 0; x < inputs.length; x++) { inputs[x].value = ''; }
    }

    // Then fill provided pairs and remove leftover rows
    if (Array.isArray(list)) {
      var keep = rows.slice(0, list.length);
      for (var m = 0; m < list.length; m++) {
        var kv = list[m] || {};
        var ins = keep[m].querySelectorAll('input,textarea');
        if (ins[0]) {
          ins[0].value = (kv.key   || '').toString();
          ins[0].dispatchEvent(new Event('input', {bubbles:true}));
        }
        if (ins[1]) {
          ins[1].value = (kv.value || '').toString();
          ins[1].dispatchEvent(new Event('input', {bubbles:true}));
        }
      }
      // Remove rows beyond what we filled (no orphaned empties)
      for (var tail = rows.length - 1; tail >= list.length; tail--) {
        if (rows[tail].parentNode) { rows[tail].parentNode.removeChild(rows[tail]); }
      }
    }
  }

  /**
   * Apply the same pattern to FAQ rows (instead of {key,value}, {q,a}).
   */
  function resetFaqs(id, list, root_selector, add_btn_id) {
    var root = document.getElementById(id);
    if (!root) return;
    var rows = Array.prototype.slice.call(root.querySelectorAll(root_selector));
    if (rows.length === 0) return;
    var n = Math.max(rows.length, (list && list.length) || 0);

    while (rows.length < n) {
      if (add_btn_id) {
        var addBtn = document.getElementById(add_btn_id);
        if (addBtn) { addBtn.click(); }
      } else {
        var tpl = rows[0];
        var cln = tpl.cloneNode(true);
        var ins = cln.querySelectorAll('input,textarea,select');
        for (var i = 0; i < ins.length; i++) { ins[i].value = ''; }
        root.appendChild(cln);
      }
      rows = Array.prototype.slice.call(root.querySelectorAll(root_selector));
    }

    for (var r = 0; r < rows.length; r++) {
      var inputs = rows[r].querySelectorAll('input,textarea');
      for (var x = 0; x < inputs.length; x++) { inputs[x].value = ''; }
      // If the answer has a TinyMCE, clear via tinymce API too.
      var ta = rows[r].querySelector('textarea[id^="faq_answer_"]');
      if (ta && typeof tinymce !== 'undefined' && tinymce.get(ta.id)) {
        tinymce.get(ta.id).setContent('');
      }
    }

    if (Array.isArray(list)) {
      var keep = rows.slice(0, list.length);
      for (var m = 0; m < list.length; m++) {
        var faq = list[m] || {};
        var ins = keep[m].querySelectorAll('input,textarea');
        if (ins[0]) {
          ins[0].value = (faq.question || '').toString();
          ins[0].dispatchEvent(new Event('input', {bubbles:true}));
        }
        var aEl = ins[1];
        var faqAns = keep[m].querySelector('textarea[id^="faq_answer_"]');
        if (faqAns) {
          if (typeof tinymce !== 'undefined' && tinymce.get(faqAns.id)) {
            tinymce.get(faqAns.id).setContent((faq.answer || '').toString());
          } else {
            faqAns.value = (faq.answer || '').toString();
            faqAns.dispatchEvent(new Event('input', {bubbles:true}));
          }
        } else if (aEl) {
          aEl.value = (faq.answer || '').toString();
          aEl.dispatchEvent(new Event('input', {bubbles:true}));
        }
      }
      for (var tail = rows.length - 1; tail >= list.length; tail--) {
        if (rows[tail].parentNode) { rows[tail].parentNode.removeChild(rows[tail]); }
      }
    }
  }

  function applyResult(data) {
    if (!data || typeof data !== 'object') return;

    // header fields (used by article & product)
    setField(TITLE_ID,   data.title);
    if (!MTITLE_ID || !document.getElementById(MTITLE_ID)?.value) {
      setField(MTITLE_ID, data.meta_title || data.title);
    }
    setField(MDESC_ID,   data.meta_description);
    setField(EXC_ID,     data.excerpt);
    setField(FOCUS_ID,   data.focus_keyword);
    setField(SLUG_ID,    data.slug);

    if (NEW_TAGS_ID && Array.isArray(data.tags) && data.tags.length) {
      var nt = document.getElementById(NEW_TAGS_ID);
      if (nt) {
        var existing = (nt.value || '').toString().trim();
        var combined = existing
          ? (existing + '، ' + data.tags.join('، '))
          : data.tags.join('، ');
        nt.value = combined.slice(0, 2000);
        nt.dispatchEvent(new Event('input', {bubbles:true}));
      }
    }
    if (TAGS_ID && Array.isArray(data.tags) && data.tags.length) {
      applySelectOptions(TAGS_ID, data.tags);
    }

    // body (TinyMCE-aware)
    if (BODY_ID) {
      var html = data.html_body || data.description || '';
      if (html) { setBodyHtml(BODY_ID, html); }
    }

    // product-only fields
    if (IS_PRODUCT) {
      setField(SHORT_ID, data.short_description);
      if (SPECS_ID && Array.isArray(data.specifications)) {
        resetSpecs(SPECS_ID, data.specifications, SPEC_SEL, SPEC_ADD);
      }
      if (FAQ_ID && Array.isArray(data.faqs)) {
        resetFaqs(FAQ_ID, data.faqs, FAQ_SEL, FAQ_ADD);
      }
    }

    // image keywords preview chips
    if (data.image_keywords && data.image_keywords.length) {
      var kDiv = document.getElementById('ai-img-kw-'      + WID);
      var kLst = document.getElementById('ai-img-kw-list-' + WID);
      if (kDiv && kLst) {
        kLst.innerHTML = '';
        data.image_keywords.forEach(function (k) {
          var chip = document.createElement('span');
          chip.style.cssText = 'font-size:.78rem;padding:.2rem .55rem;background:#ede9fe;color:#5b21b6;border-radius:9999px;';
          chip.textContent = String(k);
          kLst.appendChild(chip);
        });
        kDiv.style.display = 'block';
      }
    }
    showMsg(IS_PRODUCT
      ? '✅ تمام فیلدهای صفحه محصول با محتوای تولیدشده پر شدند — می‌توانید ویرایش کنید.'
      : '✅ محتوا تولید شد — می‌توانید ویرایش کنید.', 'ok');
  }

  function pollJob(jobId) {
    var attempts = 0;
    _pollT = setInterval(function () {
      attempts++;
      fetch('/api/ai-queue/' + jobId + '/status', {headers:{Accept:'application/json'}})
        .then(function(r){return r.json();})
        .then(function(d){
          if (d.status === 'done') {
            clearInterval(_pollT); setLoading(false);
            var raw = d.data;
            if (typeof raw === 'string') { try { raw = JSON.parse(raw); } catch(e){} }
            if (raw && typeof raw === 'object' && (raw.title || raw.html_body || raw.short_description)) {
              applyResult(raw);
            } else {
              showMsg('⚠️ محتوا دریافت شد اما ساختار کامل ندارد.', 'warn');
            }
          } else if (d.status === 'failed') {
            clearInterval(_pollT); setLoading(false);
            showMsg('❌ ' + (d.error || 'پردازش AI ناموفق بود'), 'error');
          } else {
            showMsg('⏳ در حال پردازش... (' + (attempts*3) + 'ث)', 'warn');
            if (attempts >= 80) {
              clearInterval(_pollT); setLoading(false);
              showMsg('⏱️ پاسخ AI دریافت نشد — API Key یا ai-worker را بررسی کنید.', 'error');
            }
          }
        }).catch(function(){});
    }, 3000);
  }

  window[FN] = function () {
    // The product page uses the TITLE field as the prompt source — when the
    // user is editing an existing product or has already typed a title, prefer
    // it. This way "تکمیل خودکار" works with one click without forcing them
    // to re-enter the title in the AI box.
    var prompt = '';
    var inp = document.getElementById('ai-prompt-' + WID);
    if (inp && inp.value.trim()) {
      prompt = inp.value.trim();
    } else if (IS_PRODUCT && TITLE_ID) {
      var tEl = document.getElementById(TITLE_ID);
      if (tEl && tEl.value.trim()) {
        prompt = tEl.value.trim();
      }
    }

    if (!prompt) {
      if (inp) inp.focus();
      showMsg('موضوع یا عنوان محصول را وارد کنید.', 'error');
      return;
    }
    if (_pollT) clearInterval(_pollT);
    setLoading(true);
    showMsg('', '');

    var ctx = '';
    if (IS_PRODUCT && CAT_SEL) {
      var catEl = document.querySelector(CAT_SEL);
      if (catEl && catEl.value) {
        var sel = catEl.options[catEl.selectedIndex];
        if (sel && sel.text) { ctx = 'دسته‌بندی: ' + sel.text.trim(); }
      }
    }

    fetch(ENDPOINT, {
      method: 'POST',
      headers: {
        'Content-Type':  'application/json',
        'X-CSRF-TOKEN':  CSRF,
        'Accept':        'application/json',
      },
      body: JSON.stringify({
        type: TYPE,
        prompt: prompt,
        mode: 'seo',
        title: TITLE_ID && document.getElementById(TITLE_ID)?.value,
        category: ctx,
        use_product_schema: IS_PRODUCT,
        language: 'fa',
      }),
    })
    .then(function (r) {
      return r.text().then(function (t) {
        var parsed = null;
        try { parsed = t ? JSON.parse(t) : null; } catch (e) {}
        if (!r.ok) {
          var msg = (parsed && (parsed.message || parsed.error)) || ('HTTP ' + r.status);
          throw new Error(msg);
        }
        return parsed || {};
      });
    })
    .then(function(data){
      if (!data.success && data.queued) {
        showMsg('⏳ در صف پردازش — لطفاً صبر کنید...', 'warn');
        pollJob(data.job_id);
        return;
      }
      setLoading(false);
      if (!data.success) {
        showMsg('❌ ' + (data.error || 'خطا در تولید محتوا'), 'error');
        return;
      }
      applyResult(data.data);
    })
    .catch(function(e){
      setLoading(false);
      showMsg('❌ خطا در اتصال: ' + e.message, 'error');
    });
  };
})();
</script>
