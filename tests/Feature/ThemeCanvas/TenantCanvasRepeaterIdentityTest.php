<?php

namespace Tests\Feature\ThemeCanvas;

use Tests\TestCase;

/**
 * ADR-091 — the tenant Canvas editor must use the shared repeater identity
 * contract. Its old local copy refreshed only `_id` while keying x-for off
 * `_uid`, so duplicating a social item produced two identical Alpine keys, the
 * Content tab render threw and the add button stopped responding.
 */
class TenantCanvasRepeaterIdentityTest extends TestCase
{
    private function editor(): string
    {
        $path = resource_path('views/admin/theme-design/canvas-editor.blade.php');
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function test_duplicate_uses_the_shared_clone_helper(): void
    {
        $source = $this->editor();

        $this->assertStringContainsString('controls?.cloneRepeaterItem', $source);
        $this->assertStringNotContainsString('JSON.parse(JSON.stringify(items[itemIndex]))', $source, 'the old partial clone is gone');
    }

    public function test_item_keys_use_the_shared_contract(): void
    {
        $source = $this->editor();

        $this->assertStringContainsString('controls?.repeaterItemKey', $source);
        // The shared helper is the single source of truth for the key order
        // (`_id` before `_uid`) and never mutates an item during render.
        $js = (string) file_get_contents(
            base_path('vendor/saas-platform/modules-theme-runtime/resources/js/canvas-controls.js')
        );
        $this->assertStringContainsString('cloneRepeaterItem', $js);
        $this->assertMatchesRegularExpression(
            '/function repeaterItemKey\(item, index\) \{\s*const id = item && typeof item === \'object\' \? \(item\._id \?\? item\._uid\)/s',
            $js,
            '_id is the canonical key, _uid only the legacy fallback'
        );
    }
}
