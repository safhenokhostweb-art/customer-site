<?php

namespace Tests\Unit;

use App\Services\ThemeBuilder\BlockRenderer;
use App\Services\ThemeBuilder\ElementSchemaRegistry;
use Tests\TestCase;

class FullFidelityCustomAssetHostTest extends TestCase
{
    public function test_customer_site_schema_and_renderer_preserve_full_fidelity_custom_assets(): void
    {
        $block = [
            'id' => 'prism_host_12',
            'type' => 'nav_header',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<section class="mm-12"><header class="mm-12__shell"><a class="mm-12__brand" href="#top">Prism<b>TV</b></a></header></section>',
                'custom_css' => '.mm-12__shell { border-radius: 20px; backdrop-filter: blur(16px); }',
                'custom_js' => 'const root = document.querySelector(".mm-12"); root.__mmCleanup = () => {};',
                'direction' => 'ltr',
            ],
        ];

        $registry = new ElementSchemaRegistry();
        $this->assertTrue($registry->validate($block), 'Schema validation failed: ' . implode('; ', $registry->getLastErrors()));

        $renderer = app(BlockRenderer::class);
        $html = $renderer->renderBlock($block);

        $this->assertStringContainsString('data-tb-custom-asset="1"', $html);
        $this->assertStringContainsString('data-tb-base-id="base:header"', $html);
        $this->assertStringContainsString('tb-custom-hdr-burger', $html);
        $this->assertStringContainsString('class="mm-12__shell"', $html);
        $this->assertStringContainsString('border-radius: 20px;', $html);
        $this->assertStringContainsString('window.__tbRunCustomAsset', $html);
        $this->assertStringNotContainsString('tb-nav-header-auth', $html);
    }
}
