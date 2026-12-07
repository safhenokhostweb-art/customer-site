<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * سرویس ارتباط با API پلتفرم اصلی.
 * توکن ادمین و آدرس پلتفرم از env خوانده می‌شود.
 */
class PlatformApiService
{
    private string $baseUrl;
    private string $token;

    public function __construct()
    {
        // Accept both naming conventions: PLATFORM_API_URL (new) or PLATFORM_URL (legacy)
        $this->baseUrl = rtrim((string) config('platform.api_url', ''), '/');

        // Accept both naming conventions: PLATFORM_ADMIN_TOKEN (new) or PLATFORM_API_TOKEN (legacy)
        $this->token = (string) config('platform.admin_token', '');
    }

    // ── Theme Marketplace (TB-2) ────────────────────────────────────────────

    // ── Canvas Assets Marketplace ──────────────────────────────────────────

    public function canvasMarketplaceAssets(): array
    {
        try {
            $resp = $this->tenantGet('/api/canvas-marketplace');
            $catalog = $resp->ok() ? $resp->json('catalog') : [];
            return is_array($catalog) ? $catalog : [];
        } catch (\Throwable $e) {
            Log::warning('canvasMarketplaceAssets failed: ' . $e->getMessage());
            return [];
        }
    }

    public function paidTemplatesCatalog(): array
    {
        try {
            $resp = $this->tenantGet('/api/canvas-marketplace/paid-templates');
            $templates = $resp->ok() ? $resp->json('templates') : [];
            return is_array($templates) ? $templates : [];
        } catch (\Throwable $e) {
            Log::warning('paidTemplatesCatalog failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Phase 2 (Axis 2) — platform Canvas asset change feed.
     *
     * @param array{kind?: string, slug?: string, since_id?: int, limit?: int} $query
     * @return array<int, array<string, mixed>>
     */
    public function canvasMarketplaceChanges(array $query = []): array
    {
        try {
            $resp = $this->tenantGet('/api/canvas-marketplace/changes', $query);
            $changes = $resp->ok() ? $resp->json('changes') : [];
            return is_array($changes) ? $changes : [];
        } catch (\Throwable $e) {
            Log::warning('canvasMarketplaceChanges failed: ' . $e->getMessage());
            return [];
        }
    }

    public function canvasMarketplaceClaim(string $kind, string $key): array
    {
        try {
            $resp = $this->tenantPost('/api/canvas-marketplace/claim', [
                'asset_kind' => $kind,
                'asset_key' => $key,
            ]);
            return $resp->json() ?? ['success' => false, 'message' => 'خطا در ارتباط با سرور پلتفرم'];
        } catch (\Throwable $e) {
            Log::warning('canvasMarketplaceClaim failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطا در ارتباط با سرور پلتفرم: ' . $e->getMessage()];
        }
    }

    public function canvasMarketplacePurchase(string $kind, string $key, array $data = []): array
    {
        try {
            $resp = $this->tenantPost('/api/canvas-marketplace/purchase', [
                'asset_kind' => $kind,
                'asset_key' => $key,
            ] + $data);
            return $resp->json() ?? ['success' => false, 'message' => 'خطا در ارتباط با سرور پلتفرم'];
        } catch (\Throwable $e) {
            Log::warning('canvasMarketplacePurchase failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'خطا در ارتباط با سرور پلتفرم: ' . $e->getMessage()];
        }
    }

    /**
     * POST /api/canvas-marketplace/headers/create-from-editor
     *
     * Register a live-editor header style as a grantable CanvasHeaderPreset
     * on the platform.
     *
     * @param array{
     *   title: string,
     *   slug: string,
     *   base_skin: 'default'|'glass_nimbus'|'curved',
     *   blocks: array,
     *   access_type?: 'free'|'paid',
     *   price?: int,
     *   category_label?: string,
     *   preview_image?: string,
     *   scope?: 'general'|'solar_industry'|'safhenokhost'
     * } $data
     * @return array{success: bool, message?: string, preset?: array}
     */
    public function createHeaderFromEditor(array $data): array
    {
        $resp = $this->tenantPost('/api/canvas-marketplace/headers/create-from-editor', $data);
        return $resp->json() ?? ['success' => false, 'message' => 'خطا در ارتباط با سرور پلتفرم'];
    }

    public function marketplaceThemes(): array
    {
        $resp = $this->tenantGet('/api/theme-marketplace');
        return $resp->ok() ? ($resp->json('themes') ?? []) : [];
    }

    public function marketplaceTheme(int $themeId): ?array
    {
        $resp = $this->tenantGet("/api/theme-marketplace/{$themeId}");
        return $resp->ok() ? $resp->json('theme') : null;
    }

    public function marketplaceMyLicenses(): array
    {
        $resp = $this->tenantGet('/api/theme-marketplace/my-licenses');
        return $resp->ok() ? ($resp->json('licenses') ?? []) : [];
    }

    public function marketplaceInitiatePurchase(int $themeId, string $redirectBackUrl): array
    {
        $resp = $this->tenantPost("/api/theme-marketplace/{$themeId}/initiate-purchase", [
            'redirect_back_url' => $redirectBackUrl,
        ]);
        return $resp->json() ?? ['success' => false, 'error' => 'no_response'];
    }

    public function marketplaceDownloadTheme(int $themeId): ?array
    {
        $resp = $this->tenantGet("/api/theme-marketplace/{$themeId}/download");
        return $resp->ok() ? $resp->json() : null;
    }

    /** GAP-H06 — Get invoice data for a theme license (for PDF generation) */
    public function getThemeLicenseInvoiceData(string $licenseKey): ?array
    {
        $resp = $this->tenantGet("/api/theme-marketplace/licenses/{$licenseKey}/invoice-data");
        return $resp->ok() ? $resp->json() : null;
    }

    // ── Theme Bundles (GAP-010) ───────────────────────────────────────────────

    public function themeBundles(): array
    {
        $resp = $this->tenantGet('/api/theme-bundles');
        return $resp->ok() ? ($resp->json('bundles') ?? []) : [];
    }

    public function themeBundle(int $bundleId): ?array
    {
        $resp = $this->tenantGet("/api/theme-bundles/{$bundleId}");
        return $resp->ok() ? $resp->json('bundle') : null;
    }

    public function purchaseBundle(int $bundleId, string $redirectBackUrl): array
    {
        $resp = $this->tenantPost("/api/theme-bundles/{$bundleId}/purchase", [
            'redirect_back_url' => $redirectBackUrl,
        ]);
        return $resp->json() ?? ['success' => false, 'error' => 'no_response'];
    }

    // ── مجوز ادغام مکالمات ─────────────────────────────────────────────────

    public function listMergePermissions(): array
    {
        $resp = $this->get('/api/mobile/admin/merge-permissions');
        return $resp->ok() ? ($resp->json('data') ?? []) : [];
    }

    public function grantMergePermission(string $userId): bool
    {
        $resp = $this->post('/api/mobile/admin/merge-permissions', ['user_id' => $userId]);
        return $resp->ok() || $resp->status() === 201;
    }

    public function revokeMergePermission(string $userId): bool
    {
        $resp = $this->delete("/api/mobile/admin/merge-permissions/{$userId}");
        return $resp->ok();
    }

    public function checkMergePermission(string $userId): bool
    {
        $resp = $this->get("/api/mobile/admin/merge-permissions/check/{$userId}");
        return $resp->ok() && (bool) $resp->json('data.can_merge');
    }

    // ── Lifecycle API (C02/C04) ──────────────────────────────────────────────

    /**
     * After subscription payment, notify platform to reactivate lifecycle.
     * Idempotent — safe to call even if site is already active.
     */
    public function requestLifecycleReactivation(): bool
    {
        try {
            $resp = $this->tenantPost('/api/lifecycle/reactivate', []);
            return $resp->ok() && ($resp->json('success') === true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Get current lifecycle status and restore fee from platform.
     */
    public function getLifecycleStatus(): array
    {
        try {
            $resp = $this->tenantGet('/api/lifecycle/status');
            return $resp->ok() ? ($resp->json() ?? []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Request site restoration — creates SiteLifecycleInvoice on platform.
     * Returns ['success', 'invoice_number', 'amount', 'is_free', ...].
     */
    public function requestLifecycleRestore(): array
    {
        try {
            $resp = $this->tenantPost('/api/lifecycle/request-restore', []);
            return $resp->json() ?? ['success' => false, 'error' => 'no_response'];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Confirm restore after payment — marks invoice paid + restores site.
     */
    public function confirmLifecycleRestore(string $invoiceNumber, string $paymentRef): bool
    {
        try {
            $resp = $this->tenantPost('/api/lifecycle/confirm-restore', [
                'invoice_number' => $invoiceNumber,
                'payment_ref'    => $paymentRef,
            ]);
            return $resp->ok() && ($resp->json('success') === true);
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Finance Ledger Push (CENTRAL_FINANCE_LEDGER_MODULE) ─────────────────

    /**
     * Push a payment event to the platform finance ledger.
     * Fire-and-forget: failures are silently logged, never re-thrown.
     */
    public function pushLedgerEvent(array $data): void
    {
        try {
            $this->tenantPost('/api/ledger/push-event', $data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('LedgerPush: failed', [
                'event_type' => $data['event_type'] ?? null,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    // ── HTTP helpers ─────────────────────────────────────────────────────────

    private function get(string $path, array $query = []): Response
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->get($this->baseUrl . $path, $query);
    }

    private function post(string $path, array $data = []): Response
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->post($this->baseUrl . $path, $data);
    }

    private function delete(string $path): Response
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->delete($this->baseUrl . $path);
    }

    /** Calls platform API with license_key+domain (tenant.api middleware) */
    private function tenantGet(string $path, array $query = []): Response
    {
        [$licenseKey, $domain] = $this->resolveTenantCredentials();
        return Http::withToken($licenseKey)
            ->acceptJson()
            ->withHeaders(['X-Tenant-Domain' => $domain])
            ->get($this->baseUrl . $path, $query);
    }

    private function tenantPost(string $path, array $data = []): Response
    {
        [$licenseKey, $domain] = $this->resolveTenantCredentials();
        return Http::withToken($licenseKey)
            ->acceptJson()
            ->withHeaders(['X-Tenant-Domain' => $domain])
            ->post($this->baseUrl . $path, $data);
    }

    private function tenantDelete(string $path): Response
    {
        [$licenseKey, $domain] = $this->resolveTenantCredentials();
        return Http::withToken($licenseKey)
            ->acceptJson()
            ->withHeaders(['X-Tenant-Domain' => $domain])
            ->delete($this->baseUrl . $path);
    }

    private function resolveTenantCredentials(): array
    {
        $license = \App\Models\License::current();
        $licenseKey = $license?->license_key ?? '';
        $domain     = $license?->domain ?? request()->getHost();
        return [$licenseKey, $domain];
    }

    public function isConfigured(): bool
    {
        [$licenseKey] = $this->resolveTenantCredentials();
        return ! empty($this->baseUrl) && (! empty($this->token) || ! empty($licenseKey));
    }

    // ── Unified website-design packages (saas_packages) ─────────────────────

    public function saasPackagesCatalog(): array
    {
        try {
            $response = $this->tenantGet('/api/tenant/saas-packages');
            return $response->ok() ? ($response->json() ?? []) : [];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('saas-packages: catalogue fetch failed', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function createSaasPackageOrder(array $payload): array
    {
        try {
            $response = $this->tenantPost('/api/tenant/saas-packages/orders', $payload);
            $json = $response->json() ?? [];

            return is_array($json) ? $json : [];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('saas-packages: order submit failed', ['error' => $e->getMessage()]);
            return ['error' => 'connection_failed', 'message' => 'ارتباط با پلتفرم برقرار نشد.'];
        }
    }

    public function saasPackageOrders(): array
    {
        try {
            $response = $this->tenantGet('/api/tenant/saas-packages/orders');
            return $response->ok() ? ($response->json('orders') ?? []) : [];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('saas-packages: orders fetch failed', ['error' => $e->getMessage()]);
            return [];
        }
    }
}
