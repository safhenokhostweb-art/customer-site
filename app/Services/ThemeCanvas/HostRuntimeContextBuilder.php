<?php

declare(strict_types=1);

namespace App\Services\ThemeCanvas;

use Illuminate\Support\Facades\Route;
use SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer;

/**
 * Shared, stateless builder for trusted Host Runtime Context.
 *
 * Used by both Marketplace Preview (CanvasMarketplaceController) and Public
 * Runtime (ThemeCanvasPageController). Never reads customer block properties,
 * never performs database writes, and holds no mutable state between requests.
 */
final class HostRuntimeContextBuilder
{
    /**
     * Build trusted runtime context strictly from the host auth guard,
     * registered application routes, and active locale.
     *
     * @return array{
     *   is_logged_in: bool,
     *   site_endpoints: array<string, mixed>,
     *   search_action: string,
     *   search_param: string,
     *   search_suggest: string,
     *   cart_assets_host_owned: bool,
     *   digits: ?string
     * }
     */
    public function build(bool $cartAssetsHostOwned = true, int $cartCount = 0): array
    {
        $siteEndpoints = [];
        $searchAction = '';
        $searchParam = 'q';
        $searchSuggest = '';

        if (Route::has('search.index')) {
            $candidate = route('search.index', [], false);
            if (is_string($candidate) && $candidate !== '' && HtmlSanitizer::isValidUrl($candidate)) {
                $searchAction = $candidate;
                $siteEndpoints['search'] = [
                    'all' => [
                        'action' => $searchAction,
                        'param' => $searchParam,
                        'params' => [],
                    ],
                ];
            }
        }

        if (Route::has('search.suggest')) {
            $candidate = route('search.suggest', [], false);
            if (is_string($candidate) && $candidate !== '' && HtmlSanitizer::isValidUrl($candidate)) {
                $searchSuggest = $candidate;
                $siteEndpoints['suggest'] = $searchSuggest;
            }
        }

        if (
            Route::has('shop.cart')
            && Route::has('shop.cart.mini')
            && Route::has('shop.cart.add')
            && Route::has('shop.cart.remove')
        ) {
            $cart = [
                'page' => route('shop.cart', [], false),
                'mini' => route('shop.cart.mini', [], false),
                'add' => route('shop.cart.add', [], false),
                'remove' => route('shop.cart.remove', [], false),
                'count' => max(0, $cartCount),
            ];
            $allValid = true;
            foreach (['page', 'mini', 'add', 'remove'] as $key) {
                if (! is_string($cart[$key]) || $cart[$key] === '' || ! HtmlSanitizer::isValidUrl($cart[$key])) {
                    $allValid = false;
                    break;
                }
            }
            if ($allValid) {
                if (Route::has('shop.cart.update')) {
                    $update = route('shop.cart.update', [], false);
                    if (is_string($update) && $update !== '' && HtmlSanitizer::isValidUrl($update)) {
                        $cart['update'] = $update;
                    }
                }
                $siteEndpoints['cart'] = $cart;
            }
        }

        return [
            'is_logged_in' => auth()->check(),
            'site_endpoints' => $siteEndpoints,
            'search_action' => $searchAction,
            'search_param' => $searchParam,
            'search_suggest' => $searchSuggest,
            'cart_assets_host_owned' => $cartAssetsHostOwned,
            'digits' => str_starts_with(strtolower(app()->getLocale()), 'en') ? 'latin' : null,
        ];
    }
}
