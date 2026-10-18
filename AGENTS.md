# DairyPro — Repository Context

Multi-tenant dairy management system. Contains a Laravel backend, React frontend, Android app, and Playwright e2e tests.

## Project Layout

| Path | What it is | Stack |
|---|---|---|
| `backend/` | Backend API + admin portal | Laravel 12, PHP 8.2+, PostgreSQL |
| `frontend/` | Web frontend | React 18, TypeScript, Vite 7, Tailwind, TanStack Query |
| `DairyProApp/` | Android app | Kotlin, Jetpack Compose, Hilt, Room, Retrofit |
| `e2e-tests/` | Browser tests | Playwright |

## Setup (dev environment)

Environment is Debian 13 / sandbox. Install tooling with:
- PHP: `apt install php-cli php-fpm php-pgsql php-mbstring php-xml php-curl php-zip php-sqlite3 php-intl php-bcmath php-gd`
- PostgreSQL: `apt install postgresql postgresql-contrib`, then `sudo service postgresql start`
- Composer: `curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer`

### Database
- DBs: `dairy_pro` (dev) and `dairy_pro_test` (tests) — both owned by `dairypro_user` / `secret@123`
- Created via: `sudo -u postgres psql -c "CREATE USER dairypro_user WITH PASSWORD 'secret@123' CREATEDB;"` then `CREATE DATABASE ... OWNER dairypro_user;`
- Migrations: 58 files, incl. `pgcrypto` UUID v7 support. Portal owner seeded by migration `2025_10_16_000007` (phone `7507980750`, password `Avinash@1003`).
- `phpunit.xml` points tests at `dairy_pro_test`.

### Boot order (after clone)
1. `cd backend && composer install`
2. `cp .env.example .env` (adjust `APP_NAME=DairyPro`, `APP_URL=http://127.0.0.1:8000`; DB creds already match local setup)
3. `php artisan key:generate`
4. `php artisan migrate --force` (dev) and `php artisan migrate --force --env=testing` (test DB)
5. `mkdir -p storage/framework/cache/data` (missing on fresh clones)
6. `php artisan storage:link` — note: skip the placeholder `public/storage/` dir if present, remove it first
7. `cd frontend && npm install`
8. `cd e2e-tests && npm install`

## Running servers
- Backend: `php artisan serve --host=127.0.0.1 --port=8080` — NOTE: port **8000 is occupied by the Agent Canvas static server** in this sandbox; use 8080 or another free port. `WindowsFiles/start-servers.bat` (Windows) uses 8000.
- Frontend: `npm run dev -- --host 127.0.0.1 --port 5173`

## Automation services
- Automation backend API: `https://192.168.1.235/api/automation/v1` — **standard HTTPS (port 443), NO `:18080` port suffix**. Auth: header `X-Session-API-Key: $OPENHANDS_AUTOMATION_API_KEY`. (OpenAPI docs at `/api/automation/docs`.)
- Git-sync automation config page: `https://192.168.1.235/canvas/automations/git-sync`.

## Tests
- Laravel: `php artisan test` (Pest/PHPUnit). Test DB is `dairy_pro_test`.
- e2e: `npx playwright test` from `e2e-tests/`. Order: clean DB → `portal-setup.spec.ts` → business-owner workflows in parallel (2 workers).
- Frontend build: `npm run build` (runs `tsc && vite build`). Verified passing (2600 modules).

## E2E Testing Guide

### Rate Limit Configuration (Server-Side)
- **Location**: `routes/api.php` (throttle middleware)
- **Cache Driver**: `CACHE_STORE=database` (counter stored in `cache` table)
- **Login Rate Limit**: 5 attempts/minute (brute force protection)
- **Protected Routes**: 10 attempts/minute
- **Write Operations**: 15-30 attempts/minute
- **Impact**: Clearing `php artisan optimize:clear` resets rate limit counters

### Test Execution Order (CRITICAL)
**MUST run in this exact sequence:**

