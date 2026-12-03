<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1;

/*
|--------------------------------------------------------------------------
| Storecraft Studio API v1
|--------------------------------------------------------------------------
| All business routes are tenant-scoped: the "tenant" middleware resolves
| the active store from the X-Store-Slug header and checks the authenticated
| user's membership before the controller runs.
|
| Every apiResource below pins ->parameters() so route params match the
| controller argument names exactly (avoiding Laravel's positional fill).
*/

Route::get('/health', [V1\HealthController::class, 'index'])->withoutMiddleware(['tenant']);

/* ---------- GraphQL (same services, shared auth/tenancy) ---------- */
Route::post('/graphql', V1\GraphQLController::class)->middleware(['auth:sanctum', 'tenant']);

/* ---------- auth (store-independent) ---------- */
Route::prefix('auth')->group(function () {
    Route::post('/register', [V1\AuthController::class, 'register']);
    Route::post('/login', [V1\AuthController::class, 'login']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [V1\AuthController::class, 'me']);
        Route::post('/logout', [V1\AuthController::class, 'logout']);
    });
});

/* ---------- stores (workspaces = tenants) ---------- */
Route::middleware('auth:sanctum')->prefix('stores')->group(function () {
    Route::get('/', [V1\StoreController::class, 'index']);
    Route::post('/', [V1\StoreController::class, 'store']);          // provision from template
    Route::get('/{storeSlug}/state', [V1\StoreController::class, 'state'])
        ->middleware('tenant');                                       // full StoreState aggregate
    Route::patch('/{storeSlug}', [V1\StoreController::class, 'update'])
        ->middleware('tenant');                                       // name / visibility / currency
});

