<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class B2BCompany extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'b2b_companies';

    protected $fillable = [
        'name', 'contact_name', 'contact_email', 'city', 'payment_terms',
        'catalog_discount_percent', 'tax_exempt', 'total_spent', 'orders_count',
    ];

    protected $casts = [
        'catalog_discount_percent' => 'decimal:2',
        'tax_exempt' => 'boolean',
        'total_spent' => 'decimal:2',
        'orders_count' => 'integer',
    ];
}
