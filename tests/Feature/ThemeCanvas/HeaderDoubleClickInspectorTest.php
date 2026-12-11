<?php

namespace Tests\Feature\ThemeCanvas;

use Tests\TestCase;

class HeaderDoubleClickInspectorTest extends TestCase
{
    public function test_double_click_preserves_the_active_tab_and_forwards_the_matching_target(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString('selectBlock(pathOrIndex, preserveTab = false)', $editor);
        $this->assertStringContainsString('if (!preserveTab && !isSameBlock)', $editor);
        $this->assertStringContainsString('this.selectedTab = activeTab;', $editor);
        $this->assertStringContainsString('this.selectBlock(path, true);', $editor);
        $this->assertStringContainsString('content: d.targetContent,', $editor);
        $this->assertStringContainsString('style: d.targetStyle,', $editor);
        $this->assertStringContainsString('advanced: d.targetAdvanced', $editor);
        $this->assertStringContainsString('this.focusInspectorTarget(target || d.targetContent, true, {', $editor);
    }

    public function test_inspector_focus_runs_in_next_tick_and_opens_the_target_group(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString('focusInspectorTarget(targetKey, preserveCurrentTab = true, explicitTargets = {})', $editor);
        $this->assertStringContainsString('let explicit = explicitTargets[currentTab] || null;', $editor);
        $this->assertStringContainsString('this.styleSection[styleSectionMap[targetField]] = true;', $editor);
        // The owning tab is activated first (only its controls exist in the
        // DOM), then the control is located by field/group hooks and focused
        // after Vue renders the switched tab.
        $this->assertStringContainsString('this.activateTabForControl(targetField);', $editor);
        $this->assertStringContainsString('findInspectorControl(field) {', $editor);
        $this->assertStringContainsString('[data-inspector-field="${field}"]', $editor);
        $this->assertStringContainsString('[data-inspector-group="${field}"]', $editor);
        $this->assertStringContainsString("fieldEl.scrollIntoView({ behavior: 'smooth', block: 'center' });", $editor);
        $this->assertStringContainsString("fieldEl.querySelector('input, select, textarea, button')", $editor);
        $this->assertStringContainsString('input.focus()', $editor);
        $this->assertStringContainsString("fieldEl.classList.add('ring-2', 'ring-indigo-500'", $editor);
        $this->assertStringContainsString('this.$nextTick(() => this.focusInspectorControl(targetField, altField));', $editor);
        $this->assertStringNotContainsString('setTimeout(locateAndFocus', $editor);
    }

    public function test_schema_and_generic_controls_expose_field_and_group_hooks(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString(':data-inspector-field="propKey" :data-inspector-group="schemaDef.group || \'\'"', $editor);
        foreach (['typography', 'colors', 'spacing', 'border', 'shadow', 'opacity'] as $group) {
            $this->assertStringContainsString('data-inspector-group="' . $group . '"', $editor);
        }
        foreach (['fontSize', 'fontWeight', 'lineHeight', 'textAlign', 'bgColor', 'textColor', 'bgGradientFrom', 'bgGradientTo', 'bgGradientDir', 'paddingTop', 'marginTop', 'borderWidth', 'borderColor', 'shadow', 'opacity', 'customClass', 'hideDesktop', 'animation'] as $field) {
            $this->assertStringContainsString('data-inspector-field="' . $field . '"', $editor);
        }
    }

    public function test_live_preview_emits_all_three_inspector_targets(): void
    {
        $preview = (string) file_get_contents(resource_path('views/admin/theme-design/canvas-live-preview.blade.php'));

        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-content')", $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-style')", $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-advanced')", $preview);
        $this->assertStringContainsString('targetContent: targetContent,', $preview);
        $this->assertStringContainsString('targetStyle: targetStyle,', $preview);
        $this->assertStringContainsString('targetAdvanced: targetAdvanced', $preview);
    }

    public function test_live_preview_inspector_targets_take_precedence_over_inline_editing(): void
    {
        $preview = (string) file_get_contents(resource_path('views/admin/theme-design/canvas-live-preview.blade.php'));

        $this->assertStringContainsString("var inspectorTarget = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');", $preview);
        $this->assertStringContainsString("if (inspectorTarget) {\n            disableInlineEditing();\n            return;\n        }", $preview);
        $this->assertStringContainsString('if (editableEl && !targetEl) {', $preview);
    }

    private function editor(): string
    {
        return (string) file_get_contents(resource_path('views/admin/theme-design/canvas-editor.blade.php'));
    }
}
