import Modal from '@/components/ui/Modal';
import SelectField from '@/components/ui/SelectField';
import TextAreaField from '@/components/ui/TextAreaField';
import CheckboxField from '@/components/ui/CheckboxField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as operations from '@/services/operations.service';
import { SEVERITIES } from '@/constants/statuses';

/** Report a machine problem. Pass `machine`, or `machines` to let the user choose one. */
export default function ReportIssueModal({ machine, machines = [], onClose, onDone }) {
  const { values, update } = useForm({ machineId: machine?.id ?? '', description: '', severity: 'medium', setMaintenance: false });
  const { run, busy, error, fieldErrors } = useAction();

  const submit = async (event) => {
    event.preventDefault();
    const { ok, result } = await run(() =>
      operations.reportIssue(values.machineId, {
        description: values.description,
        severity: values.severity,
        set_maintenance: values.setMaintenance,
      }),
    );
    if (ok) {
      const cancelled = result.meta?.cancelled_bookings ?? 0;
      onDone(`Issue reported.${cancelled ? ` ${cancelled} upcoming booking(s) were cancelled and the students notified.` : ''}`);
    }
  };

  return (
    <Modal open onClose={onClose} title={machine ? `Report a problem on ${machine.machine_number}` : 'Report a machine problem'}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        {!machine && (
          <SelectField label="Machine" name="machine_id" required value={values.machineId} onChange={update('machineId')}
            options={[{ value: '', label: 'Choose a machine' }, ...machines.map((m) => ({ value: m.id, label: m.machine_number }))]} />
        )}
        <TextAreaField label="What is wrong?" name="description" required value={values.description} onChange={update('description')} error={fieldErrors.description} />
        <SelectField label="Severity" name="severity" options={SEVERITIES} value={values.severity} onChange={update('severity')} error={fieldErrors.severity} />
        <CheckboxField label="Take the machine out of service now" hint="Upcoming bookings are cancelled with no strike and students are notified." name="set_maintenance" checked={values.setMaintenance} onChange={update('setMaintenance')} />
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy || !values.machineId}>{busy ? 'Sending…' : 'Report issue'}</Button>
        </div>
      </form>
    </Modal>
  );
}
