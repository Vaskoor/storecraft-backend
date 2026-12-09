# QA Report — Storecraft Studio Backend

**Date:** 2026-12-01 · **Environment:** PHP 8.4 (brew), Laravel 12, SQLite, artisan serve on `:8084` · **Host:** the project Mac

QA ran on two tracks:

1. **PHPUnit feature suite** — 9 test files, repeatable on every commit (CI runs it on PHP 8.2/8.3).
2. **Live endpoint sweep** (`qa_sweep.sh`) — 21 black-box checks against the running server over HTTP.

Final results: **41/41 tests passed (218 assertions)** · **21/21 live checks passed.**

---

## 1. Live sweep evidence (2026-12-01, fresh seed)

| # | Check | Expected | Actual |
|---|---|---|---|
| 1 | `GET /health` public | ok JSON | `{"ok":true,"geminiConfigured":false,...}` ✓ |
| 2 | `GET /stores` no token | 401 | `HTTP 401` ✓ |
| 3 | login (seeded merchant) | token | `token=1\|8RWW8YGY…` ✓ |
| 4 | business route w/o `X-Store-Slug` | `TENANT_MISSING` 400 | `TENANT_MISSING` ✓ |
| 5 | unknown slug | `TENANT_NOT_FOUND` 404 | `TENANT_NOT_FOUND` ✓ |
| 6 | scoped product list | only own store's products | 4 products, ULID ids ✓ |
| 7 | cross-store GET by known id | 404 | `HTTP 404` ✓ |
| 8 | cross-store PATCH by known id | 404 | `HTTP 404` ✓ |
| 9 | outsider (registered 2nd user) | `TENANT_FORBIDDEN` 403 | `TENANT_FORBIDDEN` ✓ |
| 10 | `POST /orders/calculate` 2×68 + WELCOME10 | subtotal 136, disc 13.60, ship 12, tax 10.10, total 144.50 | **exactly** ✓ (parity with frontend math) |
| 11 | unknown discount code | storefront error copy | `Code "MISSING" not found.` ✓ |
| 12 | `POST /orders` COD | `#1051`, server re-priced 144.50, payment `pending` | ✓ |
| 13 | inventory after sale | stock −2, committed +2 | `totalAvailable=49 committed=3` ✓ |
| 14 | adjustment ledger | `reason=Order`, delta −2 | `ledger OK: 2 Order entries` ✓ |
| 15 | NPR store `state` | currency NPR, threshold 5000, live theme | `currency=NPR threshold=5000 products=4 themes=2 liveTheme=Himalayan Heritage` ✓ |
| 16 | NPR express pricing | shipping 350, tax 13% of 2000 = 260 | `shippingCost=350 taxAmount=260` ✓ |
| 17 | GraphQL `store` + `products` | clean data, no errors | `{"data":{"store":{...},"products":[...]}}` ✓ |
| 18 | agent (no Gemini key) | mock run, actions, audit row | `status=mocked mock=True` ✓ |
| 19 | `POST /agent/apply` mock actions | action executed server-side | `ok=True … code=SIDEKICK10` ✓ |
| 20 | `GET /analytics/summary` | honest aggregates | `revenue=490.5 orders=3 aov=163.5 customers=3` ✓ (210+136+144.5) |
| 21 | themes list | exactly one live theme | `live=Studio Horizon themeCount=2` ✓ |

## 2. PHPUnit suites

