<?php

namespace App\Support;

/**
 * Per-request context holding the resolved tenant (store).
 * Set by ResolveTenant middleware; read by the BelongsToTenant scope.
 * Store IDs are ULIDs (strings).
 */
final class TenantContext
{
    private static ?string $storeId = null;
    private static ?\App\Models\Store $store = null;

    public static function set(\App\Models\Store $store): void
    {
        self::$store = $store;
        self::$storeId = $store->id;
    }

    public static function id(): ?string
    {
        return self::$storeId;
    }

    public static function store(): ?\App\Models\Store
    {
        return self::$store;
    }

    public static function requireId(): string
    {
        if (self::$storeId === null) {
            abort(500, 'Tenant context missing — is the tenant middleware registered for this route?');
        }
        return self::$storeId;
    }

    public static function flush(): void
    {
        self::$store = null;
        self::$storeId = null;
    }
}
