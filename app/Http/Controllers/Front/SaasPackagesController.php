<?php

namespace App\Http\Controllers\Front;

use App\Helpers\SiteHelper;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Payment\GatewayException;
use App\Services\Payment\PaymentGatewayFactory;
use App\Services\SaasPackages\SaasPackageClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Owner-storefront catalogue, checkout and order intake for the platform
 * `saas_packages` module. Every action fails closed with 404 when the site
 * is not entitled to the module.
 */
class SaasPackagesController extends Controller
{
    public function __construct(private SaasPackageClient $client) {}

    public function index(Request $request)
    {
        $this->guard();

        $catalog = $this->client->catalog();
        $allCategories = $catalog['categories'];
        $categories = $allCategories;
        $activeCategory = $request->filled('category') ? (string) $request->category : null;

        if ($activeCategory !== null) {
            $categories = array_values(array_filter(
                $categories,
                static fn ($category) => ($category['slug'] ?? null) === $activeCategory
            ));
        }

        return view(SiteHelper::view('packages.index'), [
            'categories' => $categories,
            'allCategories' => $allCategories,
            'activeCategory' => $activeCategory,
            'generatedAt' => $catalog['generated_at'],
        ]);
    }

    public function show(string $slug)
    {
        $this->guard();

        $package = $this->client->find($slug);
        if (! $package) {
            abort(404);
        }

        return view(SiteHelper::view('packages.show'), compact('package'));
    }

    public function order(Request $request, string $slug)
    {
        $this->guard();

        $package = $this->client->find($slug);
        if (! $package) {
            abort(404);
        }

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'domain_or_business' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $payload = [
            'saas_package_id' => $package['id'] ?? null,
            'package_slug' => $package['slug'] ?? $slug,
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'],
            'customer_email' => $data['customer_email'] ?? null,
            'domain_or_business' => $data['domain_or_business'] ?? null,
            'notes' => $data['notes'] ?? null,
            'checkout_mode' => $package['checkout_mode'] ?? 'order_request',
        ];

        $mode = $package['checkout_mode'] ?? 'order_request';

        if ($mode === 'direct_payment') {
            return $this->startOnlinePayment($package, $payload);
        }

        $result = $this->client->createOrder($payload);

        if (empty($result['order_number'])) {
            return back()
                ->withInput()
                ->with('error', $this->platformError($result, 'ثبت سفارش انجام نشد. لطفاً دوباره تلاش کنید.'));
        }

        return redirect()->route('packages.success')->with('package_order', [
            'order_number' => $result['order_number'],
            'title' => $package['title'] ?? '',
            'amount' => $result['amount'] ?? ($package['effective_price'] ?? 0),
            'payment_status' => $result['payment_status'] ?? 'unpaid',
            'checkout_mode' => $result['checkout_mode'] ?? $mode,
        ]);
    }

    public function success()
    {
        $this->guard();

        $order = session('package_order');
        if (! is_array($order) || empty($order['order_number'])) {
            return redirect()->route('packages.index');
        }

        return view(SiteHelper::view('packages.success'), compact('order'));
    }