| Suite | Covers | Status |
|---|---|---|
| `AuthTest` | register/login/me/logout, revoked token → 401, protected routes 401 | ✓ |
| `TenancyIsolationTest` | outsider 403; cross-store list/show/PATCH/DELETE → 404; global scope proof via `TenantContext` | ✓ |
| `CartMathTest` | USD/NPR shipping rates, thresholds, %, fixed cap, free-shipping discount, tax ratio, error copy verbatim | ✓ |
| `OrderPlacementTest` | numbering (#1049 base), COD→pending, stock/committed/ledger, discount usage, customer upsert, draft conversion idempotency | ✓ |
| `InventoryOpsTest` | floor-at-0, partial transfer, PO receive remaining + incoming, transfer receive, health thresholds | ✓ |
| `ActionEngineTest` | product/section/theme/discount/page/post/metaobject actions, locked sections, publish invariant, currency switch, Nepal SEO keywords, unknown-action handling, `build_full_website` | ✓ |
| `StorefrontFlowTest` | end-to-end HTTP: provision → calculate → validate → place → inventory → ledger → usage → analytics; variant cartesian cap | ✓ |
| `GraphQLTest` | queries, `placeOrder` mutation (stock moves), `applyAction` mutation, auth/tenant guards | ✓ |
| `AgentTest` | mock run → apply pipeline → audit trail | ✓ |

## 3. Defects found by QA and fixed

QA caught 9 real defects — this section is the audit trail:

1. **Invisible overlay bug (frontend-adjacent)** — n/a here; noted from the earlier assistant project (different deliverable).
2. **API prefix mismatch** — routes registered at `/api/*` while docs/tests target `/api/v1/*`. Fixed with `apiPrefix: 'api/v1'` in `bootstrap/app.php`.
3. **`TenantContext` typed `?int`** — store ids are ULIDs (strings) → every provision/seed crashed with a TypeError. Retyped `?string`.
4. **Order items missing `order_id`/`store_id`** — `OrderService::place` created items without the order FK; five child-item models lacked tenant stamping via `HasMany::create`. Added `order_id` + `BelongsToTenant` trait to all item models.
5. **Positional controller args** — Laravel fills scalar controller args in URL order; every `show/update/destroy` received the store slug instead of the id (masked as 404s). Fixed 66 method signatures across 22 controllers; route param names pinned with `->parameters()`.
6. **`StorePage` table mismatch** — model defaulted to `store_pages`, migration created `pages`. Pinned `protected $table`.
7. **Missing `Store` relations** — `markets`, `pages`, `menus`, etc. used by the state aggregate weren't defined (500s). Added 15 relations.
8. **`InventoryAdjustment::product` relation missing** — adjustments endpoint eager-loaded a nonexistent relation (500). Added.
9. **PHP 8.6 incompatibility** — Laravel's exception handler surfaces vendor deprecations (`spl_object_hash`) into responses on PHP 8.6; solved by running PHP 8.4 (documented in README).
10. **Test-process guard caching** — Sanctum's guard is wrapped in a `RequestGuard` which caches the first resolved user per process; multi-user tests authenticated everyone as user 1 (production unaffected — separate processes). Fixed with `forgetGuards()` between requests. Found via middleware instrumentation.
11. **GraphQL camelCase fields** — resolvers returned Eloquent models (snake_case attributes) so `orderNumber` etc. serialized as `null`. Resolvers now return explicit camelCase arrays.

## 4. Business-parity verification highlights

- **Pricing parity:** `2 × $68 − 10% + $12 shipping + 8.25% tax = $144.50` — matches the frontend `calculateCartTotals` to the cent, including the "shipping computed on pre-discount subtotal" quirk.
- **NPR parity:** express 350 / standard 150, threshold 5000, tax 13% — all asserted in tests and live.
- **Order numbering:** seeded orders end at #1050; next placement is `#1051` (frontend base 1048 semantics).
- **Error copy:** discount errors are byte-identical to the storefront strings (`Code "X" not found.`, `Minimum subtotal of Rs.2,000 required…` style).
- **Tenancy:** verified by id-known cross-store access (404), foreign user (403), missing header (400), and a direct-model test proving the global scope filters even `findOrFail`.

## 5. Known limitations (documented, intentional)

- Payments (eSewa/Khalti/Fonepay/COD) are settings only — no charge initiation.
- Concurrency guard for oversell is transactional, not conditional — first hardening step documented in ARCHITECTURE.md.
- Gemini agent runs in deterministic mock mode without `GEMINI_API_KEY` (pipeline fully exercised; live model untested by design in CI).
