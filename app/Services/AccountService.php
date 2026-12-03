<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\AccountDeactivated;
use App\Notifications\PasswordChanged;
use App\Notifications\StaffAccountCreated;
use App\Support\SafeNotify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Account life-cycle managed by admins: create staff, deactivate, reactivate,
 * soft delete and restore, plus password changes. History (bookings,
 * attendance) is always kept.
 */
class AccountService
{
    public function __construct(protected CancellationService $cancellations) {}

    /**
     * Create a staff account. If no password is given a temporary one is
     * generated and returned once; the staff member must change it at first login.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, temporary_password: string|null}
     */
    public function createStaff(array $data): array
    {
        $generated = empty($data['password']) ? Str::password(12, symbols: false) : null;

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'employee_id' => $data['employee_id'] ?? null,
            'password' => $generated ?? $data['password'],
            'role' => 'staff',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        SafeNotify::send($user, new StaffAccountCreated);

        return ['user' => $user, 'temporary_password' => $generated];
    }

    public function deactivate(User $target, User $actor): User
    {
        $this->guard($target, $actor, 'deactivate');

        return DB::transaction(function () use ($target) {
            $target->update(['is_active' => false]);
            $this->endAccess($target);
            SafeNotify::send($target, new AccountDeactivated);

            return $target;
        });
    }

    public function activate(User $target): User
    {
        $target->update(['is_active' => true]);

        return $target;
    }

    public function delete(User $target, User $actor): void
    {
        $this->guard($target, $actor, 'delete');

        DB::transaction(function () use ($target) {
            $this->endAccess($target);
            $target->delete();
        });
    }

    public function restore(User $target): User
    {
        $target->restore();

        return $target;
    }

    /**
     * Change the password, clear the "must change" flag and sign out every other device.
     */
    public function changePassword(User $user, string $newPassword, ?int $keepTokenId = null): void
    {
        $user->update(['password' => $newPassword, 'must_change_password' => false]);

        $user->tokens()->when($keepTokenId, fn ($q) => $q->where('id', '!=', $keepTokenId))->delete();

        SafeNotify::send($user, new PasswordChanged);
    }

    /**
     * Revoke tokens, close an open shift and remove machine assignments.
     */
    protected function endAccess(User $target): void
    {
        $target->tokens()->delete();

        AttendanceRecord::query()
            ->where('staff_id', $target->id)
            ->whereNull('clock_out')
            ->get()
            ->each(function (AttendanceRecord $shift) {
                $clockOutTime = now();

                $shift->update([
                    'clock_out' => $clockOutTime,
                    'duration_seconds' => $shift->elapsedSecondsUntil($clockOutTime),
                ]);
            });

        // A student who can no longer sign in must not keep holding machine slots
        $target->waitlistEntries()->delete();

        Booking::query()
            ->where('student_id', $target->id)
            ->where('status', 'confirmed')
            ->whereDate('booking_date', '>=', now()->toDateString())
            ->with(['machine', 'student'])
            ->get()
            ->filter(fn (Booking $b) => $b->startsAt()->isFuture())
            ->each(fn (Booking $b) => $this->cancellations->cancelBySystem($b, 'The account was closed', offerSlotToWaitlist: true));
    }

    /**
     * Admins can never lock themselves out or remove the last active admin.
     *
     * @throws ValidationException
     */
    protected function guard(User $target, User $actor, string $action): void
    {
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['user' => ["You cannot {$action} your own account."]]);
        }

        if ($target->isAdmin() && User::query()->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['user' => ["You cannot {$action} the last active admin."]]);
        }
    }
}
