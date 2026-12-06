import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as machineService from '@/services/machine.service';
import { MACHINE_STATUSES, MACHINE_TYPES } from '@/constants/statuses';

export default function MachineFormModal({ machine, onClose, onDone }) {
  const { values, update } = useForm({
    machine_number: machine?.machine_number ?? '',
    machine_type: machine?.machine_type ?? 'washer',
    capacity_kg: machine?.capacity_kg ?? 12,
    cycle_minutes: machine?.cycle_minutes ?? 30,
    price: machine?.price ?? 30,
    status: machine?.status ?? 'available',
  });
  const { run, busy, error, fieldErrors } = useAction();

  const submit = async (event) => {
    event.preventDefault();
    const { ok } = await run(() => (machine ? machineService.updateMachine(machine.id, values) : machineService.createMachine(values)));
    if (ok) onDone(`${values.machine_number} ${machine ? 'updated' : 'added'}.`);
  };

  return (
    <Modal open onClose={onClose} size="lg" title={machine ? `Edit ${machine.machine_number}` : 'Add a machine'} description="A booking lasts exactly one cycle.">
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Machine number" name="machine_number" required maxLength={50} placeholder="WM-05" value={values.machine_number} onChange={update('machine_number')} error={fieldErrors.machine_number} />
          <SelectField label="Type" name="machine_type" options={MACHINE_TYPES} value={values.machine_type} onChange={update('machine_type')} error={fieldErrors.machine_type} />
          <Field label="Capacity (kg)" name="capacity_kg" type="number" min="1" max="50" required value={values.capacity_kg} onChange={update('capacity_kg')} error={fieldErrors.capacity_kg} />
          <Field label={values.machine_type === 'dryer' ? 'Drying time (minutes)' : 'Washing time (minutes)'} name="cycle_minutes" type="number" min="10" max="180" step="5" required value={values.cycle_minutes} onChange={update('cycle_minutes')} error={fieldErrors.cycle_minutes} />
          <Field label="Price (THB)" name="price" type="number" min="0" max="999.99" step="0.01" required value={values.price} onChange={update('price')} error={fieldErrors.price} />
          <SelectField label="Status" name="status" options={MACHINE_STATUSES} value={values.status} onChange={update('status')} error={fieldErrors.status} />
        </div>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy}>{busy ? 'Saving…' : machine ? 'Save changes' : 'Add machine'}</Button>
        </div>
      </form>
    </Modal>
  );
}
