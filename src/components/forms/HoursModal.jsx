import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import CheckboxField from '@/components/ui/CheckboxField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as facilityService from '@/services/facility.service';
import { formatTime, humanize } from '@/utils/format';

export default function HoursModal({ day, onClose, onDone }) {
  const { values, update } = useForm({ opening_time: formatTime(day.opening_time), closing_time: formatTime(day.closing_time), is_closed: day.is_closed });
  const { run, busy, error, fieldErrors } = useAction();
  const name = humanize(day.day_of_week.toLowerCase());

  const submit = async (event) => {
    event.preventDefault();
    const { ok, result } = await run(() => facilityService.updateOperatingHour(day.id, values));
    if (ok) onDone(`${name} updated.${result ? ` ${result} booking(s) cancelled and students notified.` : ''}`);
  };

  return (
    <Modal open onClose={onClose} title={`${name} hours`}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        <div className="grid grid-cols-2 gap-4">
          <Field label="Opens" name="opening_time" type="time" required value={values.opening_time} onChange={update('opening_time')} error={fieldErrors.opening_time} />
          <Field label="Closes" name="closing_time" type="time" required value={values.closing_time} onChange={update('closing_time')} error={fieldErrors.closing_time} />
        </div>
        <CheckboxField label="Closed all day" name="is_closed" checked={values.is_closed} onChange={update('is_closed')} />
        <p className="text-[13px] text-ink-soft">Bookings that no longer fit these hours are cancelled with no strike.</p>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy}>{busy ? 'Saving…' : 'Save hours'}</Button>
        </div>
      </form>
    </Modal>
  );
}
