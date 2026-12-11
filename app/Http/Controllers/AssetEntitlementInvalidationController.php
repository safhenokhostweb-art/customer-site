<?php

namespace App\Http\Controllers;

use App\Services\AssetProvisioning\AssetEntitlementClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ADR-087 follow-up: the platform calls this after a grant/revoke so the
 * tenant's cached entitlement answer is dropped (and re-warmed) immediately.
 *
 * Reached only through the existing provision.secret middleware group, so no
 * browser or customer can force unsolicited platform calls.
 */
class AssetEntitlementInvalidationController extends Controller
{
    public function invalidate(Request $request, AssetEntitlementClient $entitlements): JsonResponse
    {
        $entitlements->forget();

        // Re-warm from the platform now that it has committed the change.
        // refresh() never throws; on failure it returns the last good payload.
        $site = $entitlements->refresh();

        return response()->json([
            'ok' => true,
            'site_id' => $request->input('site_id'),
            'entitlements' => count($site->entitlementKeys),
        ]);
    }
}
