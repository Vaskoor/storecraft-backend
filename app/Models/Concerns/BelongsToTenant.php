<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds tenant scoping to a model with a store_id column.
 * - Every read is automatically filtered to the active tenant.
 * - Every create is automatically stamped with the active tenant.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            if (TenantContext::id() !== null) {
                $builder->where($builder->getModel()->getTable().'.store_id', TenantContext::id());
            }
        });

        static::creating(function ($model) {
            if (TenantContext::id() !== null && ! $model->store_id) {
                $model->store_id = TenantContext::id();
            }
        });
    }

    public function store()
    {
        return $this->belongsTo(\App\Models\Store::class);
    }
}
