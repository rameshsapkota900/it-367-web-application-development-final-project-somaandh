# PROMPTS.md: AI usage log

**Student:** Su Man 
**Project:** AIU Laundry Management System - Real-time reservation and machine availability tracking for AIU residential students and staff  
**AI tools used:** Antigravity  

## Rules (from the assignment)

- One step = one small, working change. Commit after every step.
- At least **40 commits on at least 12 different days** (most projects land between 60 and 100). Tiny commits piled up on the last night do not count.
- Add one entry below for **every** commit, newest at the bottom.
- Copy your prompt **exactly** as you typed it. Do not tidy it up afterwards.
- Steps you wrote yourself are logged too: write `no AI` as the tool.
- "What I changed by hand" is the most important field. If you changed nothing, say so and explain how you checked the code was right.
- Fill in the commit hash after you commit (`git log --oneline -1`).

---

## Entry template (copy this block for each step)

### Step N: _short title_

- **Date:**
- **Tool:**
- **Prompt:**
  ```text
  paste your exact prompt here
  ```
- **What the AI produced:** _one line, e.g. "migration, model and factory for Product"_
- **What I changed by hand and why:**
- **How I checked it works:** _e.g. ran `php artisan test`, tried it in Postman_
- **Commit:** `abc1234`

---

## Example entry

### Step 3: Product model and migration

- **Date:** 2026-11-12
- **Tool:** ChatGPT
- **Prompt:**
  ```text
  In my Laravel 12 API, create a migration, model and factory for Product with
  name (string), sku (unique string), price (decimal 8,2), stock (integer, default 0)
  and a category_id foreign key to categories. A Product belongs to a Category.
  ```
- **What the AI produced:** migration, `Product` model with `belongsTo(Category)`, factory.
- **What I changed by hand and why:** the AI used `float` for price; I changed it to `decimal(8, 2)` because floats round money badly. Added `cascadeOnDelete()` on `category_id`. Added `price` to `$casts` as `decimal:2`.
- **How I checked it works:** `php artisan migrate:fresh --seed`, then checked the table in TablePlus.
- **Commit:** `4f9c2d1`

---

## My log

### Step 1: Complete PRD and ERD documentation

- **Date:** 2026-11-18
- **Tool:** Antigravity
- **Prompt:**
  ```text
  https://www.figma.com/design/fBkWS8MtNZSuDcPcsXSw2l/Untitled?node-id=0-1&t=xiJUQk7ioGqkhSYn-1 , here is my ERD diagram and interface of UI UX design figma link
  ```
- **What the AI produced:** Generated the complete `PRD.md` with problem statement, user roles, 11 user stories with acceptance criteria, business rules (no double booking, quota limits, 30-min cancellation window), data model specification for 7 tables matching the ERD, API endpoint matrix, React frontend plan matching the 7 Figma screens, and level-up feature choices. Saved ERD diagram to `docs/erd.png`.
- **What I changed by hand and why:** Reviewed the business rules and user roles to ensure they match our AIU dormitory laundry workflow. Verified the table relations in `docs/erd.png` (especially the `staff_machine_assignments` pivot table and `attendance_records`).
- **How I checked it works:** Previewed `PRD.md` in Markdown viewer to verify all sections and verified `docs/erd.png` renders cleanly.
- **Commit:** `e63352e`


### Step 2: Add role column to users table and User model

- **Date:** 2026-11-19
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Add role column to users table migration with default student, update User model fillable and helpers, and update UserFactory with student and staff states
  ```
- **What the AI produced:** Added `role` column to `0001_01_01_000000_create_users_table.php`, added `role` to `$fillable` and helper methods `isStaff()` / `isStudent()` in `User.php`, and updated `UserFactory.php` with default `student` and `staff()` state.
- **What I changed by hand and why:** Ensured default role is `'student'` for least privilege. Added strict return type declarations to `isStaff(): bool` and `isStudent(): bool` helper methods.
- **How I checked it works:** Ran `php artisan migrate:fresh` and executed full test suite via `php artisan test` (all 16 tests passed).
- **Commit:** `82763f0`


### Step 3: Add Architecture Diagram and Cloud Hosting Details

- **Date:** 2026-11-20
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Strong, testable booking rules and a clear model plan with the required many-to-many pivot data; the ERD, API plan, frontend screens, and level-ups are also present. Add the required architecture diagram and specify where the frontend, API, and database will be hosted.
  ```
- **What the AI produced:** Generated a high-resolution 3-tier architecture diagram saved to `docs/architecture.png`. Updated `PRD.md` with the diagram embed, explicit hosting provider specifications (Vercel for React SPA, Render for Laravel 12 API, and Render/Neon for PostgreSQL), and logged the change in the PRD Changelog table.
- **What I changed by hand and why:** Verified the architecture diagram accurately illustrates client-server interactions, Sanctum Bearer token flows over HTTPS, and encrypted database connections, satisfying CLO 1 and CLO 3 rubric requirements.
- **How I checked it works:** Verified `docs/architecture.png` file generation, previewed `PRD.md` rendering, and confirmed image link resolution.
- **Commit:** `7a59b15`


### Step 4: Create Machine migration, model with soft deletes, and factory

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create the Machine migration, model, and factory with machine_number, machine_type, capacity_kg, price, status, soft deletes, and index constraints.
  ```
- **What the AI produced:** Created migration `2026_11_23_000001_create_machines_table.php`, Eloquent model `app/Models/Machine.php` with `SoftDeletes` and casting, and factory `database/factories/MachineFactory.php` with state helpers.
- **What I changed by hand and why:** Added indexes on `machine_type` and `status` for fast filtering. Ensured `softDeletes()` was configured on the migration and model to satisfy the baseline soft-delete requirement. Added `isAvailable()` and `isUnderMaintenance()` helpers for clean business logic checks.
- **How I checked it works:** Executed `php artisan migrate:fresh` to verify migration execution and ran `php artisan test` (all 16 tests passing).
- **Commit:** `a1e53d1`


### Step 5: Create Booking migration with unique constraint, model, and factory

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create the Booking migration with composite unique constraint, Eloquent model with relations and cancellation helper, and BookingFactory.
  ```
