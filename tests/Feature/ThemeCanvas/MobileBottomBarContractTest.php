<?php

namespace Tests\Feature\ThemeCanvas;

use App\Services\ThemeBuilder\BlockRenderer;
use Illuminate\Support\Facades\Blade;
use SaaSPlatform\ThemeRuntime\Canvas\PreviewProtocol;
use Tests\TestCase;

class MobileBottomBarContractTest extends TestCase
{
    public function test_preview_protocol_accepts_reorder_mbb_items_and_select_mbb_item(): void
    {
        $this->assertContains('reorderMbbItems', PreviewProtocol::TO_EDITOR);
        $this->assertNotContains('selectMbbItem', PreviewProtocol::TO_PREVIEW);

        $this->assertTrue(PreviewProtocol::validate([
            'protocolVersion' => 1,
            'action' => 'reorderMbbItems',
            'blockId' => 'hdr-1',
            'fromIndex' => 0,
            'toIndex' => 2,
        ], 'to-editor'));

        $this->assertFalse(PreviewProtocol::validate([
            'protocolVersion' => 1,
            'action' => 'reorderMbbItems',
            'blockId' => '',
            'fromIndex' => 0,
            'toIndex' => 2,
        ], 'to-editor'));

        $this->assertFalse(PreviewProtocol::validate([
            'protocolVersion' => 1,
            'action' => 'selectMbbItem',
            'index' => 1,
        ], 'to-preview'));
    }

    public function test_block_renderer_emits_logical_attributes_and_editor_active_state_on_mbb_items(): void
    {
        $renderer = app(BlockRenderer::class);
        $renderer->setContext(['editor_mode' => true]);

        $html = $renderer->renderBlock([
            'id' => 'hdr-mbb',
            'type' => 'nav_header',
            'props' => [
                'logo_text' => 'تست',
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_bg' => '#112233',
                'mobile_bottom_bar_active_color' => '#ff5500',
                'mobile_bottom_bar_items' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                    ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-bag'],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-tb-logical-group="mobile_bottom_bar_items"', $html);
        $this->assertStringContainsString('data-tb-logical-index="0"', $html);
        $this->assertStringContainsString('data-tb-logical-index="1"', $html);
        $this->assertStringContainsString('tb-mbb-item--active', $html);
        $this->assertStringContainsString('--tb-mbb-bg:#112233', $html);
        $this->assertStringContainsString('--tb-mbb-active-color:#ff5500', $html);
    }

    public function test_canvas_theme_layout_extracts_mobile_bottom_bar_outside_platform_header_wrapper(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/canvas-theme.blade.php'));
        $this->assertIsString($layout);
        $this->assertStringContainsString('$__extractedMbbHtml', $layout);
        $this->assertStringContainsString('tb-mobile-bottom-bar', $layout);
        $this->assertStringContainsString('{!! $__extractedMbbHtml !!}', $layout);
    }

    public function test_editor_and_preview_wire_mbb_selection_dnd_and_accordion(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
        $preview = file_get_contents(resource_path('views/admin/theme-design/canvas-live-preview.blade.php'));

        $this->assertIsString($editor);
        $this->assertIsString($preview);

        // No broken selectedBlockSchema() calls
        $this->assertStringNotContainsString('this.selectedBlockSchema()', $editor);
        // Collapsible advanced sections and schema groups
        $this->assertStringContainsString("toggleInspectorGroup('__adv_custom_css')", $editor);
        $this->assertStringContainsString("toggleInspectorGroup('__adv_visibility')", $editor);
        $this->assertStringContainsString("toggleInspectorGroup('__adv_animation')", $editor);
        // MBB selection & DnD
        $this->assertStringContainsString("selectMbbItem", $editor);
        $this->assertStringContainsString("selectMbbItem", $preview);
        $this->assertStringContainsString("reorderMbbItems", $editor);
        $this->assertStringContainsString("reorderMbbItems", $preview);

        // Live preview does not clobber .tb-mobile-bottom-bar::before background layer
        $this->assertStringContainsString('[data-tb-block-id]:not(.tb-mobile-bottom-bar)::before', $preview);

        // All inspector accordions start collapsed and only open on click or dblclick target
        $this->assertStringContainsString('styleSection: { typography: false, colors: false, spacing: false, border: false, shadow: false, opacity: false }', $editor);
        $this->assertStringContainsString('openInspectorGroups: {}', $editor);
        $this->assertStringContainsString('return this.openInspectorGroups[groupName] === true;', $editor);
        $this->assertStringContainsString('this.resetInspectorAccordions();', $editor);
        $this->assertStringContainsString('this.openInspectorGroup(targetGroup);', $editor);
    }

    public function test_runtime_replace_node_preserves_mbb_and_css_prevents_item_clipping(): void
    {
        $runtime = file_get_contents(base_path('vendor/saas-platform/modules-theme-runtime/resources/views/canvas/runtime.blade.php'));
        $css = file_get_contents(base_path('vendor/saas-platform/modules-theme-runtime/resources/css/theme-runtime-header.css'));

        $this->assertIsString($runtime);
        $this->assertIsString($css);

        $this->assertStringContainsString('function isMbbSibling(el)', $runtime);
        $this->assertStringContainsString('trailingMbb', $runtime);
        $this->assertStringContainsString('staleBars', $runtime);

        $this->assertStringContainsString('flex:1 1 0%;', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item,', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item-label{', $css);
        $this->assertStringContainsString('display:block;', $css);
    }

    public function test_non_home_layouts_do_not_leak_pagination_nav_styles_into_mobile_bottom_bar(): void
    {
        foreach (['views/themes/default/layout.blade.php', 'views/themes/solar-industry/layout.blade.php'] as $relPath) {
            $layout = file_get_contents(resource_path($relPath));
            $this->assertIsString($layout);
            $this->assertStringContainsString('nav[role="navigation"]:not(.tb-mobile-bottom-bar):not(.tb-nav-header)', $layout);
            $this->assertStringContainsString("'site_logo_html' => view('components.site-brand', ['class' => 'tb-nav-header-logo'])->render()", $layout);
        }
    }

    public function test_mobile_bottom_bar_custom_css_is_isolated_to_mbb_and_travels_with_bar(): void
    {
        $renderer = app(BlockRenderer::class);
        $renderer->setContext(['editor_mode' => true]);

        $html = $renderer->renderBlock([
            'id' => 'hdr-mbb-css',
            'type' => 'nav_header',
            'props' => [
                'logo_text' => 'تست',
                'custom_css' => '.tb-nav-header-link { color: #222222; }',
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_custom_css' => '.tb-mobile-bottom-bar::before { background: #0f172a; } .tb-mbb-item { color: #f8fafc; }',
                'mobile_bottom_bar_items' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-tb-hdr-css="tb-hdr-mbb-css"', $html);
        $this->assertStringContainsString('data-tb-mbb-css="tb-hdr-mbb-css-mbb"', $html);
        $this->assertStringContainsString('#tb-hdr-mbb-css-mbb::before{ background: #0f172a; }', $html);
        $this->assertStringContainsString('#tb-hdr-mbb-css-mbb .tb-mbb-item{ color: #f8fafc; }', $html);
    }
}