1. **Pre-Test Setup:**
   ```bash
   cd backend
   php artisan optimize:clear        # Clears rate limit counters, config cache, etc.
   php artisan migrate:fresh --seed   # Fresh DB, drops all tables, runs all migrations, seeds portal owner (7507980750)
   ```

2. **S01–S02 (Backend Smoke):**
   - `tests/s01-health.spec.ts`: Backend health endpoint + frontend login page
   - `tests/s02-auth.spec.ts`: Login/logout/session management
   - *No database cleanup needed between these two*

3. **S03 (Portal Setup):**
   - `tests/s03-portal-setup.spec.ts`: Creates businesses + owners
   - *Result*: Portal owner (7507980750), Business 1/2 owners (9000000001, 9000000002), 2 businesses, 4 branches

4. **S04–S10 (Business Operations):**
   - `tests/s04-branch-management.spec.ts`: Branch CRUD + context switching
   - `tests/s05-taxonomy-products.spec.ts`: Products + prices across 4 branches
   - `tests/s06-customers-ledger.spec.ts`: Customers + CSV import
   - `tests/s07-subscriptions.spec.ts`: Subscriptions + analytics
   - `tests/s08-inventory-stock.spec.ts`: Stock movements + alerts
   - `tests/s09-deliveries.spec.ts`: Deliveries + PDF receipts
   - `tests/s10-mobile.spec.ts`: Mobile sync + route endpoints
   - *Each test runs in 4 branch contexts (Main + Branch 2 for both businesses)*

5. **Post-Test Cleanup (Optional):**
   ```bash
   cd backend
   php artisan optimize:clear        # Clears rate limit counters
   # OR if specific tests failed and you want to restart:
   php artisan migrate:fresh --seed
   ```

### Browser Testing Procedure (Manual Verification)
**Login URLs:**
- **Backend API**: `http://127.0.0.1:8010/` (health endpoint)
- **Frontend Login**: `http://localhost:3000/login`

**Credentials:**
- **Portal Owner**: `7507980750` / `Avinash@1003`
- **Business Owner 1**: `9000000001` / `Password@123`
- **Business Owner 2**: `9000000002` / `Password@123`

**Verification Steps:**
1. Open browser to `http://localhost:3000/login`
2. Enter Portal Owner credentials
3. Verify login success + mode indicator (Portal Mode / Business Mode)
4. Navigate to each page:
   - **Invoices**: Verify summary component renders with correct totals
   - **Subscriptions**: Verify subscription list + analytics
   - **Deliveries**: Verify delivery list + PDF receipts
   - **Inventory**: Verify stock movements + alerts
   - **Payments**: Verify payment summary with correct keys (cash_amount, upi_amount, credit_card_amount, bank_transfer_amount, check_amount, today_amount)
5. Check that no "NaN" or undefined values appear in totals

### Common Issues & Solutions

**Issue 1: Rate Limit Exceeded (429)**
- **Cause**: Too many login attempts in rapid succession
- **Solution**: Run `php artisan optimize:clear` before tests

**Issue 2: "Run S03 first" error**
- **Cause**: Businesses/owners not created
- **Solution**: Run S03-portal-setup.spec.ts before S04-S10

**Issue 3: Branch creation fails with "code already taken"**
- **Cause**: Branch with same code already exists in database
- **Solution**: `php artisan migrate:fresh --seed` to reset

**Issue 4: Frontend doesn't render summaries**
- **Cause**: Mode check at wrong level (`?.mode` instead of `?.data?.mode`)
- **Solution**: Verify frontend fixes are applied (DeliveriesPage, InventoryPage, PaymentsPage)

## Config notes
- Ola Maps: `OLA_MAPS_API_KEY` in `.env` (config/services.php `ola_maps`). Empty key is tolerated; defaults present in config.
- SESSION_DRIVER=database, QUEUE_CONNECTION=database, CACHE_STORE=database (tables created by migrations).

- Android app requires a Google Maps API key in `DairyProApp/app/src/main/AndroidManifest.xml` (placeholder `YOUR_GOOGLE_MAPS_API_KEY`).