    public function callback(Request $request, string $invoiceNumber)
    {
        $this->guard();

        $invoice = Invoice::where('invoice_number', $invoiceNumber)->firstOrFail();

        $pending = session('saas_package_pending_' . $invoiceNumber);
        if (! is_array($pending)) {
            return redirect()->route('packages.index')
                ->with('error', 'اطلاعات سفارش پیدا نشد. لطفاً دوباره ثبت سفارش کنید.');
        }

        try {
            $gateway = PaymentGatewayFactory::make();
            $gateway->validateCallback(
                $request->all(),
                array_change_key_case($request->headers->all(), CASE_LOWER),
                $request->getContent()
            );
            $result = $gateway->verify($invoice, $request->all());
        } catch (GatewayException $e) {
            Log::error('saas-packages callback gateway exception', [
                'invoice' => $invoiceNumber,
                'error' => $e->getMessage(),
            ]);
            $invoice->update(['status' => 'failed']);

            return redirect()->route('packages.show', $pending['package_slug'] ?? '')
                ->with('error', 'خطا در تأیید پرداخت: ' . $e->getMessage());
        }

        if (! $result->success) {
            $invoice->update(['status' => 'failed']);

            return redirect()->route('packages.show', $pending['package_slug'] ?? '')
                ->with('error', 'پرداخت ناموفق بود: ' . $result->message);
        }

        $payload = $pending['payload'] ?? [];
        $payload['payment_status'] = 'paid';
        $payload['gateway_ref'] = (string) ($result->refId ?? '');

        $order = $this->client->createOrder($payload);

        if (empty($order['order_number'])) {
            // Money is verified: keep the paid invoice and tell the customer
            // support will reconcile, rather than pretending the order exists.
            Log::error('saas-packages paid order submission failed', [
                'invoice' => $invoiceNumber,
                'gateway_ref' => $result->refId,
                'response' => $order,
            ]);

            $invoice->update(['status' => 'paid', 'paid_at' => now()]);
            session()->forget('saas_package_pending_' . $invoiceNumber);

            return redirect()->route('packages.index')
                ->with('error', 'پرداخت شما تأیید شد اما ثبت نهایی سفارش با خطا مواجه شد. کد رهگیری پرداخت: ' . ($result->refId ?? '—'));
        }

        $invoice->update(['status' => 'paid', 'paid_at' => now()]);

        session()->forget('saas_package_pending_' . $invoiceNumber);

        return redirect()->route('packages.success')->with('package_order', [
            'order_number' => $order['order_number'],
            'title' => $pending['title'] ?? '',
            'amount' => $order['amount'] ?? ($pending['payload']['amount'] ?? 0),
            'payment_status' => 'paid',
            'checkout_mode' => 'direct_payment',
            'gateway_ref' => $result->refId,
        ]);
    }

    /**
     * @param array<string, mixed> $package
     * @param array<string, mixed> $payload
     */
    private function startOnlinePayment(array $package, array $payload)
    {
        if (! PaymentGatewayFactory::isConfigured()) {
            return back()
                ->withInput()
                ->with('error', 'درگاه پرداخت آنلاین هنوز تنظیم نشده است. لطفاً با پشتیبانی تماس بگیرید.');
        }

        $amount = (int) ($package['effective_price'] ?? $package['price'] ?? 0);
        $invoiceNumber = 'PKG-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5));

        $invoice = Invoice::create([
            'invoice_number' => $invoiceNumber,
            'user_id' => auth()->id(),
            'customer_name' => $payload['customer_name'],
            'customer_mobile' => $payload['customer_phone'],
            'subtotal' => $amount,
            'total' => $amount,
            'status' => 'pending',
            'notes' => 'سفارش پکیج: ' . ($package['title'] ?? ''),
        ]);

        $payload['amount'] = $amount;
        session(['saas_package_pending_' . $invoiceNumber => [
            'payload' => $payload,
            'package_slug' => $package['slug'] ?? '',
            'title' => $package['title'] ?? '',
        ]]);

        $user = auth()->user();
        if (! $user) {
            // Gateway adapters honour the interface's User type; a transient
            // model carries the checkout contact without creating an account.
            $user = new User();
            $user->name = $payload['customer_name'];
            $user->mobile = $payload['customer_phone'];
        }

        try {
            $gateway = PaymentGatewayFactory::make();
            $redirectUrl = $gateway->request(
                $invoice,
                $user,
                route('packages.callback', $invoiceNumber)
            );
        } catch (GatewayException $e) {
            Log::error('saas-packages gateway request failed', [
                'invoice' => $invoiceNumber,
                'error' => $e->getMessage(),
            ]);
            $invoice->update(['status' => 'failed']);
            session()->forget('saas_package_pending_' . $invoiceNumber);

            return back()
                ->withInput()
                ->with('error', 'خطا در اتصال به درگاه پرداخت: ' . $e->getMessage());
        }

        return redirect()->away($redirectUrl);
    }

    /**
     * @param array<string, mixed> $result
     */
    private function platformError(array $result, string $fallback): string
    {
        $message = $result['message'] ?? null;

        return is_string($message) && $message !== '' ? $message : $fallback;
    }

    private function guard(): void
    {
        if (! SiteHelper::moduleEnabled('saas_packages')) {
            abort(404);
        }
    }
}
