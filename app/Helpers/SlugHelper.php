<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Persian/URL-safe slug helpers.
 *
 * Why this exists (root cause of 2026-11-30 production 500 on فروشگاه > محصولات)
 * ──────────────────────────────────────────────────────────────────────────
 * Laravel's stock `Str::slug()` is the wrong tool for Persian titles: it strips
 * every non-ASCII byte, so a title like `گوشی موبایل سامسونگ` collapses to the
 * empty string. The previous `ProductController::store()` did
 *   `$data['slug'] = $data['slug'] ?: Str::slug($data['title']);`
 * combined with `products.slug NOT NULL UNIQUE` (no default), so:
 *   1. Strict-mode MySQL rejected empty-string inserts on the first save -> 500.
 *   2. Even when the DB allowed it, every subsequent Persian product collided
 *      on `slug = ''`, raising 1062 Duplicate entry -> 500.
 *
 * This helper:
 *   - Preserves Persian letters + Persian/Arabic-Indic digits.
 *   - Replaces whitespace runs with `-` and trims/converts `-` runs to one.
 *   - Removes byte sequences that are unsafe in URLs but keeps Unicode letters.
 *   - Falls back to `item-{short id}` if the result is empty.
 *   - Appends `-2`, `-3`, … for collisions in a configurable model/column.
 */
final class SlugHelper
{
    /**
     * Build a URL-safe, Persian-friendly slug for the given string.
     *
     * Output is lowercased Latin (Persian has no case), with `-` as the only
     * separator, no leading/trailing `-`, and at least 2 characters long.
     */
    public static function make(string $value, int $maxLength = 190): string
    {
        $value = trim($value);

        if ($value === '') {
            return static::fallback($maxLength);
        }

        // Normalize Persian/Arabic digits → ASCII digits so the slug is readable.
        $persianDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        $arabicDigits  = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
        $asciiDigits   = ['0','1','2','3','4','5','6','7','8','9'];

        $value = str_replace($persianDigits, $asciiDigits, $value);
        $value = str_replace($arabicDigits,  $asciiDigits, $value);

        // Convert a couple of casual shapes Persian text uses in informal
        // contexts. (`Str::ascii()` is intentionally NOT applied — Laravel's
        // transliteration table turns `گوشی` into `goshy`, which destroys the
        // slug's recognizability for Persian customers and for our SEO + AI
        // path here.)
        $value = str_replace(['ي','ك','‍'], ['ی','ک',''], $value);

        // Strip a small, well-known set of diacritics / combining marks
        // without touching Persian letters themselves.
        $value = preg_replace('/\x{064B}-\x{0652}/u', '', $value) ?? $value;

        // Whitespace runs → single hyphen.
        $value = preg_replace('/\s+/u', '-', $value) ?? $value;

        // Allow only: Persian/Arabic letters (U+0600–U+06FF plus Arabic
        // supplements/U+FB50–U+FDFF), ASCII letters, digits, hyphen.
        // Everything else (punctuation, emoji, CJK, …) → ''.
        $value = preg_replace('/[^\x{0600}-\x{06FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}\p{L}\p{N}\-]+/u', '', $value) ?? $value;

        // Collapse and trim `-`, then lowercase Latin characters (Persian is
        // caseless, so this keeps Persian slugs untouched).
        $value = preg_replace('/-+/u', '-', $value) ?? $value;
        $value = trim($value, '-');
        $value = Str::lower($value);

        if ($value === '' || Str::length($value) < 2) {
            $value = static::fallback($maxLength);
        }

        return Str::limit($value, $maxLength, '');
    }

