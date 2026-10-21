# DairyPro — Project Memory

## Repo facts (verified 2026-10-19)
- Workspace root: `/home/openhands/workspace/project/dairypro` — fresh clone, clean git tree on `main`. Origin: `https://github.com/AvinashBanVSE/dairypro.git`.
- Monorepo: `backend/` (Laravel 12 + PostgreSQL, 315 PHP files, 57 migrations, 159 routes in `routes/api.php`), `frontend/` (React 18 + Vite, 97 src files), `DairyProApp/` (Kotlin/Compose/Hilt/Room/Retrofit, 51 .kt files), `e2e-tests/` (Playwright, 15 spec files).
- Root `README.md` points to a `DOCUMENTATION/` folder that **does not exist** in this clone — the real operating reference is `AGENTS.md` (setup, DB creds, test order, server ports).
- `AGENTS.md` is the authoritative setup/test guide. Key quirks: use port 8080 for `php artisan serve` (8000 is taken by Agent Canvas static server); backend at 127.0.0.1:8080; frontend dev at 5173.

## Fresh-clone state (as of 2026-10-19)
- `backend/vendor`, `frontend/node_modules`, `e2e-tests/node_modules` all **missing** → tooling (PHP, composer, psql, PostgreSQL) not installed in sandbox; node/npm are present.
- No `backend/.env` (only `.env.example` exists). DB creds: `dairypro_user` / `secret@123`, databases `dairy_pro` and `dairy_pro_test`.
- Portal owner seed: phone `7507980750` / `Avinash@1003`. Business owners: `9000000001`/`9000000002`, password `Password@123`.

## Git config (fixed 2026-10-19)
- Repo-local identity set: `user.name=openhands`, `user.email=openhands@all-hands.dev` (was missing → commits would fail). `core.editor` = no-editor guard (no vi/nano; `GIT_EDITOR=code --wait` env set but `code` not in PATH — only matters if an editor is launched interactively).
- No global `~/.gitconfig`, no `/etc/gitconfig` (OK). No credential.helper / no ~/.ssh / gh not logged in → **no push capability to origin yet**; needed for git-sync.
- Remote: `origin https://github.com/AvinashBanVSE/dairypro.git`, branch `main` tracks `origin/main`. No custom hooks, no .gitattributes, no git-lfs (pack 1.47 MiB, fine).
- **Push credential (2026-10-20, user-supplied PAT):** stored ONLY in `~/.git-credentials` (mode 600, `umask 077`), helper `store` set repo-locally (`.git/config`, not global). No token in git config or in any memory file. Push verified `77ed3f6..f4cf65d`. Rotate by overwriting `~/.git-credentials`; delete file to revert to prompting. The server-side git-sync PAT is separate (on the automation backend, only pushes `automations/`).

## Automation / git-sync (verified 2026-10-19)
- `openhands-automation` skill covers git-sync. Backend `https://192.168.1.235/api/automation/v1` reachable (docs+openapi 200), auth `X-Session-API-Key: $OPENHANDS_AUTOMATION_API_KEY`.
- Git-sync endpoints: `GET /git-sync/status`, `PUT /git-sync/config`, `POST /git-sync/check`, `POST /git-sync/sync`. Config fields: `enabled`, `interval_seconds` (0=manual-only), `repo_url`, `branch`, `path`, `token` (GitHub PAT), `encryption_key`, `author_name`, `author_email`.
- Current status: `enabled=false`, repo_url empty, branch main, path `automations`. Zero automations registered. Config UI: `https://192.168.1.235/canvas/automations/git-sync`.
- **ACTIVE (configured 2026-10-19)**: `enabled=true`, repo_url `https://github.com/AvinashBanVSE/dairypro.git`, branch `main`, path `automations`, `interval_seconds=3600` (60 min), author `AvinashBan <a7507980750@gmail.com>`, token=gith**_PAT (user-supplied, server-side only, `token` returned as `null` in GET). First sync succeeded: `last_synced_commit=ed8835b` matching remote main HEAD. `dirty_count=0` → `automations/` dir not yet created on remote; it will appear when automation changes exist.

## Test servers (NOT production — verified 2026-10-20; full doc: `TEST_SERVERS.md` in repo root)
- **⚠️ Scope (user-clarified): these are OUR OWN LOCAL TEST MACHINES, not production hosts.** Their purpose is to
  observe/reproduce what happens in production and to diagnose problems there — they serve no live customers.
