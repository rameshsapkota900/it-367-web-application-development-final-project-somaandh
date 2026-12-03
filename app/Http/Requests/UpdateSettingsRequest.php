<?php

namespace App\Http\Requests;

use App\Services\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * An admin changes one or more booking rules.
 */
class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return collect(SettingsService::rules())
            ->map(fn (array $rules) => array_merge(['sometimes'], $rules))
            ->all();
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $known = array_intersect(array_keys($this->all()), array_keys(SettingsService::rules()));

                if ($known === []) {
                    $validator->errors()->add('settings', 'Send at least one setting to change.');

                    return;
                }

                // Check the result as a whole: the new values on top of the current ones
                $merged = array_merge(app(SettingsService::class)->all(), $this->only($known));

                if ((int) $merged['max_active_bookings_on_final_warning'] > (int) $merged['max_active_bookings']) {
                    $validator->errors()->add('max_active_bookings_on_final_warning', 'The limit during a final warning cannot be higher than the normal limit.');
                }

                if ((int) $merged['reminder_minutes'] < (int) $merged['check_in_before_minutes']) {
                    $validator->errors()->add('reminder_minutes', 'The reminder must come at or before the moment check-in opens.');
                }
            },
        ];
    }
}
