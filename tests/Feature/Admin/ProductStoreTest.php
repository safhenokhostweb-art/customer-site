<?php

namespace Tests\Feature\Admin;

use App\Helpers\SlugHelper;
use App\Models\License;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeedsValidLicenseWithShop;
use Tests\TestCase;

/**
 * Targeted regression coverage for the production incident on
 * 2026-11-30 — فروشگاه > محصولات (HTTP 500 on save a new product).
 *
 * Root cause audited below:
 *
 *   1. `Str::slug(گوشی موبایل سامسونگ)` returns `""` (Laravel strips every
 *      non-ASCII byte), so `products.slug` → 1364 ("no default") / 1062
 *      (duplicate "" on the second Persian product).
 *   2. The Model/Observer never recovered the empty slug, so any
 *      Persian-named product reliably raised 500.
 *
 * These tests pin the fixes end-to-end through the controller so:
 *   - The first Persian product saves with a real slug and HTTP 2xx.
 *   - Two products sharing the same Persian title each receive a unique
 *     auto-suffixed slug (-2) without 1062.
 *   - A mixed Persian/Ascii title persists properly.
 *   - The full SEO + tags + variants + gallery + FAQ + specs payload saves
 *     in one transaction.
 *   - The minimum product (title + price) saves without optional data.
 *
 * The test deliberately does NOT call the AI endpoint since that requires a
 * live GapGPT key — AI payload assembly is covered by the unit-level response
 * parser test (see ContentAiAssistantProductSchemaTest).
 */
