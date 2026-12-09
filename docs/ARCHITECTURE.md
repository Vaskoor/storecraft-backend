# Architecture — Storecraft Studio Backend

## 1. Tenancy model (the core decision)

**Pattern: single database, shared schema, row-level tenancy.**

For a commerce SaaS at small/medium scale this beats schema-per-tenant and database-per-tenant on every axis that matters early: one migration path, one connection pool, cheap cross-store analytics if you ever need them, and trivially cheap tenant creation. The isolation contract is enforced at three layers, so no single mistake can leak data:

1. **Route layer — `ResolveTenant` middleware.** Every business route is wrapped in `tenant:` middleware. It reads `X-Store-Slug`, loads the store, and verifies the authenticated user is the owner (`stores.user_id`) or a member (`store_user` pivot). Failures return structured codes:
   - missing header → `400 TENANT_MISSING`
   - unknown slug → `404 TENANT_NOT_FOUND`
   - no membership → `403 TENANT_FORBIDDEN`
2. **Container layer — `TenantContext`.** The validated store is bound into a per-request singleton. Everything downstream reads `TenantContext::store()` — controllers never re-parse headers.
3. **ORM layer — `BelongsToTenant` trait (global scope).** Every model with the trait automatically appends `WHERE store_id = :context` to *every* query (including `find()`), and stamps `store_id` on `create()`. This is the safety net: even a hand-written controller with a raw `Model::find($id)` cannot cross tenants.

**Provisioning** (`TenantService::provision`) runs outside tenant middleware, so it sets the context manually for the seeding phase (and flushes it in `finally` — the provisioning path is transactional). Provisioning from a template seeds a coherent store: locations, catalog (USD or realistic NPR pricing), two themes (one live/one draft), a full section document for the home template with the store name in header/footer, main + footer menus, WELCOME-style defaults handled by the seeder, and currency defaults (threshold 150 USD / 5000 NPR, tax 8.25% / 13%).

**Membership:** `store_user` pivot with roles (`owner/admin/staff/viewer`). The middleware checks ownership or any membership; role-based authorization inside a store is the next step (documented as an extension point).

### Scaling the tenancy out
The pattern is deliberately "boring" to scale up: when a single MySQL instance is no longer enough, the options are (a) read replicas for the heavy storefront reads (global scopes are read-heavy), (b) hash-sharding by `store_id` with a proxying layer (all queries are already single-tenant — no cross-store joins exist in the core), or (c) moving whale tenants to dedicated databases behind the same `TenantContext` interface. Because the entire business core touches data only through the tenant-scoped models, (b)/(c) do not require touching controllers or services.

## 2. One business core, two protocols

```
REST controller ─┐
                 ├─► Services (pure business rules) ─► Tenant-scoped Eloquent
GraphQL resolver ┘
```

The REST layer is Laravel-idiomatic controllers that validate, delegate, and shape JSON. The GraphQL layer (`webonyx/graphql-php`, programmatic schema — deliberately chosen over a DSL package to keep the dependency surface tiny) exposes the same objects. Nothing in the services knows about HTTP.

## 3. The pricing engine (ported semantics)

`CartService::calculate` is a line-by-line port of the frontend's `calculateCartTotals`:

- subtotal = Σ price×qty (2-dp rounded)
- discount lookup is case-insensitive; errors surface with the exact storefront copy: `Code "X" not found.` / `Code "X" is currently inactive.` / `Minimum subtotal of Rs.2000 required for X.`
- percentage → `subtotal*value/100`; fixed → `min(subtotal, value)`
- shipping: standard 12 USD / 150 NPR, express 24 / 350; free when `subtotal ≥ threshold` or `subtotal == 0`; `free_shipping` type forces 0
- tax: taxable ratio = Σ(chargeable lines)/subtotal, applied to the discounted subtotal → `taxableBase * taxRate%`

`OrderService::place` re-prices server-side on every placement (client totals are ignored) and then reproduces `placeStorefrontOrder` exactly:

