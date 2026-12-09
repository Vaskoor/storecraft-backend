# Storecraft Studio — Backend API

A full-fledged **Laravel (PHP) backend** for Storecraft Studio, the Shopify-style commerce admin & website builder that lives in `~/Documents/storecraft-studio`. The React frontend currently keeps all store state in the browser; this backend turns Storecraft into a real **multitenant SaaS**: every store gets isolated data, persistent catalog/orders/themes, a server-side AI agent pipeline, and a REST + GraphQL API.

> The frontend UI and features are untouched. This repository is the system of record behind it — same business rules, same action taxonomy, now durable.

---

## Why this exists (the recon in one paragraph)

The original `server.ts` exposes exactly two endpoints (`/api/health`, `/api/agent` → Gemini) and the entire `StoreState` — 25+ entity types — lives client-side in `storeLogic.ts` (1,764 lines of business logic). That means: no persistence, no isolation between the stores in `MultiStoreWorkspace`, no API for integrations. This project re-implements that logic server-side, verified against the original semantics by a test suite that mirrors the frontend's math (see `docs/QA.md`).

## Stack (and the free alternatives used)

| Layer | Reference stack | This project (free) |
|---|---|---|
| Language / UI | PHP, TypeScript, React | Same — frontend untouched |
| Backend | Laravel, GraphQL | **Laravel 12** + **webonyx/graphql-php** |
| Web server | Nginx, OpenResty | **Nginx** (docker) / artisan server (local) |
| Data | MySQL, Redis, Memcached | **SQLite** (zero-setup local) · **MySQL 8.4**, **Redis 7.2**, **Memcached 1.6** via compose |
| DevOps | GitHub, Docker, K8s/GKE, BuildKite, ShipIt | **GitHub Actions** (free CI), **Docker** + docker-compose, **Kubernetes** manifests (k3s/minikube), **Deployer** (open-source, replaces ShipIt) |

All open-source, all free. Redis/Memcached/MySQL switch via `.env` — nothing in the code is provider-locked.

---

## Quickstart (local, no infra)

Requires PHP 8.2–8.4 (8.3 recommended) and Composer.

```bash
composer install
cp .env.example .env        # DB_CONNECTION=sqlite by default
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed  # demo data: demo@storecraft.test / demo-password-123
php artisan serve --port=8084
```

```bash
# health
curl http://localhost:8084/api/v1/health

# login (seeded merchant)
curl -s -X POST http://localhost:8084/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"demo@storecraft.test","password":"demo-password-123"}'
# → {"user": {...}, "token": "1|xxxx"}

# every business call is tenant-scoped via the X-Store-Slug header
curl -s http://localhost:8084/api/v1/stores/studio-decor/products \
  -H "Authorization: Bearer $TOKEN" -H "X-Store-Slug: studio-decor"
```

### Docker (the production-like free stack)

```bash
docker compose up --build     # nginx + php-fpm + MySQL + Redis + Memcached + queue workers
open http://localhost:8084
```

### Kubernetes (k3s / minikube)

```bash
kubectl apply -f k8s/storecraft.yaml   # deployments, services, HPA, ingress
```

---

## Architecture

```
            ┌─────────────── React admin (untouched) ───────────────┐
            │  storeLogic.ts (client)        agentApi.ts (client)   │
            └───────────────┬───────────────────────────────────────┘
                            │ REST /api/v1/* + POST /api/v1/graphql
                    ┌───────▼────────┐
                    │  Middleware    │  auth:sanctum → ResolveTenant
                    │  (tenant ctx)  │  (X-Store-Slug → TenantContext)
                    └───────┬────────┘
        ┌───────────────────┼───────────────────────────┐
        ▼                   ▼                           ▼
  REST controllers     GraphQLController          AgentController
        │                   │                           │
        └─────────┬─────────┴────────────┬──────────────┘
                  ▼                      ▼
        ┌──────────────────────────────────────────┐
        │ Services (the business core)             │
        │  CartService      pricing engine          │
        │  OrderService     placement/convert       │
        │  InventoryService adjust/transfer/PO     │
        │  TenantService    provisioning/currency  │
        │  ThemeService     builder sections/blocks │
        │  ActionEngine     22 Sidekick actions     │
        │  AgentService     Gemini proxy + mock     │
        │  AnalyticsService revenue/profit/margin  │
        │  DomainService    dns records/verify      │
        └──────────────────┬───────────────────────┘
                           ▼
        Eloquent models + global tenant scope (store_id)
                           ▼
        SQLite (dev) / MySQL 8 (prod) · Redis · Memcached
```

**Key decisions** (full detail in [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)):

1. **Multitenancy: single database, shared schema, scoped by `store_id`.** A `BelongsToTenant` trait adds a global Eloquent scope (every read filtered) and stamps `store_id` on every create. `ResolveTenant` middleware validates the `X-Store-Slug` header against the authenticated user's ownership/membership and binds the store into `TenantContext`. Cross-store access by id returns 404 — enforced by tests, not by convention.
2. **One business core, two protocols.** REST and GraphQL controllers both call the same services; there is no duplicated logic.
3. **The AI Sidekick became server-side.** `/agent` keeps the exact request/response contract of the original Express server (`{prompt, history, storeSnapshot, currentRoute}` → `{reply, actions}`), persists every run for audit, and `/agent/apply` executes the 22 action types against the database via `ActionEngine`. Without a `GEMINI_API_KEY` the agent runs in deterministic **mock mode** so the whole pipeline is testable offline.
4. **Server-side re-pricing.** `POST /orders` never trusts client totals: `CartService` re-computes subtotal → discount validation → shipping → tax on every placement, exactly like the frontend's `calculateCartTotals`.
5. **Status codes and error copies** match what the frontend already renders (`Code "X" not found.`, `Minimum subtotal of $50 required…`, `TENANT_MISSING` / `TENANT_NOT_FOUND` / `TENANT_FORBIDDEN`).

