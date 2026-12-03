<?php

namespace App\Http\Requests;

use App\Models\SpecialClosure;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add a holiday or closure: title, reason shown to students, type, and a from–to date and time.
 */
class StoreSpecialClosureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SpecialClosure::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'closure_name' => ['required', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
            'type' => ['sometimes', 'string', Rule::in(SpecialClosure::TYPES)],
            'start_day' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_day'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
            'is_recurring' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Compare full date-times: the closure must end after it starts and, unless
     * it repeats every year, must end in the future.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $data = array_merge($this->currentValues(), $validator->validated());
                $from = Carbon::parse($data['start_day'].' '.$data['start_time']);
                $to = Carbon::parse($data['end_day'].' '.$data['end_time']);

                if ($to->lte($from)) {
                    $validator->errors()->add('end_time', 'The closure must end after it starts.');
                } elseif (! ($data['is_recurring'] ?? false) && $to->isPast()) {
                    $validator->errors()->add('end_day', 'The closure must end in the future.');
                }
            },
        ];
    }

    /**
     * Existing values (used when only some fields are updated).
     *
     * @return array<string, mixed>
     */
    protected function currentValues(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start_time.date_format' => 'The start time must be in HH:MM format.',
            'end_time.date_format' => 'The end time must be in HH:MM format.',
            'end_day.after_or_equal' => 'The closure cannot end before it starts.',
        ];
    }
}
