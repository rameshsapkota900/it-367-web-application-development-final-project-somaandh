<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Change one weekday's opening and closing time (or close the day).
 */
class UpdateOperatingHourRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('operatingHour')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'opening_time' => ['required', 'date_format:H:i,H:i:s'],
            'closing_time' => ['required', 'date_format:H:i,H:i:s', 'after:opening_time'],
            'is_closed' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'closing_time.after' => 'The closing time must be after the opening time.',
        ];
    }
}