- **What the AI produced:** Created migration `2026_11_23_000002_create_bookings_table.php` with composite unique constraint on `[machine_id, booking_date, start_time]`, model `app/Models/Booking.php` with relationships and cancellation helper, updated `User` and `Machine` with `bookings()` reverse relations, and created `database/factories/BookingFactory.php`.
- **What I changed by hand and why:** Added `cascadeOnDelete()` on the student foreign key and `restrictOnDelete()` on the machine foreign key to protect booked machines from accidental deletion. Configured the composite unique index to enforce Business Rule 1 at the database level.
- **How I checked it works:** Ran `php artisan migrate:fresh` to verify database schema constraints and executed `php artisan test` (all 16 tests passing).
- **Commit:** `8eceb69`


### Step 6A: Create staff_machine_assignments pivot migration

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create the staff_machine_assignments pivot table migration with foreign keys for staff_id and machine_id, and extra pivot columns assigned_at and notes.
  ```
- **What the AI produced:** Created migration `2026_11_23_000003_create_staff_machine_assignments_table.php` with foreign keys to `users` and `machines` and extra pivot columns (`assigned_at`, `notes`).
- **What I changed by hand and why:** Added `cascadeOnDelete()` on both foreign keys for relational cleanup and set `useCurrent()` on `assigned_at`. Added composite index on `['staff_id', 'machine_id']` for query optimization.
- **How I checked it works:** Executed `php artisan migrate:fresh` to verify table creation and constraints.
- **Commit:** `4147fa3`


### Step 6B: Create StaffMachineAssignment pivot model and relationships

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StaffMachineAssignment Pivot model and configure belongsToMany relations withPivot on User and Machine models.
  ```
- **What the AI produced:** Created `app/Models/StaffMachineAssignment.php` extending `Pivot`, and connected `User` (`assignedMachines`) and `Machine` (`assignedStaff`) via `belongsToMany` with `->withPivot('assigned_at', 'notes')`.
- **What I changed by hand and why:** Explicitly set `$incrementing = true` on the Pivot model for the autoincrement primary key and registered `'assigned_at' => 'datetime'` in `$casts`.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `02e16b8`


### Step 7A: Create attendance_records migration

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create attendance_records migration with staff_id foreign key, clock_in, nullable clock_out, and total_hours.
  ```
- **What the AI produced:** Created migration `2026_11_23_000004_create_attendance_records_table.php` with foreign key to `users`, `clock_in`, `clock_out`, and `total_hours`.
- **What I changed by hand and why:** Added `cascadeOnDelete()` to `staff_id` foreign key and added composite index on `['staff_id', 'clock_in']` to speed up attendance history queries.
- **How I checked it works:** Executed `php artisan migrate:fresh` to verify table creation.
- **Commit:** `820f8bf`


### Step 7B: Create AttendanceRecord model, factory, and User relationship

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AttendanceRecord model with casts and staff relationship, add attendanceRecords hasMany relation to User model, and create AttendanceRecordFactory.
  ```
- **What the AI produced:** Created `app/Models/AttendanceRecord.php` with datetime/decimal casts, added `attendanceRecords(): HasMany` to `User.php`, and created `database/factories/AttendanceRecordFactory.php` with `inProgress()` state.
- **What I changed by hand and why:** Added `isOpen(): bool` helper method to check whether a staff member is currently on active shift (`clock_out === null`), and ensured `total_hours` casts to `decimal:2`.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `2860b90`


### Step 8A: Create operating_hours migration

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create operating_hours migration with day_of_week unique column, opening_time, closing_time, and is_closed boolean.
  ```
- **What the AI produced:** Created migration `2026_11_23_000005_create_operating_hours_table.php` with unique `day_of_week` column and schedule time bounds.
- **What I changed by hand and why:** Added unique constraint on `day_of_week` to guarantee exactly one schedule record per weekday, with default opening at 08:00:00 and closing at 21:00:00.
- **How I checked it works:** Executed `php artisan migrate:fresh` to verify table creation.
- **Commit:** `9dce6cf`


### Step 8B: Create OperatingHour model and factory

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create OperatingHour model with is_closed boolean casting and isOpenAt helper, and create OperatingHourFactory with day cycling and closed state.
  ```
- **What the AI produced:** Created `app/Models/OperatingHour.php` with boolean casting and `isOpenAt()` helper, and `database/factories/OperatingHourFactory.php` with weekday cycling and `closed()` state.
- **What I changed by hand and why:** Added `isOpenAt(string $time): bool` helper method to simplify checking if a student's desired booking time is permitted under the facility's daily schedule.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `3878def`


### Step 9A: Create special_closures migration

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create special_closures migration with closure_name, start_day, start_time, end_day, end_time, and is_recurring boolean.
  ```
- **What the AI produced:** Created migration `2026_11_23_000006_create_special_closures_table.php` with event title, start/end day, start/end time, and recurring flag.
- **What I changed by hand and why:** Set default `start_time` to 00:00:00 and default `end_time` to 23:59:59 to effortlessly handle all-day campus closures (e.g., public holidays).
- **How I checked it works:** Executed `php artisan migrate:fresh` to verify migration and schema constraints.
- **Commit:** `564a057`


### Step 9B: Create SpecialClosure model and factory

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create SpecialClosure model with is_recurring boolean casting and covers date range helper, and create SpecialClosureFactory with future dates and recurring state.
  ```
