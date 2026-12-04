<?php

namespace Tests\Feature\ThemeCanvas;

use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Widget\HeaderStyleVars;
use Tests\TestCase;

/**
 * ADR-091 host proof: on a header converted from authored HTML/Tailwind, the
 * Style tab's CTA controls must reach the rendered page through the
 * `--tb-hdr-cta-*` variables — not through a converted stylesheet that pins
 * the button's background, padding, margin, radius or border.
 */
class HeaderCtaStyleContractTest extends TestCase
{
    /** The props a converted header carries after the adapter mapped its CTA. */
    private function convertedCtaProps(): array
    {
        return [
            'cta_text' => 'شروع خرید',
            'cta_url' => '/start',
            'cta_bg_color' => '#4f46e5',
            'cta_color_start' => '#4f46e5',
            'cta_color_end' => '#4f46e5',
            'cta_text_color' => '#ffffff',
            'cta_hover_bg_color' => '#4338ca',
            'cta_hover_text_color' => '#fde68a',
            'cta_border_color' => '#a5b4fc',
            'cta_border_width' => 2,
            'cta_radius' => 16,
            'cta_padding_x' => 32,
            'cta_padding_y' => 12,
            'cta_margin_top' => 8,
            'cta_margin_bottom' => 16,
            'cta_margin_start' => 12,
            'cta_margin_end' => 20,
        ];
    }

    public function test_every_cta_style_prop_emits_its_own_css_variable(): void
    {
        $out = HeaderStyleVars::forHeader('tb-hdr-test', $this->convertedCtaProps());
        $css = (string) $out['style'];
        $set = (array) $out['set'];

        // Equal start/end stops are the flat colour (the adapter writes the
        // authored background to all three); only a real two-stop gradient
        // keeps the stop variables, so the flat control is never masked.
        $expected = [
            'cta-bg' => '--tb-hdr-cta-bg:#4f46e5',
            'cta-color' => '--tb-hdr-cta-color:#ffffff',
            'cta-color-hover' => '--tb-hdr-cta-color-hover:#fde68a',
            'cta-bg-hover' => '--tb-hdr-cta-bg-hover:#4338ca',
            'cta-border-c' => '--tb-hdr-cta-border-c:#a5b4fc',
            'cta-border-w' => '--tb-hdr-cta-border-w:2px',
        ];

        foreach ($expected as $name => $declaration) {
            $this->assertContains($name, $set, $name . ' is gated for data-tb-hdr-set');
            $this->assertStringContainsString($declaration, $css, $name . ' is emitted');
        }

        // Radius and spacing are gated now too (a converted header's scoped
        // custom_css would otherwise outrank their sheet rules).
        $this->assertContains('cta-radius', $set);
        $this->assertContains('cta-pad-inline', $set);
        $this->assertContains('cta-pad-block', $set);
        $this->assertStringContainsString('--tb-hdr-cta-radius:16px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-pad-inline:32px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-pad-block:12px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-mt:8px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-mb:16px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-ms:12px', $css);
        $this->assertStringContainsString('--tb-hdr-cta-me:20px', $css);
    }

    public function test_changing_a_cta_control_changes_the_emitted_css(): void
    {
        $before = HeaderStyleVars::forHeader('tb-hdr-test', $this->convertedCtaProps())['style'];
        $after = HeaderStyleVars::forHeader('tb-hdr-test', array_replace($this->convertedCtaProps(), [
            'cta_radius' => 4,
            'cta_padding_x' => 10,
            'cta_margin_start' => 0,
            'cta_bg_color' => '#10b981',
            'cta_color_start' => '#10b981',
            'cta_color_end' => '#10b981',
        ]))['style'];

        $this->assertNotSame($before, $after, 'the stylesheet follows the controls');
        $this->assertStringContainsString('--tb-hdr-cta-radius:4px', (string) $after);
        $this->assertStringContainsString('--tb-hdr-cta-pad-inline:10px', (string) $after);
        $this->assertStringContainsString('--tb-hdr-cta-bg:#10b981', (string) $after);
        $this->assertStringContainsString('--tb-hdr-cta-radius:16px', (string) $before);
    }

    public function test_the_shipped_stylesheet_consumes_every_cta_variable(): void
    {
        $css = (string) file_get_contents(\SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::cssHeaderPath());

        foreach ([
            'cta-bg', 'cta-bg-hover', 'cta-color', 'cta-color-hover',
            'cta-bg-start', 'cta-bg-end', 'cta-border-c', 'cta-border-w',
            'cta-mt', 'cta-mb', 'cta-ms', 'cta-me',
        ] as $name) {
            $this->assertStringContainsString('data-tb-hdr-set~="' . $name . '"', $css, $name . ' has a gated rule');
        }
        $this->assertStringContainsString('var(--tb-hdr-cta-pad-block, .55rem) var(--tb-hdr-cta-pad-inline, 1rem)', $css);
        $this->assertStringContainsString('border-radius:var(--tb-hdr-cta-radius, .375rem)', $css);
    }

    public function test_the_style_tab_declares_the_full_cta_surface(): void
    {
        $schema = SharedHeaderSchema::schema();

        foreach ([
            'cta_color_start', 'cta_color_end', 'cta_text_color',
            'cta_hover_bg_color', 'cta_hover_text_color',
            'cta_border_color', 'cta_border_width', 'cta_radius',
            'cta_padding_x', 'cta_padding_y',
            'cta_margin_top', 'cta_margin_bottom', 'cta_margin_start', 'cta_margin_end',
        ] as $key) {
            $this->assertArrayHasKey($key, $schema, $key . ' exists');
            $this->assertSame('style', $schema[$key]['panel'] ?? null, $key . ' is on the Style tab');
        }
    }
}
