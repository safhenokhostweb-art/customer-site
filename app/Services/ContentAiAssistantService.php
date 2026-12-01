<?php

namespace App\Services;

use App\Models\AiGenerationJob;
use App\Models\SiteContent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * دستیار هوشمند تولید محتوا
 * اولویت: GapGPT (ایران، مستقیم) → DeepSeek (اینترنت بین‌الملل) → Claude → Windows Worker queue
 */
class ContentAiAssistantService
{
    private static array $SYSTEM_PROMPT_MAP = [
        SiteContent::TYPE_ARTICLE      => 'یک نویسنده حرفه‌ای فارسی هستی که مقالات جذاب و مفید می‌نویسی.',
        SiteContent::TYPE_TRAINING     => 'یک مدرس حرفه‌ای هستی که آموزش‌های گام‌به‌گام واضح و کاربردی می‌نویسی.',
        SiteContent::TYPE_WORKFLOW     => 'یک متخصص مدیریت فرآیند هستی که فرآیندهای کاری را به صورت شفاف و قابل اجرا مستند می‌کنی.',
        SiteContent::TYPE_PROCEDURE    => 'یک متخصص مستندسازی هستی که روال‌ها و مراحل کاری را به صورت دقیق و گام‌به‌گام می‌نویسی.',
        SiteContent::TYPE_PRODUCT      => 'یک کپی‌رایتر حرفه‌ای هستی که توضیحات محصول جذاب، متقاعدکننده و مزیت‌محور می‌نویسی.',
        SiteContent::TYPE_HELP         => 'یک متخصص پشتیبانی فنی هستی که راهنماهای کاربری ساده و قابل فهم می‌نویسی.',
    ];

    // ──────────────────────────────────────────────────────────────────────────
    // SEO-optimized content generation (returns JSON with title, html_body,
    // excerpt, meta_description, focus_keyword, tags, image_keywords)
    // ──────────────────────────────────────────────────────────────────────────

    public function generateSeoContent(string $type, string $prompt, ?string $extraContext = null, array $options = []): array
    {
        $productSchema = ! empty($options['use_product_schema']);
        $systemPrompt = $this->buildSeoSystemPrompt($type, $extraContext, $productSchema);
        $userPrompt   = $this->buildSeoUserPrompt($type, $prompt, $productSchema);

        $direct = $this->tryServerDirect($systemPrompt, $userPrompt, true);
        if ($direct['success']) {
            return $this->parseSeoResponse($direct['content'], $direct['provider'] ?? 'ai', $productSchema);
        }

        $job = AiGenerationJob::create([
            'type'          => $type,
            'mode'          => 'seo',
            'prompt'        => $prompt,
            'extra_context' => $extraContext,
            'status'        => 'pending',
        ]);

        return [
            'success' => false,
            'queued'  => true,
            'job_id'  => $job->id,
            'error'   => 'درخواست در صف قرار گرفت — لطفاً چند لحظه صبر کنید.',
        ];
    }

