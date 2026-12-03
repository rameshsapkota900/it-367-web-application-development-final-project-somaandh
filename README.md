# AIU Laundry Management System

**Course:** IT 367 Web Application Development — Final Project  
**Student:** Su Man  
**Stack:** Laravel 12 REST API · React 19 (Vite + Tailwind CSS) · PostgreSQL  
**Repo:** [`it-367-web-application-development-final-project-somaandh`](https://github.com/Asia-Pacific-International-university/it-367-web-application-development-final-project-somaandh)

---

## What it does

AIU Laundry Management System lets residential students at Asia-Pacific International University book washing and drying machines online, cancel bookings, and get confirmation references — all without visiting the laundry room first. Staff manage attendance and machine status; administrators manage machines, accounts and booking rules.

See [`PRD.md`](PRD.md) for the full problem statement, user stories and business rules.

---

## Folder layout

The Laravel API sits at the repository root, as in the course starter; the React frontend lives in `frontend/`.

```
├── .github/workflows/  ← autograde.yaml (course) · tests.yml (CI: Pint, PHPUnit, ESLint, Vitest, build)
├── app/                ← Laravel API: controllers, models, policies, services, observers
├── bootstrap/
├── config/
├── database/           ← migrations, factories, seeders
├── public/
├── resources/
├── routes/             ← api.php, console.php (scheduler)
├── storage/
├── tests/              ← Feature tests (PHPUnit)
├── frontend/           ← React 19 SPA (Vite, Tailwind CSS) — see frontend/README.md
├── docs/               ← ERD, architecture diagrams — see docs/README.md
├── artisan · composer.json · phpunit.xml · .env.example
├── README.md
├── PRD.md              ← product requirements
├── DECISIONS.md        ← design decisions
├── PROMPTS.md          ← AI usage log
└── DEPLOYMENT.md       ← deployment, security and performance
```

---

## ERD

![ERD](docs/erd.png)

Entities: `users`, `machines`, `bookings`, `attendance_records`, `operating_hours`, `special_closures`.

---

## Demo logins (after seeding)

These credentials are for a local development seed only. Production seeding uses `ADMIN_EMAIL` and `ADMIN_PASSWORD` and disables default-password demo accounts already present in the database.

| Role | Email | Password |
|------|-------|----------|
| Admin | `admin@aiu.edu` | `password` |
| Staff | `staff@aiu.edu` | `password` |
| Student | `student@aiu.edu` | `password` |
| Student 2 | `student2@aiu.edu` | `password` |

The seed is deliberately small: these four accounts, the eight machines (all available) and the weekly opening hours. No sample bookings, strikes, shifts or holidays. It also switches the no-show policy on (only if an admin has not chosen yet).

---

## Local setup

### Requirements

| Tool | Version | Notes |
| --- | --- | --- |
| PHP | 8.2+ | Extensions `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo` enabled in `php.ini`; also `zend_extension=opcache` (without it every request takes several times longer) |
| Composer | 2.x | |
| PostgreSQL | 14+ | pgAdmin is fine for creating the databases |
| Node.js | 20.19+ or 22.12+ | Required by Vite 7 |

### 1. Databases

Create two databases (in pgAdmin: *Databases → Create → Database…*). The names are case-sensitive.

| Database | Used by |
| --- | --- |
| `AIU_Laundromat` | The app (`.env`) |
| `AIU_Laundromat_test` | `php artisan test` (`phpunit.xml`) |

```sql
CREATE DATABASE "AIU_Laundromat";
CREATE DATABASE "AIU_Laundromat_test";
```

### 2. API (repository root)

```powershell
composer install
cp .env.example .env          # then set DB_USERNAME / DB_PASSWORD for your PostgreSQL
php artisan key:generate
php artisan migrate:fresh --seed
php artisan test              # 329 passed, 1855 assertions
php artisan serve             # http://localhost:8000
```

If your PostgreSQL password is not the one in `phpunit.xml`, change `DB_PASSWORD` there too.

The time-based jobs also run while people use the app (at most every 5 seconds, `App\Http\Middleware\RunDueJobs`; switch off with `LAUNDRY_RUN_JOBS_ON_REQUESTS=false`), so missed check-ins, reminders and the auto clock-out happen on time without a scheduler. Optional: `php artisan schedule:work` runs the scheduled jobs (level-up task `laundry:update-statuses`, reminders, no-show detection, ban release); see [Scheduled jobs](#scheduled-jobs-and-the-no-show-policy).

Production seeding (`APP_ENV=production`) creates only the admin account (`ADMIN_EMAIL`, `ADMIN_PASSWORD`) and the weekly hours.

### 3. Frontend

```powershell
cd frontend
npm install
cp .env.example .env          # VITE_API_BASE_URL=http://localhost:8000/api
npm run dev                   # http://localhost:5173
```

### Continuous integration

`.github/workflows/tests.yml` runs on every push to `main` and on pull requests: Pint and PHPUnit against a PostgreSQL service for the API, then ESLint, Vitest and a production build for the frontend.

---

## Screens

Sign in and register open as dialogs over the landing page (`/login`, `/register`).

| Role | Pages |
|------|-------|
| Everyone | Landing page with live opening hours and closures; account (change password, sign out on all devices); notifications |
| Student | Home, live machine board, booking with free start times, my bookings, QR check-in (`/check-in`), missed bookings and appeals |
| Staff | Today board (mark arrived, no-show, walk-in, clock in/out), bookings, attendance, machines, machine issues, hours and holidays, strikes |
| Admin | Overview, machines (cycle time, price, QR code), staff and student accounts, appeals, settings, plus the staff pages |

**Checking in:** each machine has a QR code (Admin → Machines → QR code). The student taps **Scan QR to check in** and points the camera at it, or takes a photo of it; scanning with the phone's own camera app also works. The live camera needs `https` (or `localhost`); the photo option works everywhere. A code encodes the address of the site it was printed from, so codes meant for phones must be printed from the deployed site.

**Switching on the no-show policy:** print each machine's QR code (Admin → Machines → QR code) from the deployed site, so the code points to the live address; then turn the policy on in Admin → Settings.

---

## API endpoint table

All endpoints are under `/api`. Every protected endpoint (Auth = Yes) requires `Authorization: Bearer <token>` and is rate limited to 120 requests per minute per account. Register and login have no per-IP limit; an email is locked for 15 minutes after 5 failed logins. A deactivated account is rejected on its next request (403), and staff created by an admin must change their temporary password before any other call (403 `must_change_password`).

### Auth & account

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| POST | `/api/register` | No | — | Create a **student** account (`name`, `email`, `password` with letters + numbers; no phone number and no password confirmation); returns user + token. The new student lands on the Account page and adds their student ID, room and phone number there |
| POST | `/api/login` | No | — | Returns user + token; 403 for a deactivated account; 429 after 5 failed attempts for that email |
| POST | `/api/logout` | Yes | any | Revokes the current token |
| POST | `/api/logout-all` | Yes | any | Revokes every token (sign out on all devices) |
| GET | `/api/user` | Yes | any | Current user profile |
| PUT | `/api/user/profile` | Yes | student | Save your own `student_id` (unique), `dorm_room` and `phone`; all three required |
| PUT | `/api/user/password` | Yes | any | Change own password (`current_password`, `password`, `password_confirmation`); signs out other devices |

### Machines

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/machines` | Yes | any | List machines; `?search=` (case-insensitive), `?type=`/`?machine_type=`, `?status=`, `?sort=`, `?per_page=`, `?page=` |
| POST | `/api/machines` | Yes | admin | Create a machine: `machine_number`, `machine_type` (`washer`/`dryer`), `capacity_kg`, `price`, `cycle_minutes` (wash/dry time, 10–180 in steps of 5), optional `status` |
| GET | `/api/machines/{id}` | Yes | any | Machine detail (admins also get the QR `qr_token` and `check_in_url`) |
| PUT/PATCH | `/api/machines/{id}` | Yes | staff, admin | Admin: any field (`machine_number`, `machine_type`, `capacity_kg`, `price`, `cycle_minutes`, `status` incl. `out_of_service`). Staff: only `status` (`available`, `in_use`, `maintenance`); other fields give 403. Going into maintenance or out of service cancels upcoming bookings (no strike, students notified) |
| DELETE | `/api/machines/{id}` | Yes | admin | Soft-delete machine (upcoming bookings cancelled with no strike; its number can be used again) |
| GET | `/api/machines/availability` | Yes | any | Live board: one row per machine with a badge (`available`, `reserved_soon`, `in_use`, `maintenance`, `closed`, `closed_holiday`) and the day's booked slots; `?date=`, `?type=` |
| POST | `/api/machines/{id}/qr-token` | Yes | admin | Regenerate the machine's QR secret (the old printed code stops working) |
| POST | `/api/machines/{id}/issues` | Yes | staff, admin | Report an issue (`description`, `severity`, optional `set_maintenance`); admins are notified |
| GET | `/api/machines/{id}/bookings` | Yes | any | Machine schedule (nested); students see time slots only, staff/admin also see who booked; `?booking_date=` |
| GET | `/api/machine-issues` | Yes | staff, admin | List issue reports; `?status=`, `?machine_id=` |
| PATCH | `/api/machine-issues/{id}` | Yes | staff, admin | Move an issue to `in_progress` or `resolved` (`resolution_note`). `in_progress` (Start work) puts the machine in `maintenance` and cancels its upcoming bookings without a strike; `resolved` sets it back to `available` unless another issue on it is still in progress |

### Bookings

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/bookings` | Yes | any | List bookings (students see own; staff/admin see all); `?search=` (machine number; staff/admin also student name/email), `?status=`, `?booking_date=`, `?machine_id=`, `?sort=` (default `-created_at`: the latest booking first; `booking_date`, `start_time`, `status`, a leading `-` means descending), `?page=` |
| POST | `/api/bookings` | Yes | any | Book from `machine_id`, `booking_date`, `start_time`. The server sets `end_time = start_time + machine.cycle_minutes` (e.g. 30-min washer, 09:00 → 09:30). BR1: no overlapping slot, no maintenance machine, cycle must finish by closing (08:00–22:00; Friday 19:00, Saturday opens 19:00), not during a closure. BR2: max 2 active per student (1 on a final warning), no booking while banned. Start times on 15-minute steps, at most 7 days ahead. Staff/admin may pass `student_id` |
| GET | `/api/bookings/available-slots` | Yes | any | Valid start times for `?machine_id=&date=` (hours, Sabbath, closures, cycle and taken slots applied) |
| GET | `/api/bookings/{id}` | Yes | owner, staff, admin | Booking detail |
| PUT/PATCH | `/api/bookings/{id}` | Yes | staff, admin | Update booking `status` |
| DELETE | `/api/bookings/{id}` | Yes | admin | Delete booking (204) |
| PATCH | `/api/bookings/{id}/cancel` | Yes | owner, staff, admin | Cancel with optional `cancellation_reason` (BR2: not within 30 min of start); the first waitlisted student is notified |
| POST | `/api/walk-ins` | Yes | staff, admin | Record a walk-in (`machine_id`, `student_id`): starts now, lasts one cycle, already checked in |
| GET | `/api/students/lookup` | Yes | staff, admin | Find an active student for a walk-in; `?search=` (min. 2 letters: name, email or student ID), at most 10 results |

### Check-in & no-shows

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| POST | `/api/check-in` | Yes | student | QR check-in (`machine_number`, `token`) from 10 min before to 10 min after the start; booking becomes `in_progress` |
| POST | `/api/bookings/{id}/mark-arrived` | Yes | staff, admin | Fallback check-in (phone dead, QR damaged), until the booking ends |
| POST | `/api/bookings/{id}/undo-check-in` | Yes | staff, admin | Reverse a check-in made by mistake |
| PATCH | `/api/bookings/{id}/no-show` | Yes | staff, admin | Mark a no-show once the check-in window has closed (gives a strike; needs the no-show policy switched on; a machine reported broken cancels the booking with no strike instead) |
| PATCH | `/api/bookings/{id}/undo-no-show` | Yes | staff, admin | The student did come: strike waived, any ban it caused lifted |
| GET | `/api/me/standing` | Yes | any | Own strikes (rolling 30 days), level (`good`, `warning`, `final_warning`, `banned`), ban end date and booking limit |
| GET | `/api/strikes` | Yes | staff, admin | List strikes; `?user_id=`, `?state=active` |
| PATCH | `/api/strikes/{id}/waive` | Yes | staff, admin | Remove a strike (`reason` required) |
| POST | `/api/strikes/{id}/appeal` | Yes | owner | Appeal once, within 48 hours (`message`); admins are notified |
| GET | `/api/appeals` | Yes | admin | Appeal queue; `?status=pending` |
| PATCH | `/api/appeals/{id}` | Yes | admin | `status` `approved` (strike waived) or `rejected`, optional `review_note` |

### Waitlist & notifications

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/waitlist` | Yes | any | Own upcoming waitlist entries |
| POST | `/api/waitlist` | Yes | student | Join the waitlist for a `machine_type` on a `booking_date` |
| DELETE | `/api/waitlist/{id}` | Yes | owner | Leave the waitlist |
| GET | `/api/notifications` | Yes | any | In-app notifications (bell); `?unread=1`; `meta.unread_count`. The app checks every 5 s while the tab is visible and right after any action, and a new notice pops up in the corner |
| PATCH | `/api/notifications/{id}/read` | Yes | owner | Mark one as read |
| POST | `/api/notifications/read-all` | Yes | any | Mark all as read |

### Attendance (staff and admin)

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/attendance` | Yes | staff, admin | List shifts (staff see own; an admin reviews the staff's shifts, never their own); `?open=1`, `?date_from=`, `?date_to=`, admin `?staff_id=` |
| POST | `/api/attendance/clock-in` | Yes | staff | Clock in, only while the laundry is open (08:00-22:00; Friday until 19:00, Saturday from 19:00) and not twice: 422 |
| POST | `/api/attendance/clock-out` | Yes | staff | Clock out (never recorded later than closing time), calculates total hours |
| GET | `/api/attendance/current` | Yes | staff | Active shift for the caller (attendance is for staff only; admins get 403) |
| GET | `/api/staff/today` | Yes | staff, admin | Today's bookings grouped by machine, with status counts |

### Facility schedule (hours, Sabbath, holidays)

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/operating-hours` | No | — | Weekly operating hours, Monday → Sunday (public) |
| PUT | `/api/operating-hours/{id}` | Yes | staff, admin | Update a day's hours; upcoming bookings that no longer fit are cancelled by the system |
| GET | `/api/facility/status` | No | — | Open now?, hours for `?date=`, the closure in force (title, reason, from–to) and upcoming closures (public) |
| GET | `/api/special-closures` | No | — | Closures and holidays with reason and from–to; the latest added first, or by date with `?upcoming=1`; `?type=` (public) |
| POST | `/api/special-closures` | Yes | staff, admin | Add a closure: `closure_name`, `reason`, `type` (`holiday`, `maintenance`, `event`, `emergency`), from/to date + time, `is_recurring`; affected bookings are cancelled (no strike, students notified) |
| POST | `/api/special-closures/preview` | Yes | staff, admin | Same body as above; shows which bookings would be cancelled, without saving |
| PUT | `/api/special-closures/{id}` | Yes | staff, admin | Edit a closure (any of the fields) |
| GET | `/api/special-closures/{id}/affected-bookings` | Yes | staff, admin | Bookings an existing closure affects |
| DELETE | `/api/special-closures/{id}` | Yes | staff, admin | Remove a closure |

### Dashboard

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/dashboard/summary` | Yes | staff, admin | The numbers on the home pages: booking counts, revenue, machine utilisation (cached 5 min, cleared on every booking/machine change; `?refresh=1`) |

### Admin: accounts & settings

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/admin/staff` | Yes | admin | Staff list, newest first; `?status=active\|deactivated\|deleted\|all`, `?search=` |
| POST | `/api/admin/staff` | Yes | admin | Add staff (`name`, `email`, optional `phone`, `employee_id`, `password`); without a password a temporary one is returned once |
| GET | `/api/admin/staff/{id}` | Yes | admin | Profile, recent shifts, hours this month |
| PUT/PATCH | `/api/admin/staff/{id}` | Yes | admin | Edit name, email, phone, employee ID |
| DELETE | `/api/admin/staff/{id}` | Yes | admin | Soft delete (history kept; restorable) |
| PATCH | `/api/admin/staff/{id}/deactivate` | Yes | admin | Block sign-in, revoke tokens, close open shift |
| PATCH | `/api/admin/staff/{id}/activate` | Yes | admin | Allow sign-in again |
| PATCH | `/api/admin/staff/{id}/restore` | Yes | admin | Restore a soft-deleted account |
| GET | `/api/admin/students` | Yes | admin | Student list, newest first; `?status=`, `?search=` (name, email, student ID), `?standing=banned\|warned\|good` |
| GET | `/api/admin/students/{id}` | Yes | admin | Profile, standing, recent bookings, strikes, no-show count |
| PUT/PATCH | `/api/admin/students/{id}` | Yes | admin | Edit profile fields |
| DELETE | `/api/admin/students/{id}` | Yes | admin | Soft delete |
| PATCH | `/api/admin/students/{id}/deactivate` | Yes | admin | Block sign-in |
| PATCH | `/api/admin/students/{id}/activate` | Yes | admin | Allow sign-in again |
| PATCH | `/api/admin/students/{id}/restore` | Yes | admin | Restore a soft-deleted account |
| POST | `/api/admin/students/{id}/ban` | Yes | admin | Manual ban (`days`, `reason`); future bookings cancelled |
| POST | `/api/admin/students/{id}/unban` | Yes | admin | Lift a ban |
| GET | `/api/admin/settings` | Yes | admin | Booking rules with current values |
| PUT | `/api/admin/settings` | Yes | admin | Change rules: `max_active_bookings`, `max_active_bookings_on_final_warning`, `cancellation_cutoff_minutes`, `book_ahead_days`, `start_time_step_minutes`, `check_in_before_minutes`, `check_in_after_minutes`, `strike_expiry_days`, `strikes_before_ban`, `ban_days`, `reminder_minutes`, `no_show_policy_enabled`. The final-warning limit cannot exceed the normal limit, and the reminder must come before check-in opens. Saved rules apply from that moment: the cache is cleared and the due jobs run straight away, so a newly switched-on no-show policy handles missed check-ins at once |

### Notes (example resource — not counted toward baseline)

| Method | URL | Auth | Role | What it does |
|--------|-----|------|------|--------------|
| GET | `/api/notes` | Yes | any | Your own notes (paginated) |
| POST | `/api/notes` | Yes | any | Create note |
| GET | `/api/notes/{id}` | Yes | owner | One of your notes (403 if not yours) |
| PUT/PATCH | `/api/notes/{id}` | Yes | owner | Update your note (403 if not yours) |
| DELETE | `/api/notes/{id}` | Yes | owner | Delete your note (204; 403 if not yours) |

---

## Scheduled jobs and the no-show policy

Run the scheduler with `php artisan schedule:work` (locally) or a cron entry `* * * * * php artisan schedule:run` (server).

| Command | Every | What it does |
|---------|-------|--------------|
| `laundry:update-statuses` | 10 min | Completes finished bookings and frees machines; a machine with a checked-in booking stays `in_use` until it ends, even after an early check-in (level-up 2) |
| `bookings:detect-no-shows` | minute | Confirmed bookings with no check-in by start + 10 min become `no_show` → strike → warning, final warning, 7-day ban |
| `bookings:send-reminders` | minute | Reminder 30 min before, "check in now", "your laundry is done" |
| `attendance:auto-clock-out` | minute | Closes shifts still open at closing time (22:00; Friday 19:00) and tells the person. Shifts are also closed the moment anyone opens the attendance screen, so nothing stays open past closing even if the scheduler is off |
| `bans:release` | 5 min | Clears expired bans and tells the student |
| `sanctum:prune-expired --hours=24` | day | Deletes expired tokens |

The no-show policy needs students to check in with the QR code on the machine (staff can mark them arrived as a fallback). The setting is **on** by default (`config/laundry.php`, `LAUNDRY_NO_SHOW_POLICY`) now that QR check-in is live, and the seeder also stores it as on (only if an admin has not chosen a value yet). If an admin saved `false` in Settings earlier, switch it on again there; the choice is kept. With it on, a booking that is not checked in within 10 minutes of its start becomes `no_show` and the student gets a warning (then a final warning, then a 7-day ban). An admin can switch it off with `PUT /api/admin/settings {"no_show_policy_enabled": false}`; while it is off, `laundry:update-statuses` keeps completing past bookings.

---

## Level-up features

| # | Feature | Code | Tests |
|---|---------|------|-------|
| 2 | Scheduled Task: auto-complete past bookings & free machines | `app/Console/Commands/UpdateLaundryStatusesCommand.php` | `tests/Feature/UpdateLaundryStatusesCommandTest.php` |

The reports & charts and audit log level-ups (numbers 1 and 3 of the course list) were removed from the application on request on 2026-12-02: the reports screen, the `/api/reports/*` endpoints, the `/api/audit-logs` endpoint, the audit observer and the `audit_logs` table no longer exist.

---

## Tests

```powershell
php artisan test
# Tests:  329 passed (1855 assertions)
```

`tests/Feature/ApiRouteSweepTest.php` calls **every** API route as a guest, a student, a staff member and an admin, and checks that
no route ever answers 500 (also with hostile query strings and garbage request bodies) and that who gets in matches the role column
of the endpoint table below. Every route also has at least one passing success (2xx) test.

Code style:

```powershell
./vendor/bin/pint --test
```

Frontend unit tests and lint:

```powershell
cd frontend
npm test
npm run lint
```

---

## Live URLs

> _To be updated after deployment (CLO 3)._

| Part | URL |
|------|-----|
| API | `https://[your-api-service].onrender.com` |
| Frontend | `https://[your-frontend-site].onrender.com` |

See [`DEPLOYMENT.md`](DEPLOYMENT.md) for the Docker-based Render deployment steps. These URLs are placeholders until deployment is complete.

---

## Demo video

_Link to be added after recording._
