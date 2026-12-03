<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMachineRequest extends FormRequest
{
    /**
     * Fields only an administrator may change.
     */
    public const DETAIL_FIELDS = ['machine_number', 'machine_type', 'capacity_kg', 'price', 'cycle_minutes'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->isStaffOrAdmin()) {
            return false;
        }

        // Admins edit everything; staff may only change the status (maintenance, back to available ...)
        return $user->isAdmin() || $this->only(self::DETAIL_FIELDS) === [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $machine = $this->route('machine');
        $machineId = is_object($machine) ? $machine->id : $machine;

        return [
            'machine_number' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('machines', 'machine_number')->ignore($machineId)->whereNull('deleted_at')],
            'machine_type' => ['sometimes', 'required', 'string', 'in:washer,dryer'],
            'capacity_kg' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999.99'],
            'cycle_minutes' => ['sometimes', 'required', 'integer', 'min:10', 'max:180', 'multiple_of:5'],
            // Retiring a machine (out of service) takes it off the staff board, so it is an admin decision
            'status' => ['sometimes', 'required', 'string', $this->user()?->isAdmin() ? 'in:available,in_use,maintenance,out_of_service' : 'in:available,in_use,maintenance'],
        ];
    }
}
