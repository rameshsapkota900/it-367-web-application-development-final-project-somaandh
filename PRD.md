# PRD: AIU Laundry Management System

**Student:** Su Man  
**Version:** 1.0, November 18, 2026  
**Due:** Day 3 of Week 1  
**Repository:** https://github.com/Asia-Pacific-International-university/it-367-web-application-development-final-project-somaandh  
**Figma Design & ERD:** https://www.figma.com/design/fBkWS8MtNZSuDcPcsXSw2l/Untitled?node-id=0-1&t=xiJUQk7ioGqkhSYn-1  

---

## 1. Problem and users

At Asia-Pacific International University (AIU), residential dorm students frequently experience long waiting times, congestion, and machine downtime when doing their weekly laundry. Students often carry heavy laundry hampers to the laundry rooms only to discover all washing and drying machines are occupied or out of service, with no way to reserve a time slot or know when a machine will become free. Concurrently, laundry room staff and student workers lack a centralized system to manage machine maintenance, monitor operational hours, record staff shift attendance, and track machine assignments. 

The **AIU Laundry Management System** solves this by providing:
1. A real-time reservation and machine availability tracking platform for AIU residential students.
2. A streamlined management and scheduling portal for university laundry staff and student workers.

---

## 2. User roles

| Role | Who they are | What they can do | What they cannot do |
| --- | --- | --- | --- |
| **Student** (`student`) | Registered AIU residential students living in campus dormitories | View real-time machine availability; view operating hours and closures; book available washer/dryer time slots; view their own active, past, and cancelled bookings; cancel their own booking before the cancellation cutoff | Cannot create/edit/delete machines; cannot modify operating hours or closures; cannot view or cancel other students' bookings; cannot manage staff assignments or view attendance logs |
| **Staff** (`staff`) | Laundry room student attendants and work-study shift workers | View today's bookings; update machine statuses (`available`, `in_use`, `maintenance`; not machine details and not `out_of_service`); record shift attendance (clock in / clock out, only during opening hours; an open shift is closed automatically at closing time) | Cannot create, edit details of or delete machines; can edit opening hours and holidays; cannot see the admin overview numbers |
| **Admin** (`admin`) | AIU dormitory supervisors and campus facility managers | Full administrative access: add, edit, and soft-delete machines; configure operating hours and special closures; inspect all staff attendance logs | Cannot book laundry slots under student quota limits |

---

## 3. User stories

| # | As a... | I want to... | So that... | Priority |
| --- | --- | --- | --- | --- |
| **US1** | Student | Register with my student email and log in | I can securely access the laundry booking system | **Must** |
| **US2** | Student | View real-time status of all washing and drying machines (available, in use, maintenance) | I don't waste time walking to the laundry room when machines are full | **Must** |
| **US3** | Student | Filter machines by type (Washer / Dryer) and availability status | I can quickly locate an available machine that fits my laundry needs | **Must** |
| **US4** | Student | Book a specific machine for a date and time slot | I have a guaranteed slot reserved for my laundry | **Must** |
| **US5** | Student | View my upcoming and past bookings on my dashboard | I can track my scheduled laundry times and access my booking ticket | **Must** |
| **US6** | Student | Cancel an upcoming booking at least 30 minutes before the start time | I can free up the machine for other students if my schedule changes | **Must** |
| **US7** | Staff | Toggle machine operational status between `available`, `in_use`, and `maintenance` | Students are instantly informed when a machine breaks down or undergoes repairs | **Must** |
| **US9** | Staff | Clock in and clock out for shifts | My working hours are recorded accurately in the attendance log | **Should** |
| **US10** | Student | View current laundry operating hours and scheduled campus closures | I avoid booking or visiting during closed hours or special holidays | **Should** |
| **US11** | Staff | View aggregated dashboard metrics (total machines, daily utilization rate, booking counts) | I can assess facility load and schedule maintenance during quiet periods | **Could** |

### Acceptance criteria

