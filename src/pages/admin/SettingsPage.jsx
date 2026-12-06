import { useEffect } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import Button from '@/components/ui/Button';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as adminService from '@/services/admin.service';
import { getApiErrorMessage } from '@/utils/apiError';

const BOOKING = [
  ['max_active_bookings', 'Upcoming bookings per student'],
  ['book_ahead_days', 'Days a student can book ahead'],
  ['cancellation_cutoff_minutes', 'Latest cancellation (minutes before start)'],
  ['reminder_minutes', 'Reminder (minutes before start)'],
];

const CHECK_IN = [
  ['check_in_before_minutes', 'Check-in opens (minutes before start)'],
  ['check_in_after_minutes', 'Check-in closes (minutes after start)'],
];

const MISSED = [
  ['strikes_before_ban', 'Strikes before booking is paused'],
  ['strike_expiry_days', 'Days a strike counts'],
  ['ban_days', 'Length of the pause (days)'],
  ['max_active_bookings_on_final_warning', 'Bookings allowed on a final warning'],
];

// The three columns share the height of the screen; if a screen is very short, a card scrolls inside itself
const COLUMN = 'lg:flex lg:min-h-0 lg:flex-col [&>div:last-child]:min-h-0 [&>div:last-child]:flex-1 [&>div:last-child]:overflow-y-auto';

/** A real on/off switch (still a checkbox underneath, so keyboards and screen readers get it for free). */
function Switch({ name, checked, onChange, label, hint }) {
  return (
    <label className="flex cursor-pointer items-start gap-4">
      <span className="relative mt-0.5 inline-flex h-6 w-11 shrink-0">
        <input type="checkbox" role="switch" name={name} checked={checked} onChange={onChange} className="peer sr-only" />
        <span className="absolute inset-0 rounded-full bg-rule transition-colors peer-checked:bg-rinse peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-rinse" />
        <span className="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5" />
      </span>
      <span className="min-w-0">
        <span className="block text-sm font-semibold text-ink">{label}</span>
        <span className="mt-1 block text-[13px] leading-relaxed text-ink-soft">{hint}</span>
      </span>
    </label>
  );
}

/**
 * Booking rules in three columns that fit one screen: booking, check-in with the missed-booking switch,
 * and what happens after a missed booking. Save sits at the top, next to the title.
 */
export default function SettingsPage() {
  const settings = useAsyncData(() => adminService.getSettings(), []);
  const { values, setValues, update } = useForm(null);
  const { run, busy, error, fieldErrors, notice } = useAction();

  useEffect(() => {
    if (settings.data) setValues(settings.data);
  }, [settings.data, setValues]);

  const submit = async (event) => {
    event.preventDefault();
    // Only send what changed
    const changed = Object.fromEntries(Object.entries(values).filter(([key, value]) => String(value) !== String(settings.data[key])));
    if (!Object.keys(changed).length) return;
    const { ok, result } = await run(() => adminService.saveSettings(changed), 'Settings saved.');
    if (ok) settings.setData(result);
  };

  const dirty = values && settings.data && Object.keys(values).some((key) => String(values[key]) !== String(settings.data[key]));

  const numberFields = (fields) => (
    <div className="space-y-4">
      {fields.map(([key, label]) => (
        <Field key={key} label={label} name={key} type="number" min="0" required value={values[key]} onChange={update(key)} error={fieldErrors[key]} />
      ))}
    </div>
  );

  return (
    <AppLayout
      fit
      title="Settings"
      description="Booking rules. Changes apply immediately."
      actions={values && <Button type="submit" form="settings-form" disabled={busy || !dirty}>{busy ? 'Saving…' : dirty ? 'Save changes' : 'Saved'}</Button>}
    >
      <ErrorMessage message={error || (settings.error ? getApiErrorMessage(settings.error) : '')} />
      <SuccessMessage message={notice} />
      {!values && !settings.error && <LoadingState />}
      {values && (
        <form id="settings-form" onSubmit={submit} className="grid gap-6 lg:min-h-0 lg:flex-1 lg:grid-cols-3 lg:grid-rows-1">
          <Card title="Booking" description="How many, how far ahead, and how late to cancel." className={COLUMN}>
            <div className="space-y-4">
              {numberFields(BOOKING)}
              <SelectField
                label="Start times every"
                name="start_time_step_minutes"
                value={values.start_time_step_minutes}
                onChange={update('start_time_step_minutes')}
                error={fieldErrors.start_time_step_minutes}
                options={[5, 10, 15, 20, 30, 60].map((n) => ({ value: n, label: `${n} minutes` }))}
              />
            </div>
          </Card>

          <div className="grid min-h-0 gap-6 lg:flex lg:flex-col">
            <Card title="Check-in" description="When students can scan the machine's QR code." className="lg:shrink-0">
              {numberFields(CHECK_IN)}
            </Card>
            <Card
              title="No-show policy"
              description="Strikes for missed bookings."
              actions={<Badge tone={values.no_show_policy_enabled ? 'green' : 'gray'}>{values.no_show_policy_enabled ? 'On' : 'Off'}</Badge>}
              className={COLUMN.replace('lg:flex-col', 'lg:flex-col lg:flex-1')}
            >
              <Switch
                name="no_show_policy_enabled"
                checked={Boolean(values.no_show_policy_enabled)}
                onChange={update('no_show_policy_enabled')}
                label="Give strikes automatically"
                hint="Students who do not check in within the window get a strike. Turn this on only after every machine has its QR code printed."
              />
            </Card>
          </div>

          <Card title="Missed bookings" description="What happens after repeated no-shows." className={COLUMN}>
            {numberFields(MISSED)}
          </Card>
        </form>
      )}
    </AppLayout>
  );
}
