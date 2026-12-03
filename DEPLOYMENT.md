# DEPLOYMENT.md: deployment, security and performance (CLO 3)

**Student:** Su Man  
**Project:** AIU Laundry Management System

---

## 1. Live URLs

- **Frontend:** *(Render Static Site URL to be added after deploy)*
- **API:** *(Render Web Service URL to be added after deploy)*

---

## 2. Architecture

```
Browser
  │  HTTPS
  ▼
Render Static Site (React SPA)
  │  HTTPS API calls to VITE_API_BASE_URL
  ▼
Render Web Service (Laravel 12 API in Docker)
  │  PostgreSQL connection
  ▼
Aiven PostgreSQL (managed database, TLS)
  │
  └── Laravel Cache (database driver, `cache` table; key laundry_facility_analytics_v1)
```

| Part | Hosted on | Why this choice |
| --- | --- | --- |
| Frontend (React) | Render Static Site | Serves the Vite production build over HTTPS and can deploy automatically from the repository. |
| Laravel API | Render Web Service | Builds the repository's `Dockerfile`, runs Apache/PHP, and serves the Laravel API over HTTPS. |
| Database | Aiven PostgreSQL | Managed PostgreSQL database. The connection URL is stored as a secret environment variable in Render and uses TLS. |

---

## 3. Environment variables

*Names only, never values.*

| Variable | Purpose |
| --- | --- |
| `APP_KEY` | Laravel encryption key (generated with `php artisan key:generate`) |
| `APP_ENV` | Set to `production` on Render |
| `APP_DEBUG` | Set to `false` on Render — stack traces never reach the client |
| `APP_TIMEZONE` | `Asia/Bangkok`, so "today", booking slots and the 30-minute cutoff use Thai time |
| `APP_URL` | Optional. Set to the public API URL only if Laravel needs to generate absolute URLs (for example, storage or mail links); the API can run without it. |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Full Aiven PostgreSQL connection URL, including `sslmode=require`; enter it only in Render's environment settings |
| `CORS_ALLOWED_ORIGINS` | Exact Render Static Site origin, such as `https://your-frontend.onrender.com` |
| `DB_PERSISTENT`, `DB_SSLMODE`, `CACHE_LIMITER`, `CORS_MAX_AGE` | Speed settings: re-use database connections; `require` for a hosted database (`disable` only for a local one); rate-limit store; preflight cache time |
| `SANCTUM_EXPIRATION` | Token lifetime in minutes (e.g. `1440` = 1 day) |
| `VITE_API_BASE_URL` | Set on the Render Static Site to the Render API HTTPS URL ending in `/api` |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | The only account created by the production seeder; enter the password only in Render settings |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Email copy of important notifications (strikes, bans, system cancellations, staff accounts). `log` writes them to the log instead |

---

## 4. Security controls

| Control | How it is applied | Why it matters for this app |
| --- | --- | --- |
| `APP_DEBUG=false`, `APP_ENV=production` | Set as Render environment variables. Never committed to `.env`. | Prevents stack traces and internal paths leaking to clients in a booking app that holds student email addresses. |
| HTTPS only | Render provides HTTPS for its web services and static sites. | Tokens in `Authorization: Bearer` headers would be intercepted in plain HTTP. |
| CORS limited to the frontend | `CORS_ALLOWED_ORIGINS` in Render is set to the frontend's exact origin. `config/cors.php` reads from env. | Prevents any other website from making authenticated API calls using a student's stored token. |
| Rate limiting | Login locks an email for 15 minutes after 5 failed attempts (`AuthController`, 429). `throttle:120,1` limits each signed-in account on all authenticated routes. There is deliberately no per-IP limit, because students in one dormitory share an address. | Stops password guessing against an account and limits abuse of a stolen token. |
| Token expiry | `SANCTUM_EXPIRATION=1440` (24 hours). Expired tokens are deleted daily by `sanctum:prune-expired` in `routes/console.php`. | A stolen token from a shared computer stops working the next day. |
| No sensitive fields in responses | `password` and `remember_token` are hidden on `User`, and `UserResource` never returns them. On the machine schedule (`/api/machines/{id}/bookings`) students get `BookingSlotResource`: time slots only, without the other student's ID, name or email. | Student passwords are never exposed, and students cannot see who else booked a machine. |
| Role-based authorization | Policies (`BookingPolicy`, `MachinePolicy`, `NotePolicy`, `UserPolicy`, `SpecialClosurePolicy`, `OperatingHourPolicy`, `StrikePolicy`, `StrikeAppealPolicy`, `MachineIssuePolicy`) checked in Form Requests and controllers, plus a `role:admin` route middleware on every `/api/admin/*` route as a second layer. | A student cannot edit machines or view another student's booking (403); staff cannot manage accounts or settings. |
| Deactivated accounts blocked at once | `EnsureAccountActive` middleware on every protected route: a deactivated user's next request gets 403 and the token is revoked; login answers 403. Deactivation also revokes all tokens, closes an open shift. | A staff member who leaves cannot keep using an old token from a shared computer. |
| Forced password change | Staff created by an admin get `must_change_password`; `EnsurePasswordChanged` allows only `/api/user`, `/api/user/password` and logout until they choose their own password. Changing a password signs out every other device. | Temporary passwords handed over in person are never used for long. |
| Admin-only production seed | The container checks for `ADMIN_PASSWORD` and runs the production seeder. It creates the configured admin and weekly hours, updates an existing seeded admin still using its default password, and deactivates other seeded demo accounts still using that password. | Prevents the shared development database's default demo credentials from working in production. |
| Secrets kept out of responses | Machine QR secrets are only shown to admins; passwords and tokens are never returned by the API. | Prevents a student or staff member from reading a machine's check-in secret. |
| Secrets only in environment variables | `.env` is in `.gitignore` and `.dockerignore`. Database credentials and other secrets are entered in Render's environment settings, not committed to Git. | Prevents credentials from being pushed to GitHub or copied into the Docker image. |