- **US1 (Authentication):**
  - *Given* a student with valid registration details, *when* submitting `POST /api/register` or `POST /api/login`, *then* the API returns `200/201` with a Bearer Sanctum token and user profile.
  - *Given* invalid credentials, *when* submitting `POST /api/login`, *then* the API returns `422 Unprocessable Entity` with field error messages.

- **US2 & US3 (Machine Availability & Filters):**
  - *Given* an authenticated user, *when* querying `GET /api/machines?machine_type=washer&status=available`, *then* the API returns a paginated list of matching machines eager-loading any active assignments without N+1 queries.

- **US4 (Machine Booking):**
  - *Given* an available machine and an open time slot within operating hours, *when* a student submits `POST /api/bookings`, *then* a new booking is created with status `confirmed`, returning `201 Created`.
  - *Given* a machine that is already reserved for that exact date and overlapping time, *when* a student attempts to book, *then* the API rejects the request with `422 Unprocessable Entity` ("This machine is already booked for the selected time slot.").

- **US5 (View Student Bookings):**
  - *Given* an authenticated student, *when* querying `GET /api/bookings`, *then* only bookings belonging to that student are returned.

- **US6 (Cancel Booking):**
  - *Given* a booking starting in more than 30 minutes, *when* the student submits `PATCH /api/bookings/{id}` with `status=cancelled`, *then* the booking status is updated to `cancelled` with `200 OK`.
  - *Given* a booking scheduled to start in less than 30 minutes, *when* cancellation is attempted, *then* the API returns `422 Unprocessable Entity` ("Bookings cannot be cancelled less than 30 minutes before the scheduled time slot.").

- **US7 (Staff Machine Status Management):**
  - *Given* a user with the `staff` role, *when* sending `PATCH /api/machines/{id}` with `status=maintenance`, *then* the machine status is updated and future bookings during maintenance are prevented.
  - *Given* a user with the `student` role, *when* attempting `PATCH /api/machines/{id}`, *then* the API returns `403 Forbidden`.

---

## 4. Business rules

| # | Rule | Where it applies | What happens when it is broken |
| --- | --- | --- | --- |
| **BR1** | **No Double Booking & Maintenance Conflict Prevention:** A machine can only have one active booking for any given date and overlapping time slot. Furthermore, machines with status `maintenance` cannot be booked. | `BookingService::createBooking`, `StoreBookingRequest` | The request is rejected with `422 Unprocessable Entity` and the message *"This machine is already reserved for the selected time slot."* (overlap) or *"This machine is currently under maintenance and cannot be booked."* (maintenance). Wrapped in a database transaction with a row lock, backed by a PostgreSQL partial unique index on `[machine_id, booking_date, start_time]` for active (`confirmed`, `in_progress`) bookings, so a cancelled slot can be booked again. |
| **BR2** | **Student Active Quota & Cancellation Cutoff:** A student may hold a maximum of **2 active/upcoming bookings** at any one time. In addition, an existing booking can only be cancelled at least **30 minutes** prior to the slot's `start_time`. | `BookingService::validateQuota`, `BookingService::cancelBooking` (after `BookingPolicy::cancel` checks ownership) | If a student exceeds 2 active bookings: returns `422 Unprocessable Entity` (*"You have reached the maximum allowed limit of 2 active bookings."*). If cancellation is attempted within 30 minutes of start time: returns `422 Unprocessable Entity` (*"Bookings cannot be cancelled less than 30 minutes before the scheduled time slot."*). Cancelling someone else's booking returns `403`. |
| **BR3** | **Opening Hours, Sabbath & Closures:** The laundry is open 08:00–22:00 (Friday until 19:00, Saturday from 19:00). A booking lasts exactly one cycle of the machine (`end = start + cycle_minutes`) and the whole cycle must finish by closing time. Start times are on 15-minute steps, at most 7 days ahead. No booking may overlap a holiday/closure. Adding a closure or shortening the hours cancels the upcoming bookings it affects (no strike; the student is notified with the reason and the next free slot). | `ScheduleService::slotProblem`, `BookingService::createBooking`, `ClosureService` | `422` with e.g. *"The laundry closes at 22:00 on Monday. With a 30-minute cycle, the last start time for WM-01 is 21:30."* or *"The laundry room is closed for Electrical Maintenance (1 Dec 2026 13:00 – 1 Dec 2026 17:00): Power cut in the dormitory"*. |
| **BR4** | **No-Show Policy:** A student checks in with the QR code on the machine (staff "Mark arrived" is the fallback) from 10 minutes before to 10 minutes after the start. A confirmed booking with no check-in becomes a `no_show` and gives a strike. Strikes count for a rolling 30 days: 1st = warning, 2nd = final warning (only 1 active booking), 3rd = 7-day booking ban (future bookings cancelled, strikes reset). No strike when the machine was reported broken or the system cancelled the booking. Staff can waive a strike (only the ban that is running can be lifted by it); a student may appeal once within 48 hours. A booking is marked a no-show only after the check-in window closes, a no-show older than 24 hours (after a scheduler outage) is recorded without a strike, and closing a student account cancels their future bookings with no strike. The policy is switched on by an admin setting once the check-in screen is live. | `CheckInService`, `StrikeService`, `bookings:detect-no-shows` | Booking while banned: `422` *"Booking is suspended until 4 Dec 2026 10:00."*; over the final-warning limit: `422` *"While you are on a final warning you may hold only 1 active booking."*; wrong machine at check-in: `422` *"This booking is for WM-03."* |

