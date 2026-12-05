<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Services\DomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DomainController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'domains' => \App\Support\TenantContext::store()->domains->map(fn ($d) => [
                'id' => $d->id, 'domain' => $d->domain, 'type' => $d->type,
                'status' => $d->status, 'sslStatus' => $d->ssl_status,
                'isPrimary' => (bool) $d->is_primary, 'redirectToPrimary' => (bool) $d->redirect_to_primary,
                'dnsRecords' => $d->dns_records, 'verifiedAt' => $d->verified_at?->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:190'],
            'type' => ['sometimes', Rule::in(['tenant', 'custom'])],
            'makePrimary' => ['sometimes', 'boolean'],
        ]);
        $store = \App\Support\TenantContext::store();
        $domain = DomainService::createRecord($store, $data['domain'], $data['type'] ?? 'custom');
        if ($data['makePrimary'] ?? false) {
            DomainService::setPrimary($store, $domain->id);
        }

        return response()->json(['domain' => ['id' => $domain->id, 'domain' => $domain->domain, 'type' => $domain->type, 'status' => $domain->status, 'dnsRecords' => $domain->dns_records]], 201);
    }

    public function destroy(string $storeSlug, string $domainId): JsonResponse
    {
        Domain::findOrFail($domainId)->delete();

        return response()->json(['ok' => true, 'deleted' => $domainId]);
    }

    /** Re-run DNS verification: pending → connected/active. */
    public function verify(string $storeSlug, string $domainId): JsonResponse
    {
        $domain = Domain::findOrFail($domainId);
        $domain = DomainService::verify($domain);

        return response()->json(['ok' => true, 'status' => $domain->status, 'sslStatus' => $domain->ssl_status]);
    }

    public function setPrimary(string $storeSlug, string $domainId): JsonResponse
    {
        $store = \App\Support\TenantContext::store();
        DomainService::setPrimary($store, $domainId);

        return response()->json(['ok' => true, 'primary' => $store->domains()->where('id', $domainId)->first()?->domain]);
    }
}
