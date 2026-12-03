<?php

namespace App\Http\Requests;

use App\Models\SpecialClosure;

/**
 * Edit a closure. Only the fields sent are changed; the from–to window is re-checked as a whole.
 */
class UpdateSpecialClosureRequest extends StoreSpecialClosureRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('specialClosure')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return collect(parent::rules())
            ->map(fn (array $rules) => array_merge(['sometimes'], array_values(array_filter(
                $rules,
                fn ($rule) => ! in_array($rule, ['required', 'sometimes'], true) && ! (is_string($rule) && str_starts_with($rule, 'after_or_equal')),
            ))))
            ->all();
    }

    protected function currentValues(): array
    {
        /** @var SpecialClosure $closure */
        $closure = $this->route('specialClosure');

        return $closure->only(['start_day', 'start_time', 'end_day', 'end_time', 'is_recurring']);
    }
}