## Data model

~30 tables: `stores` (tenants) · `store_user` (memberships) · `domains` · `themes` + `theme_sections` (the visual builder) · `products` + `product_variants` + `inventory_levels` + `inventory_adjustments` · `collections` · `customers` · `orders` + `order_items` · `draft_orders` · `abandoned_checkouts` · `discounts` · `gift_cards` · `locations` · `purchase_orders` · `stock_transfers` · `markets` · `metaobjects` · `menus` · `pages` · `blog_posts` · `media_files` · `campaigns` · `b2b_companies` · `alerts` · `agent_runs`.

ULID primary keys, JSON columns for flexible shapes (section settings, checkout config), FK cascades per tenant.

## API surface

80+ routes under `/api/v1` — the complete reference with request/response examples is [`docs/API.md`](docs/API.md). Highlights:

| Group | Endpoints |
|---|---|
| Auth | register · login · me · logout (Sanctum bearer tokens) |
| Stores | list · **provision from template** · full `StoreState` aggregate · update (currency switch runs the conversion pipeline) |
| Catalog | products CRUD · variant generation (cartesian, capped 36) · profit/margin · collections ± attach |
| Inventory | health-filtered view · adjust (floor 0) · transfer (move-only-available) · PO receive · transfer receive · saved views |
| Orders | server-re-priced calculate & place · fulfillment/payment updates · draft convert · abandoned checkouts |
| Marketing | discounts CRUD + validate · gift cards + redeem · campaigns · B2B companies |
| Content | menus/items · pages · blog posts · metaobjects · files · markets · domains (verify/primary) |
| Storefront | SEO prefs (+ Nepal category SEO presets) · checkout/payment settings (eSewa, Khalti, Fonepay, COD…) |
| Builder | themes CRUD · publish (single live invariant) · sections/blocks CRUD · move/reorder · theme package import/export (`storecraft-theme-v1`) |
| AI | agent ask (Gemini/mock) · apply actions · run history |
| Health | `/health` · Laravel `/up` |

## Testing

```bash
php artisan test            # 9 feature suites, 41 tests, 218 assertions
```

Suites: `AuthTest`, `TenancyIsolationTest`, `CartMathTest`, `OrderPlacementTest`, `InventoryOpsTest`, `ActionEngineTest`, `StorefrontFlowTest`, `GraphQLTest`, `AgentTest`. The math suites assert the exact numbers produced by the frontend logic (e.g. NPR shipping 150/350, threshold 5000, tax 13%; USD 12/24, threshold 150, tax 8.25%; discount error copy verbatim). A black-box live sweep lives at `scripts/qa_sweep.sh`; evidence and the defect log are in [`docs/QA.md`](docs/QA.md).

## Repository layout

```
app/
  Http/Middleware/ResolveTenant.php    # tenancy gate
  Http/Controllers/Api/V1/…            # 32 thin controllers
  Models/ (+ Concerns/BelongsToTenant) # 29 models
  Services/…                           # the business core
  Support/TenantContext.php
database/
  migrations/                          # 7 grouped migrations
  seeders/DatabaseSeeder.php           # demo merchant + 2 stores
routes/api.php                         # the full API surface
docker/  docker-compose.yml  Dockerfile
k8s/storecraft.yaml                    # deployable manifests
.github/workflows/ci.yml               # GitHub Actions (PHPUnit 8.2/8.3)
deploy.php                             # Deployer recipe
docs/  ARCHITECTURE.md  API.md  QA.md
```

## GitHub push

The repo is initialized and committed locally. To push:

```bash
cd ~/Documents/storecraft-backend
gh repo create storecraft-backend --private --source=. --push
# or: git remote add origin git@github.com:YOU/storecraft-backend.git && git push -u origin main
```

`.gitignore` excludes `vendor/`, `.env`, `database/database.sqlite`.

## Notes & caveats

- **PHP version**: run PHP **8.2–8.4**. On PHP 8.6, Laravel's exception handler surfaces vendor deprecation notices (spl_object_hash) in responses — this machine initially had 8.6 via brew, hence `brew install php@8.4` is used locally.
- **Payments** (eSewa/Khalti/Fonepay) are modeled as *settings* — real charge initiation needs their merchant SDKs, out of scope here by design.
- The Gemini proxy uses the official REST endpoint (`models/{model}:generateContent`) with the same system instruction contract; swap `GEMINI_MODEL` freely.

---

*Everything in this repository was written to match the behavior of the existing Storecraft frontend; the QA evidence is in [`docs/QA.md`](docs/QA.md).*

## Live overview

The admin this API powers is deployed at https://merodonvairakesh.dpdns.org — see screenshots above.