- **api-backend 192.168.1.230** (`API-Backend`): Laravel API + PostgreSQL 16. nginx :8010 → `/var/www/dairypro-backend/backend/public`; PHP 8.3-FPM; DB `dairy_pro` on 127.0.0.1:5432. Health: `GET :8010/` → 200 `{"message":"DairyPro API is running"}`. Note: `.env` has `APP_ENV=production` (artifact; app is LAN-only).
- **api-frontend 192.168.1.231** (`Web-Frontend`): SPA static host, nginx :80 → `/var/www/dairypro-frontend/frontend/dist`; `location /api/` proxies to `http://192.168.1.230:8010` (single origin, no CORS).
- Both: user `avinash` (NOPASSWD sudo), password held by owner. Deploy dirs are git clones, branch `main`.
- **Auto-deploy watchers:** systemd template `dairypro-watcher@.service` → `/usr/local/bin/dairypro-watcher.sh <backend|frontend>` (every 60 s fetch origin/main, diff HEAD, run `/usr/local/bin/deploy-<role>.sh`). Logs: `/var/log/dairypro-watcher.log` (errors/deploys only — silence=healthy) and `/var/log/dairypro-deploy.log`.
- **Auth (migrated 2026-10-20 from HTTPS+store to SSH):** remote `origin git@github.com:AvinashBanVSE/dairypro.git`; keys `~/.ssh/dairypro_deploy_backend` / `_frontend` (ed25519, read-only GitHub deploy keys ids 167032571 / 167032573). `~/.ssh/config` has `Host github.com ... IdentityFile ... IdentitiesOnly yes`. Empty `.git-credentials` files removed.
- **Incident 2026-10-19 16:29 UTC:** both servers' `.git-credentials` emptied ~8 s apart with no in-server cause (no ssh/cron/agent) → likely external management action; root cause still unexplained.
- **git-sync** (`https://192.168.1.235`, `/api/automation/v1`, header `X-Session-API-Key`) is configured to push `automations/` to `main` hourly (author AvinashBan) — this triggers no-op deploys on both watchers; mitigation documented in TEST_SERVERS.md §7.
- Local sandbox cannot reach 230/231 except via SSH (`sshpass` installed). No credentials saved in memory.

## Option B — readable codes (implemented 2026-10-21; spec-author pass)
- Single source: `backend/app/Services/CodeGeneratorService.php` (acronym/sequence/collision-retry).
- Formats: business `{acronym}-{NNN}` (global), branch `{biz}-{MAIN|acronym}-{NNN}` (per business), customer `CUST-{biz}-{NNN}` / supplier `SUP-{biz}-{NNN}` (per business).
- Uniqueness now **per business** for branch/customer/supplier codes (3 new migrations `2026_10_19_0001..0003*_make_*_codes_unique_per_business.php` — relaxations of old global unique).
- Entry points auto-gen: Business::boot creating hook, BranchController::store, CustomerController::store, CustomerImportController, PopulateBranchDataJob, SupplierController::store. Frontend: supplier + branch code fields optional with help text.
- e2e re-pointed: `getByPlaceholder(/auto-generated if left blank/)` (was `SUP001`/`Enter branch code (e.g., MAIN)`).
- No PHP locally → tests run on 192.168.1.230 or user's Windows. Full rollback = revert commits; migrations have down().
- **Critical fix**: Portal owner/staff may not carry `business_id` on user row; controllers now resolve it from branch context (`$user->business_id ?? Branch::find($branchId)?->business_id`) to avoid TypeError in code generation.
- See daily log `2026-10-21.md` for full file list + verification notes.

## Useful details
- Root audit reports (`AUDIT_REPORT_FINAL.md` etc., dated 2026-10-11, verified against commit `382db91`) contain pre-existing verification of stack/tenancy model.
- Android Google Maps key is a placeholder (`YOUR_GOOGLE_MAPS_API_KEY`) in `DairyProApp/app/src/main/AndroidManifest.xml`.
- E2E files include `s01`–`s10` specs plus `business-owner-1/2-{workflow, branch-2-workflow}.spec.ts` and `portal-setup.spec.ts`.

See daily log `2026-10-19.md` for session notes.