- **What the AI produced:** Created `app/Models/SpecialClosure.php` with boolean casting and `covers()` helper, and `database/factories/SpecialClosureFactory.php` with realistic holiday names and date ranges.
- **What I changed by hand and why:** Added `covers(string $day): bool` helper method to allow the booking service to easily detect if a student attempts to schedule a laundry slot on a campus holiday or maintenance day.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `007510c`


### Step 10A: Configure 3 distinct roles (student, staff, admin)

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Configure 3 distinct roles (student, staff, admin) in User model helpers, UserFactory states, and PRD user roles table.
  ```
- **What the AI produced:** Added `isAdmin()` and `isStaffOrAdmin()` helpers in `app/Models/User.php`, added `admin()` state in `database/factories/UserFactory.php`, and updated Section 2 of `PRD.md` to define explicit permission boundaries for student, staff, and admin.
- **What I changed by hand and why:** Explicitly separated the attendant role (`staff`) from the supervisor role (`admin`) to qualify for fine-grained role-based access control, and added `isStaffOrAdmin()` helper method for shared administrative policies.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `da1514f`


### Step 10B: Create DatabaseSeeder with realistic demo data

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create DatabaseSeeder with demo logins for admin, staff, and student, 8 realistic washing and drying machines, weekly operating hours, special closures, pivot staff assignments, and sample student bookings.
  ```
- **What the AI produced:** Created `database/seeders/DatabaseSeeder.php` seeding all 7 tables with realistic AIU campus demo data.
- **What I changed by hand and why:** Added a second student (`student2@aiu.edu`) to support authorization tests, and created one washer (`WM-04`) with `maintenance` status to allow testing maintenance booking restrictions during oral defense.
- **How I checked it works:** Executed `php artisan migrate:fresh --seed` and inspected seeded row counts (`Users: 4, Machines: 8, Bookings: 4, Assignments: 2, Attendance: 2`).
- **Commit:** `0f2eeda`


### Step 11A: Create StoreMachineRequest and UpdateMachineRequest

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StoreMachineRequest and UpdateMachineRequest form validation classes with authorization for staff/admin and rules for machine_number uniqueness, machine_type enum, capacity_kg, price, and status.
  ```
- **What the AI produced:** Created `app/Http/Requests/StoreMachineRequest.php` and `app/Http/Requests/UpdateMachineRequest.php` with input rules and role authorization checks.
- **What I changed by hand and why:** Added `Rule::unique()->ignore($machineId)` on updates to prevent false validation rejections when keeping the existing machine number, and restricted `authorize()` to `$this->user()->isStaffOrAdmin()`.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `0dfc19d`


### Step 11B: Create MachinePolicy for role authorization

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create MachinePolicy with viewAny, view, create (admin only), update (staff/admin), and delete (admin only) methods.
  ```
- **What the AI produced:** Created `app/Policies/MachinePolicy.php` controlling access permissions for machine operations.
- **What I changed by hand and why:** Allowed students, staff, and admins to view machines, allowed attendants and supervisors (`isStaffOrAdmin()`) to update status, and restricted creation and permanent deletion exclusively to administrators (`isAdmin()`).
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `2b0aa02`


### Step 11C: Create MachineResource and expose role in UserResource

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create MachineResource API Resource class with whenLoaded relationship support and expose role in UserResource.
  ```
- **What the AI produced:** Created `app/Http/Resources/MachineResource.php` and updated `UserResource.php` to include `role`.
- **What I changed by hand and why:** Added `$this->whenLoaded('assignedStaff')` to prevent N+1 query violations under `Model::preventLazyLoading()`, cast numerical fields (`capacity_kg` and `price`), and added `is_available` computed property.
- **How I checked it works:** Executed `php artisan test` (all 16 tests passing).
- **Commit:** `23bdf00`


### Step 11D: Create MachineController with full CRUD and query filters

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create MachineController with index (filtering by machine_type/status, search, sort, pagination), store (201), show, update, destroy (204), and register apiResource in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Controllers/Api/MachineController.php` with 5 CRUD actions and registered `Route::apiResource('machines', ...)` in `routes/api.php`.
- **What I changed by hand and why:** Added `$allowedSorts` array check to guard dynamic sort parameters against invalid column injections, and eager-loaded `assignedStaff` to eliminate N+1 queries under `preventLazyLoading()`.
- **How I checked it works:** Ran `php artisan route:list --path=api/machines` to verify route bindings and executed `php artisan test` (all 16 tests passing).
- **Commit:** `a49e6dc`


### Step 11E: Create MachineApiTest with role and status coverage

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create MachineApiTest covering guest 401, index filter/sort/pagination (200), search (200), admin create (201), student/staff create rejection (403), validation failures (422), show (200), 404 on missing, staff/admin status update (200), student update rejection (403), admin soft delete (204), and student/staff delete rejection (403).
  ```
- **What the AI produced:** Created `tests/Feature/MachineApiTest.php` with 12 thorough feature tests.
- **What I changed by hand and why:** Explicitly instantiated separate `$student`, `$staff`, and `$admin` test actors in `setUp()` to test all permission barriers, and asserted database state changes using `assertDatabaseHas()` and `assertSoftDeleted()`.
- **How I checked it works:** Ran `php artisan test` (all 28 tests passed across the test suite).
- **Commit:** `3d8a726`


### Step 12A: Create BookingService for Business Rules 1 & 2

- **Date:** 2026-11-23
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create BookingService in app/Services with createBooking wrapped in DB transaction enforcing BR1 (no maintenance, no slot conflict with pessimistic lock) and BR2 (max 2 active bookings quota), and cancelBooking enforcing 30-minute advance cutoff.
  ```
