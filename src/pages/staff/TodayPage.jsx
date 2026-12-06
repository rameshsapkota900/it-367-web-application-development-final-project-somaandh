import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import KpiCard from '@/components/ui/KpiCard';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import ShiftCard from '@/components/staff/ShiftCard';
import AdminOverview from '@/components/admin/AdminOverview';
import WalkInModal from '@/components/forms/WalkInModal';
import { useAuth } from '@/hooks/useAuth';
import useAsyncData from '@/hooks/useAsyncData';
import useLive from '@/hooks/useLive';
import useAction from '@/hooks/useAction';
import * as bookingService from '@/services/booking.service';
import { BOOKING_STATUS_TONES, bookingStatusLabel } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatDate, formatTime } from '@/utils/format';
import { todayLocal } from '@/utils/time';

export default function TodayPage() {
  const { user } = useAuth();
  const isAdmin = user?.role === 'admin';
  const today = useAsyncData(() => bookingService.getToday(), []);
  // Live: arrivals, missed check-ins and walk-ins appear without a reload
  useLive({ reload: today.reload, reloadMs: 15_000, tickMs: 60_000 });
  const action = useAction();
  const [walkIn, setWalkIn] = useState(false);
  const [message, setMessage] = useState('');
  const counts = today.data?.meta?.counts ?? {};
  const groups = today.data?.groups ?? [];

  const act = async (task, success) => {
    setMessage('');
    const { ok } = await action.run(task);
    if (ok) {
      setMessage(success);
      today.reload();
    }
  };

  const buttonsFor = (booking) => {
    const name = booking.student?.name;
    if (booking.status === 'confirmed') {
      return [
        ['Mark arrived', 'secondary', () => bookingService.markArrived(booking.id), `${name} is checked in.`],
        ['No-show', 'danger', () => bookingService.markNoShow(booking.id), `${name} was marked as a no-show.`],
      ];
    }
    if (booking.status === 'in_progress' && !booking.is_walk_in) {
      return [['Undo check-in', 'ghost', () => bookingService.undoCheckIn(booking.id), 'Check-in removed.']];
    }
    if (booking.status === 'no_show') {
      return [['Undo no-show', 'secondary', () => bookingService.undoNoShow(booking.id), 'No-show removed and the strike waived.']];
    }
    return [];
  };

  return (
    <AppLayout
      title={isAdmin ? 'Overview' : 'Today'}
      description={isAdmin ? `The laundry room at a glance, and today's bookings for ${formatDate(todayLocal())}.` : `Bookings for ${formatDate(todayLocal())}, grouped by machine.`}
      actions={
        <>
          <Button variant="secondary" onClick={today.reload}>Refresh</Button>
          <Button onClick={() => setWalkIn(true)}>Record walk-in</Button>
        </>
      }
    >
      {/* One page for everyone in the room: the administrator also sees the overview above today's board */}
      {isAdmin && <AdminOverview />}
      {user?.role === 'staff' && <ShiftCard />}
      {isAdmin && <h2 className="pt-2 font-display text-xl font-semibold tracking-[-0.01em] text-ink">Today&apos;s bookings</h2>}
      <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <KpiCard label="Waiting" value={counts.confirmed ?? 0} />
        <KpiCard label="In progress" value={counts.in_progress ?? 0} />
        <KpiCard label="Completed" value={counts.completed ?? 0} />
        <KpiCard label="Missed" value={counts.no_show ?? 0} />
      </div>

      <SuccessMessage message={message} />
      <ErrorMessage message={action.error || (today.error ? getApiErrorMessage(today.error) : '')} />
      {today.loading && !today.data && <LoadingState />}
      {today.data && groups.length === 0 && (
        <Card><EmptyState title="No bookings today" action={<LinkButton to="/machines" variant="secondary">See the machines</LinkButton>}>New bookings appear here.</EmptyState></Card>
      )}

      {groups.map((group) => (
        <Card key={group.machine.id} title={group.machine.machine_number} padded={false}>
          <ul>
            {group.bookings.map((booking) => (
              <li key={booking.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-3.5 last:border-0">
                <div className="flex items-center gap-5">
                  <p className="w-28 font-semibold tabular-nums">{formatTime(booking.start_time)}–{formatTime(booking.end_time)}</p>
                  <div>
                    <p className="text-sm font-semibold">{booking.student?.name}</p>
                    <p className="text-[13px] text-ink-soft">{booking.student?.email}{booking.is_walk_in ? ' (walk-in)' : ''}</p>
                  </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <Badge tone={BOOKING_STATUS_TONES[booking.status]}>{bookingStatusLabel(booking.status)}</Badge>
                  {buttonsFor(booking).map(([label, variant, task, success]) => (
                    <Button key={label} size="sm" variant={variant} disabled={action.busy} onClick={() => act(task, success)}>{label}</Button>
                  ))}
                </div>
              </li>
            ))}
          </ul>
        </Card>
      ))}

      {walkIn && (
        <WalkInModal
          onClose={() => setWalkIn(false)}
          onDone={(text) => {
            setWalkIn(false);
            setMessage(text);
            today.reload();
          }}
        />
      )}
    </AppLayout>
  );
}
