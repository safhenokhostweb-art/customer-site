
@push('head')
{{-- No <title> here. layouts/canvas-theme.blade.php renders its own
     <title> at line 73 AND renders @stack('head') at line 166, inside the
     same <head>. A pushed <title> therefore produced a SECOND <title> on
     every live-preview document — verified: 2 titles rendered before this
     change. The layout's title is the correct one. --}}
<style>
*, *::before, *::after { box-sizing: border-box; }
html, body { max-width: 100%; overflow-x: clip; }
html { scroll-behavior: smooth; }
{{-- Canvas fidelity fix (2026-09-20): this iframe is what the Theme
     Design Canvas editor's WYSIWYG surface actually shows to the site
     owner — it used to carry its own tiny, hand-rolled CSS subset (no
     theme-runtime::css.contract, no nav_header/nav_footer, hero_split/
     hero_gradient, gallery, promo_banner/countdown, wishlist/installment
     CSS, and only 4 raw --tb-* custom properties instead of the full
     ThemeTokenNormalizer set), which had silently drifted from
     layouts/canvas-theme.blade.php — the SAME renderer output (both go
     through ThemeCanvasRenderer) rendered with materially different CSS.
     Now shares the exact same partial as the real public page: a single,
     un-driftable source for both. Do not re-add any of these rules
     locally; edit the partial. --}}

/* ── Editor canvas overlay ── */
[data-tb-block-id] {
    cursor: pointer;
    outline: 2px solid transparent;
    outline-offset: 0;
    transition: outline-color 0.12s ease;
}
[data-tb-block-id]:hover { outline: 2px solid rgba(99,102,241,0.55); }
[data-tb-block-id].tb-selected {
    outline: 2px solid #4f46e5;
    box-shadow: 0 0 0 4px rgba(79,70,229,0.12);
}
.tb-mobile-bottom-bar[data-tb-block-id] {
    outline-offset: -2px;
}
[data-tb-block-id]:not(.tb-mobile-bottom-bar)::before {
    content: attr(data-tb-block-type);
    display: none;
    position: absolute;
    top: 0; right: 0;
    z-index: 200;
    background: #4f46e5; color: #fff;
    font-size: 10px; font-family: 'Vazirmatn', sans-serif; font-weight: 600;
    padding: 2px 7px;
    border-radius: 0 0 0 5px;
    pointer-events: none; white-space: nowrap; line-height: 1.6;
}

/* ── Drop zones (TB3-03) ── */
.tb-drop-zone {
    height: 0; margin: 0;
    transition: height 0.15s ease, opacity 0.15s ease;
    position: relative; overflow: visible; opacity: 0;
}
body.tb-drag-active .tb-drop-zone {
    height: 10px; opacity: 1;
    background: rgba(99,102,241,0.08); border-radius: 5px;
}
.tb-drop-zone.tb-drop-active {
    height: 10px !important; opacity: 1 !important;
    background: #4f46e5 !important; border-radius: 5px;
}
.tb-drop-zone.tb-drop-active::before {
    content: '';
    position: absolute; left: 50%; top: 50%;
    transform: translate(-50%, -50%);
    width: 14px; height: 14px;
    background: #4f46e5; border-radius: 50%;
    border: 3px solid #fff; box-shadow: 0 0 0 2px #4f46e5;
}

/* Module placeholder */
.tb-module-placeholder {
    background: linear-gradient(135deg, #f0f4ff 0%, #e8effe 100%);
    border: 2px dashed #a5b4fc; border-radius: 0.75rem;
    padding: 2.5rem 2rem; text-align: center;
    color: #6366f1; font-size: 0.95rem; font-weight: 600;
}
.tb-module-placeholder .tb-module-icon { font-size: 2rem; margin-bottom: 0.5rem; }

/* Visibility helpers */
@media (min-width: 1024px) { .tb-hide-desktop { display: none !important; } }
@media (min-width: 768px) and (max-width: 1023px) { .tb-hide-tablet { display: none !important; } }
@media (max-width: 767px) { .tb-hide-mobile { display: none !important; } }

/* Animation keyframes */
@keyframes tb-fade-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes tb-slide-up { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
@keyframes tb-slide-right { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: translateX(0); } }
@keyframes tb-zoom-in { from { opacity: 0; transform: scale(0.92); } to { opacity: 1; transform: scale(1); } }
@keyframes tb-bounce-in { 0% { opacity:0; transform: scale(0.7); } 60% { transform: scale(1.06); } 100% { opacity:1; transform: scale(1); } }
.tb-anim-fade-in  { animation: tb-fade-in   var(--tb-anim-duration,0.6s) both; }
.tb-anim-slide-up { animation: tb-slide-up  var(--tb-anim-duration,0.6s) both; }
.tb-anim-slide-right { animation: tb-slide-right var(--tb-anim-duration,0.6s) both; }
.tb-anim-zoom-in  { animation: tb-zoom-in   var(--tb-anim-duration,0.6s) both; }
.tb-anim-bounce-in { animation: tb-bounce-in var(--tb-anim-duration,0.7s) both; }

/* Inline editing */
[data-tb-editable]:focus {
    outline: 2px dashed #6366f1 !important;
    outline-offset: 2px;
    border-radius: 3px;
    min-width: 30px;
    min-height: 1em;
}

/* ── TB4: Flex Container ── */
.tb-flex-container { width: 100%; }
.tb-fc-empty {
    display: flex; align-items: center; justify-content: center;
    min-height: 80px; border: 2px dashed #c7d2fe; border-radius: 8px;
    color: #818cf8; font-size: 0.8rem; font-weight: 500;
    background: rgba(99,102,241,0.04); width: 100%;
}
[data-tb-block-id][data-tb-container="1"].tb-selected {
    outline: 2px solid #10b981;
    box-shadow: 0 0 0 4px rgba(16,185,129,0.12);
}
[data-tb-block-id][data-tb-container="1"].tb-container-drag-over {
    outline: 2px dashed #6366f1 !important;
    background: rgba(99,102,241,0.04) !important;
}
</style>
@endpush
@push('scripts')
@if(false)

@if(empty($blocks))
<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;text-align:center;color:#9ca3af;padding:2rem;">
    <div style="font-size:3.5rem;margin-bottom:1rem;opacity:0.4;">🧩</div>
    <p style="font-size:1rem;font-weight:600;margin:0 0 0.5rem;">این صفحه هنوز بلوکی ندارد</p>
    <p style="font-size:0.85rem;margin:0;">از کتابخانه بکشید یا روی بلوک کلیک کنید</p>
</div>
@else

{{-- First drop zone (before first block) --}}
<div class="tb-drop-zone"
     data-before="{{ $blocks[0]['id'] ?? '__end__' }}"
     data-index="0"></div>

@foreach($blocks as $index => $block)
@php
    $bid       = $block['id'] ?? '';
    $nextBlock = $blocks[$index + 1] ?? null;
@endphp
{!! $renderedBlocks[$bid] ?? '' !!}
<div class="tb-drop-zone"
     data-before="{{ $nextBlock ? $nextBlock['id'] : '__end__' }}"
     data-index="{{ $index + 1 }}"></div>
@endforeach

@endif

@endif
{{-- Phase 6.1-B: one include = runtime -> identity (version-gated) -> interaction.
     Render/inline-edit surface: no structural services ([]), same bootstrap
     as the customer editor and the platform's live preview. --}}
@include('theme-runtime::canvas.editor-bootstrap', ['canvasStructuralServices' => []])
@include('theme-runtime::canvas.inspect')
<script>
(function () {
    'use strict';

    var state = { selectedBlockId: null, selectedMbbIndex: null };
    var inlineState = { active: false, el: null, propKey: null, inlineType: 'text', timer: null };

    function notifyParent(msg) {
        // Phase 3C: this preview is only ever embedded same-origin (by the
        // canvas editor, served from this same app) — targeting window.
        // location.origin instead of '*' means nothing is delivered if this
        // frame is ever loaded under an unexpected parent.
        try { ThemeCanvasRuntime.post(parent, msg.action, Object.fromEntries(Object.entries(msg).filter(([key]) => key !== 'action'))); } catch (_) {}
    }

    /* ── Inline editing (TB3-04) ─────────────────────────────── */
    function enableInlineEditing(el) {
        if (inlineState.active && inlineState.el !== el) disableInlineEditing();
        inlineState.active    = true;
        inlineState.el        = el;
        inlineState.propKey   = el.getAttribute('data-tb-editable');
        inlineState.inlineType = el.getAttribute('data-tb-inline-type') || 'text';
        el.contentEditable = 'true';
        el.focus();
        var range = document.createRange();
        range.selectNodeContents(el);
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
    }

    function disableInlineEditing() {
        if (!inlineState.active || !inlineState.el) return;
        var el = inlineState.el;
        el.contentEditable = 'false';
        sendInlineChange(true);
        inlineState.active = false;
        inlineState.el = null;
    }

    function sendInlineChange(isFinal) {
        if (!inlineState.el || !inlineState.propKey) return;
        var el = inlineState.el;
        var value = inlineState.inlineType === 'html' ? el.innerHTML : el.innerText;
        var blockEl = el.closest('[data-tb-block-id]');
        var blockId = blockEl ? blockEl.getAttribute('data-tb-block-id') : null;
        if (!blockId) return;
        notifyParent({ action: 'inlinePropChange', blockId: blockId, propKey: inlineState.propKey, value: value, final: !!isFinal });
    }

    document.addEventListener('dblclick', function (e) {
        var inspectorTarget = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');
        if (inspectorTarget) {
            disableInlineEditing();
            return;
        }
        var inspectorFieldEl = e.target.closest('[data-inspector-field]');
        if (inspectorFieldEl && e.target.closest('a[href]')) {
            e.preventDefault();
            var field = inspectorFieldEl.getAttribute('data-inspector-field');
            notifyParent({ action: 'inspectorFocus', field: field });
            return;
        }
        var editableEl = e.target.closest('[data-tb-editable]');
        if (editableEl) {
            e.preventDefault();
            e.stopPropagation();
            enableInlineEditing(editableEl);
            return;
        }
        disableInlineEditing();
    }, true);

    document.addEventListener('blur', function (e) {
        if (inlineState.active && inlineState.el && !inlineState.el.contains(e.relatedTarget)) {
            disableInlineEditing();
        }
    }, true);

    document.addEventListener('input', function (e) {
        if (!inlineState.active || e.target !== inlineState.el) return;
        clearTimeout(inlineState.timer);
        inlineState.timer = setTimeout(function () { sendInlineChange(false); }, 400);
    }, true);

    document.addEventListener('keydown', function (e) {
        if (!inlineState.active) return;
        if (e.key === 'Escape') { disableInlineEditing(); }
        if (e.key === 'Enter' && inlineState.inlineType !== 'html') { e.preventDefault(); disableInlineEditing(); }
    }, true);

    document.addEventListener('paste', function (e) {
        if (!inlineState.active) return;
        if (inlineState.inlineType !== 'html') {
            e.preventDefault();
            var text = (e.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
        }
    }, true);

    /* Block click & double-click → select */
    function inspectorFocusPayloadFromEvent(e) {
        if (!e || !e.target || typeof e.target.closest !== 'function') return {};
        var targetEl = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');
        if (!targetEl) return {};

        var targetContent = targetEl.getAttribute('data-tb-target-content') ||
            targetEl.getAttribute('data-tb-inspector-target') ||
            targetEl.getAttribute('data-tb-focus-section') ||
            targetEl.getAttribute('data-inspector-section') ||
            '';

        var targetStyle = targetEl.getAttribute('data-tb-target-style') || '';
        var targetAdvanced = targetEl.getAttribute('data-tb-target-advanced') || '';

        return {
            targetContent: targetContent,
            targetStyle: targetStyle,
            targetAdvanced: targetAdvanced,
            inspectorTarget: targetContent || targetStyle || targetAdvanced || ''
        };
    }
    var BLOCK_SELECT_SELECTOR = '[data-tb-block-id], [data-canvas-block-id], .tb-nav-header, .tb-nav-header-root, .sn-root, .tb-sfv1, .canvas-site-header, .tb-site-header, [data-layout-slot="header"], .tb-nav-footer, .canvas-site-footer, .tb-site-footer, [data-layout-slot="footer"]';
    function resolveTargetBlockId(blockEl) {
        if (!blockEl) return null;
        var blockId = blockEl.getAttribute('data-tb-block-id')
            || blockEl.getAttribute('data-canvas-block-id')
            || (blockEl.closest('[data-tb-block-id]') ? blockEl.closest('[data-tb-block-id]').getAttribute('data-tb-block-id') : null)
            || (blockEl.querySelector('[data-tb-block-id]') ? blockEl.querySelector('[data-tb-block-id]').getAttribute('data-tb-block-id') : null);
        if (!blockId && (
            blockEl.classList.contains('tb-nav-header')
            || blockEl.classList.contains('tb-nav-header-root')
            || blockEl.classList.contains('sn-root')
            || blockEl.classList.contains('tb-sfv1')
            || blockEl.classList.contains('canvas-site-header')
            || blockEl.classList.contains('tb-site-header')
            || blockEl.getAttribute('data-layout-slot') === 'header'
        )) {
            blockId = 'header';
        }
        if (!blockId && (
            blockEl.classList.contains('tb-nav-footer')
            || blockEl.classList.contains('canvas-site-footer')
            || blockEl.classList.contains('tb-site-footer')
            || blockEl.getAttribute('data-layout-slot') === 'footer'
        )) {
            blockId = 'footer';
        }
        return blockId;
    }

    function handleBlockSelect(e) {
        // Item 7: Exclude theme toggle button from selecting block & execute full-page toggle directly
        var themeToggleEl = e.target.closest('.tb-theme-toggle, [data-tb-action="toggle-theme"], #tb-theme-toggle');
        if (themeToggleEl) {
            e.preventDefault();
            e.stopPropagation();
            if (window.__tbTheme) {
                var cur = window.__tbTheme.get();
                var next = cur === 'dark' ? 'light' : 'dark';
                window.__tbTheme.set(next);
            }
            return;
        }

        var blockEl = e.target.closest(BLOCK_SELECT_SELECTOR);
        if (blockEl) {
            var mbbItem = e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            var logicalItem = e.target.closest('[data-tb-logical-group][data-tb-logical-index]');
            var logicalGroup = logicalItem ? logicalItem.getAttribute('data-tb-logical-group') : (mbbItem ? 'mobile_bottom_bar_items' : null);
            var logicalIndex = logicalItem ? Number(logicalItem.getAttribute('data-tb-logical-index')) : (mbbItem ? Number(mbbItem.getAttribute('data-tb-mbb-index')) : null);
            if (mbbItem && Number.isInteger(logicalIndex)) {
                selectMbbItem(logicalIndex);
            } else if (!e.target.closest('.tb-mobile-bottom-bar')) {
                selectMbbItem(null);
            }
            var interactive = e.target.closest('a, button, input, select, textarea, form, [role="button"]');
            if (interactive && interactive.closest('a[href]')) e.preventDefault();
            var isHeaderInteractive = !!e.target.closest('.tb-mega-menu-trigger, [data-tb-corp-search-open], [data-tb-corp-search-close], [data-tb-corp-drawer-open], [data-tb-corp-drawer-close], .tb-corp-drawer-acc-toggle, .tb-nav-header-toggle, .tb-nav-header-menu-close, .tb-nav-header-search-toggle, .tb-nav-header-drawer-acc-toggle');
            if (!isHeaderInteractive) {
                e.stopPropagation();
            }
            var blockId = resolveTargetBlockId(blockEl);
            if (blockId) {
                selectBlock(blockId);
                var focusPayload = inspectorFocusPayloadFromEvent(e);
                notifyParent(Object.assign({
                    action: 'blockSelected',
                    blockId: state.selectedBlockId || blockId,
                    logicalGroup: logicalGroup,
                    logicalIndex: Number.isInteger(logicalIndex) ? logicalIndex : null
                }, focusPayload || {}));
            }
        }
    }
    document.addEventListener('click', handleBlockSelect, true);
    document.addEventListener('dblclick', function (e) {
        if (e.target.closest('.tb-theme-toggle, [data-tb-action="toggle-theme"], #tb-theme-toggle')) {
            e.preventDefault();
            e.stopPropagation();
            return;
        }
        var targetEl = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');
        var editableEl = e.target.closest('[data-tb-editable]');
        if (editableEl && !targetEl) {
            e.stopPropagation();
            enableInlineEditing(editableEl);
            return;
        }
        var blockEl = e.target.closest(BLOCK_SELECT_SELECTOR);
        if (blockEl) {
            e.preventDefault();
            e.stopPropagation();
            var blockId = resolveTargetBlockId(blockEl);
            if (blockId) {
                selectBlock(blockId);
                var mbbDblItem = e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
                var dblLogical = e.target.closest('[data-tb-logical-group][data-tb-logical-index]');
                var dblGroup = dblLogical ? dblLogical.getAttribute('data-tb-logical-group') : (mbbDblItem ? 'mobile_bottom_bar_items' : null);
                var dblIndex = dblLogical ? Number(dblLogical.getAttribute('data-tb-logical-index')) : (mbbDblItem ? Number(mbbDblItem.getAttribute('data-tb-mbb-index')) : null);
                if (mbbDblItem && Number.isInteger(dblIndex)) {
                    selectMbbItem(dblIndex);
                }
                var targetContent = targetEl ? (targetEl.getAttribute('data-tb-target-content') || targetEl.getAttribute('data-tb-inspector-target') || targetEl.getAttribute('data-tb-focus-section') || targetEl.getAttribute('data-inspector-section')) : null;
                var targetStyle = targetEl ? targetEl.getAttribute('data-tb-target-style') : null;
                var targetAdvanced = targetEl ? targetEl.getAttribute('data-tb-target-advanced') : null;
                notifyParent({
                    action: 'blockDblClicked',
                    blockId: state.selectedBlockId || blockId,
                    inspectorTarget: targetContent,
                    targetContent: targetContent,
                    targetStyle: targetStyle,
                    targetAdvanced: targetAdvanced,
                    logicalGroup: dblGroup,
                    logicalIndex: Number.isInteger(dblIndex) ? dblIndex : null
                });
            }
        }
    }, true);

    /* Canvas Drag & Drop for Mobile Bottom Bar items */
    (function initCanvasMbbDragDrop() {
        var dragFromIndex = null;
        var dragBlockId = null;

        document.addEventListener('pointerdown', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (item && !item.hasAttribute('draggable')) {
                item.setAttribute('draggable', 'true');
            }
        }, true);

        document.addEventListener('dragstart', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            var bar = item.closest('.tb-mobile-bottom-bar[data-tb-block-id]');
            if (!bar) return;
            e.stopPropagation();
            dragFromIndex = parseInt(item.getAttribute('data-tb-mbb-index'), 10);
            dragBlockId = bar.getAttribute('data-tb-block-id');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(dragFromIndex));
            }
            item.style.opacity = '0.5';
        }, true);

        document.addEventListener('dragover', function (e) {
            if (dragFromIndex === null) return;
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            e.preventDefault();
            e.stopPropagation();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            item.style.outline = '2px dashed #4f46e5';
        }, true);

        document.addEventListener('dragleave', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (item && (!e.relatedTarget || !item.contains(e.relatedTarget))) {
                item.style.outline = '';
            }
        }, true);

        document.addEventListener('drop', function (e) {
            if (dragFromIndex === null) return;
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            e.preventDefault();
            e.stopPropagation();
            item.style.outline = '';
            var toIndex = parseInt(item.getAttribute('data-tb-mbb-index'), 10);
            var fromIndex = dragFromIndex;
            var blockId = dragBlockId;
            dragFromIndex = null;
            dragBlockId = null;
            if (!Number.isInteger(fromIndex) || !Number.isInteger(toIndex) || fromIndex === toIndex || !blockId) return;
            if (state.selectedMbbIndex === fromIndex) {
                state.selectedMbbIndex = toIndex;
            }
            var barInner = item.closest('.tb-mobile-bottom-bar-inner');
            if (barInner) {
                var allItems = Array.from(barInner.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]'));
                var draggedEl = allItems[fromIndex];
                var targetEl = allItems[toIndex];
                if (draggedEl && targetEl && draggedEl !== targetEl) {
                    if (fromIndex < toIndex) {
                        targetEl.after(draggedEl);
                    } else {
                        targetEl.before(draggedEl);
                    }
                    Array.from(barInner.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]')).forEach(function (el, idx) {
                        el.setAttribute('data-tb-mbb-index', String(idx));
                        el.setAttribute('data-tb-logical-index', String(idx));
                    });
                }
            }
            notifyParent({ action: 'reorderMbbItems', blockId: blockId, fromIndex: fromIndex, toIndex: toIndex });
        }, true);

        document.addEventListener('dragend', function (e) {
            document.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]').forEach(function (el) {
                el.style.opacity = '';
                el.style.outline = '';
            });
            dragFromIndex = null;
            dragBlockId = null;
        }, true);

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', syncMbbDraggable);
        } else {
            syncMbbDraggable();
        }
    })();

    function selectBlock(blockId) {
        var prev = document.querySelector('[data-tb-block-id].tb-selected');
        if (prev) prev.classList.remove('tb-selected');
        state.selectedBlockId = blockId;
        if (blockId) {
            var el = document.querySelector('[data-tb-block-id="' + blockId + '"]');
            if (el) {
                el.classList.add('tb-selected');
                el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }

    function selectMbbItem(index) {
        state.selectedMbbIndex = Number.isInteger(index) ? index : null;
        document.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-tb-mbb-index'), 10);
            el.classList.toggle('tb-mbb-item--selected', state.selectedMbbIndex !== null && idx === state.selectedMbbIndex);
        });
    }

    function syncMbbDraggable() {
        document.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]').forEach(function (el) {
            el.setAttribute('draggable', 'true');
            el.querySelectorAll('img').forEach(function (img) {
                img.setAttribute('draggable', 'false');
            });
        });
        if (state.selectedMbbIndex !== null) {
            selectMbbItem(state.selectedMbbIndex);
        }
    }

    function syncMbbStyles(blockId, props) {
        if (!props || typeof props !== 'object') return;
        var bar = document.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + CSS.escape(blockId) + '"]')
            || document.querySelector('.tb-mobile-bottom-bar[data-tb-block-type="nav_header_mobile_bottom_bar"]')
            || document.querySelector('.tb-mobile-bottom-bar');
        if (!bar) return;

        var setVar = function (name, val) {
            if (val !== undefined && val !== null && String(val).trim() !== '') {
                bar.style.setProperty(name, String(val).trim());
            } else {
                bar.style.removeProperty(name);
            }
        };
        var extractNum = function (val) {
            if (typeof val === 'number' && Number.isFinite(val)) return val;
            if (val && typeof val === 'object' && val.size !== undefined && Number.isFinite(Number(val.size))) return Number(val.size);
            if (typeof val === 'string') {
                var m = val.trim().match(/^(-?\d+(?:\.\d+)?)\s*(?:px|rem|em)?$/i);
                if (m) return Number(m[1]);
            }
            return null;
        };

        setVar('--tb-mbb-bg', props.mobile_bottom_bar_bg);
        setVar('--tb-mbb-color', props.mobile_bottom_bar_text_color);
        setVar('--tb-mbb-active-color', props.mobile_bottom_bar_active_color);
        setVar('--tb-mbb-border-color', props.mobile_bottom_bar_border_color);

        var bw = extractNum(props.mobile_bottom_bar_border_width);
        setVar('--tb-mbb-border-width', (bw !== null ? Math.max(0, Math.min(4, Math.round(bw))) : 1) + 'px');

        var h = extractNum(props.mobile_bottom_bar_height);
        setVar('--tb-mbb-height', (h !== null ? Math.max(44, Math.min(80, Math.round(h))) : 56) + 'px');

        var isz = extractNum(props.mobile_bottom_bar_icon_size);
        setVar('--tb-mbb-icon-size', (isz !== null ? Math.max(16, Math.min(32, Math.round(isz))) : 24) + 'px');

        var lsz = extractNum(props.mobile_bottom_bar_label_size);
        setVar('--tb-mbb-label-size', (lsz !== null ? Math.max(9, Math.min(14, Math.round(lsz))) : 11) + 'px');

        var blur = extractNum(props.mobile_bottom_bar_blur);
        setVar('--tb-mbb-blur', blur !== null && blur > 0 ? Math.max(0, Math.min(40, Math.round(blur))) + 'px' : '');

        var z = extractNum(props.mobile_bottom_bar_z_index);
        setVar('--tb-mbb-z-index', z !== null ? Math.max(100, Math.min(9999, Math.round(z))) : 1000);

        var pad = props.mobile_bottom_bar_item_padding;
        if (pad && typeof pad === 'object') {
            var u = ['px', 'rem', 'em'].includes(pad.unit) ? pad.unit : 'px';
            var t = pad.top ?? pad['block-start']; var r = pad.right ?? pad['inline-start'];
            var b = pad.bottom ?? pad['block-end']; var l = pad.left ?? pad['inline-end'];
            setVar('--tb-mbb-item-padding', (t ?? 4) + u + ' ' + (r ?? 8) + u + ' ' + (b ?? 4) + u + ' ' + (l ?? 8) + u);
        } else if (typeof pad === 'string') {
            setVar('--tb-mbb-item-padding', pad);
        }

        var sh = props.mobile_bottom_bar_shadow;
        if (typeof sh === 'string') {
            setVar('--tb-mbb-shadow', sh);
        } else if (sh && typeof sh === 'object') {
            var sx = Number(sh.x ?? 0), sy = Number(sh.y ?? 0), sb = Number(sh.blur ?? 0), ss = Number(sh.spread ?? 0), sc = sh.color || 'rgba(15,23,42,0.15)';
            setVar('--tb-mbb-shadow', (sh.inset ? 'inset ' : '') + sx + 'px ' + sy + 'px ' + sb + 'px ' + ss + 'px ' + sc);
        }

        bar.classList.toggle('tb-mbb--sticky', props.mobile_bottom_bar_position === 'sticky');
        var safeArea = props.mobile_bottom_bar_safe_area === undefined ? true : !!props.mobile_bottom_bar_safe_area;
        bar.classList.toggle('tb-mbb--safe-area', safeArea);
    }

    function updateBlockHtml(blockId, html) {
        disableInlineEditing();
        var oldRoot = document.querySelector('[data-tb-block-id="' + blockId + '"]');
        var oldRootId = oldRoot ? oldRoot.getAttribute('id') : '';
        if (oldRootId) {
            document.querySelectorAll('style[data-tb-salimi-vars="' + oldRootId + '"], style[data-tb-hdr-css="' + oldRootId + '"], style[data-tb-hdr-style="' + oldRootId + '"]').forEach(function (s) {
                s.remove();
            });
        }
        var oldMbb = Array.from(document.querySelectorAll('.tb-mobile-bottom-bar[data-tb-block-id="' + blockId + '"]'));
        if (oldMbb.length > 1) {
            oldMbb.slice(1).forEach(function (b) { b.remove(); });
        }
        var replaced = ThemeCanvasRuntime.replaceNode(blockId, html);
        if (!replaced) {
            var tpl = document.createElement('template');
            tpl.innerHTML = (html || '').trim();
            var mbbSibling = tpl.content.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + blockId + '"], .tb-mobile-bottom-bar[data-tb-block-type="nav_header_mobile_bottom_bar"]');
            var existingBar = document.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + blockId + '"]');
            if (mbbSibling && existingBar && existingBar.parentNode) {
                existingBar.replaceWith(mbbSibling);
            }
        }
        syncColumnResizers();
        syncMbbDraggable();
    }

    function setDropTarget(beforeId) {
        document.querySelectorAll('#canvas-main > [data-tb-block-id]').forEach(function (el) {
            el.classList.toggle('tb-drop-active', el.getAttribute('data-tb-block-id') === beforeId);
        });
    }

    // TB4: container drag highlight
    var currentContainerTarget = null;
    function setContainerTarget(containerId) {
        if (currentContainerTarget) { currentContainerTarget.classList.remove('tb-container-drag-over'); currentContainerTarget = null; }
        if (containerId) {
            var el = document.querySelector('[data-tb-block-id="' + containerId + '"][data-tb-container="1"]');
            if (el) { el.classList.add('tb-container-drag-over'); currentContainerTarget = el; }
        }
    }

    function getDropIndexAtY(clientY) {
        // Only top-level blocks
        var blocks = Array.from(document.querySelectorAll('#canvas-main > [data-tb-block-id]'));
        var result = { index: blocks.length, beforeId: '__end__' };
        for (var i = 0; i < blocks.length; i++) {
            var rect = blocks[i].getBoundingClientRect();
            if (clientY < rect.top + rect.height / 2) {
                result = { index: i, beforeId: blocks[i].getAttribute('data-tb-block-id') };
                break;
            }
        }
        return result;
    }

    function getContainerAtPoint(x, y) {
        var els = document.elementsFromPoint(x, y);
        for (var i = 0; i < els.length; i++) {
            var c = els[i].closest('[data-tb-container="1"]');
            if (c) return c.getAttribute('data-tb-block-id');
        }
        return null;
    }

    function sendHeight() {
        notifyParent({ action: 'iframeHeight', height: Math.max(200, document.body.scrollHeight) });
    }

    /* ── Column resizers ─────────────────────────────────────
       The row is a CSS grid. Each handle sits on a track boundary and, while
       dragged, rewrites the row's inline grid-template-columns so the preview
       follows the pointer without a server round-trip. Releasing posts the
       final percentages to the editor, which persists them as
       props.columns[i].width. Disabled below 768px (the row stacks). */
    var COLUMN_MIN_PX = 100;
    var COLUMN_MIN_FRACTION = 0.1;
    var columnResize = null;

    function columnCells(colsEl) {
        return Array.prototype.filter.call(colsEl.children, function (el) {
            return el.nodeType === 1 && !el.matches('style, link, script, .tb-col-splitters');
        });
    }

    function columnsBlockId(colsEl) {
        var block = colsEl.closest('[data-tb-block-id]');
        return block ? block.getAttribute('data-tb-block-id') : null;
    }

    function applyColumnWidths(colsEl, widths) {
        var total = widths.reduce(function (sum, width) { return sum + width; }, 0);
        if (!total) return;
        var count = widths.length;
        colsEl.style.gridTemplateColumns = widths.map(function (width) {
            var weight = Math.round((width / total) * count * 1000) / 1000;
            return 'minmax(0,' + weight + 'fr)';
        }).join(' ');
    }

    // Inspector → Canvas: a number/slider edit applies the same live track
    // rewrite a drag does, without waiting for the debounced re-render.
    function setBlockColumnWidths(blockId, columns) {
        var colsEl = document.getElementById('tb-' + blockId);
        if (!colsEl || !colsEl.classList.contains('tb-columns')) {
            var block = document.querySelector('[data-tb-block-id="' + blockId.replace(/"/g, '\\"') + '"]');
            colsEl = block ? block.querySelector('.tb-columns') : null;
        }
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (!cells.length) return;
        var widths = columns.map(function (column) { return Number(column && column.width); })
            .filter(function (width) { return Number.isFinite(width) && width > 0; });
        // A count mismatch means the two documents disagree; the next block
        // re-render is authoritative, so leave this frame alone.
        if (widths.length !== cells.length) return;
        applyColumnWidths(colsEl, widths);
        syncColumnResizers();
    }

    function roundedColumnPercents(widths) {
        var total = widths.reduce(function (sum, width) { return sum + width; }, 0);
        if (!total) return [];
        var percents = widths.map(function (width) {
            return Math.round((width / total) * 1000) / 10;
        });
        var drift = Math.round((100 - percents.reduce(function (sum, value) { return sum + value; }, 0)) * 10) / 10;
        percents[percents.length - 1] = Math.round((percents[percents.length - 1] + drift) * 10) / 10;
        return percents;
    }

    // Handles are re-measured from the live DOM, so they stay correct after
    // block replacement, image loading, font swap and window resizes.
    function syncColumnResizers() {
        document.querySelectorAll('.tb-columns[data-tb-resizable="1"]').forEach(function (colsEl) {
            var cells = columnCells(colsEl);
            var overlay = colsEl.querySelector(':scope > .tb-col-splitters');
            if (cells.length < 2) {
                if (overlay) overlay.remove();
                return;
            }
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'tb-col-splitters';
                overlay.setAttribute('aria-hidden', 'true');
                colsEl.appendChild(overlay);
            }
            var wanted = cells.length - 1;
            while (overlay.children.length > wanted) overlay.removeChild(overlay.lastChild);
            while (overlay.children.length < wanted) {
                var handle = document.createElement('button');
                handle.type = 'button';
                handle.className = 'tb-col-resizer';
                handle.setAttribute('role', 'separator');
                handle.setAttribute('aria-orientation', 'vertical');
                handle.setAttribute('aria-label', 'تغییر عرض ستون');
                handle.title = 'بکشید تا عرض ستون تغییر کند · دوبار کلیک برای عرض مساوی';
                overlay.appendChild(handle);
            }

            var box = colsEl.getBoundingClientRect();
            var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
            for (var index = 1; index < cells.length; index++) {
                var previous = cells[index - 1].getBoundingClientRect();
                var current = cells[index].getBoundingClientRect();
                var boundary = rtl
                    ? (previous.left + current.right) / 2
                    : (previous.right + current.left) / 2;
                overlay.children[index - 1].style.left = (boundary - box.left) + 'px';
            }
        });
    }

    function finishColumnResize(event, cancelled) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        var active = columnResize;
        columnResize = null;
        document.body.classList.remove('tb-col-resizing');
        if (cancelled) {
            active.colsEl.style.gridTemplateColumns = '';
            syncColumnResizers();
            return;
        }
        commitColumnWidths(active.colsEl, active.widths);
    }

    function commitColumnWidths(colsEl, widths) {
        var blockId = columnsBlockId(colsEl);
        var percents = roundedColumnPercents(widths);
        if (!blockId || percents.length < 2) {
            colsEl.style.gridTemplateColumns = '';
            syncColumnResizers();
            return;
        }
        applyColumnWidths(colsEl, widths);
        syncColumnResizers();
        notifyParent({
            action: 'columnResize',
            blockId: blockId,
            columns: percents.map(function (width) { return { width: width }; })
        });
    }

    document.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('.tb-col-resizer');
        if (!handle || event.button !== 0) return;
        if (window.innerWidth <= 768) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (cells.length < 2) return;

        event.preventDefault();
        event.stopPropagation();
        handle.setPointerCapture?.(event.pointerId);

        var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
        var index = Array.prototype.indexOf.call(handle.parentElement.children, handle);
        var rects = cells.map(function (cell) {
            return cell.getBoundingClientRect().width;
        });
        columnResize = {
            pointerId: event.pointerId,
            colsEl: colsEl,
            startX: event.clientX,
            rowWidth: colsEl.getBoundingClientRect().width,
            widths: rects,
            leftIndex: rtl ? index + 1 : index,
            rightIndex: rtl ? index : index + 1
        };
        document.body.classList.add('tb-col-resizing');
    }, true);

    document.addEventListener('pointermove', function (event) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        event.preventDefault();
        var delta = event.clientX - columnResize.startX;
        var pair = columnResize.widths[columnResize.leftIndex] + columnResize.widths[columnResize.rightIndex];
        var minimum = Math.max(COLUMN_MIN_PX, columnResize.rowWidth * COLUMN_MIN_FRACTION);
        minimum = Math.min(minimum, pair / 2);
        var left = columnResize.widths[columnResize.leftIndex] + delta;
        var right = columnResize.widths[columnResize.rightIndex] - delta;
        left = Math.max(minimum, Math.min(pair - minimum, left));
        right = pair - left;
        var widths = columnResize.widths.slice();
        widths[columnResize.leftIndex] = left;
        widths[columnResize.rightIndex] = right;
        columnResize.liveWidths = widths;
        applyColumnWidths(columnResize.colsEl, widths);
        syncColumnResizers();
    }, true);

    document.addEventListener('pointerup', function (event) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        if (columnResize.liveWidths) columnResize.widths = columnResize.liveWidths;
        finishColumnResize(event, false);
    }, true);
    document.addEventListener('pointercancel', function (event) { finishColumnResize(event, true); }, true);

    // Keyboard: arrows resize by 2% of the row; Home/Enter/Space distribute;
    // double-click also distributes. Keyboard distribution is its own committed
    // edit so Ctrl+Z returns to the layout before the shortcut.
    document.addEventListener('keydown', function (event) {
        var handle = event.target.closest && event.target.closest('.tb-col-resizer');
        if (!handle) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (cells.length < 2) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
            var index = Array.prototype.indexOf.call(handle.parentElement.children, handle);
            var rects = cells.map(function (cell) { return cell.getBoundingClientRect().width; });
            var pair = rects[rtl ? index + 1 : index] + rects[rtl ? index : index + 1];
            var rowRect = colsEl.getBoundingClientRect();
            var minimum = Math.min(Math.max(COLUMN_MIN_PX, rowRect.width * COLUMN_MIN_FRACTION), pair / 2);
            var minimumPercent = pair > 0 ? (minimum / pair) * 100 : 5;
            var currentIndex = rtl ? index + 1 : index;
            var currentPercent = pair > 0 ? (rects[currentIndex] / pair) * 100 : 50;
            var step = 2;
            var delta = event.key === 'ArrowRight' ? step : -step;
            if (rtl) delta = -delta;
            var newPercent = Math.max(minimumPercent, Math.min(100 - minimumPercent, currentPercent + delta));
            var widths = rects.slice();
            widths[currentIndex] = pair * (newPercent / 100);
            widths[rtl ? index : index + 1] = pair - widths[currentIndex];
            commitColumnWidths(colsEl, widths);
        } else if (event.key === 'Home' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            var count = cells.length;
            commitColumnWidths(colsEl, new Array(count).fill(100 / count));
        }
    }, true);

    document.addEventListener('dblclick', function (event) {
        var handle = event.target.closest && event.target.closest('.tb-col-resizer');
        if (!handle) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var count = columnCells(colsEl).length;
        if (count < 2) return;
        event.preventDefault();
        event.stopPropagation();
        commitColumnWidths(colsEl, new Array(count).fill(100 / count));
    }, true);

    /* postMessage bridge: parent → iframe */
    window.addEventListener('message', function (e) {
        // Phase 3C: only ever trust messages from this app's own origin —
        // this frame is only ever embedded same-origin by the canvas editor.
        if (!ThemeCanvasRuntime.sameOrigin(e.origin) || e.source !== parent) return;
        var d = e.data;
        if (!ThemeCanvasRuntime.valid(d, 'to-preview')) return;
        switch (d.action) {
            case 'select':
                selectBlock(d.blockId);
                break;
            case 'selectMbbItem':
                selectMbbItem(d.index ?? null);
                break;
            case 'updateBlock':
                updateBlockHtml(d.blockId, d.html || '');
                sendHeight();
                break;
            case 'syncMbbStyles':
                syncMbbStyles(d.blockId, d.props || {});
                break;
            case 'updateHeaderLogoAnim': {
                var anim = d.logoAnimation || 'none';
                var dur = d.logoAnimDur ? (typeof d.logoAnimDur === 'number' ? d.logoAnimDur + 's' : d.logoAnimDur) : '5s';
                var iconAnim = d.headerIconsAnimation || d.iconsAnimation || null;
                var headerRoots = document.querySelectorAll('.tb-nav-header-root, .tb-nav-header, .sn-root');
                headerRoots.forEach(function(root) {
                    root.style.setProperty('--tb-hdr-logo-anim-dur', dur);
                    if (iconAnim !== null) {
                        root.className = root.className.replace(/\btb-hdr-icons-anim--[a-zA-Z0-9_-]+\b/g, '').trim();
                        if (iconAnim !== 'none' && iconAnim !== '') {
                            root.classList.add('tb-hdr-icons-anim--' + iconAnim);
                        }
                    }
                });
                // Remove animation classes from wrappers/text and old duplicated targets.
                document.querySelectorAll('.tb-nav-header-logo, .tb-nav-header-logo-slot, .tb-nav-header-logo-text, .tb-nav-header-logo-lockup, .tb-nav-header-logo-title, .tb-nav-header-logo-tagline, .tb-nav-header-root, .sn-brand, .sn-brand__name, .sn-root, .sn-brand__mark, .sn-brand__mark img, .tb-nav-header-logo-icon, .tb-nav-header-logo-img, .tb-sfv1-brand-mark, .tb-sfv1-brand-img, .site-brand-icon, .tb-brand-icon, .tb-nav-header-logo svg, .tb-nav-header-logo img, .tb-nav-header-logo > i').forEach(function(el) {
                    el.className = el.className.replace(/\btb-logo-anim--[a-zA-Z0-9_-]+\b/g, '').trim();
                });
                // Apply logo animation to the mark container/icon only (no duplicate on inner img).
                if (anim !== 'none' && anim !== '') {
                    document.querySelectorAll('.sn-brand__mark, .tb-nav-header-logo-icon, .tb-nav-header-logo-img, .tb-nav-header-logo-slot, .tb-sfv1-brand-mark, .tb-sfv1-brand-img, .site-brand-icon, .tb-brand-icon').forEach(function(el) {
                        el.classList.add('tb-logo-anim--' + anim);
                    });
                }
                break;
            }
            case 'showDropZones':
                document.body.classList.toggle('tb-drag-active', !!d.visible);
                if (!d.visible) { setDropTarget(null); setContainerTarget(null); }
                break;
            case 'setDropTarget':
                setDropTarget(d.beforeId || null);
                break;
            case 'setColumnWidths':
                setBlockColumnWidths(d.blockId, Array.isArray(d.columns) ? d.columns : []);
                break;
            case 'setContainerTarget':
                setContainerTarget(d.containerId || null);
                break;
            case 'getDropIndex':
                var cY = d.clientY || 0; var cX = d.clientX || 0;
                var res = getDropIndexAtY(cY);
                var cid = getContainerAtPoint(cX, cY);
                notifyParent({ action: 'dropIndexResult', index: res.index, beforeId: res.beforeId, containerId: cid });
                break;
            case 'inlinePropChange':
                /* no-op in iframe — parent sent this; it was already handled above */
                break;
        }
    });

    notifyParent({ action: 'ready' });
    if (document.readyState === 'complete') { sendHeight(); syncColumnResizers(); }
    else window.addEventListener('load', function () { sendHeight(); syncColumnResizers(); });
    window.addEventListener('resize', syncColumnResizers);
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(function () { sendHeight(); syncColumnResizers(); }).observe(document.body);
    }
}());
</script>
@endpush
{{-- This is the editor's live-preview iframe, i.e. a PREVIEW_EDITOR surface,
     even though it renders through the PUBLIC canvas layout. Pin the directive
     to noindex instead of inheriting the tenant's indexable default, so the
     preview document is never indexable. layouts/canvas-theme.blade.php reads
     $seoMeta and @include shares this scope. --}}
@php($seoMeta = ['robots' => 'noindex, nofollow'])
@include('layouts.canvas-theme')

