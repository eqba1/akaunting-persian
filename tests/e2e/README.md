# Browser E2E (Playwright)

Real browser → real Laravel (PHP 8.2 container) → real MySQL 8.0 → provider mock over
real HTTP. Nothing here touches the development database, `.env` or `storage/`.

## Pieces

| Piece | Where |
|---|---|
| Stack definition | `docker-compose.e2e.yml` (project `akaunting-e2e`) |
| App environment | `.env.e2e` (loaded only with `APP_ENV=e2e`) |
| Isolated storage | `tests/e2e/.runtime/storage` via `LARAVEL_STORAGE_PATH` |
| Database | MySQL 8.0, database `akaunting_e2e`, prefix `e2e_`, volume `akaunting-e2e_mysql_e2e`, host port `127.0.0.1:33307` |
| App | `http://localhost:8010` |
| Provider mock | `tests/e2e/mock/router.php` on `http://localhost:8090` (app reaches it as `http://mock:8090`) |
| Reset + fixtures | `php artisan e2e:reset --force` → `tests/Support/E2E/{ResetCommand,Fixtures}.php` → `tests/e2e/.runtime/fixtures.json` |
| Tooling registration | `App\Providers\App::register()` registers `Tests\Support\E2E\ServiceProvider` only when `APP_ENV=e2e` |

`e2e:reset` refuses to run unless `APP_ENV=e2e`, the database name ends in `_e2e` and `--force` is given.

## Run

```bash
tests/e2e/bin/stack.sh up
```

```bash
cd tests/e2e && npm ci && npx playwright test --global-timeout=540000
```

`global-setup.ts` checks the app and mock are reachable (bounded) and runs `stack.sh reset`
(bounded to 420 s) before every run. Set `E2E_SKIP_RESET=1` to reuse the current data.

## Reports

| Output | Path |
|---|---|
| HTML report | `tests/e2e/reports/html/index.html` (`npx playwright show-report reports/html`) |
| JUnit | `tests/e2e/reports/junit.xml` |
| JSON | `tests/e2e/reports/results.json` |
| Failure screenshot, DOM snapshot, trace | `tests/e2e/reports/artifacts/<test>/` (`npx playwright show-trace …/trace.zip`) |
| App log | `tests/e2e/.runtime/storage/logs/laravel.log` |
| Mock recorded requests | `GET http://localhost:8090/__mock/requests` (credentials stored as fingerprints only) |

## Specs

| File | Phase | Covers |
|---|---|---|
| `specs/00-baseline.spec.ts` | 0 | login, Jalali RTL dashboard, signed link, portal, company isolation, restricted user |
| `specs/01-create-invoice.spec.ts` | 0 | invoice creation through the real form |

## Database and mock inspection from tests

| Helper | What it does |
|---|---|
| `support/stack.ts › inspect(invoiceId)` | `php artisan e2e:inspect <id>` → invoice, transactions, card-to-card submissions as JSON |
| `support/stack.ts › artisan(...)` | any artisan command in the app container (bounded) |
| `POST /__mock/scenario` | e.g. `{"kavenegar":{"send":"error:418"}}` |
| `GET /__mock/requests?service=kavenegar` | every request the app sent (API keys stored as fingerprints) |

## Fixed dataset

| Key | Value |
|---|---|
| Companies | `شرکت آلفا` (id 1), `شرکت بتا` (id 2); IRR, fa-IR, Jalali, Asia/Tehran |
| Users (password `E2e-Pass-1234`) | `admin@alpha.e2e.test` (admin), `restricted@alpha.e2e.test` (accountant, read-only), `customer@alpha.e2e.test` (portal), `admin@beta.e2e.test`, `customer@beta.e2e.test` |
| Alpha invoices | draft 1,500,000 · sent 2,000,000 · partial 3,000,000 (500,000 paid) · paid 1,200,000 · cancelled 900,000 · overdue 700,000 · sent_b 800,000 · sent_c 1,100,000 · sent_d 600,000 · IRT 250,000 |
| Beta invoices | sent 5,432,100 (distinctive, so isolation checks cannot match alpha totals) |

Exact ids, numbers, dates and signed URLs are written to `fixtures.json` on every reset.

## Stop / roll back

```bash
tests/e2e/bin/stack.sh down
```

`down` keeps the MySQL volume; `destroy` removes it. Removing the harness entirely means
deleting `docker-compose.e2e.yml`, `.env.e2e`, `tests/e2e/`, `tests/Support/E2E/` and the
four-line `e2e` block in `App\Providers\App::register()`. No migration or production code
depends on it.
