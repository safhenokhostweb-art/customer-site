<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\ContentAiAssistantService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * The product AI assistant is the single entry point the product form calls
 * (admin/content/ai-generate, mode=seo). These tests pin the contract the
 * front-end depends on:
 *   - the endpoint accepts product_content and forwards use_product_schema,
 *   - category is sent as auxiliary context,
 *   - the response exposes every field the auto-fill UI writes,
 *   - queued jobs and validation failures stay explicit instead of 500.
 *
 * The external GapGPT call is mocked: a live key must never be required by CI.
 */
class ProductAiGenerateTest extends TestCase
{
    use RefreshDatabase, SeedsValidLicenseWithShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markSiteAsInstalled();
        $this->seedValidLicense(['shop']);
    }

    private function makeAdmin(): User
    {
        $user = User::factory()->create();
        $user->update(['is_admin' => true]);

        return $user;
    }

    /**
     * Shape returned by ContentAiAssistantService::parseSeoResponse().
     */
    private function productData(): array
    {
        return [
            'title'             => 'گوشی موبایل سامسونگ گلکسی S24',
            'short_description' => 'گلکسی S24 با صفحه‌نمایش ۶.۲ اینچی و دوربین ۵۰ مگاپیکسلی، انتخابی هوشمند برای کار و بازی است.',
            'html_body'         => '<h2>معرفی</h2><p>...</p><ul><li>مزیت</li></ul>',
            'description'       => '<h2>معرفی</h2><p>...</p><ul><li>مزیت</li></ul>',
            'slug'              => 'گوشی-موبایل-سامسونگ-گلکسی-s24',
            'meta_title'        => 'گوشی سامسونگ گلکسی S24 | قیمت و خرید',
            'meta_description'  => 'خرید گوشی سامسونگ گلکسی S24 با گارانتی معتبر، ارسال سریع و قیمت مناسب — همین حالا سفارش دهید.',
            'focus_keyword'     => 'گوشی سامسونگ',
            'tags'              => ['گوشی موبایل', 'سامسونگ', 'گلکسی S24', 'اندروید', 'دوربین ۵۰ مگاپیکسل', '۵G'],
            'specifications'    => [
                ['key' => 'صفحه‌نمایش', 'value' => '۶.۲ اینچ Dynamic AMOLED'],
                ['key' => 'پردازنده', 'value' => 'Exynos 2400'],
                ['key' => 'رم', 'value' => '۸ گیگابایت'],
                ['key' => 'حافظه', 'value' => '۲۵۶ گیگابایت'],
                ['key' => 'دوربین', 'value' => '۵۰ مگاپیکسل'],
                ['key' => 'گارانتی', 'value' => '۱۸ ماه شرکتی'],
            ],
            'faqs'              => [
                ['question' => 'گارانتی دارد؟', 'answer' => 'بله، ۱۸ ماه گارانتی شرکتی.'],
                ['question' => 'ارسال چقدر طول می‌کشد؟', 'answer' => '۲۴ تا ۴۸ ساعت کاری.'],
                ['question' => 'امکان پرداخت در محل هست؟', 'answer' => 'برای تهران بله.'],
            ],
            'image_keywords'    => ['samsung galaxy s24', 'smartphone'],
        ];
    }

    public function test_product_ai_endpoint_returns_every_field_the_form_auto_fills(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $data = $this->productData();
        $mock = Mockery::mock(ContentAiAssistantService::class);
        $mock->shouldReceive('generateSeoContent')
            ->once()
            ->withArgs(function (string $type, string $prompt, ?string $context, array $options): bool {
                return $type === 'product_content'
                    && $prompt === 'گوشی موبایل سامسونگ گلکسی S24'
                    && str_contains((string) $context, 'موبایل')
                    && ($options['use_product_schema'] ?? false) === true;
            })
            ->andReturn(['success' => true, 'provider' => 'test', 'data' => $data]);
        $this->app->instance(ContentAiAssistantService::class, $mock);

        $response = $this->actingAs($this->makeAdmin())->postJson(route('admin.site-content.ai-generate'), [
            'type'               => 'product_content',
            'prompt'             => 'گوشی موبایل سامسونگ گلکسی S24',
            'mode'               => 'seo',
            'category'           => 'موبایل',
            'use_product_schema' => true,
            'language'           => 'fa',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('schema', 'product')
            ->assertJsonPath('data.slug', $data['slug'])
            ->assertJsonPath('data.focus_keyword', 'گوشی سامسونگ')
            ->assertJsonStructure([
                'data' => [
                    'short_description', 'description', 'html_body', 'slug', 'meta_title',
                    'meta_description', 'focus_keyword', 'tags', 'specifications', 'faqs',
                ],
            ]);

        $this->assertCount(6, $response->json('data.specifications'));
        $this->assertCount(3, $response->json('data.faqs'));
        $this->assertCount(6, $response->json('data.tags'));
        $this->assertStringContainsString('<h2>', (string) $response->json('data.description'));
    }

    public function test_plain_article_requests_keep_the_article_schema(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $mock = Mockery::mock(ContentAiAssistantService::class);
        $mock->shouldReceive('generateSeoContent')
            ->once()
            ->withArgs(fn (string $type, string $prompt, ?string $context, array $options): bool =>
                $type === 'article' && ($options['use_product_schema'] ?? true) === false
            )
            ->andReturn([
                'success'  => true,
                'provider' => 'test',
                'data'     => ['title' => 'مقاله', 'html_body' => '<p>متن</p>', 'tags' => ['a']],
            ]);
        $this->app->instance(ContentAiAssistantService::class, $mock);

        $response = $this->actingAs($this->makeAdmin())->postJson(route('admin.site-content.ai-generate'), [
            'type'   => 'article',
            'prompt' => 'یک مقالهٔ آزمایشی',
            'mode'   => 'seo',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('schema', 'article');
    }

    public function test_queued_ai_jobs_are_reported_without_a_server_error(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $mock = Mockery::mock(ContentAiAssistantService::class);
        $mock->shouldReceive('generateSeoContent')
            ->once()
            ->andReturn([
                'success' => false,
                'queued'  => true,
                'job_id'  => 42,
                'error'   => 'درخواست در صف قرار گرفت.',
            ]);
        $this->app->instance(ContentAiAssistantService::class, $mock);

        $response = $this->actingAs($this->makeAdmin())->postJson(route('admin.site-content.ai-generate'), [
            'type'   => 'product_content',
            'prompt' => 'هدفون بی‌سیم',
            'mode'   => 'seo',
        ]);

        $response->assertOk()
            ->assertJsonPath('queued', true)
            ->assertJsonPath('job_id', 42);
    }

    public function test_short_prompts_are_rejected_before_calling_the_provider(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $mock = Mockery::mock(ContentAiAssistantService::class);
        $mock->shouldNotReceive('generateSeoContent');
        $this->app->instance(ContentAiAssistantService::class, $mock);

        $response = $this->actingAs($this->makeAdmin())->postJson(route('admin.site-content.ai-generate'), [
            'type'   => 'product_content',
            'prompt' => 'اب',
            'mode'   => 'seo',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('prompt');
    }
}
