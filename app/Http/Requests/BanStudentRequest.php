<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An admin bans a student from booking for a number of days.
 */
class BanStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('discipline', $this->route('user')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
