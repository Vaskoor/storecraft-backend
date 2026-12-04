<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id', 'name', 'slug', 'store_domain', 'storefront_visibility',
        'currency', 'store_template', 'seo_preferences', 'checkout_settings', 'free_shipping_threshold',
    ];

    protected $casts = [
        'seo_preferences' => 'array',
        'checkout_settings' => 'array',
    ];

    public const DEFAULT_SEO = [
        'siteTitle' => 'My Store — Online Store',
        'metaDescription' => '',
        'ogImage' => '',
        'faviconLabel' => 'MS',
        'analyticsId' => '',
        'passwordProtected' => false,
        'storefrontPassword' => '',
        'robotsIndex' => true,
        'nepalBusinessCategory' => null,
        'nepalCity' => null,
        'targetDistricts' => [],
        'seoKeywords' => [],
        'enableLocalBusinessSchema' => false,
    ];

    public const DEFAULT_CHECKOUT = [
        'accountPolicy' => 'optional',
        'enableShopPay' => false,
        'enableCards' => true,
        'enableApplePay' => false,
        'enableCod' => true,
        'enableEsewa' => false,
        'esewaMerchantCode' => '',
        'esewaSandbox' => true,
        'enableKhalti' => false,
        'khaltiPublicKey' => '',
        'khaltiMerchantName' => '',
        'enableMobileBanking' => false,
        'mobileBankingBanks' => [],
        'mobileBankingAccountName' => '',
        'mobileBankingAccountNumber' => '',
        'enableFonepayQr' => false,
        'fonepayMerchantCode' => '',
        'customQrImageUrl' => '',
        'customQrLabel' => '',
        'requirePhone' => false,
        'enableOrderNotes' => true,
        'enableDiscountCodes' => true,
        'taxRatePercent' => 8.25,
        'testMode' => true,
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')->withPivot('role');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function themes(): HasMany
    {
        return $this->hasMany(Theme::class);
    }

    public function activeTheme()
    {
        return $this->hasOne(Theme::class)->ofMany('id')->where('role', 'live');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(Discount::class);
    }

    public function giftCards(): HasMany
    {
        return $this->hasMany(GiftCard::class);
    }

    public function markets(): HasMany
    {
        return $this->hasMany(Market::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(StorePage::class);
    }

    public function blogPosts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function metaobjects(): HasMany
    {
        return $this->hasMany(Metaobject::class);
    }

    public function mediaFiles(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(B2BCompany::class);
    }

    public function draftOrders(): HasMany
    {
        return $this->hasMany(DraftOrder::class);
    }

    public function abandonedCheckouts(): HasMany
    {
        return $this->hasMany(AbandonedCheckout::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class);
    }

    public function agentRuns(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
