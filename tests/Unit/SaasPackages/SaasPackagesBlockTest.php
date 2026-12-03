<?php

namespace Tests\Unit\SaasPackages;

use App\Helpers\Module;
use App\Services\SaasPackages\SaasPackageClient;
use App\Services\ThemeCanvas\ThemeCanvasRenderer;
use Tests\TestCase;

class SaasPackagesBlockTest extends TestCase
{
    public function test_block_is_hidden_when_the_module_is_not_enabled(): void
    {
        $this->enableOwnerSiteWithModule(false);

        $html = $this->renderer()->renderPublic([
            'title' => 'پکیج‌های طراحی سایت',
        ], 'pkg-block');

        $this->assertSame('', $html);
    }

    public function test_block_renders_the_live_catalogue_when_enabled(): void
    {
        $this->enableOwnerSiteWithModule(true);

        $this->mock(SaasPackageClient::class, function ($mock) {
            $mock->shouldReceive('catalog')->once()->andReturn([
                'categories' => [[
                    'title' => 'طراحی سایت',
                    'slug' => 'web-design',
                    'packages' => [[
                        'id' => 1,
                        'title' => 'سایت شرکتی',
                        'slug' => 'corporate-site',
                        'subtitle' => 'مناسب شرکت‌های کوچک',
                        'effective_price' => 1_500_000,
                        'price' => 2_000_000,
                        'has_discount' => true,
                        'discount_percent' => 25,
                        'features' => ['طراحی واکنش‌گرا'],
                        'checkout_mode' => 'order_request',
                        'is_featured' => true,
                    ]],
                ]],
                'generated_at' => null,
            ]);
        });

        $html = $this->renderer()->renderPublic([
            'title' => 'پکیج‌های طراحی سایت',
            'subtitle' => 'پکیج مناسب کسب‌وکار خود را انتخاب کنید',
            'button_text' => 'ثبت سفارش',
        ], 'pkg-block');

        $this->assertStringContainsString('پکیج‌های طراحی سایت', $html);
        $this->assertStringContainsString('سایت شرکتی', $html);
        $this->assertStringContainsString('ثبت سفارش', $html);
        $this->assertStringContainsString('tb-saas-packages-grid', $html);
    }

    private function enableOwnerSiteWithModule(bool $enabled): void
    {
        config([
            'site.owner_site' => true,
            'modules.modules.saas_packages' => [
                'name' => 'پکیج‌ها و خدمات طراحی سایت',
                'default' => $enabled,
                'enabled' => $enabled,
            ],
        ]);

        $property = new \ReflectionProperty(Module::class, 'resolved');
        $property->setAccessible(true);
        $property->setValue(null, null);
    }

    private function renderer(): TestableThemeCanvasRenderer
    {
        return new TestableThemeCanvasRenderer();
    }
}

class TestableThemeCanvasRenderer extends ThemeCanvasRenderer
{
    public function renderPublic(array $props, string $id): string
    {
        return $this->renderModuleSaasPackagesGrid($props, $id);
    }
}
