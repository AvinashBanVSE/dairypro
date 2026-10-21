# DairyPro — Test Server Infrastructure & Operations Reference

> **Purpose:** A standalone reference for AI agents and operators to understand, reproduce, modify, and
> troubleshoot the TEST deployment of DairyPro on the local network. Everything in this document was
> verified directly on the servers (2026-10-20, UTC).
> **Owner:** Avinash (GitHub: `AvinashBanVSE`)
> **Security:** No passwords or tokens are stored here or on the servers. Credentials are held by the owner /
> provided at runtime.

> ## ⚠️ SCOPE — THESE ARE TEST SERVERS, NOT PRODUCTION
> `api-backend` (192.168.1.230) and `api-frontend` (192.168.1.231) are **our own local test machines**.
> Their purpose is to **observe and reproduce what happens in production** and to **diagnose any problem**
> that occurs there — they are *not* production hosts and serve no live customers.
> When a production issue arises, these servers are the place to test fixes and verify behaviour before
> rolling anything out.


---

## 1. Architecture at a glance

```
GitHub (private: AvinashBanVSE/dairypro, default branch: main)
        ▲                                          │
        │ push (developers / automation git-sync)  │ poll every 60 s (watcher)
        │                                          ▼
        │                              +----------------------------------+
        │                              | api-backend 192.168.1.230        |
        │        ┌────────────────────►| nginx :8010 → PHP 8.3-FPM        |
        │        │  /api/* proxy       | Laravel app + PostgreSQL 16      |
        │        │                     +----------------------------------+
        │        │
        │        ▼
+------------------------------------+
| api-frontend 192.168.1.231         |
| nginx :80 → SPA build (dist)      |
| (frontend/dist)                   |
+------------------------------------+
   ▲
Browser → http://192.168.1.231/   (single origin; API calls are proxied server-side)
```

**Key principle:** Each test server runs a **deploy watcher** that polls GitHub `main` and
auto-deploys on change. All git fetches are authenticated with **read-only SSH deploy keys** — no tokens
are stored on the servers.

---

## 2. Server inventory

| Host | Hostname | IP | Role | OS | Main services | Listening ports |
|---|---|---|---|---|---|---|
| api-backend | `API-Backend` | 192.168.1.230 | Laravel API + PostgreSQL | Debian (Proxmox VE kernel 6.8.12-8-pve, x86_64) | nginx, php8.3-fpm, postgresql@16-main, dairypro-watcher@backend | 22 (ssh), 8010 (nginx), 5432 (postgres — 127.0.0.1 only), 53 (systemd-resolved) |
| api-frontend | `Web-Frontend` | 192.168.1.231 | React SPA (static build) | same | nginx, dairypro-watcher@frontend | 22 (ssh), 80 (nginx) |

- Login user: **`avinash`** (in `sudo` group, **NOPASSWD sudo**; rule in `/etc/sudoers.d/avinash-nopasswd`).
- Password is provided by the owner. The admin workstation `192.168.1.106` is also whitelisted via pubkey.
- Both servers are **local-network only** — neither is exposed to the internet.
- SSH can be automated with `sshpass -p '<password>' ssh avinash@<IP> ...` or better via agent pubkey.

---

## 3. api-backend (192.168.1.230) — Laravel API + PostgreSQL

### 3.1 Services
| Service | Role |
|---|---|
| `nginx` | serves the Laravel app on port **8010** |
| `php8.3-fpm` | PHP FastCGI pool |
| `postgresql@16-main` | PostgreSQL 16 cluster, DB `dairy_pro` |
| `dairypro-watcher@backend.service` | auto-deploy watcher (§5) |

### 3.2 Web server (nginx)
- Site config: `/etc/nginx/sites-enabled/dairypro-backend`
- `listen 0.0.0.0:8010`; `server_name 192.168.1.230`
- `root /var/www/dairypro-backend/backend/public` (Laravel public dir)
- PHP executed via fastcgi to php-fpm (`SCRIPT_FILENAME=$realpath_root$fastcgi_script_name`)

### 3.3 Application
- Deploy dir: `/var/www/dairypro-backend` (git clone of the monorepo, branch `main`)
- Laravel app: `/var/www/dairypro-backend/backend`
- `.env`: `APP_ENV=production` (Laravel's env flag is set to `production` even though this is a **test** server —
  an artifact of the original setup; the app is served only on the local network),
  `APP_URL=http://192.168.1.230:8010`,
  `DB_DATABASE=dairy_pro`, `DB_HOST=127.0.0.1:5432`; session/cache/queue are database-backed.
