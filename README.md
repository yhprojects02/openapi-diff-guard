# OpenAPI Diff Guard

**OpenAPI & JSON Schema Breaking-Change Guard** built with modern **PHP 8.2+** (`PDO_PGSQL`) and **Vanilla ES Modules**. Compare a baseline (production) and candidate (pull request) OpenAPI 3.x contract to automatically gate releases (`BLOCK_MERGE`, `PASS_WITH_WARNINGS`, `SAFE_TO_SHIP`), compute the recommended SemVer bump (`MAJOR`, `MINOR`, `PATCH`), generate a copyable GitHub PR review comment, and persist every audit run in PostgreSQL.

- **Live Demo:** `https://openapi-diff-guard-demo.easyflowtech.com`
- **Container Image:** `ghcr.io/yhprojects02/openapi-diff-guard:latest`

## How Contract Directionality Works
`src/DiffEngine.php` walks both OpenAPI 3.x documents recursively and applies asymmetric **request vs. response** compatibility rules:

| Category | Breaking (`BLOCK_MERGE` / `MAJOR`) | Caution (`PASS_WITH_WARNINGS` / `MINOR`) | Safe (`SAFE_TO_SHIP` / `MINOR` or `PATCH`) |
| :--- | :--- | :--- | :--- |
| **Endpoints** | Endpoint or HTTP method removed | Endpoint marked `deprecated: true` | New endpoint or HTTP method added |
| **Parameters** | Parameter removed, type changed, optional -> required, or new required param added | - | Required param relaxed to optional, or new optional param added |
| **Request Body** | Field removed, type changed, new required field added, `enum` narrowed, or `nullable` tightened (`true -> false`) | - | Optional field added, `enum` widened, or `nullable` relaxed |
| **Responses (2xx)** | Response status or property removed, type changed, or response `enum` widened (breaks strict client switches) | - | New optional response property added or new 2xx response documented |

## Built-in Presets
1. **Payment Checkout API (`v1.4 -> v2.0`)**: Removes `MYR` from currency enum, changes `amount` from `string` to `integer`, adds a required `Idempotency-Key` header, tightens `customer_email` nullable, and drops `receipt_url` -> `BLOCK_MERGE` (`MAJOR`).
2. **MyInvois E-Invoice API (`v1.1 -> v1.2`)**: Deprecates legacy `tax_code_v1` while adding optional webhook callback and `tin_verified` fields -> `PASS_WITH_WARNINGS` (`MINOR`).
3. **Product Catalog API (`v1.2 -> v1.3`)**: Adds optional query filters and new response properties -> `SAFE_TO_SHIP` (`MINOR`).
4. **Auth Session API (`v2.0 -> v3.0`)**: Removes legacy `/v1/auth/basic` route and flips `expires_in` to nullable -> `BLOCK_MERGE` (`MAJOR`).

## REST API Endpoints
- `GET /api/health` — Returns service health, `storageMode` (`postgres` or `memory`), and target schema (`openapi_diff_guard`).
- `GET /api/presets` — Returns the 4 built-in OpenAPI baseline/candidate contract pairs.
- `POST /api/diff` — Accepts `{ presetId, baseline, candidate }`, executes `DiffEngine::compare()`, persists the audit record, and returns verdict, SemVer bump, structured findings, and `prMarkdown`.
- `GET /api/history` — Returns the 12 most recent persisted diff audits from `openapi_diff_guard.diff_audits`.

## Local Development

```bash
cp .env.example .env
php tests/run_tests.php
php -S 0.0.0.0:8080 -t public public/index.php
```

## Deployment (GHCR + Dokploy)
1. Push to `main` on GitHub (`yhprojects02/openapi-diff-guard`).
2. `.github/workflows/build.yml` builds and pushes `ghcr.io/yhprojects02/openapi-diff-guard:latest` (`linux/amd64`).
3. Deploy via Dokploy pointing to `ghcr.io/yhprojects02/openapi-diff-guard:latest` with `PORT=8080` and `DATABASE_URL`.
