<?php

namespace App\Http\Requests;

use App\Models\MachineIssue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Move an issue to in progress or resolved.
 */
class UpdateMachineIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('machineIssue')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(MachineIssue::STATUSES)],
            'resolution_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