---

## 5. Performance optimizations

| Optimization | Where | Why |
| --- | --- | --- |
| Eager loading (no N+1) | Controllers load relations before building resources, e.g. `Booking::query()->with(['student', 'machine'])`. `Model::preventLazyLoading()` is on in `AppServiceProvider`. | A booking list of 50 rows would fire 101 queries without eager loading. With it, it fires 4 (pagination count, bookings, students, machines), checked with `DB::enableQueryLog()`. |
| Database indexes | Migrations index `[student_id, status]` and `[booking_date, status]` on `bookings`, a partial unique index on active slots, `machine_type` and `status` on `machines`. | The booking filters (`?booking_date=`, `?status=`), the machine filters hit indexed columns, avoiding full table scans. |
| Cache for analytics report | `GET /api/dashboard/summary` cached for 5 minutes with `Cache::remember(AnalyticsCache::KEY, 300, ...)`. `AnalyticsCache::forget()` runs in `BookingService` when a booking is created or cancelled, and when a booking or machine is updated or deleted. | The analytics endpoint runs 16 aggregate queries across 3 tables (8 summary/breakdown queries, 7 daily-trend counts, 1 utilisation count). Without the cache, every staff dashboard refresh re-runs all of them. |
| `php artisan optimize` + `composer install --no-dev -o` | The Dockerfile installs production Composer dependencies; container startup optimizes Laravel. | Caches routes, config and events. `--no-dev` removes the dev packages from production, reducing image size. |
| OPcache | Enabled by `docker/opcache.ini` in the PHP image. | PHP keeps the compiled framework in memory instead of compiling it on every request: the largest single saving (about 650 ms to 150 ms locally). |
| Re-used database connections | `DB_PERSISTENT=true` (`config/database.php`). | Opening a PostgreSQL connection costs about 70 ms locally; it now happens once instead of on every request. |
| Cached CORS preflight | `CORS_MAX_AGE` (default 7200 s) in `config/cors.php`. | The browser stops sending an extra `OPTIONS` request before every API call. |
| No repeated reads | `SettingsService` is one instance per request and reads the booking rules once; `ScheduleService::nextFreeSlot` loads hours, closures and bookings once. | Fixed 71 cache reads on a 100-booking list and hundreds of queries when a holiday cancels bookings. |
| Rate-limit counters in files (single server) | `CACHE_LIMITER=file`. Leave unset when the API runs on more than one instance. | Removes several database queries from every request. |
| Minified frontend build | `npm run build` runs `vite build` with Rollup minification. Output is `frontend/dist/` deployed as a Render Static Site. | JavaScript bundle is minified and split into chunks; Render serves static assets over HTTPS. |

---

## 6. Measurement

Measured locally on 2026-11-28 (Windows, `php artisan serve`, PHP 8.4, PostgreSQL 18, seeded demo data). Times are over HTTP; queries were counted with `DB::enableQueryLog()`.

**Measurement 1: the analytics cache.** "Before" uses `?refresh=1`, which clears the cache so every request recomputes. 10 runs each, averaged, after one warm-up request.