    private function buildSeoSystemPrompt(string $type, ?string $context, bool $productSchema = false): string
    {
        $roleMap = [
            SiteContent::TYPE_ARTICLE  => 'متخصص SEO و نویسنده محتوای فارسی',
            SiteContent::TYPE_PRODUCT  => 'کپی‌رایتر و متخصص SEO برای فروشگاه‌های آنلاین فارسی',
            'blog'                     => 'متخصص SEO و نویسنده وبلاگ حرفه‌ای فارسی',
            'product'                  => 'کپی‌رایتر و متخصص SEO برای فروشگاه‌های آنلاین فارسی',
        ];
        $role = $roleMap[$type] ?? 'متخصص SEO و نویسنده محتوای حرفه‌ای فارسی';

        if ($productSchema) {
            $prompt = "تو یک {$role} هستی که برای فروشگاه‌های آنلاین فارسی کار می‌کند. "
                . "خروجی همیشه باید JSON خالص و معتبر باشد (بدون توضیح، بدون markdown، بدون ```). "
                . "\n\nساختار خروجی (ریشه یک شیٔ JSON با کلیدهای زیر است):\n"
                . "- \"title\": عنوان اصلی محصول (۵۰-۶۰ کاراکتر، SEO-friendly، شامل کلمه کلیدی)\n"
                . "- \"short_description\": معرفی کوتاه و جذاب ۲-۳ جمله (فروش‌محور؛ ۲۵۰-۴۵۰ کاراکتر)\n"
                . "- \"html_body\": محتوای HTML کامل — تگ‌های h2، h3، p، ul، li، strong — بدون h1 — حداقل ۴ بخش h2 هر کدام ۲-۳ پاراگراف — لیست مزایا، کاربردها و راهنمای خرید\n"
                . "- \"slug\": نامک URL — کلمات فارسی با خط تیره، بدون فاصله، فقط حروف فارسی/انگلیسی و اعداد (مثلاً \"گوشی-موبایل-سامسونگ\" یا \"nike-running-shoes\") — حداکثر ۱۹۰ کاراکتر\n"
                . "- \"meta_title\": عنوان متا (حداکثر ۶۰ کاراکتر، شامل کلمه کلیدی)\n"
                . "- \"meta_description\": توضیح متا ۱۴۰-۱۵۵ کاراکتر (call-to-action قوی)\n"
                . "- \"focus_keyword\": کلمهٔ کلیدی کانونی (۱-۳ کلمه، فارسی)\n"
                . "- \"tags\": آرایهٔ JSON از ۵-۸ برچسب فارسی مرتبط\n"
                . "- \"specifications\": آرایهٔ JSON از ۵ تا ۱۰ شیٔ {\"key\": \"...\", \"value\": \"...\"} شامل مشخصات فنی واقعی و تخصصی (جنس، ابعاد، وزن، گارانتی، ویژگی‌های کلیدی، رنگ، کشور سازنده، استاندارد، ...)\n"
                . "- \"faqs\": آرایهٔ JSON از ۳ تا ۴ شیٔ {\"question\": \"...\", \"answer\": \"...\"} (سؤالات متداول خریداران + پاسخ کوتاه و روان)\n"
                . "- \"image_keywords\": آرایهٔ JSON از ۳ کلمهٔ انگلیسی برای جستجوی تصویر مرتبط\n\n"
                . "اصول محتوای محصول:\n"
                . "- لحن فروش‌محور، قانع‌کننده، حرفه‌ای — به زبان فارسی روان\n"
                . "- استفادهٔ طبیعی از کلمهٔ کلیدی (نه تکرار مصنوعی)\n"
                . "- مشخصات فنی واقعی و مرتبط با دسته (مثلاً برای موبایل: صفحه‌نمایش، باتری، دوربین، رم، حافظه، سیستم‌عامل، گارانتی)\n";
        } else {
            $prompt = "تو یک {$role} هستی. همیشه خروجی JSON معتبر با این فیلدها برمی‌گردانی:\n"
                    . "- \"title\": عنوان اصلی (50-60 کاراکتر، SEO-friendly، شامل کلمه کلیدی)\n"
                    . "- \"html_body\": محتوای HTML کامل — تگ‌های h2، h3، p، ul، li، strong — بدون h1 — حداقل ۴ بخش h2 هر کدام با ۲-۳ پاراگراف\n"
                    . "- \"excerpt\": خلاصه ۱-۲ جمله (150-160 کاراکتر)\n"
                    . "- \"meta_description\": توضیحات متا 150-160 کاراکتر برای گوگل (شامل call-to-action)\n"
                    . "- \"focus_keyword\": کلمه کلیدی اصلی (1-3 کلمه فارسی)\n"
                    . "- \"tags\": آرایه JSON از 5-8 برچسب فارسی\n"
                    . "- \"image_keywords\": آرایه JSON از 3 کلمه انگلیسی برای جستجوی تصویر (مثلاً [\"product photography\", \"shopping\"])\n"
                    . "فقط JSON خالص برگردان، بدون توضیح، بدون markdown.";
        }

        if ($context) {
            $prompt .= "\n\nزمینه کسب‌وکار: {$context}";
        }
        return $prompt;
    }

