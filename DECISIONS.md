# DECISIONS.md: my design decisions

**Student:** Su Man  
**Project:** AIU Laundry Management System

---

## 1. Staff-machine relationship is many-to-many with a pivot table

**Decided:** I used a `staff_machine_assignments` pivot table between `users` (staff) and `machines`, with extra columns `assigned_at` and `notes`.

**Considered instead:** I could have stored the assignment as a simple foreign key on the `machines` table (one staff per machine), or just added a `staff_id` column.

**Why:** One staff member often covers more than one machine during a shift, and machines get reassigned when staff rotate. A pivot table captures that correctly without duplicating rows. The extra `notes` column lets staff record what to check on that specific machine (like "inspect lint trap"), which a simple FK cannot hold. The assignment also satisfies baseline requirement 1 — the pivot must carry extra columns beyond just the two foreign keys.

---

## 2. Business rules live in BookingService, not the controller

**Decided:** All booking logic (no double-booking, no booking a machine under maintenance, checking operating hours) is in `app/Services/BookingService.php`. The controller only calls the service and returns a response.

**Considered instead:** Putting the checks directly inside `BookingController::store()`, which is the simpler approach and what I saw in many tutorials.

**Why:** If the checks sit in the controller, they cannot be reused if I add an admin-only bulk-booking endpoint later, and they are harder to test in isolation. A service class also wraps the multi-table write (insert booking + update machine status) in a database transaction with `DB::transaction()`, so if the machine status update fails the booking row is never committed. The rubric explicitly requires this — "wrap any multi-table write in a database transaction" and "put logic in a Service or Action class."

---

## 3. Soft deletes on machines, not hard deletes

**Decided:** `machines` uses `SoftDeletes` so a deleted machine is never permanently removed from the database.

**Considered instead:** Hard-deleting the machine row (normal `DELETE`). This is simpler and I did consider it first.

**Why:** Bookings reference `machine_id` as a foreign key. If a machine is hard-deleted, all its historical bookings lose their machine reference, which breaks booking history and revenue totals. With soft deletes the machine row stays in the database (just hidden from normal queries), so completed bookings still show the correct machine code. I set `onDelete('restrict')` on the `machine_id` FK in the bookings migration to prevent accidental deletion of a machine that still has active bookings — if someone tries, they get a database error before the soft-delete even happens.

---

## 4. Three separate roles (student, staff, admin) instead of two

**Decided:** I created three roles stored as a string column on the `users` table: `student`, `staff`, and `admin`.

**Considered instead:** Just two roles (`user` and `admin`), which is the minimum the rubric requires.

**Why:** The real use case needs it. Staff have a specific job: they clock in and out, they are assigned to machines, and they can update machine status and view all bookings. But staff should not be able to delete machines or manage accounts — only admin can. If I merged staff into admin, I would have to add even more conditional checks. Three roles map cleanly to three sets of Policies and Gates, and they produce more realistic demo data for the defense.

---

## 5. Analytics endpoint uses Laravel Cache, cleared on booking changes

**Decided:** `GET /api/dashboard/summary` caches its result in Laravel Cache for 5 minutes using a `?refresh=1` escape hatch to bust the cache immediately.

**Considered instead:** No caching — just run the aggregation queries every time. I also considered a longer 30-minute TTL.

**Why:** The analytics query joins three tables and runs six separate aggregate subqueries. Under load (many students booking at once) this would run on every dashboard refresh. Five minutes is a good balance: the numbers are "good enough" fresh for a staff dashboard that is checked a few times per shift, and they are never more than 5 minutes stale. I clear the cache explicitly in `BookingService` whenever a booking is created or cancelled, so if a staff member just made a change and needs fresh numbers they can hit `?refresh=1`. The rubric requires "at least one expensive read cached with Laravel Cache and cleared when its data changes" — this meets that requirement exactly.

---

## 6. Nested endpoint for machine bookings (`/machines/{id}/bookings`)

**Decided:** Machine schedule is exposed as a nested route: `GET /api/machines/{machine}/bookings`.

**Considered instead:** Adding a `?machine_id=` query parameter to the main `GET /api/bookings` endpoint.

**Why:** A nested route is semantically clearer — the machine is the parent resource and bookings for it are a sub-collection. It also lets me apply a different policy check: any authenticated user can see when a machine is booked (to know if it is free), without exposing who booked it. On the flat `/bookings` endpoint I return student name and contact because staff need it; on the nested machine endpoint I return only time slots and status, which is enough for the booking form. Keeping them separate avoids leaking student identity to other students.
