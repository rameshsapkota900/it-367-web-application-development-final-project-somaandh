<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A student appeals one of their strikes.
 */
class StoreAppealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('appeal', $this->route('strike')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }
}
