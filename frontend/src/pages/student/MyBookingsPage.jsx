import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import Field from '@/components/ui/Field';
import Modal from '@/components/ui/Modal';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import LoadingState from '@/components/ui/LoadingState';
import EmptyState from '@/components/ui/EmptyState';
import useAsyncData from '@/hooks/useAsyncData';
import useLive from '@/hooks/useLive';
import { checkInStatus } from '@/utils/checkIn';
import useAction from '@/hooks/useAction';
import * as bookingService from '@/services/booking.service';
import { BOOKING_STATUS_TONES, bookingStatusLabel } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatSlot, humanize } from '@/utils/format';
import { todayLocal } from '@/utils/time';

const isUpcoming = (b) => ['confirmed', 'in_progress'].includes(b.status) && b.booking_date >= todayLocal();

/**
 * "Check in" only while the window is open (10 min before to 10 min after the start).
 * Before it: when it opens. After it: the booking was missed and the QR code no longer works.
 */
function CheckInAction({ booking, now, today }) {
  const status = checkInStatus(booking, now);
  if (!status) return null;

  if (status.state === 'open') {
    return <LinkButton to="/check-in" size="sm">Check in (until {status.closesAt})</LinkButton>;
  }
  if (status.state === 'closed') {
    return <span className="text-[13px] font-semibold text-danger">Check-in closed at {status.closesAt}</span>;
  }
  return booking.booking_date === today ? <span className="text-[13px] text-ink-soft">Check-in opens at {status.opensAt}</span> : null;
}

export default function MyBookingsPage() {
  const { data, loading, error, reload } = useAsyncData(() => bookingService.listBookings({ per_page: 100, sort: '-created_at' }), []);
  // Live: the check-in button follows the clock, and a missed booking changes status without a reload
  const now = useLive({ reload });
  const [tab, setTab] = useState('upcoming');
  const [cancelling, setCancelling] = useState(null);
  const [reason, setReason] = useState('');
  const [notice, setNotice] = useState('');
  const action = useAction();

  const all = data?.items || [];
  const rows = all.filter((b) => (tab === 'upcoming' ? isUpcoming(b) : !isUpcoming(b)));

  const close = () => {
    setCancelling(null);
    setReason('');
    action.reset();
  };

  const confirmCancel = async (event) => {
    event.preventDefault();
    const { ok } = await action.run(() => bookingService.cancelBooking(cancelling.id, reason));
    if (ok) {
      close();
      setNotice('Booking cancelled. The slot is free for others.');
      reload();
    }
  };

  return (
    <AppLayout title="My bookings" actions={<LinkButton to="/machines">Book a machine</LinkButton>}>
      <SuccessMessage message={notice} />
      <ErrorMessage message={error ? getApiErrorMessage(error) : ''} />
      <div role="tablist" aria-label="Booking list" className="flex gap-1">
        {[['upcoming', 'Upcoming'], ['history', 'History']].map(([key, label]) => (
          <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
            className={`rounded-[10px] px-4 py-2 text-sm font-semibold ${tab === key ? 'bg-ink text-white' : 'text-ink-soft hover:bg-paper'}`}>
            {label} ({all.filter((b) => (key === 'upcoming' ? isUpcoming(b) : !isUpcoming(b))).length})
          </button>
        ))}
      </div>

      <Card padded={false}>
        {loading && !data && <LoadingState />}
        {data && rows.length === 0 && <EmptyState>{tab === 'upcoming' ? 'You have no upcoming bookings.' : 'No past bookings yet.'}</EmptyState>}
        <ul>
          {rows.map((booking) => (
            <li key={booking.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
              <div>
                <p className="font-semibold">{booking.machine?.machine_number} <span className="font-normal text-ink-soft">{humanize(booking.machine?.machine_type)}</span></p>
                <p className="text-sm tabular-nums text-ink-soft">{formatSlot(booking)}</p>
                {booking.cancellation_reason && <p className="mt-1 text-[13px] text-ink-soft">Reason: {booking.cancellation_reason}</p>}
              </div>
              <div className="flex items-center gap-3">
                <Badge tone={BOOKING_STATUS_TONES[booking.status]}>{bookingStatusLabel(booking.status)}</Badge>
                <CheckInAction booking={booking} now={now} today={todayLocal()} />
                {booking.status === 'confirmed' && tab === 'upcoming' && checkInStatus(booking, now)?.state !== 'closed' && (
                  booking.can_be_cancelled
                    ? <Button size="sm" variant="danger" onClick={() => setCancelling(booking)}>Cancel</Button>
                    : <span className="text-[13px] text-ink-soft">Too close to cancel</span>
                )}
              </div>
            </li>
          ))}
        </ul>
      </Card>

      {cancelling && (
        <Modal open onClose={close} title="Cancel this booking?" description={`${cancelling.machine?.machine_number}, ${formatSlot(cancelling)}`}>
          <form onSubmit={confirmCancel} className="space-y-4">
            <ErrorMessage message={action.error} />
            <Field label="Reason (optional)" name="cancellation_reason" maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={close}>Keep booking</Button>
              <Button type="submit" variant="danger" disabled={action.busy}>{action.busy ? 'Cancelling…' : 'Cancel booking'}</Button>
            </div>
          </form>
        </Modal>
      )}
    </AppLayout>
  );
}