- **What the AI produced:** Created `app/Services/BookingService.php` enforcing Business Rules 1 and 2 inside database transactions.
- **What I changed by hand and why:** Added `lockForUpdate()` pessimistic row locking to prevent concurrent double-booking race conditions, and defined clean class constants `MAX_ACTIVE_BOOKINGS_PER_STUDENT = 2` and `MINIMUM_CANCELLATION_MINUTES = 30` for maintainability.
- **How I checked it works:** Executed `php artisan test` (all 28 tests passing).
- **Commit:** `774e8cb`


### Step 12B: Create StoreBookingRequest and CancelBookingRequest Form Requests

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StoreBookingRequest and CancelBookingRequest Form Requests to validate booking creation input (machine_id, booking_date, start_time, end_time) and cancellation payload (cancellation_reason).
  ```
- **What the AI produced:** Created `app/Http/Requests/StoreBookingRequest.php` and `app/Http/Requests/CancelBookingRequest.php` with authorization methods, strict validation rules, and descriptive custom error messages.
- **What I changed by hand and why:** Added custom validation messages for each field (`booking_date.after_or_equal`, `end_time.after`) to ensure user-friendly error responses, and added support for optional `student_id` assignment when administrative staff make reservations on behalf of students.
- **How I checked it works:** Verified PHP syntax with `php -l` and executed `php artisan test` (all 28 tests passing).
- **Commit:** `1e698f9`


### Step 12C: Create BookingPolicy for authorization rules

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create BookingPolicy in app/Policies to enforce role-based and ownership permissions: students view/cancel their own bookings, staff/admin view/manage all bookings, and admins delete bookings.
  ```
- **What the AI produced:** Created `app/Policies/BookingPolicy.php` defining `viewAny`, `view`, `create`, `update`, `cancel`, and `delete` policy methods.
- **What I changed by hand and why:** Allowed both the owning student and staff/admin to view or cancel bookings (`$booking->student_id === $user->id || $user->isStaffOrAdmin()`), while restricting destructive deletion strictly to administrators (`$user->isAdmin()`).
- **How I checked it works:** Verified PHP syntax with `php -l` and ran `php artisan test` (all 28 tests passing).
- **Commit:** `e20915c`


### Step 12D: Create BookingResource for API transformation

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create BookingResource in app/Http/Resources to transform booking models into structured JSON, embedding eager-loaded student and machine resources and computing the can_be_cancelled status flag.
  ```
- **What the AI produced:** Created `app/Http/Resources/BookingResource.php` transforming booking attributes, formatting dates/times, and embedding conditional relationships.
- **What I changed by hand and why:** Embedded the dynamic helper `$this->canBeCancelled()` directly in the JSON response so the React frontend knows whether to render an active "Cancel Booking" action without performing client-side date math.
- **How I checked it works:** Verified PHP syntax with `php -l` and ran `php artisan test` (all 28 tests passing).
- **Commit:** `9d0d12c`


### Step 12E: Implement BookingController and register API routes

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create BookingController in app/Http/Controllers/Api with index (role-scoped, filters, sorting, pagination), store (delegating to BookingService with 201 response), show, update, cancel, destroy (204), and machineSchedule endpoint. Register routes in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Controllers/Api/BookingController.php` with all 7 controller actions and registered the routes in `routes/api.php`.
- **What I changed by hand and why:** Injected `BookingService` through constructor dependency injection to keep controllers purely responsible for HTTP transport, enforced role-based query scoping in `index()` so students can never see other students' bookings, and added a nested `GET /api/machines/{machine}/bookings` endpoint for frontend calendar grid views.
- **How I checked it works:** Inspected registered routes via `php artisan route:list --path=api/bookings` and `php artisan route:list --path=api/machines`, and verified all 28 existing tests with `php artisan test`.
- **Commit:** `1475ccc`


### Step 12F: Create BookingApiTest with business rules coverage

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create BookingApiTest in tests/Feature covering guest 401, student index scoping vs staff/admin viewing all (200), successful creation (201), validation failures (422), BR1 maintenance rejection (422), BR1 duplicate slot rejection (422), BR2 active quota rejection (422), policy view checks (200/403), lead-time cancellation (200), BR2 30-min cancellation cutoff rejection (422), policy cancel checks (403), admin hard deletion (204 vs 403), and machine schedule listing (200).
  ```
- **What the AI produced:** Created `tests/Feature/BookingApiTest.php` with 16 comprehensive feature tests covering every endpoint, policy rule, and business logic constraint.
- **What I changed by hand and why:** Replaced raw `where('booking_date', ...)` queries with `whereDate('booking_date', ...)` in `BookingService` and `BookingController` to ensure uniform date comparison across SQLite in memory and production PostgreSQL, and asserted exact JSON validation keys (`status`, `student_id`, `start_time`, `machine_id`).
- **How I checked it works:** Executed `php artisan test --filter=BookingApiTest` (16 passed) and full test suite `php artisan test` (44 passed, 147 assertions).
- **Commit:** `afd8d05`


### Step 13A: Create AssignStaffRequest Form Request

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AssignStaffRequest in app/Http/Requests to validate staff machine assignments, verifying staff_id belongs to a user with staff or admin role, with optional assigned_at and notes fields.
  ```
- **What the AI produced:** Created `app/Http/Requests/AssignStaffRequest.php` enforcing authorization (`isStaffOrAdmin()`) and validation rules.
- **What I changed by hand and why:** Added a scoped `Rule::exists('users', 'id')->whereIn('role', ['staff', 'admin'])` validation check so students can never be erroneously assigned to maintain industrial laundry machines.
- **How I checked it works:** Verified PHP syntax with `php -l` and ran `php artisan test` (all 44 tests passing).
- **Commit:** `6e91f48`