    private function buildSeoUserPrompt(string $type, string $prompt, bool $productSchema = false): string
    {
        $typeLabels = [
            SiteContent::TYPE_ARTICLE => 'مقاله',
            SiteContent::TYPE_PRODUCT => 'صفحه محصول',
            'blog'                    => 'مطلب وبلاگ',
            'product'                 => 'صفحه محصول',
        ];
        $typeName = $typeLabels[$type] ?? 'محتوا';

        $body = "یک {$typeName} کامل، حرفه‌ای و SEO-optimized درباره موضوع زیر بنویس:\n\n«{$prompt}»\n\n"
              . "ساختار html_body الزامی:\n"
              . "- پاراگراف مقدمه جذاب که کلمه کلیدی در آن باشد\n"
              . "- حداقل ۴ بخش با تیتر h2\n"
              . "- هر بخش ۲-۳ پاراگراف توضیح کامل\n"
              . "- در جاهای مناسب از h3 و ul/li استفاده کن\n"
              . "- یک نتیجه‌گیری قوی با call-to-action\n"
              . "- از h1 استفاده نکن\n";

        if ($productSchema) {
            $body .= "\nخروجی JSON کامل و ساختاریافته برای صفحهٔ محصول تولید کن. "
                  . "معرفی کوتاه، توضیح بلند، مشخصات فنی واقعی (با توجه به نوع محصول)، "
                  . "سؤالات متداول خریداران، برچسب‌ها، نامک، متا و کلمهٔ کلیدی کانونی.";
        } else {
            $body .= "خروجی فقط JSON.";
        }

        return $body;
    }

    private function parseSeoResponse(string $json, string $provider, bool $productSchema = false): array
    {
        $json = preg_replace('/^```(?:json)?\s*/m', '', $json);
        $json = preg_replace('/\s*```$/m', '', $json);
        $data = json_decode(trim($json), true);

        if (!$data || (!isset($data['title']) && !isset($data['html_body']) && !isset($data['short_description']))) {
            return ['success' => false, 'error' => 'خروجی AI قابل پردازش نبود'];
        }

        $result = [
            'title'            => $data['title'] ?? '',
            'html_body'        => $data['html_body'] ?? ($data['description'] ?? ''),
            'description'      => $data['html_body'] ?? ($data['description'] ?? ''),
            'excerpt'          => $data['excerpt'] ?? '',
            'short_description'=> $data['short_description'] ?? ($data['excerpt'] ?? ''),
            'slug'             => $this->normalizeSlug((string) ($data['slug'] ?? '')),
            'meta_title'       => $data['meta_title'] ?? ($data['title'] ?? ''),
            'meta_description' => $data['meta_description'] ?? '',
            'focus_keyword'    => $data['focus_keyword'] ?? '',
            'tags'             => $this->normalizeTags($data['tags'] ?? null),
            'image_keywords'   => is_array($data['image_keywords'] ?? null) ? array_values($data['image_keywords']) : [],
            'specifications'   => $this->normalizeSpecifications($data['specifications'] ?? null),
            'faqs'             => $this->normalizeFaqs($data['faqs'] ?? null),
        ];

        return [
            'success'  => true,
            'provider' => $provider,
            'data'     => $result,
        ];
    }

