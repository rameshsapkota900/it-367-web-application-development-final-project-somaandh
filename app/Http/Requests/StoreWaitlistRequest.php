<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A student joins the waitlist for any washer or dryer slot on a date.
 */
class StoreWaitlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isStudent() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'machine_type' => ['required', 'in:washer,dryer'],
            'booking_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }
}
