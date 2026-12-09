# API Reference — Storecraft Studio v1

Base URL: `http://localhost:8084/api/v1` · Content type: JSON everywhere.
Auth: `Authorization: Bearer <token>` (Sanctum) · Tenant: `X-Store-Slug: <slug>`.

**Error envelope:** `{"error": "...", "code": "..."}` (400/401/403/404/409/422) · validation errors: Laravel's standard 422 with `errors` keyed by field.

---

## Auth (no tenant needed)

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/auth/register` | name, email, password (min 8) | 201 → `{user, token}` |
| POST | `/auth/login` | email, password | 200 → `{user, token}` |
| GET | `/auth/me` | — | user + accessible stores |
| POST | `/auth/logout` | — | revokes current token |

## Stores

| Method | Path | Notes |
|---|---|---|
| GET | `/stores` | owned + member stores |
| POST | `/stores` | `{name, currency: USD\|NPR, templateId: studio_decor\|himalayan_artisan\|fashion_boutique\|blank_canvas, domain?}` → 201, provisions tenant with seeded catalog/themes |
| GET | `/stores/{slug}/state` | full `StoreState` aggregate (products, orders, themes+sections, menus, pages, SEO, checkout…) |
| PATCH | `/stores/{slug}` | `name` / `storefrontVisibility` / `currency` (currency switch runs threshold+tax+symbol pipeline) / `domain` |

## Catalog

| Method | Path | Notes |
|---|---|---|
| GET | `/products` | `?status=&search=&health=` (health filter computed server-side) |
| POST | `/products` | title, price, … `stock` seeds inventory at default location |
| GET | `/products/{id}` | with per-location levels + computed `stockHealth`, `profit` |
| PATCH / DELETE | `/products/{id}` | archive/restore via `status`; delete removes variants/levels |
| POST | `/products/{id}/variants/generate` | `{options:[{name, values[]}]}` → cartesian combos (cap 36), stock split, sku suffix |
| GET | `/products/{id}/profit` | `{profit, marginPercent}` or null w/o cost basis |

### Collections
`GET/POST /collections` · `GET/PATCH/DELETE /collections/{id}` · `POST /collections/{id}/products {productIds[]}` · `DELETE /collections/{id}/products/{pid}`

## Inventory

| Method | Path | Notes |
|---|---|---|
| GET | `/inventory` | `?locationId=&health=&search=` — computed rows: available/committed/incoming/onHand/stockHealth |
| POST | `/inventory/adjust` | `{productId, locationId, delta, reason}` → floor-at-0 + ledger |
| POST | `/inventory/transfer` | `{productId, fromLocationId, toLocationId, quantity}` → moves only available |
| GET | `/inventory/adjustments` | newest-first ledger |
| GET/POST | `/locations` | default-location flag |
| GET/POST | `/purchase-orders` · `POST /purchase-orders/{id}/receive` | receive = deliver remaining (idempotent) |
| GET/POST | `/transfers` · `POST /transfers/{id}/receive` | move all items (idempotent) |
| CRUD | `/inventory-views` | saved views; locked views are 403 to edit |

## Orders & checkout

| Method | Path | Notes |
|---|---|---|
| POST | `/orders/calculate` | `{items:[{productId|price, qty, chargeTax?}], discountCode?, shippingMethod?}` → totals preview (no side effects) |
| POST | `/orders` | full placement — **server re-prices**, client totals ignored → 201 `{order, totals}` |
| GET | `/orders` | `?paymentStatus=&fulfillmentStatus=&search=` |
| GET/PATCH | `/orders/{id}` | update `paymentStatus` / `fulfillmentStatus` / `trackingNumber` |
| GET/POST | `/draft-orders` · `POST /draft-orders/{id}/convert` | convert → 201 with new order; already-completed → 409 |
| GET/POST | `/abandoned-checkouts` | record recovery state |
| GET/POST | `/customers` · GET/PATCH/DELETE `/customers/{id}` | |
| GET/POST | `/gift-cards` · `POST /gift-cards/{id}/redeem {amount}` | inactive/expired/over-balance → 409 |

## Marketing

| Method | Path | Notes |
|---|---|---|
| CRUD | `/discounts` | code unique per store (409 on dup) |
| POST | `/discounts/validate` | `{code, subtotal}` → `{valid, discountError, appliedDiscount, discountAmount}` with storefront error copy |
| CRUD | `/campaigns` · `/companies` | B2B companies |
| GET | `/analytics/summary` | revenue, AOV, profit/margin (cost-based), top products, payment breakdown, campaign ROAS |

## Content

`CRUD /menus` + `/menus/{id}/items` (add/update/delete) · `CRUD /pages` · `CRUD /blog-posts` · `CRUD /metaobjects` · `GET/POST/DELETE /files` · `GET/POST/PATCH/DELETE /markets` · `GET/POST/DELETE /domains` + `POST /domains/{id}/verify` + `POST /domains/{id}/primary` · `GET /alerts` + `POST /alerts/{id}/read`

Domain rules: `type=tenant` normalizes to `*.myshopify.com` and connects instantly; `type=custom` starts `dns_pending` with A/CNAME/TXT records; verify flips to `connected/active`.

## Storefront config

| Method | Path | Notes |
|---|---|---|
| GET/PATCH | `/seo` | patch-merge; `passwordProtected` without password → 422 |
| POST | `/seo/nepal` | `{category, city, targetDistricts?}` → keyword set + LocalBusiness schema flag |
| GET/PATCH | `/checkout` | all Nepal payment toggles (eSewa, Khalti, Fonepay QR, mobile banking, COD…), `taxRatePercent`, account policy |

## Themes & builder

| Method | Path | Notes |
|---|---|---|
| GET/POST | `/themes` · GET/PATCH `/themes/{id}` | settings patch-merge |
| POST | `/themes/{id}/publish` | enforces single live theme |
| POST | `/themes/import` · GET `/themes/{id}/export` | `storecraft-theme-v1` packages |
| POST | `/themes/{id}/sections` | `{templateId, sectionType, group?, settings?}` |
| PATCH | `/themes/{id}/sections/{sectionId}` | settings/visible/label/blocks (merge) |
| POST | `…/duplicate` · `…/move {delta|position}` | locked header sections are 404-rejected |
| DELETE | `…/sections/{sectionId}` | renumbers positions |
| POST/PATCH/DELETE | `…/blocks[/{blockId}]` | builder blocks |
| PATCH | `/themes/{id}/app-embeds/{embedId}` | enable/settings merge |

## AI Sidekick

| Method | Path | Notes |
|---|---|---|
| POST | `/agent` | `{prompt, history?, storeSnapshot?, currentRoute?}` → `{reply, actions, runId, status, mock}` — Gemini when configured, deterministic mock otherwise |
| POST | `/agent/apply` | `{actions: [...]}` (≤50) → per-action results + `suggestedRoute` |
| GET | `/agent/runs` | audit trail |

## GraphQL

`POST /graphql` — same auth + tenant middleware.

```graphql
query { store { name slug currency productCount } products(first: 5) { title price stockHealth } analytics { revenue profit } }

mutation Place($items: [OrderItemInput!]!) {
  placeOrder(customerName: "Nima", customerEmail: "nima@example.com", items: $items) { orderNumber total }
}

mutation Apply { applyAction(action: { type: "create_discount", payload: "{\"code\":\"X\",\"discountType\":\"percentage\",\"value\":10}" }) }
```

## Health

`GET /health` → `{ok, geminiConfigured, service, version, time}` · Laravel uptime: `GET /up`