    /**
     * Normalize the AI-returned slug to a Persian-friendly URL slug. The
     * server still applies uniqueness — this just keeps the AI answer safe
     * for direct embedding into the slug field.
     */
    private function normalizeSlug(string $raw): string
    {
        try {
            return \App\Helpers\SlugHelper::make($raw);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Coerce the AI-returned specifications into a uniform array of
     * {"key","value"} pairs. Rows whose `key` is missing or empty after
     * trim are dropped, regardless of value: this guarantees we never persist
     * an orphan half-row from a malformed AI payload.
     */
    private function normalizeSpecifications($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $k = isset($row['key']) ? trim((string) $row['key']) : '';
            $v = isset($row['value']) ? trim((string) $row['value']) : '';

            if ($k === '') {
                continue;
            }
            $out[] = ['key' => $k, 'value' => $v];
        }

        return $out;
    }

    /**
     * Coerce FAQ array into a uniform {"question","answer"} shape.
     */
    private function normalizeFaqs($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $q = isset($row['question']) ? trim((string) $row['question']) : (isset($row['q']) ? trim((string) $row['q']) : '');
            $a = isset($row['answer']) ? trim((string) $row['answer']) : (isset($row['a']) ? trim((string) $row['a']) : '');
            if ($q === '' && $a === '') {
                continue;
            }
            $out[] = ['question' => $q, 'answer' => $a];
        }

        return $out;
    }

