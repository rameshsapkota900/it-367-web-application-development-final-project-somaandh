<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        // Profile and account details are shown to the user themself and to staff/admins only
        $private = $viewer !== null && ($viewer->id === $this->id || $viewer->isStaffOrAdmin());
        $isAdminViewer = $viewer?->isAdmin() ?? false;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'phone' => $this->when($private, $this->phone),
            'student_id' => $this->when($private, $this->student_id),
            'dorm_room' => $this->when($private, $this->dorm_room),
            'employee_id' => $this->when($private, $this->employee_id),
            'is_active' => $this->when($private, (bool) ($this->is_active ?? true)),
            'must_change_password' => $this->when($private, (bool) $this->must_change_password),
            'is_banned' => $this->when($private, $this->isBanned()),
            'banned_until' => $this->when($private, $this->isBanned() ? $this->banned_until?->toIso8601String() : null),
            'ban_reason' => $this->when($private && $this->isBanned(), $this->ban_reason),
            'deleted_at' => $this->when($isAdminViewer, $this->deleted_at?->toIso8601String()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
