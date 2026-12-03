<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMachineRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Only admins may create new machines (same rule as MachinePolicy::create)
        return $this->user() !== null && $this->user()->isAdmin();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'machine_number' => ['required', 'string', 'max:50', Rule::unique('machines', 'machine_number')->whereNull('deleted_at')],
            'machine_type' => ['required', 'string', 'in:washer,dryer'],
            'capacity_kg' => ['required', 'integer', 'min:1', 'max:50'],
            'price' => ['required', 'numeric', 'min:0', 'max:999.99'],
            // Wash/dry time of one cycle; a booking lasts exactly this long
            'cycle_minutes' => ['required', 'integer', 'min:10', 'max:180', 'multiple_of:5'],
            'status' => ['sometimes', 'string', 'in:available,in_use,maintenance,out_of_service'],
        ];
    }
}