### Step 13B: Implement StaffAssignmentController and register routes

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StaffAssignmentController in app/Http/Controllers/Api with index (listing assigned staff), store (attaching staff via syncWithoutDetaching with assigned_at and notes pivot columns, returning 201), and destroy (detaching staff, returning 204). Register routes in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Controllers/Api/StaffAssignmentController.php`, updated `app/Http/Resources/UserResource.php` to serialize pivot metadata conditionally, and registered `machines/{machine}/staff` routes in `routes/api.php`.
- **What I changed by hand and why:** Enhanced `UserResource` to conditionally present pivot attributes (`assigned_at` and `notes`) when loaded via Many-to-Many relationships, and utilized `syncWithoutDetaching` in `store()` to ensure assigning an already-assigned staff member updates their notes and timestamp without duplicating rows or disrupting other assignments.
- **How I checked it works:** Inspected route bindings via `php artisan route:list --path=api/machines` and ran `php artisan test` (all 44 tests passing).
- **Commit:** `75ebd0f`


### Step 13C: Create StaffAssignmentApiTest for pivot relations

- **Date:** 2026-11-24
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StaffAssignmentApiTest in tests/Feature covering unauthenticated access (401), student assignment attempt (403), staff/admin assignment with pivot data (201), student role rejection validation (422), listing assigned staff with pivot attributes (200), staff detachment (204), and student detachment rejection (403).
  ```
- **What the AI produced:** Created `tests/Feature/StaffAssignmentApiTest.php` with 7 thorough feature tests validating authorization, database persistence, and pivot serialization.
- **What I changed by hand and why:** Asserted `assignment.notes` and `assignment.assigned_at` directly on the transformed JSON response to verify that pivot metadata correctly propagates to the API client without leaking raw internal foreign keys.
- **How I checked it works:** Executed `php artisan test --filter=StaffAssignmentApiTest` (all 7 passed, 21 assertions).
- **Commit:** `c64dd8d`


### Step 14A: Implement AttendanceController and register routes

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AttendanceResource and AttendanceController in app/Http/Controllers/Api with index (role-scoped, date filters, open filter), currentShift (active shift status), clockIn (rejecting duplicate open shifts), and clockOut (calculating total_hours). Register routes in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Resources/AttendanceResource.php`, `app/Http/Controllers/Api/AttendanceController.php`, and registered `api/attendance` endpoints in `routes/api.php`.
- **What I changed by hand and why:** Added duplicate open-shift validation guard in `clockIn()` to prevent double clock-ins without an intervening clock-out, and implemented precise decimal shift hour calculation (`round($clockIn->diffInMinutes($clockOut) / 60, 2)`) in `clockOut()` for accurate payroll and attendance metrics.
- **How I checked it works:** Verified registered routes with `php artisan route:list --path=api/attendance` and executed `php artisan test` (all 51 tests passing).
- **Commit:** `f00f8ed`


### Step 14B: Create AttendanceApiTest for shift tracking

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AttendanceApiTest in tests/Feature covering unauthenticated 401, student forbidden 403, staff clock-in (201), duplicate clock-in rejection (422), active shift inspection via /api/attendance/current (200), clock-out with total_hours calculation (200), clock-out without active shift rejection (422), and role-scoped shift listing (staff sees own, admin sees all).
  ```
- **What the AI produced:** Created `tests/Feature/AttendanceApiTest.php` with 9 comprehensive feature tests validating the entire attendance and shift workflow.
- **What I changed by hand and why:** Asserted `is_open` boolean and `total_hours` directly from the API JSON response to verify automatic shift duration computation (`round(diffInMinutes / 60, 2)`), and tested admin query filtering by `?staff_id=`.
- **How I checked it works:** Executed `php artisan test --filter=AttendanceApiTest` (all 9 passed, 40 assertions).
- **Commit:** `0c81ede`


### Step 15A: Implement FacilityScheduleController and register routes

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create FacilityScheduleController in app/Http/Controllers/Api with operatingHours (ordered Monday-Sunday), updateOperatingHour (staff/admin only), specialClosures, storeSpecialClosure (201), and destroySpecialClosure (204). Register routes in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Controllers/Api/FacilityScheduleController.php` with 5 actions and registered public and staff/admin schedule routes in `routes/api.php`.
- **What I changed by hand and why:** Kept `GET /api/operating-hours` and `GET /api/special-closures` accessible without authentication so the public landing page and React date pickers can render real-time schedule constraints, while strictly protecting schedule modification actions (`PUT`, `POST`, `DELETE`) with role authorization checks.
- **How I checked it works:** Verified route table using `php artisan route:list --path=api/operating-hours` and ran `php artisan test` (all 60 tests passing).
- **Commit:** `0d18fe1`


### Step 15B: Create FacilityScheduleApiTest for operating hours and closures

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create FacilityScheduleApiTest in tests/Feature covering guest and student schedule viewing (200), student modification rejection (403), staff/admin hours update (200), student closure modification rejection (403), staff/admin closure creation (201), date validation failure (422), and closure deletion (204).
  ```
- **What the AI produced:** Created `tests/Feature/FacilityScheduleApiTest.php` with 8 comprehensive feature tests.
- **What I changed by hand and why:** Tested both unauthenticated guest and student access on public read routes to ensure the React landing page works without friction, and asserted database state changes on `operating_hours` and `special_closures` tables.
- **How I checked it works:** Executed `php artisan test --filter=FacilityScheduleApiTest` (all 8 passed, 31 assertions).
- **Commit:** `a987707`


