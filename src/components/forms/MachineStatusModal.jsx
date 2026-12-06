import { useState } from 'react';
import Modal from '@/components/ui/Modal';
import SelectField from '@/components/ui/SelectField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import { useAuth } from '@/hooks/useAuth';
import * as machineService from '@/services/machine.service';
import { MACHINE_STATUSES } from '@/constants/statuses';

export default function MachineStatusModal({ machine, onClose, onDone }) {
  const [status, setStatus] = useState(machine.status);
  const { run, busy, error } = useAction();
  const { user } = useAuth();
  // A machine taken out of service leaves the staff board, so only an admin can retire (or bring back) one
  const options = MACHINE_STATUSES.filter((option) => option.value !== 'out_of_service' || user?.role === 'admin' || machine.status === 'out_of_service');
  const unbookable = status === 'maintenance' || status === 'out_of_service';

  const submit = async (event) => {
    event.preventDefault();
    const { ok, result } = await run(() => machineService.updateMachine(machine.id, { status }));
    if (ok) onDone(`${machine.machine_number} updated.${result.cancelled ? ` ${result.cancelled} booking(s) cancelled and students notified.` : ''}`);
  };

  return (
    <Modal open onClose={onClose} title={`Status of ${machine.machine_number}`}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        <SelectField label="Status" name="status" options={options} value={status} onChange={(e) => setStatus(e.target.value)}
          hint={unbookable ? 'Upcoming bookings on this machine will be cancelled with no strike.' : undefined} />
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy || status === machine.status}>{busy ? 'Saving…' : 'Save status'}</Button>
        </div>
      </form>
    </Modal>
  );
}