- **Health:** `GET http://127.0.0.1:8010/` →
  `200 {"success":true,"message":"DairyPro API is running","api_base":"/api/v1"}`
  (root route lives in `backend/routes/web.php`).
- API base path: `/api` (all versioned routes under it); API root returns 200.

### 3.4 Database
- PostgreSQL 16, cluster `16-main`, database `dairy_pro`, listening on `127.0.0.1:5432` (and `::1`).
- Managed locally via `sudo -u postgres psql`.

---

## 4. api-frontend (192.168.1.231) — SPA static host

### 4.1 Services
| Service | Role |
|---|---|
| `nginx` | static host on port **80** |
| `dairypro-watcher@frontend.service` | auto-deploy watcher (§5) |

### 4.2 Web server (nginx)
- Site config: `/etc/nginx/sites-enabled/dairypro-frontend`
- `listen 0.0.0.0:80`; `server_name 192.168.1.231 _`
- `root /var/www/dairypro-frontend/frontend/dist` (built Vite output)
- `location /` → SPA fallback
- `location /api/` → **`proxy_pass http://192.168.1.230:8010`** (server-side proxy — single origin, no CORS)
- static assets (`*.js|css|png|jpg|jpeg|gif|svg|ico|woff2?`) → cache headers
- Note: `mkcert` binary and `certbot.timer` exist on the host, but **no TLS listener was verified** — plain HTTP only.

### 4.3 Application
- Deploy dir: `/var/www/dairypro-frontend` (git clone, branch `main`)
- Sources: `/var/www/dairypro-frontend/frontend`; `npm ci` + `npm run build` produce `frontend/dist`.

---

## 5. Deployment automation (the watchers)

### 5.1 Where it lives
- Script (template): `/usr/local/bin/dairypro-watcher.sh` — takes role arg `backend` | `frontend`
- Systemd template unit: `/etc/systemd/system/dairypro-watcher@.service`
- Instances (both **enabled + active**, run as user `avinash`):
  - `dairypro-watcher@backend.service` → `dairypro-watcher.sh backend` ; `APP_DIR=/var/www/dairypro-backend`
  - `dairypro-watcher@frontend.service` → `dairypro-watcher.sh frontend` ; `APP_DIR=/var/www/dairypro-frontend`

### 5.2 What it does (loop, every ~60 s)
1. `cd $APP_DIR`
2. `git fetch origin main` (30 s timeout; SSH deploy key via `~/.ssh/config`)
3. Compare `LOCAL=$(git rev-parse HEAD)` vs `REMOTE=$(git rev-parse origin/main)`
4. If different → run `/usr/local/bin/deploy-<role>.sh` (600 s timeout)
5. `sleep 60`

**Logging:** `/var/log/dairypro-watcher.log` — written only on errors and deploys. **Silence = healthy.**

### 5.3 Deploy scripts (what they include)
`/usr/local/bin/deploy-backend.sh`:
1. `git fetch origin main` (fail → exit 1)
2. Skip if `HEAD == origin/main` (logs "No changes")
3. `git pull --ff-only origin main`
4. `composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev`
5. `php artisan optimize:clear`
6. `php artisan migrate --force`
7. `chown -R avinash:avinash storage bootstrap/cache`
8. `systemctl reload php8.3-fpm nginx`
9. Health check `curl -s -m 5 http://127.0.0.1:8010/`

`/usr/local/bin/deploy-frontend.sh`:
1. `git fetch origin main` (fail → exit 1)
2. Skip if unchanged
3. `git pull --ff-only origin main`
4. `cd frontend && npm ci --no-audit --no-fund`
5. `npm run build`
6. `systemctl reload nginx`
7. Health check `curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/`

**Logs:** `/var/log/dairypro-deploy.log` (deploy events + errors); view with `sudo tail -f`.

### 5.4 Failure modes & recovery
| Symptom | Cause / check | Fix |
|---|---|---|
| `git fetch failed` every minute in watcher log | auth/network; credential wiped | as `avinash`: `cd /var/www/dairypro-<role> && git fetch origin main`; check `~/.ssh/config`, key files, GitHub deploy key `enabled` |
| Deploy script non-zero exit | composer/npm failure, migrations | read `/var/log/dairypro-deploy.log`; re-run `sudo /usr/local/bin/deploy-<role>.sh` |
| Health check not 200 after deploy | app error after pull | curl health, check php-fpm/nginx (`systemctl reload php8.3-fpm nginx`) |

**Known incident (2026-10-19, 16:29 UTC):** `.git-credentials` was emptied on **both** servers ~8 s apart
(frontend 16:29:36, backend 16:29:44), breaking HTTPS fetches. No in-server cause was found — no SSH
session, cron, or agent at that time — likely an external management action. **Mitigation applied:** both
servers now use SSH deploy keys; the (empty) `.git-credentials` files were removed.

