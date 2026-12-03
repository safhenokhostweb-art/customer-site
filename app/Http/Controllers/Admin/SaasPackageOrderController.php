<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\SiteHelper;
use App\Http\Controllers\Controller;
use App\Services\SaasPackages\SaasPackageClient;

/**
 * Read-only order inbox for the website owner: orders are authored and
 * settled in the platform, this panel only reads the tenant-scoped list.
 */
class SaasPackageOrderController extends Controller
{
    public function __construct(private SaasPackageClient $client) {}

    public function index()
    {
        $this->guard();

        return view('admin.saas-packages.orders.index', [
            'orders' => $this->client->orders(),
        ]);
    }

    public function show(string $orderNumber)
    {
        $this->guard();

        $order = collect($this->client->orders())
            ->firstWhere('order_number', $orderNumber);

        if (! is_array($order)) {
            abort(404);
        }

        return view('admin.saas-packages.orders.show', compact('order'));
    }

    private function guard(): void
    {
        if (! SiteHelper::moduleEnabled('saas_packages')) {
            abort(404);
        }
    }
}
