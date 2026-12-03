<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff record a student using a free machine right now without a booking.
 */
class StoreWalkInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isStaffOrAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereNull('deleted_at')],
            'student_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'student')->whereNull('deleted_at')],
        ];
    }
}
