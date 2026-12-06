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
        $this->assertContains('selectMbbItem', PreviewProtocol::TO_PREVIEW);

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

        $this->assertTrue(PreviewProtocol::validate([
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
    }
}
