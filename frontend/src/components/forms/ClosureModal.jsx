import { useState } from 'react';
import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import TextAreaField from '@/components/ui/TextAreaField';
import CheckboxField from '@/components/ui/CheckboxField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as facilityService from '@/services/facility.service';
import { CLOSURE_TYPES } from '@/constants/statuses';
import { todayLocal } from '@/utils/time';
import { formatTime } from '@/utils/format';

/** Add or edit a closure. Saving first shows how many bookings it will cancel. */
export default function ClosureModal({ closure, onClose, onDone }) {
  const editing = Boolean(closure.id);
  const { values, update } = useForm({
    closure_name: closure.closure_name ?? '',
    reason: closure.reason ?? '',
    type: closure.type ?? 'holiday',
    start_day: closure.start_day ?? todayLocal(),
    start_time: closure.start_time ? formatTime(closure.start_time) : '00:00',
    end_day: closure.end_day ?? todayLocal(),
    end_time: closure.end_time ? formatTime(closure.end_time) : '23:59',
    is_recurring: closure.is_recurring ?? false,
  });
  const [preview, setPreview] = useState(null);
  const { run, busy, error, fieldErrors } = useAction();

  // Any edit makes the preview out of date
  const change = (key) => (event) => {
    setPreview(null);
    update(key)(event);
  };

  const submit = async (event) => {
    event.preventDefault();
    if (!preview) {
      const { ok, result } = await run(() => facilityService.previewClosure(values));
      if (ok) setPreview(result);
      return;
    }
    const { ok, result } = await run(() => facilityService.saveClosure(closure.id, values));
    if (ok) onDone(`Closure saved.${result ? ` ${result} booking(s) cancelled and students notified.` : ''}`);
  };

  return (
    <Modal open onClose={onClose} size="lg" title={editing ? 'Edit closure' : 'Add holiday or closure'} description="Students see the title, reason and times.">
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        <div className="grid gap-4 sm:grid-cols-[2fr_1fr]">
          <Field label="Title" name="closure_name" required maxLength={150} value={values.closure_name} onChange={change('closure_name')} error={fieldErrors.closure_name} />
          <SelectField label="Type" name="type" options={CLOSURE_TYPES} value={values.type} onChange={change('type')} />
        </div>
        <TextAreaField label="Reason shown to students" name="reason" rows={2} maxLength={500} value={values.reason} onChange={change('reason')} error={fieldErrors.reason} />
        <div className="grid grid-cols-2 gap-4">
          <Field label="From date" name="start_day" type="date" required value={values.start_day} onChange={change('start_day')} error={fieldErrors.start_day} />
          <Field label="From time" name="start_time" type="time" required value={values.start_time} onChange={change('start_time')} error={fieldErrors.start_time} />
          <Field label="To date" name="end_day" type="date" required min={values.start_day} value={values.end_day} onChange={change('end_day')} error={fieldErrors.end_day} />
          <Field label="To time" name="end_time" type="time" required value={values.end_time} onChange={change('end_time')} error={fieldErrors.end_time} />
        </div>
        <CheckboxField label="Repeats every year" name="is_recurring" checked={values.is_recurring} onChange={change('is_recurring')} />
        {preview && (
          <p role="status" className="rounded-[10px] bg-signal-wash px-4 py-3 text-sm text-signal">
            {preview.count === 0
              ? 'No upcoming bookings are affected.'
              : `${preview.count} booking(s) will be cancelled for ${preview.students.map((s) => s.name).join(', ')}. They are told the reason and get no strike.`}
          </p>
        )}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy}>{busy ? 'Working…' : preview ? 'Save closure' : 'Check affected bookings'}</Button>
        </div>
      </form>
    </Modal>
  );
}