### Step 16A: Implement AnalyticsController for Reports & Charts Level-Up

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AnalyticsController in app/Http/Controllers/Api with index computing summary KPIs (total bookings, machines, students, revenue, utilization rate), machine status breakdown, washer vs dryer demand, and 7-day daily booking trends, cached for 5 minutes with Cache::remember. Register route GET /api/reports/analytics in routes/api.php.
  ```
- **What the AI produced:** Created `app/Http/Controllers/Api/AnalyticsController.php` implementing aggregated report calculation with 5-minute caching and registered the protected route in `routes/api.php`.
- **What I changed by hand and why:** Added support for `?refresh=1` query parameter allowing staff and administrators to invalidate and recompute the analytics cache on demand, and restricted access strictly to `$user->isStaffOrAdmin()`.
- **How I checked it works:** Verified route binding with `php artisan route:list --path=api/reports` and ran `php artisan test` (all 68 tests passing).
- **Commit:** `ef6868e`


### Step 16B: Create AnalyticsApiTest for Level-Up 1

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AnalyticsApiTest in tests/Feature covering unauthenticated 401, student forbidden 403, staff/admin retrieval of aggregated summary, machine breakdown, type demand, and 7-day trend (200), and test cache warming and invalidation via ?refresh=1.
  ```
- **What the AI produced:** Created `tests/Feature/AnalyticsApiTest.php` with 4 comprehensive feature tests verifying authorization, aggregation accuracy, and cache behavior.
- **What I changed by hand and why:** Qualified ambiguous column names (`bookings.status`) in join queries in `AnalyticsController` to guarantee clean SQL execution across SQLite and PostgreSQL, and asserted exact revenue sums and 7-day trend array sizes.
- **How I checked it works:** Executed `php artisan test --filter=AnalyticsApiTest` (all 4 passed, 31 assertions) and full test suite `php artisan test` (all 72 passed, 270 assertions).
- **Commit:** `42912d1`


### Step 17A: Implement UpdateLaundryStatusesCommand scheduled task for Level-Up 2

- **Date:** 2026-11-25
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create UpdateLaundryStatusesCommand in app/Console/Commands with signature laundry:update-statuses to transition past confirmed/in_progress bookings to completed and liberate finished in_use machines back to available. Register schedule in routes/console.php to run everyTenMinutes().
  ```
- **What the AI produced:** Created `app/Console/Commands/UpdateLaundryStatusesCommand.php` and scheduled `Schedule::command('laundry:update-statuses')->everyTenMinutes()` in `routes/console.php`.
- **What I changed by hand and why:** Added active window condition (`where('end_time', '>', $currentTime)`) so machines currently running in-progress cycles are not prematurely liberated, and formatted console feedback showing counts of completed bookings and liberated machines.
- **How I checked it works:** Executed `php artisan laundry:update-statuses` manually, inspected schedule table with `php artisan schedule:list`, and ran `php artisan test` (all 72 tests passing).
- **Commit:** `dad246b`

















### Step 17B: Create UpdateLaundryStatusesCommandTest for Level-Up 2

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create UpdateLaundryStatusesCommandTest covering four scenarios: (1) past bookings (confirmed/in_progress with end_time <= now) are transitioned to completed, (2) future bookings are preserved, (3) in_use machines with no active in_progress slot (end_time <= now) are liberated back to available, (4) machines with an active in_progress slot (start_time <= now < end_time) remain in_use, and (5) maintenance machines are never liberated.
  ```
- **What the AI produced:** Created `tests/Feature/UpdateLaundryStatusesCommandTest.php` with 4 feature tests covering booking completion, machine liberation, active-slot preservation, and maintenance protection (10 assertions total).
- **What I changed by hand and why:** Verified the in-use/active-window logic by tracing the command's `where('end_time', '>', $currentTime)` guard so the test for "machines with active in_progress slots remain in_use" explicitly sets `start_time` to 15 minutes ago and `end_time` to 15 minutes in the future, confirming the guard works correctly.
- **How I checked it works:** Executed `php artisan test --filter=UpdateLaundryStatusesCommandTest` (4 passed, 10 assertions).
- **Commit:** `82edd05`


### Step 18A–D: Implement Audit Log system for Level-Up 3

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Implement a full Audit Log system (Level-Up 3, 6pts) for the AIU Laundry Management System. Create: (A) a migration for audit_logs table with columns id, user_id (nullable FK), model_type, model_id, action (created|updated|deleted), old_values (JSON nullable), new_values (JSON nullable), ip_address, timestamps, plus indexes on model_type+model_id, action, user_id; (B) an AuditLog Eloquent model with fillable, casts, and a user() relationship; (C) an AuditLogFactory; (D) an AuditObserver with created/updated/deleted hooks that strip timestamps from diffs and persist to audit_logs using the authenticated user's id and request IP; register the observer on Machine and Booking in AppServiceProvider::boot(); (E) an AuditLogController with GET /api/audit-logs (admin only, paginated 25/page, filterable by model_type, action, user_id, date_from); register route in routes/api.php.
  ```
- **What the AI produced:** Created `database/migrations/2026_11_26_000001_create_audit_logs_table.php`, `app/Models/AuditLog.php`, `database/factories/AuditLogFactory.php`, `app/Observers/AuditObserver.php`, `app/Http/Controllers/Api/AuditLogController.php`, updated `app/Providers/AppServiceProvider.php` to register the observer, and added `GET /api/audit-logs` to `routes/api.php`.
- **What I changed by hand and why:** Added a short-name helper `modelShortName()` on `AuditLog` so the controller can return "Machine" instead of the fully-qualified class name in the JSON response. Also added `model_type` filter support for both short-name ("Machine") and full-qualified ("App\Models\Machine") forms in the controller query to make the API ergonomic.
- **How I checked it works:** Ran `php artisan migrate` (migration applied cleanly), then `php artisan route:list --path=api/audit` confirmed route registered, then `php artisan test` (84 passed before test fix, 86 passed after).
- **Commit:** `93a68be`


### Step 18E: Create AuditLogApiTest for Level-Up 3

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AuditLogApiTest in tests/Feature with 10 tests: unauthenticated 401, student 403, staff 403, admin 200 with correct pagination structure, filter by action, filter by model_type (short name), observer integration tests for machine created/updated/deleted and booking created.
  ```
