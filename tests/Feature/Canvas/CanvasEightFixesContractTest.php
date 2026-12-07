<?php

namespace Tests\Feature\Canvas;

use Tests\TestCase;

class CanvasEightFixesContractTest extends TestCase
{
    public function test_mobile_bottom_bar_css_prevents_overflow_and_link_blue_override(): void
    {
        $css = file_get_contents(base_path('vendor/saas-platform/modules-theme-runtime/resources/css/theme-runtime-header.css'));
        $this->assertIsString($css);

        $this->assertStringContainsString('overflow-x:hidden;', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item:link', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item:visited', $css);
        $this->assertStringContainsString('var(--tb-mbb-active-color, var(--tb-mbb-color, var(--tb-primary, #4f46e5)))', $css);
    }

    public function test_canvas_live_editor_updates_styles_and_mbb_drag_drop_immediately(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
        $preview = file_get_contents(resource_path('views/admin/theme-design/canvas-live-preview.blade.php'));
        $this->assertIsString($editor);
        $this->assertIsString($preview);

        $this->assertStringContainsString("this.selectedBlock.type !== 'nav_header'", $editor);
        $this->assertStringContainsString('this.schedulePropUpdate(null, null, true)', $editor);
        $this->assertStringContainsString("action: 'syncMbbStyles'", $editor);
        $this->assertStringContainsString('function syncMbbStyles(', $preview);
        $this->assertStringContainsString("notifyParent({ action: 'reorderMbbItems'", $preview);
        $this->assertStringContainsString('html, body { max-width: 100%; overflow-x: clip; }', $preview);
    }

    public function test_marketplace_changelog_starts_collapsed_with_unseen_indicator_and_payment_guard(): void
    {
        $view = file_get_contents(resource_path('views/admin/canvas-marketplace/index.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/CanvasMarketplaceController.php'));
        $sync = file_get_contents(app_path('Services/Canvas/CanvasAssetChangeSyncService.php'));
        $this->assertIsString($view);
        $this->assertIsString($controller);
        $this->assertIsString($sync);

        $this->assertStringContainsString('openChanges: false', $view);
        $this->assertStringContainsString('hasUnseenChanges', $view);
        $this->assertStringContainsString('markChangesSeen()', $view);
        $this->assertStringContainsString('setTab(', $view);
        $this->assertStringContainsString('$isFreeAsset($item)', $view);
        $this->assertStringContainsString('function markChangesSeen', $controller);
        $this->assertStringContainsString('دارایی‌های قیمت‌دار بدون تکمیل پرداخت امکان افزودن به سایت را ندارند', $controller);
        $this->assertStringContainsString('sha1(\'version|\' . $kind . \'|\' . $slug . \'|\' . $verStr)', $sync);
    }
}
