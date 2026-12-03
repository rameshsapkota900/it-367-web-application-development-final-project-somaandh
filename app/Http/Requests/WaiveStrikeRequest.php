<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Remove a strike; a reason is required.
 */
class WaiveStrikeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('waive', $this->route('strike')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
