# DairyPro — Repository Context

Multi-tenant dairy management system. Contains a Laravel backend, React frontend, Android app, and Playwright e2e tests.

## Project Layout

| Path | What it is | Stack |
|---|---|---|
| `DairyPro/` | Backend API + admin portal | Laravel 12, PHP 8.2+, PostgreSQL |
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
1. `cd DairyPro && composer install`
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

## Tests
- Laravel: `php artisan test` (Pest/PHPUnit). Test DB is `dairy_pro_test`.
- e2e: `npx playwright test` from `e2e-tests/`. Order: clean DB → `portal-setup.spec.ts` → business-owner workflows in parallel (2 workers).
- Frontend build: `npm run build` (runs `tsc && vite build`). Verified passing (2600 modules).

## Config notes
- Ola Maps: `OLA_MAPS_API_KEY` in `.env` (config/services.php `ola_maps`). Empty key is tolerated; defaults present in config.
- SESSION_DRIVER=database, QUEUE_CONNECTION=database, CACHE_STORE=database (tables created by migrations).

- Android app requires a Google Maps API key in `DairyProApp/app/src/main/AndroidManifest.xml` (placeholder `YOUR_GOOGLE_MAPS_API_KEY`).