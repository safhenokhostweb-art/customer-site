<?php

namespace Tests\Feature\SaasPackages;

use App\Helpers\Module;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaasPackagesStorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        file_put_contents(storage_path('installed.lock'), '1');

        config([
            'site.owner_site' => true,
            'platform.api_url' => 'http://platform.test',
            'platform.admin_token' => 'test-token',
        ]);

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    public function test_packages_route_is_404_without_the_module_entitlement(): void
    {
        $this->configureModule(false);

        $this->get('/packages')->assertNotFound();
    }

    public function test_preinvoice_order_is_submitted_to_the_platform_and_returns_tracking_number(): void
    {
        $this->configureModule(true);
        $this->fakePlatform();

        $response = $this->post('/packages/corporate-site/order', [
            'customer_name' => 'علی رضایی',
            'customer_phone' => '09121234567',
            'domain_or_business' => 'ali.ir',
        ]);

        $response->assertRedirect(route('packages.success'));
        $response->assertSessionHas('package_order');
        $this->assertSame('SP-260101-ABC123', session('package_order.order_number'));
    }

    public function test_catalogue_page_renders_when_enabled(): void
    {
        $this->configureModule(true);
        $this->fakePlatform();

        $this->get('/packages')
            ->assertOk()
            ->assertSee('سایت شرکتی');
    }

    public function test_direct_payment_redirects_to_gateway_and_records_a_paid_order_after_verification(): void
    {
        $this->configureModule(true);

        config([
            'payment.gateway' => 'zarinpal',
            'payment.sandbox' => false,
            'payment.zarinpal.merchant_id' => 'TESTMID',
            'payment.zarinpal.request_url' => 'https://api.zarinpal.test/request',
            'payment.zarinpal.verify_url' => 'https://api.zarinpal.test/verify',
            'payment.zarinpal.start_url' => 'https://bank.test/start/',
        ]);

        $this->fakePlatform('direct_payment', [
            'api.zarinpal.test/request' => Http::response([
                'data' => ['code' => 100, 'authority' => 'A00000000000000000000000000123456789'],
                'errors' => [],
            ]),
            'api.zarinpal.test/verify' => Http::response([
                'data' => ['code' => 100, 'ref_id' => 'REF-7788', 'card_pan' => '6037****1234'],
                'errors' => [],
            ]),
        ]);

        $this->post('/packages/corporate-site/order', [
            'customer_name' => 'علی رضایی',
            'customer_phone' => '09121234567',
            'domain_or_business' => 'ali.ir',
        ])->assertRedirect('https://bank.test/start/A00000000000000000000000000123456789');

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame('pending', $invoice->status);
        $this->assertSame(1_500_000, (int) $invoice->total);

        $callback = route('packages.callback', $invoice->invoice_number) . '?Status=OK&Authority=A00000000000000000000000000123456789';

        $response = $this->withSession([
            'saas_package_pending_' . $invoice->invoice_number => [
                'payload' => [
                    'saas_package_id' => 1,
                    'package_slug' => 'corporate-site',
                    'customer_name' => 'علی رضایی',
                    'customer_phone' => '09121234567',
                    'checkout_mode' => 'direct_payment',
                    'amount' => 1_500_000,
                ],
                'package_slug' => 'corporate-site',
                'title' => 'سایت شرکتی',
            ],
        ])->get($callback);

        $response->assertRedirect(route('packages.success'));
        $this->assertSame('SP-260101-ABC123', session('package_order.order_number'));
        $this->assertSame('paid', $invoice->fresh()->status);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/tenant/saas-packages/orders')
                && $request['payment_status'] === 'paid'
                && $request['gateway_ref'] === 'REF-7788';
        });
    }

    private function configureModule(bool $enabled): void
    {
        config([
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

    private function fakePlatform(string $checkoutMode = 'order_request', array $extraFakes = []): void
    {
        $catalog = [
            'allowed' => true,
            'generated_at' => now()->toIso8601String(),
            'categories' => [[
                'id' => 1,
                'title' => 'طراحی سایت',
                'slug' => 'web-design',
                'icon' => null,
                'description' => null,
                'packages' => [[
                    'id' => 1,
                    'title' => 'سایت شرکتی',
                    'slug' => 'corporate-site',
                    'subtitle' => 'مناسب شرکت‌های کوچک',
                    'description' => 'توضیح پکیج',
                    'price' => 2_000_000,
                    'discount_price' => 1_500_000,
                    'effective_price' => 1_500_000,
                    'has_discount' => true,
                    'discount_percent' => 25,
                    'billing_cycle' => 'one_time',
                    'billing_cycle_label' => 'یک‌باره',
                    'delivery_days' => 14,
                    'features' => ['طراحی واکنش‌گرا'],
                    'badge_text' => 'پیشنهاد ویژه',
                    'is_featured' => true,
                    'checkout_mode' => $checkoutMode,
                    'checkout_mode_label' => $checkoutMode === 'direct_payment' ? 'پرداخت آنلاین' : 'ثبت درخواست',
                ]],
            ]],
        ];

        Http::fake(array_merge([
            'platform.test/api/tenant/saas-packages' => Http::response($catalog, 200),
            'platform.test/api/tenant/saas-packages/orders' => Http::response([
                'allowed' => true,
                'order_id' => 10,
                'order_number' => 'SP-260101-ABC123',
                'amount' => 1_500_000,
                'checkout_mode' => $checkoutMode,
                'payment_status' => $checkoutMode === 'direct_payment' ? 'paid' : 'unpaid',
                'status' => 'new',
            ], 201),
        ], $extraFakes));
    }
}
