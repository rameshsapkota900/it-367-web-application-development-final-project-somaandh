import { useState } from 'react';
import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as bookingService from '@/services/booking.service';
import * as machineService from '@/services/machine.service';

/** A student using a free machine right now, without a booking. */
export default function WalkInModal({ onClose, onDone }) {
  const [machineId, setMachineId] = useState('');
  const [search, setSearch] = useState('');
  const [student, setStudent] = useState(null);
  const machines = useAsyncData(() => machineService.listMachines({ per_page: 100 }), []);
  const matches = useAsyncData(() => (search.trim().length >= 2 ? bookingService.lookupStudents(search.trim()) : Promise.resolve([])), [search]);
  const action = useAction();
  const bookable = (machines.data?.items || []).filter((m) => !['maintenance', 'out_of_service'].includes(m.status));

  const submit = async (event) => {
    event.preventDefault();
    const { ok, result } = await action.run(() => bookingService.createWalkIn(Number(machineId), student.id));
    if (ok) onDone(`Walk-in recorded for ${student.name} until ${result.end_time.slice(0, 5)}.`);
  };

  return (
    <Modal open onClose={onClose} title="Record a walk-in" description="The cycle starts now and the student is checked in.">
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={action.error} />
        <SelectField label="Machine" name="machine_id" required value={machineId} onChange={(e) => setMachineId(e.target.value)}
          options={[{ value: '', label: 'Choose a machine' }, ...bookable.map((m) => ({ value: m.id, label: `${m.machine_number} (${m.cycle_minutes} min)` }))]} />
        {student ? (
          <div className="flex items-center justify-between gap-3 rounded-[10px] bg-rinse-wash px-4 py-3 text-sm">
            <span><strong>{student.name}</strong> {student.email}</span>
            <Button size="sm" variant="ghost" onClick={() => setStudent(null)}>Change</Button>
          </div>
        ) : (
          <div>
            <Field label="Find the student" name="student_search" placeholder="Name, email or student ID" value={search} onChange={(e) => setSearch(e.target.value)} autoComplete="off" />
            <ul className="mt-2 max-h-48 overflow-y-auto">
              {(matches.data || []).map((match) => (
                <li key={match.id}>
                  <button type="button" onClick={() => setStudent(match)} className="w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-mist">
                    <strong>{match.name}</strong> <span className="text-ink-soft">{match.email}</span>
                  </button>
                </li>
              ))}
              {search.trim().length >= 2 && !matches.loading && matches.data?.length === 0 && <li className="px-3 py-2 text-sm text-ink-soft">No student found.</li>}
            </ul>
          </div>
        )}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={action.busy || !machineId || !student}>{action.busy ? 'Saving…' : 'Start cycle'}</Button>
        </div>
      </form>
    </Modal>
  );
}
