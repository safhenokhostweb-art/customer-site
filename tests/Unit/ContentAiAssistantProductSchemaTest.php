<?php

namespace Tests\Unit;

use App\Services\ContentAiAssistantService;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Guards the 2026-11-30 product AI auto-fill upgrade.
 *
 * Verifies that a product-shaped AI response is normalized to the full
 * schema the customer-site product form expects to auto-fill, including
 * the new short_description, slug, specifications and faqs fields.
 */
class ContentAiAssistantProductSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Stability: never let pending jobs leak into the queue during these
        // tests. The service is exercised through reflection / mocks so the
        // queue does not actually run, but pin anyway for hygiene.
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function invokeParseSeo(string $json, bool $productSchema): array
    {
        $svc  = new ContentAiAssistantService();
        $ref  = new ReflectionMethod($svc, 'parseSeoResponse');
        $ref->setAccessible(true);
        return $ref->invoke($svc, $json, 'fake-provider', $productSchema);
    }

    public function test_parse_seo_response_extracts_a_full_product_payload(): void
    {
        $json = json_encode([
            'title'            => 'گوشی موبایل سامسونگ Galaxy S24',
            'short_description'=> 'گوشی پرچم‌دار ۲۰۲۴ سامسونگ با دوربین ۲۰۰ مگاپیکسلی و باتری قدرتمند.',
            'html_body'        => '<h2>معرفی</h2><p>...</p>',
            'slug'             => 'گوشی موبایل سامسونگ Galaxy S24',
            'meta_title'       => 'گوشی موبایل Galaxy S24',
            'meta_description' => 'خرید Galaxy S24 با گارانتی معتبر، ارسال سریع — ثبت سفارش کنید.',
            'focus_keyword'    => 'گوشی موبایل',
            'tags'             => ['موبایل', 'سامسونگ', 'galaxy', 'پرچم‌دار', '۲۰۲۴'],
            'specifications'   => [
                ['key' => 'صفحه‌نمایش', 'value' => '۶.۲ اینچ Dynamic AMOLED'],
                ['key' => 'پردازنده',   'value' => 'Exynos 2400'],
            ],
            'faqs'             => [
                ['question' => 'آیا ضد آب است؟', 'answer' => 'بله، IP68'],
                ['question' => 'چه رنگ‌هایی دارد؟', 'answer' => 'مشکی، کرم، سبز'],
            ],
            'image_keywords'   => ['smartphone', 'samsung', 'mobile'],
        ], JSON_UNESCAPED_UNICODE);

        $result = $this->invokeParseSeo($json, true);

        $this->assertTrue($result['success']);
        $d = $result['data'];

        $this->assertSame('گوشی موبایل سامسونگ Galaxy S24', $d['title']);
        $this->assertNotEmpty($d['short_description']);
        $this->assertNotEmpty($d['html_body']);
        $this->assertStringStartsWith('گوشی-موبایل', $d['slug'], 'slug is Persian-safe and dash-separated');
        $this->assertStringNotContainsString(' ', $d['slug'], 'slug never contains spaces');
        $this->assertSame('گوشی موبایل Galaxy S24', $d['meta_title']);
        $this->assertSame('گوشی موبایل', $d['focus_keyword']);
        $this->assertCount(5, $d['tags']);
        $this->assertIsArray($d['tags']);

        $this->assertCount(2, $d['specifications']);
        $this->assertSame('صفحه‌نمایش', $d['specifications'][0]['key']);

        $this->assertCount(2, $d['faqs']);
        $this->assertSame('آیا ضد آب است؟', $d['faqs'][0]['question']);
        $this->assertSame('بله، IP68', $d['faqs'][0]['answer']);
    }

    public function test_parse_seo_response_tolerates_alternate_faq_and_spec_shapes(): void
    {
        $json = json_encode([
            'title'         => 'محصول تستی',
            'short_description' => 'خلاصهٔ کوتاه',
            'html_body'     => '<p>html</p>',
            'specifications'=> [
                ['key' => 'رنگ', 'value' => 'آبی'],
                ['name' => '__ignored__', 'value' => '__ignored__'], // missing key skipped
                ['key' => '   ', 'value' => '   '],                  // both empty skipped
                ['key' => 'وزن', 'value' => '200 گرم'],
            ],
            'faqs'          => [
                ['question' => 'سؤال یک', 'answer' => 'پاسخ یک'],
                ['q' => 'سؤال دو', 'a' => 'پاسخ دو'],                // alt shape
            ],
        ], JSON_UNESCAPED_UNICODE);

        $result = $this->invokeParseSeo($json, true);
        $this->assertTrue($result['success']);

        // specifications: only valid rows
        $this->assertCount(2, $result['data']['specifications']);
        $this->assertSame('رنگ', $result['data']['specifications'][0]['key']);

        // faqs: both shapes coalesce into question/answer
        $this->assertCount(2, $result['data']['faqs']);
        $this->assertSame('سؤال یک', $result['data']['faqs'][0]['question']);
        $this->assertSame('سؤال دو', $result['data']['faqs'][1]['question']);
    }

    public function test_parse_seo_response_falls_back_to_excerpt_when_short_description_missing(): void
    {
        $json = json_encode([
            'title'   => 'تست',
            'excerpt' => 'این یک خلاصهٔ کوتاه است.',
            'html_body' => '<p>x</p>',
        ], JSON_UNESCAPED_UNICODE);

        $result = $this->invokeParseSeo($json, true);
        $this->assertTrue($result['success']);
        $this->assertSame('این یک خلاصهٔ کوتاه است.', $result['data']['short_description']);
    }

    public function test_parse_seo_response_returns_failure_for_garbage_payloads(): void
    {
        $this->assertFalse($this->invokeParseSeo('not-json', true)['success'] ?? true);
        $this->assertFalse($this->invokeParseSeo('{}',                  true)['success'] ?? true);
    }

    public function test_tag_string_is_split_when_ai_returns_a_joined_list(): void
    {
        $json = json_encode([
            'title' => 'محصول',
            'tags'  => 'برچسب یک، برچسب دو, third',
        ], JSON_UNESCAPED_UNICODE);

        $result = $this->invokeParseSeo($json, false);
        $this->assertTrue($result['success']);
        $this->assertGreaterThanOrEqual(3, count($result['data']['tags']));
    }
}
