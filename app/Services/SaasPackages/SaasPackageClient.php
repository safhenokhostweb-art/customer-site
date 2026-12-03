<?php

namespace App\Services\SaasPackages;

use App\Services\PlatformApiService;
use Illuminate\Support\Facades\Cache;

/**
 * Storefront-facing client for the platform `saas_packages` catalogue.
 * Catalogue reads are cached briefly per tenant host; writes (orders) are
 * never cached and always go straight to the platform.
 */
class SaasPackageClient
{
    public const CACHE_SECONDS = 300;

    public function __construct(private PlatformApiService $platform) {}

    /**
     * @return array{categories: array<int, array<string, mixed>>, generated_at: ?string}
     */
    public function catalog(): array
    {
        $key = 'saas_packages_catalog:' . request()->getHost();

        $payload = Cache::remember($key, self::CACHE_SECONDS, function () {
            return $this->platform->saasPackagesCatalog();
        });

        $categories = is_array($payload['categories'] ?? null) ? $payload['categories'] : [];

        return [
            'categories' => $categories,
            'generated_at' => $payload['generated_at'] ?? null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>> flat package list
     */
    public function packages(): array
    {
        $packages = [];
        foreach ($this->catalog()['categories'] as $category) {
            foreach (($category['packages'] ?? []) as $package) {
                if (! is_array($package)) {
                    continue;
                }
                $package['category_title'] = $category['title'] ?? null;
                $package['category_slug'] = $category['slug'] ?? null;
                $packages[] = $package;
            }
        }

        return $packages;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        foreach ($this->packages() as $package) {
            if (($package['slug'] ?? null) === $slug) {
                return $package;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createOrder(array $payload): array
    {
        return $this->platform->createSaasPackageOrder($payload);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function orders(): array
    {
        return $this->platform->saasPackageOrders();
    }

    public function flushCatalog(): void
    {
        Cache::forget('saas_packages_catalog:' . request()->getHost());
    }
}
