<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\Store;
use Illuminate\Support\Str;

/**
 * Domain management — port of normalizeDomainHost / createDomainRecord /
 * verifyDomainDnsRecord semantics: tenant domains get *.myshopify.com
 * normalization and connect instantly; custom domains start dns_pending
 * with an A + CNAME + verification TXT record set.
 */
class DomainService
{
    public static function normalize(string $input): string
    {
        $clean = trim($input);
        $clean = strtolower($clean);
        $clean = preg_replace('#^https?://#', '', $clean) ?? $clean;
        $clean = preg_replace('#/.*$#', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', '', $clean) ?? $clean;

        return $clean;
    }

    public static function createRecord(Store $store, string $domainInput, string $type = 'custom'): Domain
    {
        $type = $type === 'tenant' ? 'tenant' : 'custom';
        $cleaned = self::normalize($domainInput);

        if ($type === 'tenant' && ! str_ends_with($cleaned, '.myshopify.com')) {
            $host = strtok($cleaned, '.') ?: 'store';
            $cleaned = "{$host}.myshopify.com";
        }
        if ($cleaned === '') {
            abort(422, 'A valid domain is required.');
        }

        $dnsRecords = $type === 'tenant'
            ? [['type' => 'CNAME', 'name' => '@', 'value' => 'shops.myshopify.com']]
            : [
                ['type' => 'A', 'name' => '@', 'value' => '23.227.38.65'],
                ['type' => 'CNAME', 'name' => 'www', 'value' => 'shops.myshopify.com'],
                ['type' => 'TXT', 'name' => '_storecraft-verify', 'value' => 'sc-verify='.strtolower(Str::random(8))],
            ];

        return $store->domains()->create([
            'domain' => $cleaned,
            'type' => $type,
            'status' => $type === 'tenant' ? 'connected' : 'dns_pending',
            'ssl_status' => $type === 'tenant' ? 'active' : 'provisioning',
            'is_primary' => false,
            'redirect_to_primary' => true,
            'dns_records' => $dnsRecords,
            'verified_at' => $type === 'tenant' ? now() : null,
        ]);
    }

    public static function verify(Domain $domain): Domain
    {
        $domain->update([
            'status' => 'connected',
            'ssl_status' => 'active',
            'verified_at' => now(),
        ]);

        return $domain->refresh();
    }

    public static function setPrimary(Store $store, string $domainId): void
    {
        $store->domains()->update(['is_primary' => false]);
        Domain::where('id', $domainId)->where('store_id', $store->id)->update(['is_primary' => true]);
    }
}