- order numbers: max numeric suffix of existing numbers + 1, floor 1048 → first order is `#1049`
- COD → `pending`, anything else → `paid`; fulfillment starts `unfulfilled`
- shipping method labels switch on currency (`Standard Nepal Courier` / `Standard Studio Ground`, express variants)
- stock: decremented at the default location, floored at 0; `committed += qty`; variant rows decremented per line; one `inventory_adjustments` ledger row per product (`reason=Order`)
- discount `usage_count++`; customer upserted by lowercase email with `orders_count`/`total_spent`/`has_account` merge

## 4. Inventory invariants

`InventoryService` mirrors `storeLogic.ts`:

- `adjust`: `new = max(0, current + delta)` — never negative, always ledgered
- `transfer`: moves `min(available_source, requested)` — partial moves are reported, not failed
- `receivePurchaseOrder`: delivers `ordered − received` to the destination, decrements `incoming`, sets status `received` (idempotent)
- `completeStockTransfer`: moves every item, marks received (idempotent)
- health: `0 → out_of_stock`, `≤8 → low_stock`, else `in_stock`

All multi-row operations run in `DB::transaction`. Under concurrency, `inventory_levels` updates should be switched to `UPDATE ... WHERE available >= qty` guards — documented as the first hardening step before high-traffic storefronts.

## 5. The builder (themes & sections)

The visual builder's document (`sectionsByTemplate`, theme settings, app embeds) is normalized into `themes` + `theme_sections` (JSON `settings`/`blocks`, ordered by `position`, unique per `theme+template+section_id`):

- **Patch-merge semantics** for section settings and theme settings — mirroring how the frontend merges (never wholesale-replaces)
- locked sections (`header`) cannot be removed/moved
- publish enforces **exactly one live theme per store** (single transaction)
- theme packages import/export the `storecraft-theme-v1` schema, same as the frontend's `parseCustomThemePackage` / `exportThemePackageJson`
- the full aggregate is available as one `GET /stores/{slug}/state` snapshot shaped like the frontend's `StoreState`, so integrating the React app is a data-source swap, not a rewrite

## 6. The agent pipeline

`AgentService` keeps the Express server's contract and adds three things:

1. **Persistence** — every run lands in `agent_runs` (prompt, reply, hydrated actions, status, error)
2. **Mock mode** — without `GEMINI_API_KEY`, keyword-driven deterministic actions keep the pipeline green in CI and local QA
3. **Server-side execution** — `POST /agent/apply` runs `ActionEngine` against the DB. The 22 action types are the same taxonomy the Gemini system prompt emits; `build_full_website` composes theme patches, hero/story updates, sample-product creation and SEO retitle into one action, exactly like the client executor.

Actions that fail report per-action `ok:false` with the error — one bad action never aborts the batch (same behavior as the frontend's sequential applier).

## 7. Cross-cutting infrastructure

- **Auth**: Sanctum personal access tokens (bearer). The pinned `personal_access_tokens` migration keeps `migrate` working without a vendor-publish step.
- **Cache/queue**: `CACHE_STORE` supports `file` (local), `redis`, `memcached`. Queue connection `database` locally, `redis` in compose/K8s; workers are supervised (supervisord in the image, separate deployment in K8s).
- **Errors**: API middleware forces `Accept: application/json`; authentication exceptions render JSON 401 on `api/*`; validation errors keep Laravel's standard envelope.
- **Money**: all decimals stored `decimal(14,2)`, serialized as JSON numbers, rounding only at boundaries (2 dp), matching the TS `toFixed(2)` discipline.

## 8. Deliberately out of scope (and why)

- Real payment charge initiation (eSewa/Khalti/Fonepay/COD) — modeled as settings; wiring merchant SDKs is a separate, credential-dependent task.
- Multi-currency *product prices* (the product switches store currency with a conversion of thresholds/tax, matching the frontend; per-currency price books are an extension).
- Webhooks/outbound events — queue infrastructure is in place; event emission is the natural next milestone.

## 9. Failure modes & hardening backlog

| Risk | Current mitigation | Next step |
|---|---|---|
| Concurrent stock oversell | transactions + floor-at-0 | conditional `UPDATE ... WHERE available >= n` |
| Tenant leak via raw query | global scope on all models | PHPUnit isolation suite already asserts `find()` |
| Agent runaway actions | per-action error capture + cap 50/run | action allow-list per role |
| Public storefront exposure | `storefront_visibility` flag + password fields modeled | storefront auth middleware when the storefront goes server-rendered |
