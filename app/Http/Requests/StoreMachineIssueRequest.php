<?php

namespace App\Http\Requests;

use App\Models\MachineIssue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff report a problem on a machine; optionally take it out of service straight away.
 */
class StoreMachineIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MachineIssue::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:1000'],
            'severity' => ['sometimes', 'string', Rule::in(MachineIssue::SEVERITIES)],
            'set_maintenance' => ['sometimes', 'boolean'],
        ];
    }
}
