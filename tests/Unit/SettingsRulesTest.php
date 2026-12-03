<?php

namespace Tests\Unit;

use App\Http\Requests\UpdateMachineRequest;
use App\Models\Machine;
use App\Services\SettingsService;
use Tests\TestCase;

/**
 * Guards against the booking-rule defaults, the validation rules and the
 * machine form drifting apart when someone adds a setting or a field.
 */
class SettingsRulesTest extends TestCase
{
    public function test_every_setting_has_a_default_and_a_validation_rule(): void
    {
        $defaults = array_keys(config('laundry.settings'));
        $rules = array_keys(SettingsService::rules());

        sort($defaults);
        sort($rules);

        $this->assertSame($defaults, $rules, 'A setting needs both a default in config/laundry.php and a rule in SettingsService::rules()');
    }

    public function test_the_defaults_pass_their_own_validation_rules(): void
    {
        $validator = validator(config('laundry.settings'), SettingsService::rules());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_the_documented_defaults(): void
    {
        $settings = config('laundry.settings');

        $this->assertSame(2, $settings['max_active_bookings']);
        $this->assertSame(1, $settings['max_active_bookings_on_final_warning']);
        $this->assertSame(30, $settings['cancellation_cutoff_minutes']);
        $this->assertSame(7, $settings['book_ahead_days']);
        $this->assertSame(15, $settings['start_time_step_minutes']);
        $this->assertSame(10, $settings['check_in_before_minutes']);
        $this->assertSame(10, $settings['check_in_after_minutes']);
        $this->assertSame(30, $settings['strike_expiry_days']);
        $this->assertSame(3, $settings['strikes_before_ban']);
        $this->assertSame(7, $settings['ban_days']);
        $this->assertFalse($settings['no_show_policy_enabled'], 'The test suite starts with the policy off (the real default is on, see config/laundry.php)');
    }

    public function test_staff_detail_fields_are_real_machine_columns(): void
    {
        $fillable = (new Machine)->getFillable();

        foreach (UpdateMachineRequest::DETAIL_FIELDS as $field) {
            $this->assertContains($field, $fillable, "{$field} is protected for staff but is not a machine column");
        }

        $this->assertNotContains('status', UpdateMachineRequest::DETAIL_FIELDS, 'Staff must be able to change the status');
    }

    public function test_a_new_machine_is_available_by_default(): void
    {
        $this->assertSame('available', (new Machine)->status);
    }
}
