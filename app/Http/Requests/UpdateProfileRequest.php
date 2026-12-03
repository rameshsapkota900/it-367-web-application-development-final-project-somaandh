<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A student gives their own student ID, room number and phone number (staff have an employee ID set by the admin).
 * Nothing is asked at registration; the Account page collects these.
 */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'student';
    }

    protected function prepareForValidation(): void
    {
        foreach (['student_id', 'dorm_room', 'phone'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'string', 'max:30', Rule::unique('users', 'student_id')->ignore($this->user()?->id)],
            'dorm_room' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()-]{5,29}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'student_id.unique' => 'This student ID is already used by another account.',
            'phone.regex' => 'Enter a phone number with digits only (spaces, brackets, dashes and a leading + are fine).',
        ];
    }
}