| Endpoint | Before (no cache) | After (cached) | How measured |
| --- | --- | --- | --- |
| `GET /api/dashboard/summary` | 96.9 ms avg, 22 queries | 76.0 ms avg, 4 queries | The 4 queries left are token authentication (3) and the cache read (1). The 16 aggregate queries disappear. |

**Measurement 2: server optimization.** Same benchmark before and after enabling OPcache, re-using database connections, caching the CORS preflight and removing two repeated-query problems. Median of 4 runs per request.

| Request | Before | After |
| --- | --- | --- |
| `GET /api/facility/status` | 659 ms | 84 ms |
| `GET /api/bookings` | 745 ms | 72 ms |
| `GET /api/machines/availability` | 754 ms | 158 ms |
| `POST /api/login` | 1347 ms | 730 ms |
| CORS preflight | 289 ms, repeated before every request | 59 ms, then cached for 2 hours |
| Student home page (5 requests at once) | 3226 ms | 411 ms |
| Booking list, 100 rows (query count) | 79 queries | 10 queries |
| Adding a closure that cancels 20 bookings (query count) | 736 queries | 200 queries |

Login stays the slowest request on purpose: bcrypt (`BCRYPT_ROUNDS=12`) makes password guessing expensive.

---

## 7. Deployment steps

Create the Render Static Site first so you know its public URL for the API's CORS allowlist. Do not import or upload the local `.env` file; enter only the production values below in the Render dashboard.

### Backend API (Render Docker Web Service)

1. Push the repository, including `Dockerfile`, `docker/`, and `.dockerignore`, to GitHub.
2. In Render, choose **New → Web Service** and connect this repository.
3. Set **Language** to **Docker**, leave the root directory blank, use `Dockerfile` as the Dockerfile path, and leave the Start Command blank so Render uses the Dockerfile command. The image listens on port `10000`; set the health check path to `/up`.
4. Add these environment variables to the Render service, using the Static Site URL from the next section:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=<generate with php artisan key:generate --show>
   APP_TIMEZONE=Asia/Bangkok
   DB_CONNECTION=pgsql
   DB_URL=<Aiven PostgreSQL URL with sslmode=require>
   CORS_ALLOWED_ORIGINS=<exact Render frontend URL>
   SANCTUM_EXPIRATION=1440
   ADMIN_NAME=<administrator display name>
   ADMIN_EMAIL=<administrator email>
   ADMIN_PASSWORD=<strong unique password>
   CACHE_LIMITER=file
   ```
   Enter secrets directly in Render. Do not import or upload the workspace `.env` file; it may contain local credentials. Do not put the Aiven URL or `APP_KEY` in the Dockerfile, `render.yaml`, or Git.
5. Click **Create Web Service** (or **Save, Deploy** after adding environment values). Render builds the Dockerfile and deploys the service; automatic deploys from later pushes are enabled in the service settings. Container startup (`docker/start.sh`) checks `ADMIN_PASSWORD` first, then runs `php artisan migrate --force`, the production-only seeder (admin and weekly hours) and `php artisan optimize` as the `www-data` user, starts the scheduler, then Apache. When using the existing seeded Aiven database, this seeder replaces the default demo admin password with `ADMIN_PASSWORD`, deactivates the other default-password demo accounts, and revokes their tokens. Keep this web service at one instance while migrations run on startup.
6. Copy the service's public `https://...onrender.com` URL for the frontend API setting.
7. Scheduled jobs: the container's start script (`docker/start.sh`) runs `php artisan schedule:work` next to Apache, so reminders, no-show detection, ban release and `attendance:auto-clock-out` (ends shifts still open at closing time) need no extra Render service. On a free instance that sleeps, the jobs pause while it sleeps; open shifts are still closed the next time anyone opens the attendance screen. Do not enable the no-show policy until check-in is ready.

### Frontend (Render Static Site)

1. Create this Static Site first, before the API Web Service, and connect the same repository.
2. Set the root directory to `frontend`, build command to `npm ci && npm run build`, and publish directory to `dist`.
3. After the API service is deployed, set `VITE_API_BASE_URL=https://<render-api-host>/api` in the Static Site's environment settings, then deploy/redeploy.
4. Add a rewrite rule `/*` → `/index.html` with status `200` so client-side routes work on refresh.
5. Copy the Static Site's public URL and set that exact origin as `CORS_ALLOWED_ORIGINS` on the API service, then redeploy the API.

### Redeploy after code changes

- Push to `main` → Render redeploys the connected web service and static site.
