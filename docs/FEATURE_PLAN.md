# AIU Laundry: Full Feature Plan

How the system should work for a college laundry room, seen by the **admin**, **staff** and **students**. Every feature is marked against the current code:

| Mark | Meaning |
| --- | --- |
| ✅ | Already built and tested |
| 🟡 | Partly built; needs more work |
| 🆕 | New, not built yet |

> **Status 2026-11-30:** every phase (1–5) is built in **both the API and the React app**.
> 329 backend tests (all 83 routes, listed in the [README endpoint table](../README.md#api-endpoint-table)) and 56 frontend tests pass,
> and the main flows were checked in a real browser. The no-show policy is **on** by default (an admin can switch it off in Settings);
> print the machines' QR codes from the deployed site so students can check in.
> Not built (optional): email verification, machine downtime report, CSV export, late-pickup strikes.

---

## 0. Course rules every feature must follow

These come from the instructor's starter (README, PRD, DECISIONS, PROMPTS and DEPLOYMENT templates). A feature is not "done" until all of them hold:

| Rule | What it means for each feature |
| --- | --- |
| Business rules enforced **on the server** | Every rule below (hours, holidays, quota, no-show, bans) is checked in Laravel and returns **422** with a clear message. The frontend only *displays* rules; it never enforces them alone. |
| Laravel pattern per resource | Migration + model + factory → Form Requests → API Resource → Policy → `apiResource` controller → **feature tests** (success, validation, authorization) → seeder data |
| Multi-table writes in a transaction | E.g. creating a closure that auto-cancels bookings and notifies students |
| No N+1 queries | `with()` / `load()`; `preventLazyLoading` stays on |
| Cache cleared when its data changes | Analytics (✅) and any new cached settings/hours |
| Docs match code | Update the README endpoint table (method, URL, auth, role, purpose) and add a `PRD.md` changelog row for every change |
| `PROMPTS.md` | One entry per commit, with the exact prompt and what was changed by hand |
| `DECISIONS.md` | Written **by the student, without AI** |
| Small commits | One step = one working change, then commit |
| Frontend in React | Shows 422 field errors next to the inputs |

### Quality gate: marks must never drop

A change is only finished when **every** check below passes. Nothing gets committed with a failing check, and no document may disagree with the code, the seed data or the UI text.

| Check | Command / action |
| --- | --- |
| Backend tests | `php artisan test` (all green; 329 today, incl. the all-routes sweep) |
| Code style | `./vendor/bin/pint --test` |
| Frontend lint, tests, build | `cd frontend && npm run lint && npm test && npm run build` |
| Fresh database works | `php artisan migrate:fresh --seed` |
| Docs updated | README endpoint table + test count, PRD changelog row, this plan's ✅ marks |
| UI text matches data | Hours, closures and prices shown in React come from the API or match the seeder |
| Logged | One `PROMPTS.md` entry per commit |

---

## 1. The big picture

```
                  ┌──────────── ADMIN (seeded, 1+ accounts) ────────────┐
                  │ staff · students · machines · hours · holidays · rules│
                  └──────────────┬──────────────────────┬────────────────┘
                                 │ creates              │ configures
                       ┌─────────▼────────┐    ┌────────▼─────────┐
                       │      STAFF       │    │ MACHINES & HOURS │
                       │ shifts · check-in│◄──►│ washer / dryer   │
                       │ holidays · issues│    │ 08:00 – 22:00    │
                       └─────────┬────────┘    └────────▲─────────┘
                                 │ supervises           │ books
                       ┌─────────▼──────────────────────┴─────────┐
                       │   STUDENTS (self-register)                 │
                       │ see status · book · check in · warnings    │
                       └────────────────────────────────────────────┘
```

**Accounts are created in three different ways:**
- **Admin:** created only by the seeder. There is no public way to become admin.
- **Staff:** created only by an admin.
- **Students:** register themselves.

---

## 2. Opening hours, holidays & booking time rules

### 2.1 Opening hours

| Rule | Status | Detail |
| --- | --- | --- |
| Laundry is open **08:00 – 22:00** | ✅ | Sunday – Thursday, seeded in `operating_hours` |
| Hours can differ per weekday | ✅ | One row per day: `opening_time`, `closing_time`, `is_closed` |
| Staff/admin edit hours | ✅  | The Hours and holidays screen displays and edits weekly hours through `PUT /api/operating-hours/{id}` |
| Students and guests see the real hours | ✅ | The landing page reads the live hours, open/closed status and closures from the API |
| **Weekly Sabbath closure: Friday 19:00 → Saturday 19:00** | ✅ | Seeded as **Friday 08:00–19:00** and **Saturday 19:00–22:00** (no special closure needed for a weekly rule). A cycle must finish by 19:00 on Friday, so a 30-min washer's last start is 18:30. Saturday before 19:00 → 422 *"The laundry opens at 19:00 on Saturday."* Covered by `test_sabbath_closes_friday_19_00_to_saturday_19_00`. |

### 2.2 Wash/dry time and the last booking ✅

The **admin sets the cycle time for each machine** when creating it, together with its type, capacity and price:

| Machine | Type | Capacity | Cycle time | Price | Last start (closes 22:00) |
| --- | --- | --- | --- | --- | --- |
| WM-01 | washer | 12 kg | 30 min | ฿30 | 21:30 |
| WM-03 | washer | 15 kg | 40 min | ฿40 | 21:20 |
| DR-01 | dryer | 10 kg | 45 min | ฿30 | 21:15 |
| DR-03 | dryer | 15 kg | 60 min | ฿40 | 21:00 |

The student chooses **only a start time**, and the server calculates the end time:

> `end_time = start_time + machine.cycle_minutes`. Example: WM-01 (30 min) booked at **09:00** ends at **09:30**.

**The rule: the whole cycle must finish by closing time.** Starting at 22:00 is never allowed, because a 30-minute wash would run until 22:30 while the room is closed.

| Request on WM-01 (30 min) | Result |
| --- | --- |
| 09:00 | ✅ 09:00 → 09:30 |
| 21:30 | ✅ 21:30 → 22:00 |
| 21:45 | ❌ 422 (would end 22:15) |
| 22:00 | ❌ 422: *"The laundry closes at 22:00 on Monday. With a 30-minute cycle, the last start time for WM-01 is 21:30."* |
| 07:30 | ❌ 422: *"The laundry opens at 08:00 on Monday."* |

| Part | Status |
| --- | --- |
| `cycle_minutes` on each machine (required on create, 10–180 in steps of 5, editable) | ✅ migration, Form Requests, `MachineResource`, admin form, tests |
| Server calculates `end_time`; any `end_time` sent by the client is ignored | ✅ `BookingService::createBooking` |
| Cycle must finish by closing; the error names the last start time | ✅ `BookingService::ensureWithinOpeningHours` |
| A cycle may not run past midnight | ✅ |
| Booking form shows the cycle and "Finishes at" instead of a duration picker | ✅ `BookMachinePage` |
| Booking form offers **only valid start times** (skipping taken and closed slots) | ✅ `GET /api/bookings/available-slots` |
| Staff shift covers closing + 15 min, so the last load can be emptied | — (staffing rule, not software; see §13) |

### 2.3 Holidays & special closures

**Who:** staff and admin can add, edit and remove closures. Students and guests can view them.

**Fields of a closure:**

| Field | Example | Status |
| --- | --- | --- |
| Title | "Songkran Holiday" | ✅ (`closure_name`) |
| **Reason** (shown to students) | "University holiday – staff on leave" | ✅ |
| Type | holiday · maintenance · event · emergency | ✅ |
| **From** date + time | 13 Apr 2026 00:00 | ✅ (`start_day`, `start_time`) |
| **To** date + time | 15 Apr 2026 23:59 | ✅ (`end_day`, `end_time`) |
| Repeats every year | ✅/✗ | ✅ (`is_recurring`) |
| Created by | staff/admin name | ✅ (`created_by`) |

**Validation (Form Request):**

| Check | Status |
| --- | --- |
| Times must be real `HH:MM` | ✅ `date_format:H:i` |
| From must be before To, comparing date **and** time | ✅ `StoreSpecialClosureRequest::after()` |
| To must be in the future | ✅ |
| Title max 150 characters; reason max 500 | ✅ |

**What a closure does:**

| Effect | Status |
| --- | --- |
| Blocks new bookings that overlap it (partial days too, e.g. 13:00–17:00 maintenance) | ✅ `BookingService::ensureNotDuringSpecialClosure` |
| Recurring closures block the same dates every year | ✅ |
| Booking error shows **title, reason and from–to**: *"Closed for Songkran Holiday (13 Apr 00:00 – 15 Apr 23:59): University holiday – staff on leave."* | ✅ `SpecialClosure::blockingMessage()` |
| **Existing bookings** inside a new closure are auto-cancelled (`cancelled_by_system`), with the reason, **no strike**, a notification to each student and the next free slot suggested. All of this runs in one transaction. | ✅ |
| Edit a closure (`PUT /api/special-closures/{id}`) | ✅ (plus `POST /api/special-closures/preview`) |
| Shown everywhere students look (see §2.4) | ✅ (`GET /api/facility/status`)  |

### 2.4 How students see "open / closed"

A new endpoint, `GET /api/facility/status?date=YYYY-MM-DD`, returns everything the pages need in one call (✅ built):

```json
{
  "date": "2026-04-13",
  "is_open_now": false,
  "hours": { "opens_at": "08:00", "closes_at": "22:00" },
  "current_closure": {
    "title": "Songkran Holiday",
    "reason": "University holiday – staff on leave",
    "from": "2026-04-13T00:00:00+07:00",
    "to": "2026-04-15T23:59:00+07:00"
  },
  "upcoming_closures": [ ... next 30 days ... ]
}
```

| Where | What the student sees |
| --- | --- |
| **Top banner (every page) while closed** | 🔴 *"Closed now: Songkran Holiday · 13 Apr 00:00 → 15 Apr 23:59 · University holiday – staff on leave"* |
| Banner when a closure is coming within 7 days | ✅ (`upcoming_closures`)  *"Heads-up: closed 13–15 Apr for Songkran Holiday"* |
| Machine board | Every machine shows **"Closed (holiday)"**, overriding its normal status |
| Booking form | Closed dates are greyed out, and blocked times show the reason as a tooltip |
| Landing page | Live hours and the next closures, read from the API |
| Outside hours (e.g. 23:00) | *"Closed: opens tomorrow at 08:00"* |

### 2.5 Staff/admin screen: "Hours & Holidays" ✅

- **Weekly hours table**: 7 rows; edit open/close times or mark a day closed.
- **Closures list**: upcoming, active and past tabs. Each row shows title, type, from → to, reason and created by, with edit and delete actions.
- **Add closure form**: title, type, reason, from date/time, to date/time, repeat yearly.
  - Before saving, it shows: *"3 existing bookings will be cancelled and those students notified. Continue?"*

---

## 3. Authentication & security

### 3.1 Login, logout and tokens (decided: keep Sanctum Bearer tokens)

The app keeps the instructor's starter pattern: **Sanctum Bearer tokens**. Cookie sessions were considered, then rejected. They would need a Vercel → Railway proxy to work across the two sites, which is a deployment risk, and would break the starter's token examples and the existing tests. Tokens are hardened instead:

| Feature | Status | Detail |
| --- | --- | --- |
| Seeded admin account | ✅ | `admin@aiu.edu`. Production seeding should create **only** the admin, with the password taken from an env variable instead of `password`. |
| Login / logout | ✅ | Login returns a token; logout revokes the token used for that request |
| Token expiry | ✅ | `SANCTUM_EXPIRATION=1440` (1 day); expired tokens deleted daily by `sanctum:prune-expired` |
| Rate limits | ✅ | No per-IP limit; login locks an email after 5 failed attempts; authenticated API 120 per minute per user |
| Auto-logout on 401 | ✅ | The React API client clears the token and returns to login |
| "Log out all devices" | ✅ | Revokes every token; also runs automatically after a password change, deactivation or ban |
| Per-email login lock | ✅ | 5 failed attempts → 15-minute lock for that email |
| Generic login error | ✅ | Never reveals whether an email exists |
| Password policy | ✅ | At least 8 characters with letters and numbers (`uncompromised()` left out: it needs an internet lookup on every registration) |
| Force password change | ✅ | Staff created by an admin set their own password at first login |
| Cookie session (Sanctum SPA mode) | ✗ not chosen | See the reason above |

### 3.2 Role-based access control (RBAC)

| Layer | Status | How |
| --- | --- | --- |
| Roles on `users.role` | ✅ | `admin`, `staff`, `student` |
| Policies per model | ✅ | Booking, Machine and Note have policies. Add `UserPolicy`, `SpecialClosurePolicy`, `OperatingHourPolicy`, `AttendancePolicy` and `StrikePolicy`, then move the inline role checks out of the controllers. |
| `role:admin` route middleware | ✅ | A second layer of protection on admin routes |
| `EnsureAccountActive` middleware | ✅ | A deactivated or deleted user gets 403 and is logged out on the next request |
| Role never user-controlled | ✅ | Registration always creates `student` |
| Admin safety | ✅ | An admin cannot deactivate or delete themselves or the last active admin |

### 3.3 Other controls

HTTPS only · CORS limited to the frontend ✅ · security headers on Vercel (HSTS, `X-Frame-Options: DENY`, `X-Content-Type-Options`, CSP) · `APP_DEBUG=false` in production · Form Requests on every write · policies against IDOR · no secrets in responses · secrets only in env variables.

---

## 4. Admin: point of view

### 4.1 Staff management ✅

| Action | Behaviour |
| --- | --- |
| **Add staff** | Name, email, phone, optional employee ID. The admin sets a temporary password or the system generates one; `must_change_password = true`. |
| **Edit staff** | Name, phone, email (unique). Role changes are admin-only. |
| **Deactivate** | Cannot log in, all sessions and tokens are revoked, an open shift is auto-closed. History is kept. |
| **Reactivate** | Can log in again |
| **Soft delete / restore** | Hidden from lists; attendance records still show the name. Never hard-deleted. |
| **List / search / detail** | Filters for active, deactivated and deleted. The detail page shows recent shifts and hours this month. |

### 4.2 Student management ✅

List and search (name, email, student ID) · filters for active, warned and banned · detail page with bookings, no-shows, strikes and ban · **waive a strike** (with reason) · **manual ban/unban** (with reason) · deactivate the account.

### 4.3 Machine management

| Feature | Status | Detail |
| --- | --- | --- |
| Add / edit machine | ✅ | Number (`WM-05`), type, capacity, price |
| Change status | ✅ | `available` · `in_use` · `maintenance` |
| Type: washer / dryer | ✅ | |
| **Cycle time per machine** | ✅ | Set by the admin with kg and price; the booking end time is calculated from it (§2.2) |
| Soft delete | ✅ | |
| Out of service (retired) | ✅ | Hidden from booking, kept for history |
| Maintenance with future bookings | ✅ | Auto-cancel, notify, no strike, suggest the nearest free machine of the same type |

### 4.4 Rules & settings ✅ (admin-only `settings` table)

| Setting | Default |
| --- | --- |
| Opening hours | 08:00 – 22:00 (per day, §2.1) |
| Max active bookings per student | 2 ✅ (currently hard-coded) |
| Cancellation cut-off | 30 min ✅ (currently hard-coded) |
| Book-ahead limit | 7 days |
| Check-in window | 10 min before → 10 min after start |
| Strike expiry | 30 days |
| Strikes before ban | 3 |
| Ban length | 7 → 14 → 30 days |
| Reminder before booking | 30 min |

### 4.5 Reports

Removed on 2026-12-02 at the owner's request: the reports screen, the no-show, busiest-hours and staff-hours reports, and the audit log. The home pages keep their summary numbers (`GET /api/dashboard/summary`).

---

## 5. Staff: point of view

| Feature | Status | Detail |
| --- | --- | --- |
| Clock in / out, current shift, history | ✅  | Clock-in only during opening hours; auto clock-out at closing time |
| **Add / edit / remove holidays & closures** with reason and from–to | ✅ (add, edit, preview, remove, reason)  | §2.3, §2.5 |
| **Edit opening hours** | ✅  | §2.1 |
| **Today's board** | ✅ (`GET /api/staff/today`)  | Bookings per machine: upcoming, waiting for check-in, in use, done, no-show |
| Mark arrived / mark no-show / undo | ✅  | §7 |
| Walk-in usage | ✅  | Record a student using a free machine without a booking |
| Change machine status | ✅ | |
| Report a machine issue | ✅  | Machine, problem, severity → admin |
| Cannot | ✅ | Manage staff, change rules/settings, delete machines |

---

## 6. Student: point of view

| Feature | Status | Detail |
| --- | --- | --- |
| Register self | ✅ | no phone number at sign-up; any email is accepted so graders can register (decided). The student adds their student ID, room and phone on the Account page |
| Email verification | 🆕 (optional) | |
| Login / logout | ✅ | |
| **See open/closed status, hours and holidays with reason** | ✅  | §2.4 |
| Machine availability board | ✅ (`GET /api/machines/availability`)  | See §8 |
| **Book: pick a machine and a start time; the end is calculated from the machine's cycle** | ✅ | A list of only valid start times: ✅ `GET /api/bookings/available-slots` |
| Booking confirmation + reference | ✅ | |
| Reminder 30 min before | ✅  | |
| Check in (QR on machine, or staff) | ✅  | §7 |
| Cancel (≥ 30 min before) | ✅ | |
| "Your laundry is done" | ✅  | Sent at the booking's end time |
| My bookings incl. a no-show tab | ✅ (status `no_show`)  | |
| My standing (strikes, ban end date) | ✅ (`GET /api/me/standing`)  | |
| Appeal a strike | ✅  | |
| Notification centre | ✅  | |
| Profile & change password | ✅ (`PUT /api/user/profile` for the student ID, room and phone, `PUT /api/user/password`)  | |
| Waitlist | ✅  | |

---

## 7. No-show policy (warning → final warning → ban)

### 7.1 Check-in: QR code first, staff as the fallback (decided)

A booking can only be judged "missed" if the system knows who arrived. Students therefore **check in**, using one of two ways:

| Method | Who | How it works |
| --- | --- | --- |
| **1. QR code on the machine** (primary) | Student | Each machine carries a printed QR code. The student scans it with their phone; the app opens `/check-in?machine=WM-03&token=…` and calls the API. The server checks that the student has a `confirmed` booking **on that machine**, that the check-in window is open, and that the token matches the machine. The booking then becomes `in_progress` with `checked_in_at` and `check_in_method = qr`. |
| **2. Staff "Mark arrived"** (fallback) | Staff / admin | Used when the student's phone is dead, the QR code is damaged, or the scan fails. On the staff "Today's board", staff press **Mark arrived** on the booking. It records `check_in_method = staff` and `checked_in_by = staff id`, and is audited. |

**Rules for both methods:**
- **Check-in window: 10 min before → 10 min after the start.** It is short because cycles are 30–60 min; a later start would run into the next booking or past closing.
- A student can only check in to **their own** booking, on **the machine they booked**. Scanning WM-02's code for a WM-03 booking → 422 *"This booking is for WM-03."*
- **Too early** → 422 *"Check-in opens at 09:50."* **Too late** → 422 *"The check-in window closed at 10:10."* After the window, only staff can still mark the student as arrived, and only on the same day.
- Checking in sets the machine to `in_use`. The existing `laundry:update-statuses` job sets it back to `available` after the end time ✅.

**QR security:**
- Each machine has a secret `qr_token` (a random 32-character string), so knowing the URL pattern alone isn't enough.
- An admin can **regenerate** a machine's token (e.g. if a photo of the code circulates). The old printed code stops working, and the admin prints the new one from the "Manage Machines" page.
- A static code can still be photographed and used from the dorm. That is accepted as a known limitation: staff spot-checks and staff "undo check-in" cover it. A rotating code on a tablet would fix it fully, but is out of scope.

### 7.2 Booking life-cycle

```
                 check in (QR / staff)            end time passes
  confirmed ───────────────────────────► in_progress ──────────────► completed
     │  │
     │  └── no check-in by start + 10 min ─► no_show  (slot released, strike added)
     │
     ├── student cancels ≥ 30 min before ──► cancelled (no strike)
     └── holiday / maintenance added ──────► cancelled_by_system (no strike, reason shown)
```

The scheduled job `bookings:detect-no-shows` runs every minute. For each booking that has passed its window without a check-in, inside a transaction, it:

1. Sets the booking to `no_show` and frees the machine.
2. Adds a strike.
3. Applies the strike ladder below.
4. Notifies the student.

### 7.3 The strike ladder: rolling 30 days (decided)

| Strike | What happens | Notification |
| --- | --- | --- |
| **1st** | Warning | "⚠️ Warning 1/3: You missed your booking on WM-03 at 10:00. Cancel at least 30 minutes ahead if you can't come." |
| **2nd** | **Final warning**; the active-booking limit drops from 2 to **1** until the strike expires | "⚠️ Final warning 2/3: One more missed booking suspends booking for 7 days." |
| **3rd** | **Ban 7 days**; future bookings are auto-cancelled. The student can log in and view but cannot book. | "⛔ Booking suspended until 4 Dec 2026 (3 missed bookings in 30 days)." |
| After the ban | Strikes reset; normal limits return | "✅ Booking access restored." |
| Repeat ban (same semester) | 14 days, then 30 days *(to confirm; default is a flat 7 days)* | |

**Fairness:**
- **No strike** if the booking was cancelled by the system (holiday or maintenance) or the machine was reported broken.
- Staff/admin can **waive** a strike (reason required).
- **One appeal per strike** within 48 h.
- **Rolling 30 days:** a strike counts while `created_at > now() - 30 days` (`expires_at = created_at + 30 days`). A strike from 1 Nov no longer counts on 1 Dec.
- A ban is stored as `banned_until`, so no job is needed to lift it.
- Booking while banned returns **422**: *"Booking is suspended until 4 Dec 2026."*

### 7.4 Late pickup (optional)

Clothes left after `end + 15 min` → staff mark "late pickup". The first time is a reminder; the second is a strike.

---

## 8. Machine availability board

| Machine | Badge | Extra |
| --- | --- | --- |
| WM-01 | 🟢 Available now | Next booking 14:00 |
| WM-02 | 🔵 In use | Free at 11:30 |
| WM-03 | 🟡 Reserved soon | Booked at 11:00 (in 12 min) |
| WM-04 | 🔴 Maintenance | Back tomorrow |
| *all* | ⚫ **Closed (holiday)** | *Songkran Holiday · until 15 Apr 23:59 · reason* |
| *all, after 22:00* | ⚫ **Closed** | Opens 08:00 |

- **Day timeline**: one row per machine, one column per cycle-length slot from 08:00 to closing. Free slots are clickable. Closed periods are shaded with their reason.
- **"Next free washer/dryer"**: one click to the earliest valid slot of that type.
- **Freed slots** (cancel or no-show): shown as free on the next refresh (every 30 s), and the waitlist is notified.

---

## 9. Notifications ✅ (database + email)

| Event | To |
| --- | --- |
| Booking confirmed · reminder 30 min before · check-in open · laundry done | Student |
| **Booking cancelled because of a holiday/closure** (with reason, from–to and a suggested new slot) | Student |
| Booking cancelled because of maintenance | Student |
| No-show strike 1 / 2 · ban · ban lifted · appeal result | Student |
| **New closure added** (if it affects the student's upcoming bookings, or all students for full-day holidays) | Students |
| Appeal submitted · machine issue reported | Admin |
| Staff account created · password changed · deactivated | Staff |

---

## 10. Data model changes

| Table | Change | Status |
| --- | --- | --- |
| `operating_hours` | Seed 08:00–22:00; Sabbath: Fri 08:00–19:00, Sat 19:00–22:00 | ✅ |
| `special_closures` | Add `reason` (text), `type`, `created_by`; validate times | ✅ |
| `machines` | `cycle_minutes` | ✅ |
| `users` | `is_active`, `deleted_at`, `phone`, `student_id`, `dorm_room`, `employee_id`, `must_change_password`, `banned_until`, `ban_reason` | ✅ |
| `bookings` | `checked_in_at`, `check_in_method` (`qr`/`staff`), `checked_in_by`, `no_show_at`, `cancelled_by` (user/system); statuses `no_show`, `cancelled_by_system` | ✅ |
| `strikes` | `user_id, booking_id, reason, issued_by, expires_at` (= created + 30 days), `waived_at, waived_by, waive_reason` | ✅ |
| `strike_appeals` | `strike_id, message, status, reviewed_by, reviewed_at` | ✅ |
| `notifications` | Laravel standard table | ✅ |
| `settings` | `key, value` | ✅ |
| `machine_issues` | `machine_id, reported_by, description, severity, status, resolved_by, resolved_at` | ✅ |
| `machines` | `qr_token` (secret, regenerable), status `out_of_service` | ✅ |

---

## 11. API endpoints

**Existing (✅):** auth · machines CRUD · bookings CRUD + cancel + machine schedule · attendance · `GET/PUT operating-hours` · `GET/POST/DELETE special-closures` · analytics · audit log.

**Added 2026-11-28 (✅ built):**

| Method | URL | Role | Purpose |
| --- | --- | --- | --- |
| GET | `/api/facility/status?date=` | guest | Open/closed now, hours, current closure (title, reason, from–to), upcoming closures |
| PUT | `/api/special-closures/{id}` | staff, admin | Edit a closure |
| GET | `/api/special-closures/{id}/affected-bookings` | staff, admin | Preview bookings that would be cancelled |
| GET | `/api/bookings/available-slots?machine_id=&date=` | any | Valid start times (hours, cycle, closures and taken slots applied) |
| POST | `/api/logout-all` · PUT `/api/user/password` | any | Sessions / password |
| GET/POST/GET/PUT/DELETE | `/api/admin/staff[/{user}]` | admin | Staff CRUD (soft delete) |
| PATCH | `/api/admin/staff/{user}/deactivate` · `/activate` · `/restore` | admin | Account state |
| GET | `/api/admin/students[/{user}]` · POST `/ban` · `/unban` | admin | Students & bans |
| GET | `/api/me/standing` | student | Strikes & ban |
| POST | `/api/check-in` (body: `machine_number`, `token`) | student | QR check-in to their booking on that machine |
| POST | `/api/bookings/{id}/mark-arrived` · `/undo-check-in` | staff, admin | Fallback check-in and correction  |
| POST | `/api/machines/{id}/qr-token` | admin | Regenerate a machine's QR secret; returns the new code to print |
| PATCH | `/api/bookings/{id}/no-show` · `/undo-no-show` | staff, admin | Override |
| PATCH | `/api/strikes/{id}/waive` · POST `/appeal` · PATCH `/api/appeals/{id}` | staff/admin · student · admin | Strikes |
| GET | `/api/machines/availability?date=&type=` | any | Live board + timeline |
| POST | `/api/machines/{id}/issues` · GET/PATCH `/api/machine-issues` | staff · admin | Issues |
| POST | `/api/walk-ins` | staff | Walk-in usage |
| GET/PATCH | `/api/notifications` · `/{id}/read` · `/read-all` | any | Notification centre |
| GET/PUT | `/api/admin/settings` | admin | Rules |

---

## 12. Scheduled jobs

| Command | Frequency | Status |
| --- | --- | --- |
| `laundry:update-statuses` | every 10 min | ✅ |
| `sanctum:prune-expired` | daily | ✅ |
| `bookings:detect-no-shows` | every minute | ✅ |
| `bookings:send-reminders` (30 min before, laundry done) | every minute | ✅ |
| `attendance:auto-clock-out` (open shifts end at closing time) | every minute | ✅ |
| `closures:notify-upcoming` (heads-up 1 day before a holiday) | daily 18:00 | ✗ dropped: affected students are notified when the closure is saved; everyone else sees the banner (§15 item 4) |

---

## 13. Edge cases

**Hours and holidays**
- **A booking at 21:30 with a late check-in at 21:40** → the wash still ends at the booked 22:00 slot end; the staff shift must cover until 22:15 to empty the last loads.
- **A request to start at 22:00 or later** → 422; the time picker never offers it.
- **A holiday added after students have booked** → those bookings are auto-cancelled with the reason, with no strike and a notification. The staff member sees the count before confirming.
- **A partial-day closure (13:00–17:00)** → only slots overlapping that window are blocked; morning and evening slots stay bookable.
- **A holiday removed or shortened** → slots become bookable again. Cancelled bookings are **not** restored automatically; students are notified that they can rebook.
- **A closure spanning midnight or several days** → compare full date-times, not dates alone.
- **Opening hours changed (e.g. close at 20:00)** → existing bookings ending after 20:00 are treated like a closure: auto-cancel, notify, no strike.
- **Timezone** → every rule uses `Asia/Bangkok` ✅.

**Bookings and no-shows**
- **A machine breaks during a booking** → system cancel, no strike, suggest an alternative.
- **Two students try the same slot at once** → transaction + row lock + unique index ✅.
- **A ban starts while the student has future bookings** → they are auto-cancelled; a booking already in progress is kept.
- **The no-show job runs late** → it judges each booking by its own times, not by "now".
- **A wrongly marked no-show** → staff undo removes the strike and recalculates the ban.
- **A student scans the wrong machine's QR** → 422 naming the booked machine; nothing changes.
- **A phone dies or the QR is damaged** → staff "Mark arrived" within the window (or the same day).
- **A QR photo is shared** → admin regenerates the token; staff can undo a suspicious check-in.
- **Friday 18:45 booking on a 30-min machine** → 422, because it would run into the Sabbath (ends 19:15).

**Accounts**
- **A staff member deactivated mid-shift** → the shift is auto-closed.
- **A student deleted** → soft delete; history stays.

---

## 14. Build order

| Phase | Scope | Why |
| --- | --- | --- |
| **1. Hours & holidays** | API ✅ (hours 08:00–22:00, Sabbath, per-machine cycle, closure reason/type/creator, edit + preview, time validation, error with reason and times, auto-cancel affected bookings, hours-change auto-cancel, `/facility/status`, `/bookings/available-slots`, 15-minute steps, 7-day window). Screens ✅ | Closest to what already exists; fixes the landing-page/data mismatch |
| **2. Accounts & security** | API ✅ (admin-only production seed, staff and student management, deactivate/soft delete/restore, `EnsureAccountActive`, `EnsurePasswordChanged`, `role` middleware, password change, logout all devices, per-email login lock, new policies). Screens ✅ | Who may do what |
| **3. Check-in & no-show** | API ✅ (QR check-in + staff "Mark arrived", undo, `qr_token` + regenerate, `no_show`, detection job, strikes over 30 days, final-warning limit, 7-day ban, waivers, appeals, standing). Screens ✅ | The fairness core |
| **4. Notifications** | API ✅ (17 notification types in the database, email for important ones, reminders, check-in prompt, laundry finished, read / read-all). Screens ✅ | Students must actually see warnings and closures |
| **5. Operations & extras** | API ✅ (live board, maintenance auto-cancel with suggested slot, issues, walk-ins, settings, appeals, waitlist, no-show handling). Screens ✅ | Nice to have |

**Each phase ships with:**
- migrations, Form Requests, Resources, policies and **feature tests**
- seeder data and the React pages
- an updated **README endpoint table**, a **PRD changelog row** and **PROMPTS.md entries** (one per commit)

---

## 15. Decisions to confirm

1. ~~**Cycle lengths**~~ → decided: each machine has its own cycle time, set by the admin ✅
2. ~~**Start-time step**~~ → chosen: **15-minute steps** (fits every cycle length and leaves a short unload gap)
3. ~~**Sabbath**~~ → decided: closed Friday 19:00 → Saturday 19:00 ✅ (seeded and tested)
4. ~~**Holiday announcements**~~ → chosen: notify **affected** students; everyone sees the site banner; no mass email
5. ~~**Check-in method**~~ → decided: QR code on each machine, with staff "Mark arrived" as the fallback (§7.1)
6. ~~**Strike window**~~ → decided: rolling 30 days. Ban length chosen: a **flat 7 days** (admins can still ban manually for repeat offenders)
7. ~~**Banned students**~~ → chosen: can log in and view their bookings, strikes and ban end date, but cannot book
8. ~~**Registration**~~ → chosen: **any email** (graders must be able to register); student ID optional
9. ~~**Login**~~ → chosen: **keep Sanctum Bearer tokens** (the instructor's starter pattern), hardened with expiry, rate limits and revocation
10. ~~**Deadline scope**~~ → chosen: phases 1–3 **must**, phase 4 in-app only **should**, phase 5 **could**

Items 2, 4 and 6–10 were chosen by the assistant to follow the instructor's starter and keep the app easy to grade; the full reasoning is in [`system-spec.yml`](system-spec.yml) under `decisions`.