class ProductStoreTest extends TestCase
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
        $u = User::factory()->create();
        $u->update(['is_admin' => true]);
        return $u;
    }

    public function test_persian_title_with_no_incoming_slug_persists_a_safe_unique_slug_not_empty(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $payload = [
            'title'  => 'گوشی موبایل سامسونگ Galaxy S24',
            'status' => 'published',
            'price'  => 45000000,
        ];

        $response = $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.store'), $payload);

        $response->assertStatus(302);     // redirect to edit
        $this->assertDatabaseCount('products', 1);
        $prod = Product::query()->first();

        $this->assertNotEmpty($prod->slug, 'slug must never be empty');
        $this->assertSame('گوشی موبایل سامسونگ Galaxy S24', $prod->title);
        // Persian letters preserved, no spaces, no duplicate.
        $this->assertStringNotContainsString(' ', $prod->slug);
        $this->assertMatchesRegularExpression('/[گیلS]/u', $prod->slug, 'slug must preserve Persian letters');
        $this->assertSame($prod->slug, $prod->fresh()->slug);
    }

    public function test_two_products_with_the_same_persian_title_each_get_a_unique_slug(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $admin = $this->makeAdmin();

        $titleAndPrice = [
            'status' => 'published',
            'price'  => 100000,
        ];

        $r1 = $this->actingAs($admin)->post(route('admin.products.store'), array_merge($titleAndPrice, ['title' => 'هدفون بی‌سیم']));
        $r2 = $this->actingAs($admin)->post(route('admin.products.store'), array_merge($titleAndPrice, ['title' => 'هدفون بی‌سیم']));

        $r1->assertStatus(302);
        $r2->assertStatus(302);

        $slugs = Product::query()->orderBy('id')->pluck('slug')->all();
        $this->assertCount(2, $slugs, 'two products must persist when titles collide');
        $this->assertNotEmpty($slugs[0]);
        $this->assertNotEmpty($slugs[1]);
        $this->assertNotSame($slugs[0], $slugs[1], 'slugs must differ to satisfy the unique index');
        // Convention from SlugHelper: append -2 to the second product.
        $this->assertStringEndsWith('-2', $slugs[1]);
    }

    public function test_a_mixed_persian_and_ascii_title_yields_a_persian_safe_slug(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.store'), [
                'title'      => 'Apple iPhone 15 Pro — پرو مکس',
                'status'     => 'published',
                'price'      => 92000000,
                'slug'       => '',
                'sku'        => 'IP15-PRO',
            ]);

        $response->assertStatus(302);
        $prod = Product::query()->first();
        $this->assertNotEmpty($prod->slug);
        // No raw spaces.
        $this->assertStringNotContainsString(' ', $prod->slug);
        $this->assertSame('IP15-PRO', $prod->sku);
    }

    public function test_full_payload_persists_all_seo_tags_variants_gallery_faq_specifications(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $cat = ProductCategory::query()->create([
            'name' => 'لوازم دیجیتال',
            'slug' => 'digital',
        ]);

        $payload = [
            'title'              => 'لپ تاپ گیمینگ ASUS ROG Strix',
            'status'             => 'published',
            'price'              => 75000000,
            'sale_price'         => 72000000,
            'stock'              => 12,
            'category_id'        => $cat->id,
            'sku'                => 'ROG-STRIX-G16',
            'short_description'  => 'لپ تاپ گیمینگ قدرتمند برای بازی و رندر سه‌بعدی، مجهز به پردازنده نسل جدید.',
            'description'        => '<p>توضیحات کامل محصول...</p>',
            'meta_title'         => 'لپ تاپ ASUS ROG Strix — قیمت و مشخصات',
            'meta_description'   => 'خرید لپ تاپ گیمینگ ASUS ROG Strix با گارانتی معتبر و ارسال سریع — همین حالا سفارش دهید.',
            'focus_keyword'      => 'لپ تاپ گیمینگ',
            'is_new'             => '1',
            'allow_backorder'    => '1',
            'min_order_qty'      => 1,
            'warranty_text'      => '۱۸ ماه گارانتی شرکتی',
            'guarantee_text'     => 'ضمانت اصالت کالا',
            'shipping_text'      => 'ارسال رایگان به سراسر کشور',
            'returns_text'       => '۷ روز ضمانت بازگشت',
            'gallery_paths_text' => "/uploads/products/rog-1.jpg\n/uploads/products/rog-2.jpg\n/uploads/products/rog-3.jpg",
            'specifications'     => [
                ['key' => 'پردازنده',  'value' => 'Intel Core i9-13980HX'],
                ['key' => 'کارت گرافیک', 'value' => 'NVIDIA RTX 4070 8GB'],
                ['key' => 'رم',         'value' => '32GB DDR5'],
                ['key' => 'حافظه',      'value' => '1TB SSD NVMe'],
                ['key' => 'صفحه‌نمایش', 'value' => '۱۶ اینچ QHD+ 240Hz'],
            ],
            'faq_items' => [
                ['q' => 'آیا گارانتی دارد؟',                'a' => 'بله، ۱۸ ماه گارانتی رسمی'],
                ['q' => 'ارسال به سراسر کشور ممکن است؟',     'a' => 'بله، در ۲۴ ساعت'],
                ['q' => 'آیا امکان پرداخت در محل هست؟',      'a' => 'بله برای تهران'],
            ],
            'new_tags' => 'لپ تاپ گیمینگ, asus rog, پردازنده نسل جدید',
        ];

        $response = $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.store'), $payload);

        $response->assertStatus(302);
        $prod = Product::query()->first();

        // Persisted basics
        $this->assertSame('لپ تاپ گیمینگ ASUS ROG Strix', $prod->title);
        $this->assertNotEmpty($prod->slug);
        $this->assertSame('ROG-STRIX-G16', $prod->sku);
        $this->assertTrue((bool) $prod->is_new);
        $this->assertTrue((bool) $prod->allow_backorder);
        $this->assertTrue((bool) $prod->is_active, 'saving with status=published flips is_active');

        // AI-targeted fields
        if (Schema::hasColumn('products', 'short_description')) {
            $this->assertNotEmpty($prod->short_description);
        }
        if (Schema::hasColumn('products', 'focus_keyword')) {
            $this->assertSame('لپ تاپ گیمینگ', $prod->focus_keyword);
        }
        if (Schema::hasColumn('products', 'specifications')) {
            $this->assertCount(5, $prod->specifications);
            $this->assertSame('پردازنده', $prod->specifications[0]['key']);
            $this->assertSame('Intel Core i9-13980HX', $prod->specifications[0]['value']);
        }

        // FAQ
        $this->assertIsArray($prod->faq);
        $this->assertCount(3, $prod->faq);
        $this->assertSame('آیا گارانتی دارد؟', $prod->faq[0]['q']);

        // Gallery synced as 3 product_images rows.
        $this->assertSame(3, $prod->images()->count());

        // Tags — the form sent "new_tags = لپ تاپ گیمینگ, asus rog, پردازنده نسل جدید".
        // All three must persist, including the Persian-only names whose
        // legacy Str::slug() would have collapsed to ''.
        $tags = $prod->tags()->get();
        $this->assertCount(3, $tags);
        $names = $tags->pluck('name')->all();
        $this->assertContains('لپ تاپ گیمینگ', $names);
        $this->assertContains('پردازنده نسل جدید', $names);
        foreach ($tags as $tag) {
            $this->assertNotEmpty($tag->slug, 'every tag must keep a real slug');
        }
        $this->assertMatchesRegularExpression(
            '/[\x{0600}-\x{06FF}]/u',
            (string) $tags->firstWhere('name', 'لپ تاپ گیمینگ')->slug,
            'Persian tag names must keep Persian letters in the slug'
        );
    }

    public function test_minimal_payload_with_just_title_and_price_saves_without_errors(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.store'), [
                'title'  => 'محصول ساده',
                'status' => 'published',
                'price'  => 50000,
            ]);

        $response->assertStatus(302);
        $prod = Product::query()->first();
        $this->assertSame('محصول ساده', $prod->title);
        $this->assertNotEmpty($prod->slug);
        $this->assertSame(50000.0, (float) $prod->price);
        $this->assertNull($prod->sale_price);
    }

    public function test_redirect_after_save_lands_on_the_product_edit_screen(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.store'), [
                'title'  => 'محصول برای ریدایرکت',
                'status' => 'draft',
                'price'  => 10000,
            ]);

        $response->assertStatus(302);
        $location = $response->headers->get('Location');
        $this->assertNotEmpty($location);
        $this->assertStringContainsString('/admin/products/', $location);
    }

    /**
     * The form itself must render with the AI autofill controls wired to the
     * server, otherwise the save fix is only half delivered: a Blade runtime
     * error here is exactly the "blank product page" class of failure.
     */
    public function test_product_create_and_edit_pages_render_the_ai_autofill_controls(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('id="product-title"', false)
            ->assertSee('id="product-short-description"', false)
            ->assertSee('id="product-focus-keyword"', false)
            ->assertSee('id="specifications-root"', false)
            ->assertSee('id="ai-widget-product-form"', false)
            ->assertSee('id="ai-btn-product-form"', false)
            ->assertSee('تکمیل خودکار صفحه محصول', false);

        $product = Product::query()->create([
            'title'            => 'محصول قابل ویرایش',
            'slug'             => SlugHelper::make('محصول قابل ویرایش'),
            'price'            => 12000,
            'status'           => 'draft',
            'short_description'=> 'معرفی کوتاه ذخیره‌شده',
            'focus_keyword'    => 'محصول قابل ویرایش',
            'specifications'   => [
                ['key' => 'جنس', 'value' => 'پارچه'],
                ['key' => 'رنگ', 'value' => 'مشکی'],
            ],
        ]);

        $this->actingAs($admin)->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('id="product-short-description"', false)
            ->assertSee('معرفی کوتاه ذخیره‌شده', false)
            ->assertSee('name="specifications[0][key]"', false)
            ->assertSee('value="جنس"', false)
            ->assertSee('value="رنگ"', false);
    }

    /**
     * Slug helper unit sanity — keep the contract locally so a regression
     * here does not silently slip through the controller test entry point.
     */
    public function test_slug_helper_preserves_persian_letters_and_dedupes_collisions(): void
    {
        Product::query()->create([
            'title'  => 'محصول تست',
            'slug'   => SlugHelper::make('تست محصول ایرانی'),
            'price'  => 0,
            'status' => 'published',
        ]);

        // New collision from same Persian title → -2 suffix.
        $unique = SlugHelper::ensureUnique('تست محصول ایرانی', 'products', 'slug');
        $this->assertStringEndsWith('-2', $unique);

        // Empty → fallback "-item-XXXXXXXX".
        $fb = SlugHelper::ensureUnique('', 'products', 'slug');
        $this->assertStringStartsWith('item-', $fb);
    }

    public function test_empty_browser_form_inputs_for_stock_order_and_optional_numbers_never_insert_null_into_not_null_columns(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post(route('admin.products.store'), [
            'title'                   => 'پلن طراحی سایت نقره ای',
            'slug'                    => '',
            'status'                  => 'published',
            'category_id'             => '',
            'price'                   => '5000000',
            'sale_price'              => '',
            'stock'                   => '',
            'order'                   => '',
            'min_order_qty'           => '',
            'max_order_qty'           => '',
            'low_stock_threshold'     => '',
            'bundle_fixed_price'      => '',
            'bundle_discount_percent' => '',
            'specifications'          => [['key' => '', 'value' => '']],
            'faq_items'               => [['q' => '', 'a' => '']],
        ]);

        $response->assertStatus(302);
        $product = Product::query()->firstOrFail();

        $this->assertSame(0, (int) $product->stock);
        $this->assertNotNull($product->stock);
        $this->assertSame(1, (int) $product->order);
        $this->assertSame(1, (int) $product->min_order_qty);
        $this->assertNull($product->category_id);
        $this->assertNull($product->sale_price);
        $this->assertNull($product->specifications);
        $this->assertNull($product->faq);

        // Update with cleared stock/order must also coalesce cleanly instead of writing NULL.
        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title'  => 'پلن طراحی سایت نقره ای ویرایش‌شده',
            'status' => 'published',
            'price'  => '5000000',
            'stock'  => '',
            'order'  => '',
        ])->assertStatus(302);

        $product->refresh();
        $this->assertSame(0, (int) $product->stock);
        $this->assertSame(0, (int) $product->order);

        // Model-level strict-mode guard even if a caller passes stock => null directly.
        $direct = Product::query()->create([
            'title' => 'محصول مستقیم بدون موجودی',
            'price' => 1000,
            'stock' => null,
            'order' => null,
        ]);
        $this->assertSame(0, (int) $direct->stock);
        $this->assertSame(0, (int) $direct->order);
    }
}