    /**
     * Tags arrive more reliably as a JSON array, but tolerate a comma- or
     * space-delimited Persian string.
     */
    private function normalizeTags($raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('trim', array_map('strval', $raw))));
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $parts = preg_split('/[,\s،]+/u', $raw) ?: [];
        return array_values(array_filter(array_map('trim', $parts)));
    }

    // ──────────────────────────────────────────────────────────────────────────

    public function generate(string $type, string $prompt, ?string $extraContext = null): array
    {
        $systemPrompt = $this->buildSystemPrompt($type, $extraContext);
        $userPrompt   = $this->buildUserPrompt($type, $prompt);

        $direct = $this->tryServerDirect($systemPrompt, $userPrompt);
        if ($direct['success']) {
            return $direct;
        }

        $job = AiGenerationJob::create([
            'type'          => $type,
            'mode'          => 'full',
            'prompt'        => $prompt,
            'extra_context' => $extraContext,
            'status'        => 'pending',
        ]);

        return [
            'success' => false,
            'queued'  => true,
            'job_id'  => $job->id,
            'error'   => 'درخواست در صف قرار گرفت — لطفاً چند لحظه صبر کنید.',
        ];
    }

    public function generateWithSteps(string $type, string $prompt, int $stepCount = 5): array
    {
        $systemPrompt = self::$SYSTEM_PROMPT_MAP[$type] ?? self::$SYSTEM_PROMPT_MAP[SiteContent::TYPE_TRAINING];
        $userPrompt   = $this->buildStepsPrompt($type, $prompt, $stepCount);

        $direct = $this->tryServerDirect($systemPrompt, $userPrompt, true);
        if ($direct['success']) {
            return $this->parseStepResponse($direct['content']);
        }

        $job = AiGenerationJob::create([
            'type'       => $type,
            'mode'       => 'steps',
            'prompt'     => $prompt,
            'step_count' => $stepCount,
            'status'     => 'pending',
        ]);

        return [
            'success' => false,
            'queued'  => true,
            'job_id'  => $job->id,
            'error'   => 'درخواست در صف قرار گرفت — لطفاً چند لحظه صبر کنید.',
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // اتصال انحصاری به GapGPT (پیکربندی همگام از پلتفرم ساس یا .env محلی)
    // ──────────────────────────────────────────────────────────────────────────

    private function tryServerDirect(string $system, string $user, bool $jsonMode = false): array
    {
        $cfg = app(PlatformUxService::class)->getGapGptConfig();
        $gapKey = (string) ($cfg['api_key'] ?? '');

        if ($gapKey !== '') {
            $result = $this->callOpenAiCompatible(
                $gapKey,
                $cfg['base_url'] ?: 'https://api.gapgpt.app/v1',
                $cfg['model'] ?: 'gpt-4o-mini',
                (int) ($cfg['timeout'] ?? 60),
                $system, $user, $jsonMode,
                'gapgpt'
            );
            if ($result['success']) {
                return $result;
            }
            Log::info('GapGPT failed: ' . ($result['error'] ?? ''));
        }

        return ['success' => false, 'error' => 'no_provider'];
    }

    // OpenAI-compatible (GapGPT, DeepSeek, هر سرویس سازگار)
    private function callOpenAiCompatible(
        string $key,
        string $baseUrl,
        string $model,
        int    $timeout,
        string $system,
        string $user,
        bool   $jsonMode,
        string $providerName
    ): array {
        try {
            $payload = [
                'model'       => $model,
                'messages'    => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user',   'content' => $user],
                ],
                'max_tokens'  => config('ai_assistant.max_tokens', 4096),
                'temperature' => config('ai_assistant.temperature', 0.7),
            ];
            if ($jsonMode) {
                $payload['response_format'] = ['type' => 'json_object'];
            }

            $response = Http::withToken($key)
                ->timeout($timeout)
                ->post(rtrim($baseUrl, '/') . '/chat/completions', $payload);

            if ($response->successful()) {
                return [
                    'success'  => true,
                    'content'  => $response->json('choices.0.message.content', ''),
                    'provider' => $providerName,
                ];
            }

            return ['success' => false, 'error' => $providerName . ' HTTP ' . $response->status()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    private function buildSystemPrompt(string $type, ?string $context): string
    {
        $base = self::$SYSTEM_PROMPT_MAP[$type] ?? 'یک نویسنده حرفه‌ای فارسی هستی.';
        $base .= ' محتوا را به زبان فارسی روان، حرفه‌ای و کاربردی بنویس.';
        if ($context) {
            $base .= " زمینه کسب‌وکار: {$context}";
        }
        return $base;
    }

    private function buildUserPrompt(string $type, string $prompt): string
    {
        $typeName = SiteContent::$TYPES[$type] ?? $type;
        return "یک {$typeName} کامل و حرفه‌ای درباره موضوع زیر بنویس:\n\n{$prompt}\n\n"
             . "ساختار HTML الزامی:\n"
             . "- خروجی باید HTML معتبر باشد\n"
             . "- با یک پاراگراف مقدمه <p> شروع کن\n"
             . "- از <h2> برای بخش‌های اصلی و <h3> برای زیربخش‌ها استفاده کن\n"
             . "- هر بخش حداقل ۲ پاراگراف <p> داشته باشد\n"
             . "- در جاهای مناسب از <ul><li> استفاده کن\n"
             . "- از <h1> استفاده نکن\n"
             . "- با نتیجه‌گیری ختم کن\n"
             . "فقط HTML خالص بدون توضیح اضافه.";
    }

    private function buildStepsPrompt(string $type, string $prompt, int $stepCount): string
    {
        return "موضوع: {$prompt}\n\n"
            . "لطفاً یک " . (SiteContent::$TYPES[$type] ?? $type) . " کامل با {$stepCount} مرحله بنویس.\n"
            . "خروجی را به صورت JSON با این ساختار برگردان:\n"
            . "{\n"
            . "  \"title\": \"عنوان اصلی\",\n"
            . "  \"excerpt\": \"خلاصه یک پاراگراف\",\n"
            . "  \"steps\": [\n"
            . "    {\"title\": \"عنوان مرحله\", \"body\": \"توضیح کامل مرحله\"}\n"
            . "  ]\n"
            . "}";
    }

    private function parseStepResponse(string $json): array
    {
        // حذف ```json ... ``` اگر مدل آن را برگرداند
        $json = preg_replace('/^```(?:json)?\s*/m', '', $json);
        $json = preg_replace('/\s*```$/m', '', $json);
        $data = json_decode(trim($json), true);
        if (!$data || !isset($data['title'])) {
            return ['success' => false, 'error' => 'خروجی AI قابل پردازش نبود.'];
        }
        return ['success' => true, 'data' => $data];
    }
}
