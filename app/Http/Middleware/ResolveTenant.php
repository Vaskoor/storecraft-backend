<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Resolves the active tenant from the X-Store-Slug header (or ?store= query)
 * and verifies the authenticated user is the owner or a member of the store.
 * Everything downstream can rely on TenantContext::store().
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next)
    {
        $slug = $request->header('X-Store-Slug') ?: $request->query('store');

        if (! $slug) {
            return response()->json([
                'error' => 'Store context required. Send the X-Store-Slug header (or ?store=slug).',
                'code' => 'TENANT_MISSING',
            ], 400);
        }

        $store = Store::where('slug', $slug)->first();

        if (! $store) {
            return response()->json(['error' => 'Store not found.', 'code' => 'TENANT_NOT_FOUND'], 404);
        }

        $user = $request->user() ?: Auth::user();

        if (! $user) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        $isMember = $store->user_id === $user->id
            || $store->members()->where('users.id', $user->id)->exists();

        if (! $isMember) {
            return response()->json(['error' => 'You do not have access to this store.', 'code' => 'TENANT_FORBIDDEN'], 403);
        }

        TenantContext::set($store);

        return $next($request);
    }
}
