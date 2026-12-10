# Storecraft Studio API

<p align="left">
  <img alt="Laravel" src="https://img.shields.io/badge/Laravel_12-FF2D20?style=flat&logo=laravel&logoColor=white">
  <img alt="PHP" src="https://img.shields.io/badge/PHP_8.3-777BB4?style=flat&logo=php&logoColor=white">
  <img alt="REST" src="https://img.shields.io/badge/REST_/api/v1-009688?style=flat">
  <img alt="GraphQL" src="https://img.shields.io/badge/GraphQL-E10098?style=flat&logo=graphql&logoColor=white">
  <img alt="Tests" src="https://img.shields.io/badge/PHPUnit-tested-brightgreen">
</p>

**Storecraft Studio API** is the multitenant commerce backend behind [Storecraft Studio](https://github.com/Vaskoor/storecraft-studio) — a commerce admin inspired by the workflows of modern hosted platforms like Shopify. It exposes the whole store domain over REST and GraphQL: catalog, orders, inventory, procurement, content, marketing and a server-side AI engine.

> **Live product overview:** [merodonvairakesh.dpdns.org](https://merodonvairakesh.dpdns.org)

---

## Highlights

- **29 domain models** across catalog, sales, procurement, content, marketing and platform concerns.
- **32 REST controllers** under `/api/v1` plus a single-endpoint **GraphQL** surface (`POST /api/v1/graphql`).
- **Single-database tenancy**: every row is tenant-scoped — `ResolveTenant` middleware resolves the store from the request, and a `BelongsToTenant` global scope makes cross-store reads structurally impossible.
- **Business core ported from the frontend**: pricing, order totals, discount application and inventory math mirror `storeLogic.ts` in the studio, so admin and API agree on money.
- **Sidekick engine**: a 22-action server-side tool loop (`ActionEngine`) that lets an AI copilot safely mutate store data; **Gemini proxy with mock mode** for zero-dependency development.
- **Grouped migrations** (catalog / orders / content / ops-marketing) plus extension migrations for builder v2.
- **Feature-tested**: tenancy isolation, auth, cart math, order placement, inventory operations, storefront flow, agent actions and GraphQL are all covered by PHPUnit feature tests.

## Architecture

```mermaid
flowchart LR
    A[Storecraft Studio admin] -->|REST /api/v1 · GraphQL| B[ResolveTenant middleware]
    B --> C[Controllers API V1]
    C --> D[Services<br/>Order · Cart · Inventory · Theme<br/>Analytics · Tenant · Agent]
    D --> E[Eloquent models<br/>BelongsToTenant scope]
    E --> F[(Single database<br/>tenant-scoped rows)]
    C --> G[ActionEngine<br/>22 Sidekick actions]
    G --> H[Gemini proxy<br/>mock mode offline]
```

**Request lifecycle:** Sanctum authenticates the request → `ResolveTenant` picks the active store (header or authenticated context) and binds `TenantContext` → controllers call services → every query passes through the `BelongsToTenant` global scope → JSON responses are enforced by `ForceJsonResponse`.

## A look at the admin this API powers

Screenshots from the live deployment at [merodonvairakesh.dpdns.org](https://merodonvairakesh.dpdns.org):

![Dashboard](docs/screenshots/dashboard.png)

![Theme builder](docs/screenshots/theme-builder.png)

![Products](docs/screenshots/products.png)

## API surface (REST `/api/v1`)

| Group | Endpoints |
|---|---|
| Auth | `POST register` · `POST login` · `GET me` · `POST logout` (Sanctum tokens) |
| Stores | `GET/POST stores` · `GET stores/{slug}/state` · provision-from-template · domains |
| Catalog | `apiResource products` · `POST products/{id}/variants/generate` · `GET products/{id}/profit` · `apiResource collections` + attach/detach |
| Inventory | `GET inventory` · `POST inventory/adjust` · `POST inventory/transfer` · `GET inventory/adjustments` · `apiResource locations` · `apiResource purchase-orders` + receive · `apiResource transfers` + receive · `apiResource inventory-views` |
| Sales | `apiResource orders` · `POST orders/calculate` · `apiResource draft-orders` + convert · abandoned checkouts · gift cards |
| Content | pages · blog posts · menus · themes · metaobjects · files · SEO |
| Growth | customers · B2B companies · markets · discounts · campaigns · alerts · analytics |
| AI | agent runs · Sidekick actions |
| GraphQL | `POST /api/v1/graphql` (single endpoint, Sanftum-guarded) |
| Ops | `GET /health` (tenant-exempt) |

Full request/response shapes live in [`docs/API.md`](docs/API.md); the tenancy design is documented in [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Tenancy model

Classic multi-database tenancy pays in operational complexity; this project scopes a single database instead:

1. `ResolveTenant` middleware reads the store identifier and binds it to `TenantContext`.
2. Every tenant-owned model uses the `BelongsToTenant` concern, registering a global scope.
3. Queries, creates and relations are filtered automatically — a controller **cannot** leak another store's rows even if it tries.
4. `TenancyIsolationTest` proves it: it seeds two stores and asserts neither sees the other's data through the API.

## Getting started

```bash
composer install
cp .env.example .env
php artisan key:generate

# configure the database in .env, then:
php artisan migrate --seed

php artisan serve          # http://localhost:8000
```

Environment essentials:

```
APP_URL=http://localhost:8000
DB_CONNECTION=sqlite        # or mysql/pgsql
GEMINI_API_KEY=             # optional — mock mode without it
AI_MOCK_MODE=true           # force deterministic agent responses
```

## Testing

```bash
php artisan test                       # full suite
php artisan test --filter=Tenancy      # tenancy isolation only
bash scripts/qa_sweep.sh               # end-to-end QA sweep + run log
```

The suite covers: tenancy isolation, auth lifecycle, cart math parity with the frontend, order placement, inventory operations, storefront flow, the 22-action engine (mocked) and GraphQL. The latest sweep output is kept in [`docs/QA_RUN_2026-12-01.txt`](docs/QA_RUN_2026-12-01.txt); the playbook is [`docs/QA.md`](docs/QA.md).

## Repository layout

```
app/
├── Models/               # 29 tenant-scoped models
├── Http/
│   ├── Controllers/Api/V1/   # 32 REST controllers + GraphQL
│   └── Middleware/           # ResolveTenant, ForceJsonResponse
├── Services/             # Order, Cart, Inventory, Theme, Analytics, Tenant, Domain, Agent, ActionEngine
├── Providers/
└── Support/TenantContext.php
database/
├── migrations/           # grouped: catalog, orders, content, ops-marketing + extensions
├── factories/ · seeders/
docs/                     # ARCHITECTURE, API, QA playbook + run log
tests/                    # unit + feature suites incl. tenancy isolation
scripts/qa_sweep.sh
```

## Inspiration & naming

Domain concepts (channels, sections-based storefront themes, saved views, draft orders) are *inspired by* leading hosted commerce platforms — notably Shopify — and re-implemented from scratch in Laravel. All copy, code and the Sidekick engine are original. Storecraft is not affiliated with Shopify.
