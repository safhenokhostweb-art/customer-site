<?php

namespace Tests\Feature\ThemeCanvas;

use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry;
use SaaSPlatform\ThemeRuntime\Canvas\BlockCatalog;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;
use Tests\TestCase;

class CanvasBaseStructureAndMobileBottomBarContractTest extends TestCase
{
    public function test_theme_runtime_exposes_base_structures_and_unique_display_names(): void
    {
        $allBase = BaseStructureRegistry::all();
        $this->assertSame('base:header', $allBase['header']['base_id']);
        $this->assertSame('base:footer', $allBase['footer']['base_id']);
        $this->assertSame('base:section', $allBase['section']['base_id']);
        $this->assertSame('base:mobile-bottom-bar', $allBase['mobile_bottom_bar']['base_id']);

        $blocks = BlockRegistry::forTheme();
        $this->assertStringContainsString('[base:header]', $blocks['nav_header']['display_label']);
        $this->assertStringContainsString('ساختار پایه', $blocks['nav_header']['display_label']);

        $catalog = BlockCatalog::all();
        $this->assertStringContainsString('[catalog:header-minimal]', $catalog['header-minimal']['display_label']);

        $templates = TemplateLibrary::list();
        $this->assertNotEmpty($templates);
        $this->assertStringContainsString('[' . $templates[0]['id'] . ']', $templates[0]['display_name']);
    }

    public function test_customer_canvas_editor_starts_collapsed_and_protects_base_structure(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
        $this->assertIsString($editor);

        $this->assertStringContainsString('openInspectorGroups: {}', $editor);
        $this->assertStringContainsString('styleSection: { typography: false, colors: false, spacing: false, border: false, shadow: false, opacity: false }', $editor);
        $this->assertStringContainsString('isProtectedBaseBlock(', $editor);
        $this->assertStringContainsString('blockDisplayTitle(', $editor);
        $this->assertStringContainsString('ساختار پایه', $editor);
    }

    public function test_non_homepage_theme_layouts_do_not_override_mobile_bottom_bar_navigation(): void
    {
        foreach (['default', 'solar-industry'] as $theme) {
            $layout = file_get_contents(resource_path("views/themes/{$theme}/layout.blade.php"));
            $this->assertIsString($layout);
            $this->assertStringContainsString('nav[role="navigation"]:not(.tb-mobile-bottom-bar):not(.tb-nav-header)', $layout);
        }
    }

    public function test_mobile_bottom_bar_renders_base_id_and_custom_css_without_header_selection(): void
    {
        $renderer = new BlockRenderer();
        $html = $renderer->renderBlocks([
            [
                'id' => 'hdr-host-1',
                'type' => 'nav_header',
                'props' => [
                    'logo_text' => 'فروشگاه',
                    'mobile_bottom_bar_enable' => true,
                    'mobile_bottom_bar_bg' => '#0f172a',
                    'mobile_bottom_bar_text_color' => '#f8fafc',
                    'mobile_bottom_bar_custom_css' => '.tb-mobile-bottom-bar { opacity: 0.98; }',
                    'mobile_bottom_bar_items' => [
                        ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                        ['label' => 'محصولات', 'url' => '/shop', 'icon' => 'shopping-bag'],
                        ['label' => 'سبد خرید', 'url' => '/cart', 'icon' => 'shopping-cart'],
                    ],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-tb-base-id="base:mobile-bottom-bar"', $html);
        $this->assertStringContainsString('--tb-mbb-bg:#0f172a', $html);
        $this->assertStringContainsString('--tb-mbb-color:#f8fafc', $html);
        $this->assertStringContainsString('data-tb-mbb-css="tb-hdr-host-1-mbb"', $html);
    }
}
