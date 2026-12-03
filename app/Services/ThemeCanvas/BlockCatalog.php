<?php

namespace App\Services\ThemeCanvas;

use SaaSPlatform\ThemeRuntime\Canvas\BlockCatalog as CanonicalBlockCatalog;

/**
 * Thin host delegate to the canonical theme-runtime BlockCatalog.
 */
final class BlockCatalog
{
    public const GROUP_HEADERS = CanonicalBlockCatalog::GROUP_HEADERS;
    public const GROUP_FOOTERS = CanonicalBlockCatalog::GROUP_FOOTERS;
    public const GROUP_SECTIONS = CanonicalBlockCatalog::GROUP_SECTIONS;

    public static function all(): array
    {
        return CanonicalBlockCatalog::all();
    }

    public static function get(string $key): ?array
    {
        return CanonicalBlockCatalog::get($key);
    }

    public static function byGroup(): array
    {
        return CanonicalBlockCatalog::byGroup();
    }
}