    /**
     * Append `-2`, `-3`, … until the slug is unique in the given table.column.
     *
     * @param  string  $table       e.g. 'products'
     * @param  string  $column      e.g. 'slug'
     * @param  ?Model  $ignore      Optional existing row to exclude (used on update).
     * @param  int     $maxAttempts Hard safety cap so a malformed input cannot loop forever.
     */
    public static function ensureUnique(
        string $base,
        string $table,
        string $column = 'slug',
        ?string $primaryKey = 'id',
        mixed $ignoreId = null,
        int $maxAttempts = 500
    ): string {
        $base = static::make($base);
        $candidate = $base;

        for ($i = 2; $i <= $maxAttempts; $i++) {
            $query = DB::table($table)->where($column, $candidate);
            if ($primaryKey !== null && $ignoreId !== null && $ignoreId !== '') {
                $query->where($primaryKey, '!=', $ignoreId);
            }
            if (! $query->exists()) {
                return $candidate;
            }
            $candidate = Str::limit($base, 190 - (int) Str::length((string) $i) - 1, '')
                . '-' . $i;
        }

        // Fallback for pathologically degenerate inputs: append a short hash.
        return Str::limit($base, 180, '') . '-' . Str::random(8);
    }

    /**
     * Backwards-compatible uniqueness helper kept for the existing callers
     * (posts, pages, forms, post series). New table-backed code should use
     * ensureUnique() instead.
     */
    public static function unique(string $base, callable $exists): string
    {
        $slug = static::make($base);
        if (! $exists($slug)) {
            return $slug;
        }

        for ($i = 1; $i <= 500; $i++) {
            $candidate = Str::limit($slug, 190 - (int) Str::length((string) $i) - 1, '') . '-' . $i;
            if (! $exists($candidate)) {
                return $candidate;
            }
        }

        return Str::limit($slug, 180, '') . '-' . Str::random(8);
    }

    /**
     * Backwards-compatible slug validator (non-empty, letters/digits/hyphen).
     */
    public static function isValid(string $slug): bool
    {
        return $slug !== ''
            && Str::length($slug) <= 255
            && (bool) preg_match('/^[\p{L}\p{N}\-_]+$/u', $slug);
    }

    /**
     * Backwards-compatible sanitizer used by legacy callers.
     */
    public static function sanitize(string $slug): string
    {
        $slug = preg_replace('/[^\p{L}\p{N}\-_]+/u', '-', $slug) ?? '';
        $slug = preg_replace('/-+/u', '-', $slug) ?? '';

        return trim($slug, '-');
    }

    /**
     * Latin transliteration retained for callers that explicitly want an
     * ASCII-only slug (e.g. legacy sitemap/URL jobs). The default make()
     * intentionally does NOT transliterate Persian.
     */
    public static function transliterateFa(string $text): string
    {
        $map = [
            'آ' => 'a', 'ا' => 'a', 'ب' => 'b', 'پ' => 'p', 'ت' => 't', 'ث' => 's',
            'ج' => 'j', 'چ' => 'ch', 'ح' => 'h', 'خ' => 'kh', 'د' => 'd', 'ذ' => 'z',
            'ر' => 'r', 'ز' => 'z', 'ژ' => 'zh', 'س' => 's', 'ش' => 'sh', 'ص' => 's',
            'ض' => 'z', 'ط' => 't', 'ظ' => 'z', 'ع' => 'a', 'غ' => 'gh', 'ف' => 'f',
            'ق' => 'gh', 'ک' => 'k', 'گ' => 'g', 'ل' => 'l', 'م' => 'm', 'ن' => 'n',
            'و' => 'v', 'ه' => 'h', 'ی' => 'y', 'ي' => 'y', 'ئ' => 'y', ' ' => '-',
        ];
        $out = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
            $out .= $map[$c] ?? (ctype_alnum($c) ? $c : '-');
        }

        return static::sanitize(Str::lower($out));
    }

    /**
     * Stable fallback used when title is unsluggable (digits only, only symbols,
     * blank, …) so the column never receives NULL or ''.
     */
    private static function fallback(int $maxLength = 190): string
    {
        $prefix = 'item-';

        return Str::limit($prefix . Str::lower(Str::random(8)), $maxLength, '');
    }
}
