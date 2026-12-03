<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Authenticated users can submit a booking request.
        // Specific role permissions are enforced via BookingPolicy.
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Soft-deleted machines cannot be booked
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereNull('deleted_at')],
            'booking_date' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i:s,H:i'],
            // No end_time: the server calculates it as start_time + the machine's cycle_minutes.
            'student_id' => ['sometimes', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'machine_id.required' => 'A valid machine selection is required.',
            'machine_id.exists' => 'The selected machine does not exist.',
            'booking_date.required' => 'The booking date is required.',
            'booking_date.date_format' => 'The booking date must be in YYYY-MM-DD format.',
            'booking_date.after_or_equal' => 'The booking date cannot be in the past.',
            'start_time.required' => 'A start time is required.',
            'start_time.date_format' => 'The start time must be in HH:MM format.',
        ];
    }
}