/* ---------- tenant-scoped resources ---------- */
Route::middleware(['auth:sanctum', 'tenant'])->prefix('stores/{storeSlug}')->group(function () {

    /* catalog */
    Route::apiResource('products', V1\ProductController::class)
        ->parameters(['products' => 'productId'])->except(['destroy']);
    Route::post('products/{productId}/variants/generate', [V1\ProductController::class, 'generateVariants']);
    Route::get('products/{productId}/profit', [V1\ProductController::class, 'profit']);
    Route::delete('products/{productId}', [V1\ProductController::class, 'destroy']);
    Route::apiResource('collections', V1\CollectionController::class)
        ->parameters(['collections' => 'collectionId']);
    Route::post('collections/{collectionId}/products', [V1\CollectionController::class, 'attach']);
    Route::delete('collections/{collectionId}/products/{productId}', [V1\CollectionController::class, 'detach']);

    /* inventory */
    Route::get('inventory', [V1\InventoryController::class, 'index']);
    Route::post('inventory/adjust', [V1\InventoryController::class, 'adjust']);
    Route::post('inventory/transfer', [V1\InventoryController::class, 'transfer']);
    Route::get('inventory/adjustments', [V1\InventoryController::class, 'adjustments']);
    Route::apiResource('locations', V1\LocationController::class)
        ->parameters(['locations' => 'locationId'])->only(['index', 'store']);
    Route::apiResource('purchase-orders', V1\PurchaseOrderController::class)
        ->parameters(['purchase-orders' => 'purchaseOrderId'])->only(['index', 'store', 'show']);
    Route::post('purchase-orders/{purchaseOrderId}/receive', [V1\PurchaseOrderController::class, 'receive']);
    Route::apiResource('transfers', V1\TransferController::class)
        ->parameters(['transfers' => 'transferId'])->only(['index', 'store', 'show']);
    Route::post('transfers/{transferId}/receive', [V1\TransferController::class, 'receive']);
    Route::apiResource('inventory-views', V1\InventoryViewController::class)
        ->parameters(['inventory-views' => 'inventoryViewId']);

    /* orders & checkout */
    Route::post('orders/calculate', [V1\OrderController::class, 'calculate']);
    Route::apiResource('orders', V1\OrderController::class)
        ->parameters(['orders' => 'orderId'])->only(['index', 'store', 'show', 'update']);
    Route::apiResource('draft-orders', V1\DraftOrderController::class)
        ->parameters(['draft-orders' => 'draftOrderId'])->only(['index', 'store', 'show']);
    Route::post('draft-orders/{draftOrderId}/convert', [V1\DraftOrderController::class, 'convert']);
    Route::apiResource('abandoned-checkouts', V1\AbandonedCheckoutController::class)
        ->parameters(['abandoned-checkouts' => 'abandonedCheckoutId'])->only(['index', 'store', 'show', 'update']);
    Route::apiResource('customers', V1\CustomerController::class)
        ->parameters(['customers' => 'customerId']);
    Route::apiResource('gift-cards', V1\GiftCardController::class)
        ->parameters(['gift-cards' => 'giftCardId'])->except(['destroy']);
    Route::post('gift-cards/{giftCardId}/redeem', [V1\GiftCardController::class, 'redeem']);

    /* marketing */
    Route::apiResource('discounts', V1\DiscountController::class)
        ->parameters(['discounts' => 'discountId'])->except(['show']);
    Route::post('discounts/validate', [V1\DiscountController::class, 'validate']);
    Route::apiResource('campaigns', V1\CampaignController::class)
        ->parameters(['campaigns' => 'campaignId'])->except(['show']);
    Route::apiResource('companies', V1\CompanyController::class)
        ->parameters(['companies' => 'companyId'])->except(['show']);
    Route::get('analytics/summary', [V1\AnalyticsController::class, 'summary']);

    /* content */
    Route::apiResource('menus', V1\MenuController::class)
        ->parameters(['menus' => 'menuId']);
    Route::post('menus/{menuId}/items', [V1\MenuController::class, 'addItem']);
    Route::patch('menus/{menuId}/items/{itemId}', [V1\MenuController::class, 'updateItem']);
    Route::delete('menus/{menuId}/items/{itemId}', [V1\MenuController::class, 'deleteItem']);
    Route::apiResource('pages', V1\PageController::class)
        ->parameters(['pages' => 'pageId'])->except(['show']);
    Route::apiResource('blog-posts', V1\BlogPostController::class)
        ->parameters(['blog-posts' => 'blogPostId'])->except(['show']);
    Route::apiResource('metaobjects', V1\MetaobjectController::class)
        ->parameters(['metaobjects' => 'metaobjectId'])->except(['show']);
    Route::apiResource('files', V1\FileController::class)
        ->parameters(['files' => 'fileId'])->only(['index', 'store', 'show', 'destroy']);

    /* storefront config */
    Route::get('seo', [V1\SeoController::class, 'show']);
    Route::patch('seo', [V1\SeoController::class, 'update']);
    Route::post('seo/nepal', [V1\SeoController::class, 'applyNepal']);
    Route::get('checkout', [V1\CheckoutSettingsController::class, 'show']);
    Route::patch('checkout', [V1\CheckoutSettingsController::class, 'update']);
    Route::get('markets', [V1\MarketController::class, 'index']);
    Route::post('markets', [V1\MarketController::class, 'store']);
    Route::patch('markets/{marketId}', [V1\MarketController::class, 'update']);
    Route::delete('markets/{marketId}', [V1\MarketController::class, 'destroy']);
    Route::apiResource('domains', V1\DomainController::class)
        ->parameters(['domains' => 'domainId'])->except(['update']);
    Route::post('domains/{domainId}/verify', [V1\DomainController::class, 'verify']);
    Route::post('domains/{domainId}/primary', [V1\DomainController::class, 'setPrimary']);

    /* themes & builder */
    Route::get('themes', [V1\ThemeController::class, 'index']);
    Route::post('themes', [V1\ThemeController::class, 'store']);
    Route::get('themes/{themeId}', [V1\ThemeController::class, 'show']);
    Route::patch('themes/{themeId}', [V1\ThemeController::class, 'update']);
    Route::post('themes/{themeId}/publish', [V1\ThemeController::class, 'publish']);
    Route::post('themes/import', [V1\ThemeController::class, 'import']);
    Route::get('themes/{themeId}/export', [V1\ThemeController::class, 'export']);
    Route::post('themes/{themeId}/sections', [V1\ThemeController::class, 'addSection']);
    Route::patch('themes/{themeId}/sections/{sectionId}', [V1\ThemeController::class, 'updateSection']);
    Route::post('themes/{themeId}/sections/{sectionId}/duplicate', [V1\ThemeController::class, 'duplicateSection']);
    Route::post('themes/{themeId}/sections/{sectionId}/move', [V1\ThemeController::class, 'moveSection']);
    Route::delete('themes/{themeId}/sections/{sectionId}', [V1\ThemeController::class, 'removeSection']);
    Route::post('themes/{themeId}/sections/{sectionId}/blocks', [V1\ThemeController::class, 'addBlock']);
    Route::patch('themes/{themeId}/sections/{sectionId}/blocks/{blockId}', [V1\ThemeController::class, 'updateBlock']);
    Route::delete('themes/{themeId}/sections/{sectionId}/blocks/{blockId}', [V1\ThemeController::class, 'removeBlock']);
    Route::patch('themes/{themeId}/app-embeds/{embedId}', [V1\ThemeController::class, 'updateAppEmbed']);

    /* alerts */
    Route::get('alerts', [V1\AlertController::class, 'index']);
    Route::patch('alerts/{alertId}/read', [V1\AlertController::class, 'markRead']);

    /* AI Sidekick agent */
    Route::post('agent', [V1\AgentController::class, 'ask']);
    Route::post('agent/apply', [V1\AgentController::class, 'apply']);
    Route::get('agent/runs', [V1\AgentController::class, 'runs']);
});