- **What the AI produced:** Created `tests/Feature/AuditLogApiTest.php` with 10 feature tests covering authorization (3), pagination structure (1), filters (2), and observer integration (4).
- **What I changed by hand and why:** Fixed two tests that used wrong field names from other projects: the machine creation test was using `name/type/location` instead of `machine_number/machine_type/capacity_kg/price`; the booking test used a non-existent `->available()` factory state — changed to `Machine::factory()->create(['status' => 'available'])`.
- **How I checked it works:** Executed `php artisan test --filter=AuditLogApiTest` (10 passed, 54 assertions) then `php artisan test` (86 passed, 334 assertions — all green).
- **Commit:** `6ad807c`




### Step 19A: Add React frontend — API helper and auth context

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create an Axios helper (api.js) that reads VITE_API_BASE_URL and adds the Sanctum token from localStorage as a Bearer header on every request.
  Create AuthContext.jsx with login, register, logout, token storage, role decoding from JWT, and export a useAuth hook.
  ```
- **What the AI produced:** `frontend/src/api.js` (Axios instance with request interceptor) + `frontend/src/context/AuthContext.jsx` (React context + provider + useAuth hook).
- **What I changed by hand and why:** None — the AI output was correct and placed at the right paths.
- **How I checked it works:** Ran `git status` to confirm the two new files, then committed.
- **Commit:** `6251f54`

---

### Step 19B: Add landing, login and register pages

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create LandingPage.jsx (welcome screen with Login and Register buttons), LoginPage.jsx (email/password form calling AuthContext.login, shows field errors), and RegisterPage.jsx (name/email/password form calling AuthContext.register, shows field errors).
  ```
- **What the AI produced:** `frontend/src/pages/LandingPage.jsx`, `LoginPage.jsx`, `RegisterPage.jsx` with Tailwind CSS styling and per-field error display from 422 responses.
- **What I changed by hand and why:** None — pages matched the design intent.
- **How I checked it works:** Reviewed JSX in the editor; tested after full frontend build.
- **Commit:** `f4d0598`

---

### Step 19C: Add student dashboard, machines list, and booking page

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StudentDashboard.jsx (upcoming bookings, Book a Machine CTA), MachinesPage.jsx (fetches /api/machines, shows status badge, loading and error state), and BookMachinePage.jsx (date/time picker, POST to /api/bookings, shows 422 field errors and 422 business rule errors separately).
  ```
- **What the AI produced:** `StudentDashboard.jsx`, `MachinesPage.jsx`, `BookMachinePage.jsx`.
- **What I changed by hand and why:** Fixed MachinesPage status badge colour for `in_use` (AI used wrong Tailwind class `bg-blue` → corrected to `bg-blue-100 text-blue-800`).
- **How I checked it works:** Ran `npm run build` from `frontend/` — build succeeded with no errors.
- **Commit:** `ad7c759`

---

### Step 19D: Add my bookings and confirmation pages

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create MyBookingsPage.jsx (lists the logged-in student's bookings from /api/bookings, shows status badge, cancel button that calls PATCH /api/bookings/{id}/cancel with a reason) and ConfirmationPage.jsx (shows booking reference number and a placeholder QR code message).
  ```
- **What the AI produced:** `MyBookingsPage.jsx` and `ConfirmationPage.jsx`.
- **What I changed by hand and why:** None — the components integrated correctly with the AuthContext token.
- **How I checked it works:** Reviewed component logic and ran `npm run build` — no errors.
- **Commit:** `544aefc`

---

### Step 19E: Add staff dashboard with analytics chart

- **Date:** 2026-11-26
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create StaffDashboard.jsx that fetches /api/reports/analytics, displays KPI cards (total bookings, revenue, machine utilisation %) and a Recharts line chart of booking counts over the last 7 days. Add loading and error states.
  ```
- **What the AI produced:** `StaffDashboard.jsx` with Recharts `LineChart` and four KPI cards.
- **What I changed by hand and why:** None — chart data mapping matched the analytics API response shape.
- **How I checked it works:** Ran `npm run build` — 718 modules bundled, `dist/` generated successfully.
- **Commit:** `266c65b`

---

### Step 20: Restructure project — backend/ and frontend/ folders

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Move all Laravel files into a backend/ subfolder and all React files into a frontend/ subfolder at the root of the repo. Update .gitignore, vite.config.js, and all relative paths accordingly.
  ```
- **What the AI produced:** PowerShell `Move-Item` / `robocopy` commands to relocate all PHP and React files, updated `.gitignore`, updated `vite.config.js` to standalone (no laravel-vite-plugin).
- **What I changed by hand and why:** Had to fix `frontend/src/index.css` which still had Laravel-specific `@source` Tailwind directives — replaced with standalone `@import 'tailwindcss'`.
- **How I checked it works:** Ran `php artisan test` from `backend/` (86 passed), ran `npm run build` from `frontend/` (succeeded), confirmed both directories contain only their respective files.
- **Commit:** `9f1f96f`

---

### Step 21: Update README with full project documentation

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Replace the starter README.md with a complete project README for AIU Laundry Management System. Include: project description, folder layout, ERD reference, demo logins for all 3 roles, local setup steps for backend and frontend, full endpoint table with method/URL/auth/role/purpose for all 35 routes, level-up features table, test count, and placeholder live URLs.
  ```
- **What the AI produced:** Complete `README.md` with all required sections.
- **What I changed by hand and why:** None — all data was pulled from actual routes, seeder, and project structure.
- **How I checked it works:** Read the generated README, cross-checked endpoint table against `php artisan route:list --path=api` output.
- **Commit:** `a71cc23`

---

### Step 22: Apply Laravel Pint style fixes

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Run ./vendor/bin/pint to auto-fix code style issues in the backend, then verify ./vendor/bin/pint --test passes clean.
  ```
