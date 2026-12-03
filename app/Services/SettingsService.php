<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Booking rules: defaults from config/laundry.php, overridden by rows in
 * the `settings` table. The merged result is cached and the cache is
 * cleared whenever an admin changes a rule.
 */
class SettingsService
{
    public const CACHE_KEY = 'laundry_settings_v1';

    /**
     * Values already read during this request (the service is a scoped singleton),
     * so a list of 100 bookings does not read the cache 100 times.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $loaded = null;

    /**
     * Validation rules for each editable setting.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'max_active_bookings' => ['integer', 'min:1', 'max:10'],
            'max_active_bookings_on_final_warning' => ['integer', 'min:0', 'max:10'],
            'cancellation_cutoff_minutes' => ['integer', 'min:0', 'max:1440'],
            'book_ahead_days' => ['integer', 'min:1', 'max:60'],
            'start_time_step_minutes' => ['integer', 'in:5,10,15,20,30,60'],
            'check_in_before_minutes' => ['integer', 'min:0', 'max:60'],
            'check_in_after_minutes' => ['integer', 'min:1', 'max:60'],
            'strike_expiry_days' => ['integer', 'min:1', 'max:365'],
            'strikes_before_ban' => ['integer', 'min:1', 'max:10'],
            'ban_days' => ['integer', 'min:1', 'max:365'],
            'reminder_minutes' => ['integer', 'min:5', 'max:1440'],
            'no_show_policy_enabled' => ['boolean'],
        ];
    }

    /**
     * Every setting with its current value.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->loaded ??= Cache::rememberForever(self::CACHE_KEY, function () {
            $values = config('laundry.settings');

            foreach (Setting::query()->get() as $setting) {
                if (array_key_exists($setting->key, $values)) {
                    $values[$setting->key] = $setting->value;
                }
            }

            return $values;
        });
    }

    public function get(string $key): mixed
    {
        $all = $this->all();

        if (! array_key_exists($key, $all)) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }

        return $all[$key];
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Save changed settings and clear the cache.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function update(array $values): array
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, config('laundry.settings'))) {
                throw new InvalidArgumentException("Unknown setting [{$key}].");
            }

            $default = config("laundry.settings.{$key}");
            $value = is_bool($default) ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : (int) $value;

            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->forget();

        return $this->all();
    }

    public function forget(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }
}
