<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * QR check-in: the code on the machine carries its number and secret token.
 */
class CheckInRequest extends FormRequest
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
            'machine_number' => ['required', 'string', 'max:50'],
            'token' => ['required', 'string', 'max:64'],
        ];
    }
}