---

## 5. Data model

The database schema consists of the **12 domain models** below (plus the starter `Note` example and Laravel's `notifications` table) with one-to-many relationships.

| Model | Main fields | Relationships |
| --- | --- | --- |
| **User** | `id`, `name`, `email`, `password`, `role` (`student`, `staff`, `admin`), `phone`, `student_id`, `dorm_room`, `employee_id`, `is_active`, `must_change_password`, `banned_until`, `ban_reason`, `deleted_at` (SoftDeletes), `timestamps` | Has many `Bookings`, `AttendanceRecords`, `Strikes`, `WaitlistEntries`; belongs to many `Machines` via `StaffMachineAssignment` |
| **Machine** | `id`, `machine_number` (UK), `machine_type` (`washer`, `dryer`), `capacity_kg`, `price`, `cycle_minutes` (wash/dry time of one cycle), `status` (`available`, `in_use`, `maintenance`, `out_of_service`), `qr_token` (secret in the check-in QR code), `deleted_at` (SoftDeletes), `timestamps` | Has many `Bookings`; belongs to many `Users` via `StaffMachineAssignment` |
| **Booking** | `id`, `student_id` (FK), `machine_id` (FK), `booking_date`, `start_time`, `end_time`, `status` (`confirmed`, `in_progress`, `completed`, `cancelled`, `cancelled_by_system`, `no_show`), `cancellation_reason`, `checked_in_at`, `check_in_method` (`qr`/`staff`), `checked_in_by`, `no_show_at`, `cancelled_by`, `is_walk_in`, `timestamps` | Belongs to `User` (`student_id`); belongs to `Machine` (`machine_id`) |
| **AttendanceRecord** | `id`, `staff_id` (FK), `clock_in`, `clock_out`, `duration_seconds`, `created_at` | Belongs to `User` (`staff_id`); API hours are derived from exact stored seconds |
| **OperatingHour** | `id`, `day_of_week`, `opening_time`, `closing_time`, `is_closed` | Standalone lookup table for schedule validation |
| **SpecialClosure** | `id`, `closure_name`, `reason` (shown to students), `type` (`holiday`, `maintenance`, `event`, `emergency`), `start_day`, `start_time`, `end_day`, `end_time`, `is_recurring`, `created_by` (FK) | Belongs to `User` (creator); blocks bookings in its window |
| **Strike** | `id`, `user_id` (FK), `booking_id` (FK), `reason`, `issued_by`, `expires_at` (+30 days), `reset_at`, `waived_at`, `waived_by`, `waive_reason` | Belongs to `User` and `Booking`; has one `StrikeAppeal` |
| **StrikeAppeal** | `id`, `strike_id` (FK, unique), `user_id` (FK), `message`, `status` (`pending`, `approved`, `rejected`), `review_note`, `reviewed_by`, `reviewed_at` | Belongs to `Strike` and `User` |
| **MachineIssue** | `id`, `machine_id` (FK), `reported_by`, `description`, `severity`, `status` (`open`, `in_progress`, `resolved`), `resolution_note`, `resolved_by`, `resolved_at` | Belongs to `Machine` and `User` |
| **WaitlistEntry** | `id`, `user_id` (FK), `machine_type`, `booking_date`, `notified_at` | Belongs to `User` |
| **Setting** | `key` (PK), `value` (JSON) | Admin-editable booking rules; defaults in `config/laundry.php` |

![ERD](docs/erd.png)

**Architecture:**

![Architecture Diagram](docs/architecture-render.svg)

The application follows a decoupled three-tier cloud architecture operating strictly over HTTPS:

1. **Frontend Tier (Client SPA):**
   - **Framework:** React 19 Single Page Application initialized with Vite and Tailwind CSS.
   - **Hosting Provider:** **Render Static Site** (public URL to be added after deployment).
   - **Justification & Configuration:** Deployed as a static SPA with HTTPS. Communicates with the backend exclusively via JSON HTTP requests using `VITE_API_BASE_URL`.

2. **Backend API Tier (RESTful API):**
   - **Framework:** Laravel 12 REST API serving JSON responses only (no Blade views for app features).
   - **Hosting Provider:** **Render Docker Web Service** (public URL to be added after deployment).
   - **Justification & Configuration:** Built from the repository Dockerfile using PHP 8.4 and Apache. Runs in production mode (`APP_ENV=production`, `APP_DEBUG=false`), with CORS restricted to the Render frontend origin, Sanctum token rate limiting, and cached analytics.

3. **Database Tier (Persistent Storage):**
   - **Engine:** PostgreSQL.
   - **Hosting Provider:** **Aiven PostgreSQL**.
   - **Justification & Configuration:** Managed PostgreSQL database accessed by the Render API using TLS (`sslmode=require`). Its connection URL is stored only as a Render environment secret (`DB_URL`); it is not included in source files or the Docker image.

---

## 6. API plan

| Method | URL | Role | Purpose |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Guest | Student registration (new accounts are always `student`), returns Sanctum token |
| `POST` | `/api/login` | Guest | Authenticate user credentials, returns Sanctum token |
| `POST` | `/api/logout` | Authenticated | Revoke current Sanctum token |
| `GET` | `/api/user` | Authenticated | Retrieve current user profile and role |
| `GET` | `/api/machines` | Authenticated | List all machines with search (`?search=`), filters (`?machine_type=`/`?type=`, `?status=`), sorting, and pagination |
| `POST` | `/api/machines` | Admin | Create a new machine (type, capacity in kg, price, cycle time in minutes) |
| `GET` | `/api/machines/{machine}` | Authenticated | Get specific machine details |
| `PUT/PATCH` | `/api/machines/{machine}` | Staff, Admin | Update machine details or operational status |
| `DELETE` | `/api/machines/{machine}` | Admin | Soft delete a machine |
| `GET` | `/api/machines/{machine}/bookings` | Authenticated | **Nested endpoint:** schedule slots for a machine (students see times only; staff/admin also see who booked) |
| `GET` | `/api/bookings` | Authenticated | List bookings (students get own; staff/admin get all) with search, filters & pagination |
| `POST` | `/api/bookings` | Authenticated | Create a new booking from a start time; the end time is start + the machine's `cycle_minutes` (enforces BR1 and BR2 in `BookingService`); staff/admin may book for a `student_id` |
| `GET` | `/api/bookings/{booking}` | Owner, Staff, Admin | View a specific booking (`BookingPolicy::view`) |
| `PUT/PATCH` | `/api/bookings/{booking}` | Staff, Admin | Update booking status |
| `DELETE` | `/api/bookings/{booking}` | Admin | Delete a booking record |
| `PATCH` | `/api/bookings/{booking}/cancel` | Owner, Staff, Admin | Cancel booking (enforces BR2 30-minute cutoff) |
| `GET` | `/api/attendance` | Staff, Admin | View attendance records (staff see their own; an admin reviews all staff shifts) |
| `GET` | `/api/attendance/current` | Staff | Current open shift for the caller |
| `POST` | `/api/attendance/clock-in` | Staff | Clock in for a shift: only while the laundry is open (08:00-22:00 by default), not twice |
| `POST` | `/api/attendance/clock-out` | Staff | Clock out (recorded no later than closing time) and calculate `total_hours` |
| `GET` | `/api/operating-hours` | Guest | Get weekly laundry facility hours (public, shown on landing page) |
| `PUT` | `/api/operating-hours/{id}` | Staff, Admin | Update operating hours |
| `GET` | `/api/special-closures` | Guest | View holiday closures (public) |
| `POST` | `/api/special-closures` | Staff, Admin | Add a special closure period |
| `DELETE` | `/api/special-closures/{id}` | Staff, Admin | Remove a special closure |
| `GET` | `/api/dashboard/summary` | Staff, Admin | The numbers on the home pages (booking counts, revenue, machine utilisation), cached 5 minutes |
| `POST` | `/api/logout-all` · `PUT /api/user/password` | Authenticated | Sign out everywhere; change own password |
| `GET` | `/api/facility/status` · `/api/bookings/available-slots` · `/api/machines/availability` | Guest / Authenticated | Open-now status with the current closure's reason; valid 15-minute start times; live machine board |
| `POST/PUT/GET` | `/api/special-closures/preview` · `/{id}` · `/{id}/affected-bookings` | Staff, Admin | Preview, edit and inspect closures |
| `POST` | `/api/check-in` · `/api/bookings/{id}/mark-arrived` · `/undo-check-in` | Student / Staff, Admin | QR check-in with staff fallback |
| `PATCH` | `/api/bookings/{id}/no-show` · `/undo-no-show` | Staff, Admin | Mark or undo a no-show |
| `GET/PATCH/POST` | `/api/me/standing` · `/api/strikes` · `/api/strikes/{id}/waive` · `/api/strikes/{id}/appeal` · `/api/appeals` | Student / Staff / Admin | Strikes, waivers and appeals |
| `POST/GET/DELETE` | `/api/walk-ins` · `/api/waitlist` | Staff / Student | Walk-in usage; slot waitlist |
| `POST/GET/PATCH` | `/api/machines/{id}/issues` · `/api/machine-issues` · `/api/machines/{id}/qr-token` | Staff, Admin / Admin | Machine issue reports; regenerate QR secret |
| `GET/PATCH/POST` | `/api/notifications` · `/{id}/read` · `/read-all` | Authenticated | In-app notifications |
| `GET` | `/api/staff/today` | Staff, Admin | The daily board |
| `*` | `/api/admin/staff` · `/api/admin/students` · `/api/admin/settings` | Admin | Account management (add, edit, deactivate, soft delete, restore, ban) and booking rules |

The complete list of all 83 endpoints with roles and parameters is in [`README.md`](README.md#api-endpoint-table).

---

## 7. Frontend plan

**Framework:** React 19 with Vite and Tailwind CSS.
**Why:** React provides declarative state management for interactive booking workflows (date pickers, slot grids, and live status badges), while Tailwind CSS keeps one consistent white/grey design system across every page.

**Screens:**
1. **Landing page:** live open/closed status, this week's hours and closures, how booking works, rules. Sign in and register open as dialogs over it.
2. **Student:** home (upcoming bookings, standing, waitlist), live machine board, booking with free start times, confirmation, my bookings, QR check-in, missed bookings and appeals.
3. **Staff:** today board (arrivals, no-shows, walk-ins, shift), bookings, attendance, machine issues, hours and holidays, strikes.
4. **Admin:** overview, machines (with QR codes), staff and student accounts, appeals, settings.
5. **Shared:** account and password, notifications. Every form shows the API's field errors.

---

## 8. Level-up features

| Feature | Points | How it fits my app |
| --- | --- | --- |
| **Queued jobs or scheduled tasks** | 8 | A scheduled Laravel command (`php artisan laundry:update-statuses`) running periodically to automatically transition confirmed bookings to `completed` once their time slot passes, and set machine statuses back to `available`. |

*(Level-up points now planned: 8. The reports and charts feature (6 points) and the audit log (6 points) were removed on 2026-12-02, see the changelog.)*

---

## 9. Out of scope

What will deliberately **not** be built during this 3-week sprint:
- Physical IoT hardware integration with electronic washing machine door locks.
- Real credit card/bank payment gateways (simulated token fee balance is used instead).
- Native mobile application (responsive mobile-web is provided via React + Tailwind CSS).
- SMS gateway integration (in-app notifications and digital booking tickets are used).

---

## 10. Changelog

| Date | What changed | Why |
| --- | --- | --- |
| 2026-11-18 | Initial PRD draft completed for Week 1 Day 3 check-in | Established baseline data model, ERD, business rules, API endpoints, and Figma screen mappings based on student proposal. |
| 2026-11-20 | Added visual architecture diagram (`docs/architecture.png`) and detailed hosting provider specifications (Vercel, Render, Render PostgreSQL) | Updated based on instructor review feedback on PRD. |
| 2026-11-27 | Each machine now has its own `cycle_minutes`, set by the admin with type, capacity and price. Students choose only a start time; the server calculates the end time (e.g. a 30-minute 12 kg washer booked at 09:00 ends at 09:30). Opening hours are 08:00–22:00 every day and a cycle must finish by closing (last start for a 30-minute machine is 21:30). Only admins can create machines. | Washing and drying times are fixed by the machine, so letting students pick a duration produced unrealistic bookings; computing the end on the server keeps BR1 reliable. |
| 2026-11-27 | Weekly Sabbath closure added to the operating hours: Friday 08:00–19:00 and Saturday 19:00–22:00, so no cycle may run between Friday 19:00 and Saturday 19:00. | Matches AIU's Sabbath observance and the hours shown on the landing page. |
| 2026-11-28 | Full backend for the feature plan ([`docs/FEATURE_PLAN.md`](docs/FEATURE_PLAN.md)): holiday reasons/types/creator with edit and preview, automatic system cancellation of affected bookings, facility status, 15-minute start times and a 7-day booking window (BR3); admin staff/student management with deactivation, soft delete, forced password change, logout everywhere and a per-email login lock; QR check-in with staff fallback, no-show strikes over a rolling 30 days, final-warning limit, 7-day bans, waivers and appeals (BR4); in-app + email notifications, reminders, walk-ins, waitlist, machine issues, maintenance auto-cancel, admin-editable settings, new reports, admin-only production seeding. 5 new models; 53 new endpoints. | Implements every phase of the feature plan on the server first; the React screens follow. The no-show policy ships switched off until students can check in. |
| 2026-11-28 | API-wide testing: a route sweep (every route × every role, hostile query strings, garbage bodies) and success tests for every route. Fixed: invalid list filters (`?booking_date=abc`, `?search[]=x`, `?date_from=abc`) caused 500s and now return 422; a password change with a non-text value caused a 500; deleting a machine now cancels its upcoming bookings (no strike, students notified); booking history keeps showing a deleted machine; re-confirming a cancelled booking whose slot was taken again returns 422 instead of a database error; booking a deleted machine returns 422 instead of 404; the README role column for notes is now `owner`. | Bugs found by the new tests; several were in code that existed before the feature work. |
| 2026-11-28 | Landing page redesigned (white/grey theme). It now shows live data from the public API: open/closed status, this week's hours as a timeline with the Sabbath and closures, the weekly hours table and upcoming closures. Fixed: a yearly closure showed last April's dates after it had passed (it now shows the next occurrence) and did not cover 1 January when it ran over New Year. | The old page had hard-coded machine counts and hours that could disagree with the database. |
| 2026-11-28 | React frontend rebuilt in the approved design with a screen for every backend feature; sign in and register became dialogs over the landing page. Added `GET /api/students/lookup` (staff, admin) so staff can pick a student for a walk-in. Times are now shown in Thailand time on any device. | The backend features had no screens; staff could not search for students; times shifted on devices in other timezones. |
| 2026-11-28 | Performance: OPcache, re-used database connections, cached CORS preflight, booking rules read once per request, free-slot search loads its data once, rate-limit counters in files on a single server. Student home page from 3.2 s to 0.4 s locally (see `DEPLOYMENT.md` §6). | The API was slow in local testing. No behaviour changed. |
| 2026-11-28 | Removed the per-IP limit on register and login (the per-email lock after 5 failed attempts and the per-account limit remain). Added in-app QR scanning to the check-in page (live camera or a photo of the code). | Students in one dormitory share an IP address and could block each other; students had no way to scan a code inside the app. |
| 2026-11-30 | Removed IP address capture from audit logs and deleted the stored audit-log IP column and values. | Audit history retains the actor and change details without storing request IP addresses. |
| 2026-11-30 | Attendance now stores exact shift durations in seconds to prevent rounding drift and displays hours and minutes in staff views and reports. Added AIU LAUNDROMAT branding with the provided logo and navy color, and removed unnecessary decimal zeros from whole-number prices. | Improves staff-hour accuracy and makes the interface match the requested brand and price presentation. |
| 2026-12-01 | Selected Render for both the React static site and Dockerized Laravel API, with Aiven PostgreSQL as the external database. Added the production Docker configuration and updated the deployment guide and architecture diagram. | Deploy both application tiers through Render while keeping the existing managed Aiven database; secrets remain in Render environment settings. |
| 2026-12-01 | Production seeding now replaces the default password on an existing seeded admin and deactivates other default-password demo accounts, including revoking their API tokens. | The existing Aiven database is also used for development and contains seeded demo accounts; their default credentials must not remain usable after deployment. |
| 2026-12-02 | Code-analysis fixes: the laundry-finished notice is sent even when the status job completes the booking first; booking and walk-in creation lock the student and machine rows so parallel requests cannot break the overlap, quota or ban rules; the quota ignores bookings that already ended; staff edits go through the same rules (cancel frees the waitlist, reactivation checks ban, hours, quota and overlap); the no-show job isolates each booking, skips removed students and records old no-shows without a strike; waiving a strike can only lift the ban it belongs to; closing a student account frees their slots; a failed email never breaks the action behind it; emails are case-insensitive; the bell checks every 15 s. Staff can clock in only during opening hours and an open shift is closed automatically at closing time (new `attendance:auto-clock-out` job). Admin side: staff may only change a machine's status (details and retiring a machine are admin-only); a deleted machine's number can be reused; staff and student emails are case-insensitive; settings are checked against each other; the audit log keeps only the changed fields and names removed admins; an appeal decision no longer fails for a removed student; a new machine returns `status: available`. 312 backend and 44 frontend tests. Overdue shifts are also closed whenever attendance is read, and the Docker image now starts the scheduler. | Fixes the confirmed defects from the analysis so the rules hold under concurrent use and after outages. |
| 2026-12-02 | Attendance is for staff only: administrators can no longer clock in or out (403) and have no shift card; the admin screen is "Staff attendance", a read-only view of the staff's shifts, and the staff-hours report counts staff only. | An admin supervises attendance; clocking in is the job of the attendants. |
| 2026-12-02 | Removed the reports and the audit log: the reports screen and the `/api/reports/no-shows`, `/busiest-hours` and `/staff-hours` endpoints, the `/api/audit-logs` endpoint and screen, the audit observer and the `audit_logs` table (dropped by a migration). The numbers on the home pages remain, now at `GET /api/dashboard/summary`. | Requested by the project owner. Two of the three planned level-ups (12 of 20 points) no longer exist; only the scheduled task remains. |
| 2026-12-02 | Removed assigning staff to machines: the `staff_machine_assignments` table (dropped by a migration), the `/api/machines/{machine}/staff` endpoints, the machine/staff relations and the assign dialog. Machine issue reports now notify admins only. | Requested by the project owner. The schema no longer has a many-to-many relationship; all relationships are one-to-many. |
| 2026-12-02 | Check-in follows the clock: every booking carries its check-in window (`check_in_opens_at`, `check_in_closes_at`, `check_in_state` = upcoming/open/closed); the "Check in" button and the QR scanner (camera and photo) are offered only while the window is open; after it the QR code is refused, the booking is released as missed and the student gets the warning (warning, final warning, ban). The time-based jobs also run while the app is used (every 15 s at most), so this happens on time without a scheduler, and pages refresh themselves. The seed now holds only 2 students, 1 staff, 1 admin, the 8 machines and the opening hours, and switches the no-show policy on. 302 backend and 50 frontend tests. | The student saw "Check in" for a booking whose window had closed, and nothing happened without a scheduler. |
| 2026-12-02 | Real-time notices: the bell now checks every 5 seconds (was 15) and a new notice pops up in the corner of the screen with a colour for its kind (red for strikes and bans, amber for reminders and the check-in window, blue for schedule news); open pages refresh as soon as a notice arrives. The time-based jobs run at most every 5 seconds (was 15), so a missed check-in becomes a warning within seconds of the window closing; the authenticated API limit is 120 requests per minute per account (was 60). The no-show policy is on by default, which is why a student who missed a QR check-in saw no warning when it was off. Adding, changing or removing a holiday or closure, and changing opening hours, now notifies every active student, staff member and admin, including whoever made the change (new `schedule_announcement` notification), not only students whose bookings are cancelled. 307 backend and 56 frontend tests. | Warnings and holiday news must reach people while they are looking at the app, not after a reload. |
| 2026-12-02 | Machine issues drive the machine status: "Start work" puts the machine in maintenance (its upcoming bookings are cancelled without a strike) and "Resolve" sets it back to available, unless another issue on the same machine is still in progress; a machine that is out of service is never changed by resolving. Works the same for staff and admin. 312 backend tests. | Staff no longer have to change the machine status by hand after handling an issue. |
| 2026-12-02 | Account and Settings pages redesigned (profile card with banner and details on the left, password with live requirement chips and devices on the right; settings in three columns with a real on/off switch for the no-show policy and Save next to the title), both one screen tall on a large screen. Saved settings apply at once: the cache is cleared and the due jobs run right away, so a newly switched-on no-show policy handles missed check-ins in the same moment. 314 backend tests. | Clearer pages, and a rule change must not wait for the next job run. |
| 2026-12-03 | Registration no longer asks for a phone number. After registering, the student lands on the Account page, where the first column holds editable Student ID, Room number and Phone number rows with a Save button (`PUT /api/user/profile`, student only, all three required, student ID unique). The demo students no longer carry made-up student IDs and rooms (a migration clears the old demo values). The admin sees these details row by row in a student's detail dialog and in the students table. The Account password card has its fields stacked on the left with the requirement chips and Change password on the right. 320 backend tests. | Real students give their own details; nobody should see invented ones. |
| 2026-12-03 | Fixed: after a student checked in a few minutes before the start time, the machine showed Available on the admin side while the booking was In progress, because the status job freed any in-use machine whose booking had not reached its start time yet. A checked-in booking now keeps its machine in use until it ends, and the job puts a machine back to in use if it was freed by mistake. 324 backend tests. | Machine status must match the student's booking. |
| 2026-12-03 | Latest first everywhere: bookings (the latest booking made is at the top of My bookings and All bookings; `GET /api/bookings` defaults to `-created_at`), students and staff (newest account first), strikes, appeals, machine issues, notes, the student's waitlist, and the full holidays and closures list now show the newest record at the top, with the id as a tie-break so records made in the same second keep a fixed order. Time-table views (today's board, the machine schedule, free slots, the next-slots list on the dashboard, the landing page's upcoming closures) stay in time order. 329 backend tests. | The newest record is the one people look for first. |