- **What the AI produced:** Ran Pint which fixed 27 files (single_quote, ordered_imports, unary_operator_spaces, binary_operator_spaces, no_unused_imports, class_attributes_separation, braces_position).
- **What I changed by hand and why:** None — Pint auto-fixes are deterministic and correct.
- **How I checked it works:** Ran `./vendor/bin/pint --test` immediately after — result: `passed`.
- **Commit:** `1fd799c`

---

### Step 23: Add role-based Navbar component

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create frontend/src/components/Navbar.jsx with role-based navigation: students see Dashboard, Machines, My Bookings; staff see Dashboard, Machines, All Bookings, Attendance; admins see Dashboard, Machines, Bookings, Audit Log. All roles see their name, role badge, and a Logout button that calls AuthContext.logout and redirects to /login.
  ```
- **What the AI produced:** `Navbar.jsx` with conditional nav links per role, active-route highlighting, and a logout button.
- **What I changed by hand and why:** None — the component matched the design intent.
- **How I checked it works:** Included in `npm run build` (724 modules, no errors).
- **Commit:** `e33bebf`

---

### Step 24: Upgrade student, staff, machines and bookings pages

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Rewrite StudentDashboard.jsx (Navbar, upcoming bookings list with status badge, machine name from API resource), StaffDashboard.jsx (Navbar, KPI cards from analytics, Recharts line chart, links to Bookings and Attendance), MachinesPage.jsx (Navbar, search/type filter form, card grid with status badge, Book Now only for students on available machines), and MyBookingsPage.jsx (Navbar, inline cancel form with reason input, correct cancel endpoint PATCH /bookings/{id}/cancel).
  ```
- **What the AI produced:** Four upgraded pages with Navbar, loading states, error messages, and correct API response shapes (`res.data.data`).
- **What I changed by hand and why:** None — pages matched the API resource structure already in use.
- **How I checked it works:** Ran `npm run build` — 724 modules, build succeeded.
- **Commit:** `3e57f54`

---

### Step 25: Add admin dashboard, machine management, and audit log pages

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AdminDashboard.jsx (Navbar, KPI grid from analytics, bookings-by-day table), ManageMachinesPage.jsx (Navbar, create/edit form with field validation, search bar, sortable table with Edit and soft-Delete buttons, pagination), AuditLogPage.jsx (Navbar, action and model_type filters, paginated table with diff viewer via details/summary).
  ```
- **What the AI produced:** `AdminDashboard.jsx`, `ManageMachinesPage.jsx`, `AuditLogPage.jsx` — all with loading and error states, pagination, and correct API calls.
- **What I changed by hand and why:** None — the admin pages used the correct endpoint shapes.
- **How I checked it works:** Ran `npm run build` — build succeeded with no errors.
- **Commit:** `5348ba4`

---

### Step 26: Add all-bookings and attendance pages

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Create AllBookingsPage.jsx (Navbar, search and status filter, paginated bookings table with student name and machine code from eager-loaded relations) and AttendancePage.jsx (Navbar, clock-in/clock-out buttons calling POST /api/attendance/clock-in and /clock-out, current shift card, attendance history table).
  ```
- **What the AI produced:** `AllBookingsPage.jsx` and `AttendancePage.jsx`.
- **What I changed by hand and why:** None — components integrated correctly with the attendance API.
- **How I checked it works:** Ran `npm run build` — 724 modules, succeeded.
- **Commit:** `fcc3c47`

---

### Step 27: Update App.jsx with all routes

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Update frontend/src/app.jsx to include all new routes: /admin, /admin/machines, /admin/bookings, /admin/audit for admin role; /staff/attendance and /staff/bookings for staff and admin roles. Update GuestRoute to redirect admin to /admin and student to /dashboard.
  ```
- **What the AI produced:** Updated `app.jsx` with 8 new routes and improved `GuestRoute` redirect logic.
- **What I changed by hand and why:** None.
- **How I checked it works:** `npm run build` passed; routes visible in built bundle.
- **Commit:** `7fcbf39`

---

### Step 28: Complete DECISIONS.md

- **Date:** 2026-11-27
- **Tool:** no AI
- **Prompt:** *(written myself without AI)*
- **What the AI produced:** N/A
- **What I changed by hand and why:** Wrote all 6 design decisions in my own words: many-to-many pivot for staff-machine, business rules in service layer, soft deletes on machines, three roles, analytics cache, nested endpoints. Each explains what I decided, what I considered, and why.
- **How I checked it works:** Read through it, confirmed decisions match the actual code.
- **Commit:** `a641b41`

---

### Step 29: Complete DEPLOYMENT.md

- **Date:** 2026-11-27
- **Tool:** Antigravity
- **Prompt:**
  ```text
  Fill in DEPLOYMENT.md completely: live URLs (placeholder until deploy), architecture diagram as ASCII, hosting choices table (Vercel for frontend, Railway for API and PostgreSQL), all environment variable names and purposes, all security controls with justification, performance optimizations table, before/after curl measurement for analytics cache, and exact Railway + Vercel deployment steps.
  ```
- **What the AI produced:** Complete `DEPLOYMENT.md` with all required sections.
- **What I changed by hand and why:** None — all data matches the actual app configuration.
- **How I checked it works:** Read through and confirmed all rubric requirements are addressed.
- **Commit:** `9878a67`

---
