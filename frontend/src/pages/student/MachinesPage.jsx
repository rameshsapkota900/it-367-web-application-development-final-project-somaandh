import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import FacilityBanner from '@/components/facility/FacilityBanner';
import ReportIssueModal from '@/components/forms/ReportIssueModal';
import MachineStatusModal from '@/components/forms/MachineStatusModal';
import { useAuth } from '@/hooks/useAuth';
import useAsyncData from '@/hooks/useAsyncData';
import useLive from '@/hooks/useLive';
import * as machineService from '@/services/machine.service';
import { BOARD_BADGES, MACHINE_TYPES } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatCurrency, humanize } from '@/utils/format';
import { todayLocal } from '@/utils/time';

export default function MachinesPage() {
  const { user } = useAuth();
  const isStudent = user.role === 'student';
  const [date, setDate] = useState(todayLocal());
  const [type, setType] = useState('');
  const [reporting, setReporting] = useState(null);
  const [changing, setChanging] = useState(null);
  const [notice, setNotice] = useState('');
  const board = useAsyncData(() => machineService.getBoard({ date, type: type || undefined }), [date, type]);
  // Live board: a machine that is taken or freed shows up without a reload
  useLive({ reload: board.reload, reloadMs: 20_000, tickMs: 60_000 });
  const machines = board.data?.machines ?? [];

  const done = (message) => {
    setReporting(null);
    setChanging(null);
    setNotice(message);
    board.reload();
  };

  return (
    <AppLayout title="Machines" description={isStudent ? 'See what is free and book a start time.' : 'Live status of every washer and dryer.'}>
      <FacilityBanner facility={board.data?.facility} />
      <SuccessMessage message={notice} />

      <Card padded={false}>
        <div className="flex flex-wrap items-end gap-3 px-5 py-4">
          <Field label="Date" name="date" type="date" min={todayLocal()} value={date} onChange={(e) => setDate(e.target.value || todayLocal())} />
          <SelectField label="Type" name="type" className="min-w-40" value={type} onChange={(e) => setType(e.target.value)} options={[{ value: '', label: 'Washers and dryers' }, ...MACHINE_TYPES]} />
          <Button variant="secondary" onClick={board.reload}>Refresh</Button>
        </div>
      </Card>

      <ErrorMessage message={board.error ? getApiErrorMessage(board.error) : ''} />
      {board.loading && !board.data && <LoadingState label="Loading machines…" />}
      {board.data && machines.length === 0 && <Card><EmptyState>No machines match this filter.</EmptyState></Card>}

      <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
        {machines.map((machine) => {
          const badge = BOARD_BADGES[machine.badge] ?? BOARD_BADGES.available;
          const bookable = machine.status !== 'maintenance';
          return (
            <article key={machine.id} className="flex flex-col rounded-2xl border border-rule bg-paper p-5">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h2 className="font-display text-2xl font-semibold tracking-tight">{machine.machine_number}</h2>
                  <p className="text-sm text-ink-soft">{humanize(machine.machine_type)}, {machine.capacity_kg} kg</p>
                </div>
                <Badge tone={badge.tone}>{badge.label}</Badge>
              </div>
              <dl className="mt-4 grid grid-cols-2 gap-2 text-sm">
                <div><dt className="text-ink-soft">{machine.machine_type === 'dryer' ? 'Drying time' : 'Washing time'}</dt><dd className="font-semibold">{machine.cycle_minutes} min</dd></div>
                <div><dt className="text-ink-soft">Price</dt><dd className="font-semibold">{formatCurrency(machine.price)}</dd></div>
              </dl>
              <p className="mt-3 text-[13px] text-ink-soft">{machine.detail}</p>
              {machine.booked_slots.length > 0 && (
                <ul className="mt-2 flex flex-wrap gap-1.5" aria-label="Booked times">
                  {machine.booked_slots.map((slot) => (
                    <li key={slot.start_time} className="rounded-md bg-mist px-2 py-1 text-xs tabular-nums text-ink-soft">{slot.start_time}–{slot.end_time}</li>
                  ))}
                </ul>
              )}
              <div className="mt-auto flex flex-wrap gap-2 pt-5">
                {isStudent && bookable && <LinkButton to={`/machines/${machine.id}/book?date=${date}`} size="sm">Book {machine.machine_number}</LinkButton>}
                {!isStudent && (
                  <>
                    <Button size="sm" variant="secondary" onClick={() => setChanging(machine)}>Change status</Button>
                    <Button size="sm" variant="ghost" onClick={() => setReporting(machine)}>Report issue</Button>
                  </>
                )}
              </div>
            </article>
          );
        })}
      </div>

      {reporting && <ReportIssueModal machine={reporting} onClose={() => setReporting(null)} onDone={done} />}
      {changing && <MachineStatusModal machine={changing} onClose={() => setChanging(null)} onDone={done} />}
    </AppLayout>
  );
}
