<?php

use App\Http\Controllers\Api\Admin\StaffController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\FacilityScheduleController;
use App\Http\Controllers\Api\MachineController;
use App\Http\Controllers\Api\MachineIssueController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\StrikeController;
use Illuminate\Support\Facades\Route;

/*
| All routes here are prefixed with /api and return JSON.
| Run `php artisan route:list --path=api` to see them all.
*/

// Public. There is no per-IP limit (a whole dormitory can share one address);
// login locks an email for 15 minutes after 5 failed attempts (AuthController).
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public schedule & facility information (for landing page & booking modal)
Route::get('operating-hours', [FacilityScheduleController::class, 'operatingHours'])->name('operatingHours.index');
Route::get('special-closures', [FacilityScheduleController::class, 'specialClosures'])->name('specialClosures.index');
Route::get('facility/status', [FacilityScheduleController::class, 'facilityStatus'])->name('facility.status');

// Requires "Authorization: Bearer <token>"; at most 120 requests per minute per user (a security control).
// `active` blocks deactivated accounts at once; `password.changed` makes staff replace a temporary password first.
Route::middleware(['auth:sanctum', 'active', 'password.changed', 'throttle:120,1'])->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::put('/user/profile', [AuthController::class, 'updateProfile'])->name('user.profile');
    Route::put('/user/password', [AuthController::class, 'changePassword'])->name('user.password');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout.all');

    // Example resource. Add your own resources below it.
    Route::apiResource('notes', NoteController::class);

    // Machines: live board and QR secret (declared before the resource so "availability" is not an id)
    Route::get('machines/availability', [AvailabilityController::class, 'board'])->name('machines.availability');
    Route::post('machines/{machine}/qr-token', [MachineController::class, 'regenerateQrToken'])->name('machines.qrToken');
    Route::post('machines/{machine}/issues', [MachineIssueController::class, 'store'])->name('machines.issues.store');

    // AIU Laundry Machines Resource (Full CRUD)
    Route::apiResource('machines', MachineController::class);

    // AIU Laundry Bookings Resource & Machine Schedule
    Route::get('bookings/available-slots', [AvailabilityController::class, 'availableSlots'])->name('bookings.availableSlots');
    Route::get('machines/{machine}/bookings', [BookingController::class, 'machineSchedule'])->name('machines.bookings');
    Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::apiResource('bookings', BookingController::class);

    // Check-in: QR code (student) with staff "Mark arrived" as the fallback; no-show corrections
    Route::post('check-in', [CheckInController::class, 'qr'])->name('checkIn.qr');
    Route::post('bookings/{booking}/mark-arrived', [CheckInController::class, 'markArrived'])->name('bookings.markArrived');
    Route::post('bookings/{booking}/undo-check-in', [CheckInController::class, 'undoCheckIn'])->name('bookings.undoCheckIn');
    Route::patch('bookings/{booking}/no-show', [CheckInController::class, 'markNoShow'])->name('bookings.noShow');
    Route::patch('bookings/{booking}/undo-no-show', [CheckInController::class, 'undoNoShow'])->name('bookings.undoNoShow');

    // Walk-ins (staff) and the student waitlist
    Route::post('walk-ins', [OperationsController::class, 'storeWalkIn'])->name('walkIns.store');
    Route::get('students/lookup', [OperationsController::class, 'lookupStudents'])->name('students.lookup');
    Route::get('waitlist', [OperationsController::class, 'waitlist'])->name('waitlist.index');
    Route::post('waitlist', [OperationsController::class, 'joinWaitlist'])->name('waitlist.store');
    Route::delete('waitlist/{waitlistEntry}', [OperationsController::class, 'leaveWaitlist'])->name('waitlist.destroy');

    // No-show strikes, standing and appeals
    Route::get('me/standing', [StrikeController::class, 'standing'])->name('me.standing');
    Route::get('strikes', [StrikeController::class, 'index'])->name('strikes.index');
    Route::patch('strikes/{strike}/waive', [StrikeController::class, 'waive'])->name('strikes.waive');
    Route::post('strikes/{strike}/appeal', [StrikeController::class, 'appeal'])->name('strikes.appeal');
    Route::get('appeals', [StrikeController::class, 'appeals'])->name('appeals.index');
    Route::patch('appeals/{appeal}', [StrikeController::class, 'review'])->name('appeals.review');

    // Machine issue reports (staff/admin)
    Route::get('machine-issues', [MachineIssueController::class, 'index'])->name('machineIssues.index');
    Route::patch('machine-issues/{machineIssue}', [MachineIssueController::class, 'update'])->name('machineIssues.update');

    // Notifications (bell icon)
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
    Route::patch('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');

    // Staff Attendance & Shifts
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/current', [AttendanceController::class, 'currentShift'])->name('attendance.current');
    Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clockIn');
    Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clockOut');
    Route::get('staff/today', [AvailabilityController::class, 'today'])->name('staff.today');

    // Facility Schedule Management (Staff/Admin)
    Route::put('operating-hours/{operatingHour}', [FacilityScheduleController::class, 'updateOperatingHour'])->name('operatingHours.update');
    Route::post('special-closures', [FacilityScheduleController::class, 'storeSpecialClosure'])->name('specialClosures.store');
    Route::post('special-closures/preview', [FacilityScheduleController::class, 'previewSpecialClosure'])->name('specialClosures.preview');
    Route::put('special-closures/{specialClosure}', [FacilityScheduleController::class, 'updateSpecialClosure'])->name('specialClosures.update');
    Route::get('special-closures/{specialClosure}/affected-bookings', [FacilityScheduleController::class, 'affectedBookings'])->name('specialClosures.affected');
    Route::delete('special-closures/{specialClosure}', [FacilityScheduleController::class, 'destroySpecialClosure'])->name('specialClosures.destroy');

    // The numbers on the staff and admin home pages (cached for 5 minutes)
    Route::get('dashboard/summary', [AnalyticsController::class, 'index'])->name('dashboard.summary');

    // Admin only: staff and student accounts, booking rules
    Route::prefix('admin')->middleware('role:admin')->name('admin.')->group(function () {
        Route::get('settings', [OperationsController::class, 'settings'])->name('settings.show');
        Route::put('settings', [OperationsController::class, 'updateSettings'])->name('settings.update');

        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::get('staff/{user}', [StaffController::class, 'show'])->withTrashed()->name('staff.show');
        Route::match(['put', 'patch'], 'staff/{user}', [StaffController::class, 'update'])->name('staff.update');
        Route::delete('staff/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');
        Route::patch('staff/{user}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
        Route::patch('staff/{user}/activate', [StaffController::class, 'activate'])->name('staff.activate');
        Route::patch('staff/{user}/restore', [StaffController::class, 'restore'])->withTrashed()->name('staff.restore');

        Route::get('students', [StudentController::class, 'index'])->name('students.index');
        Route::get('students/{user}', [StudentController::class, 'show'])->withTrashed()->name('students.show');
        Route::match(['put', 'patch'], 'students/{user}', [StudentController::class, 'update'])->name('students.update');
        Route::delete('students/{user}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::patch('students/{user}/deactivate', [StudentController::class, 'deactivate'])->name('students.deactivate');
        Route::patch('students/{user}/activate', [StudentController::class, 'activate'])->name('students.activate');
        Route::patch('students/{user}/restore', [StudentController::class, 'restore'])->withTrashed()->name('students.restore');
        Route::post('students/{user}/ban', [StudentController::class, 'ban'])->name('students.ban');
        Route::post('students/{user}/unban', [StudentController::class, 'unban'])->name('students.unban');
    });
});
