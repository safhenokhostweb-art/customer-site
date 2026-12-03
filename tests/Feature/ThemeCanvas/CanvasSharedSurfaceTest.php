<?php

namespace Tests\Feature\ThemeCanvas;

use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostCapabilities;
use Tests\TestCase;

/**
 * Phase 2 (Axis 1, part A) — Canvas unification contract.
 *
 * Both editors must include the same theme-runtime structural partials and
 * section library; no host keeps its own copy of `resources/views/canvas`.
 * The tenant-specific difference is a capability flag, never a forked view.
 */
class CanvasSharedSurfaceTest extends TestCase
{
    public function test_customer_editor_uses_the_shared_structural_services_and_section_library(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));

        $this->assertStringContainsString(
            "@include('theme-runtime::canvas.editor-bootstrap', ['canvasStructuralServices' => ['theme-runtime::canvas.structural-services']])",
            $editor
        );
        $this->assertStringContainsString("@include('theme-runtime::canvas.section-library')", $editor);
        $this->assertStringContainsString('new CanvasTreeOperations(BLOCK_SCHEMAS)', $editor);
        $this->assertStringContainsString('new CanvasDocumentState(this.blocks)', $editor);
        $this->assertStringContainsString('window.CANVAS_SECTION_LIBRARY', $editor);
    }

    public function test_tenant_data_binding_ui_is_gated_by_the_host_capability(): void
    {
        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));

        $this->assertMatchesRegularExpression(
            "/get selectedBindingDef\\(\\) \\{[^}]*CanvasCapabilities\\?\\.has\\('data_binding'\\)/s",
            $editor
        );

        $this->assertFalse(CanvasHostCapabilities::allows(CanvasHostCapabilities::tenant(), CanvasHostCapabilities::DATA_BINDING));
        $this->assertTrue(CanvasHostCapabilities::allows(CanvasHostCapabilities::platform(), CanvasHostCapabilities::DATA_BINDING));
        $this->assertTrue(CanvasHostCapabilities::allows(CanvasHostCapabilities::tenant(), CanvasHostCapabilities::SECTION_LIBRARY));
    }

    public function test_no_legacy_canvas_view_copy_remains_in_the_host(): void
    {
        $this->assertDirectoryDoesNotExist(resource_path('views/canvas'));
        $this->assertDirectoryDoesNotExist(resource_path('views/vendor/theme-runtime'));
    }

    public function test_customer_editor_declares_the_tenant_capability_set(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/ThemeDesignController.php'));
        $host = file_get_contents(app_path('Services/ThemeCanvas/TenantCanvasHost.php'));

        $this->assertStringContainsString('TenantCanvasHost', $controller);
        $this->assertStringContainsString('$this->host->capabilities()', $controller);
        $this->assertStringContainsString('CanvasHostContract', $host);
        $this->assertStringContainsString('CanvasHostCapabilities::tenant()', $host);

        $editor = file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
        $this->assertStringContainsString("@component('theme-runtime::canvas.editor'", $editor);
        $this->assertStringContainsString("@include('theme-runtime::canvas.motion-inspector')", $editor);
        $this->assertTrue(CanvasHostCapabilities::allows(CanvasHostCapabilities::tenant(), CanvasHostCapabilities::MOTION_PICKER));
        $this->assertSame(
            \SaaSPlatform\ThemeRuntime\Canvas\BlockCatalog::all(),
            \App\Services\ThemeCanvas\BlockCatalog::all()
        );
    }
}