---

## 6. SSH & GitHub authentication

### 6.1 Servers → GitHub (deploy keys, read-only)
- Backend key: `/home/avinash/.ssh/dairypro_deploy_backend`  (ed25519, comment `dairypro-backend-vps`)
- Frontend key: `/home/avinash/.ssh/dairypro_deploy_frontend` (ed25519, comment `dairypro-frontend-vps`)
- `~/.ssh/config` on each host (pointing at its own key):
  ```
  Host github.com
      HostName github.com
      User git
      IdentityFile /home/avinash/.ssh/dairypro_deploy_<backend|frontend>
      IdentitiesOnly yes
  ```
- Frontend additionally has `github.com` in `~/.ssh/known_hosts`.
- Git remote on both servers: **`origin git@github.com:AvinashBanVSE/dairypro.git`** (fetch + push).
- Registered on GitHub as repo **deploy keys** (`read_only=true`, `verified=true`, added by `AvinashBanVSE`):
  - `dairypro-backend-vps (deploy)` — **id `167032571`**
  - `dairypro-frontend-vps (deploy)` — **id `167032573`**
- **Proof of life:** watcher activity can be confirmed via the keys' `last_used` timestamps
  (e.g., after the 2026-10-20 migration: backend 07:17:04Z, frontend 07:19:25Z).

### 6.2 GitHub API access
- Repo: `AvinashBanVSE/dairypro` (private). Auth: owner's fine-grained PAT.
  The PAT value is **not** stored on the servers or in this document.

### 6.3 Admin access to the servers
- `ssh avinash@192.168.1.230` / `ssh avinash@192.168.1.231` (password from owner; pubkey from
  192.168.1.106 also accepted). `sudo` is NOPASSWD for `avinash`.

---

## 7. Automation layer (OpenHands git-sync) — separate from the watchers

The Agent Canvas / automation backend runs at **`https://192.168.1.235`** (`/api/automation/v1`,
auth header `X-Session-API-Key`). Its **git-sync** feature periodically pushes automation artifacts to the
same GitHub repo:

- **Configured (2026-10-19):** `enabled=true`, `repo_url=https://github.com/AvinashBanVSE/dairypro.git`,
  `branch=main`, `path=automations`, `interval_seconds=3600` (60 min), author
  `AvinashBan <a7507980750@gmail.com>`.
- **Endpoints:** `GET /git-sync/status`, `PUT /git-sync/config`, `POST /git-sync/check`, `POST /git-sync/sync`.
- **Config UI:** `https://192.168.1.235/canvas/automations/git-sync`
- It commits **only under `automations/`** on `main`, using its own token (independent of the server keys).

### ⚠️ Known interaction
Any commit to `main` — including git-sync's `automations/` commits — is picked up by both server watchers
and triggers a full deploy (composer install / npm build), even if no app code changed. If git-sync pushes
frequently, expect frequent (no-op) deploy runs. **Mitigation options** if undesirable: make the deploy
scripts skip when only `automations/` changed, or point git-sync at a branch the watchers do not follow.

---

## 8. Operations runbook (quick checks)

| Task | Command |
|---|---|
| Watcher status | `systemctl status dairypro-watcher@backend.service` (or `@frontend`) |
| Watcher activity | `sudo tail -f /var/log/dairypro-watcher.log` (silence = healthy) |
| Deploy history/errors | `sudo tail -f /var/log/dairypro-deploy.log` |
| Backend health | `curl -s http://127.0.0.1:8010/` |
| Frontend health | `curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/` |
| Repo state | `cd /var/www/dairypro-<role> && git rev-parse HEAD && git status --short` |
| GitHub connectivity | `cd /var/www/dairypro-<role> && git fetch origin main` |
| Manual deploy | `sudo /usr/local/bin/deploy-<role>.sh` |
| Database | `sudo -u postgres psql -l` |
| Reload PHP-FPM/nginx | `systemctl reload php8.3-fpm nginx` |

**Expected HEAD on both servers:** `ed8835b` (as of 2026-10-19/20).

---

## 9. Scope & security notes
- **These are test servers, not production** — see the SCOPE banner at the top. They exist to
  replicate and diagnose production behaviour.
- No credentials (tokens/passwords) are stored on the servers or in this document.
- Deploy keys are **read-only** — servers can fetch, never push.
- git-sync's PAT lives only in the automation backend, not on the servers.
- If `.git-credentials` reappears or any HTTPS fetch is attempted, that is a configuration regression —
  the remote should remain `git@github.com:...`.
