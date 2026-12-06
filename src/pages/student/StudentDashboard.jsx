import { Link } from 'react-router-dom';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import EmptyState from '@/components/ui/EmptyState';
import FacilityBanner from '@/components/facility/FacilityBanner';
import StandingSummary from '@/components/student/StandingSummary';
import { useAuth } from '@/hooks/useAuth';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import useLive from '@/hooks/useLive';
import { checkInStatus, openForCheckIn } from '@/utils/checkIn';
import * as bookingService from '@/services/booking.service';
import * as facilityService from '@/services/facility.service';
import * as operations from '@/services/operations.service';
import { BOOKING_STATUS_TONES, bookingStatusLabel } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatDate, formatSlot, humanize } from '@/utils/format';
import { todayLocal } from '@/utils/time';

/** The check-in window of one booking, in a few words. */
function CheckInHint({ booking, now }) {
  const status = checkInStatus(booking, now);
  if (!status || (status.state === 'upcoming' && booking.booking_date !== todayLocal())) return null;
  if (status.state === 'open') return <LinkButton to="/check-in" size="sm">Check in until {status.closesAt}</LinkButton>;
  if (status.state === 'closed') return <span className="text-[13px] font-semibold text-danger">Check-in closed</span>;
  return <span className="text-[13px] text-ink-soft">Check-in from {status.opensAt}</span>;
}

export default function StudentDashboard() {
  const { user } = useAuth();
  const bookings = useAsyncData(() => bookingService.listBookings({ sort: 'booking_date', per_page: 100 }), []);
  const facility = useAsyncData(() => facilityService.getFacilityStatus(), []);
  const standing = useAsyncData(() => operations.getStanding(), []);
  const waitlist = useAsyncData(() => operations.listWaitlist(), []);
  const action = useAction();
  // Live: statuses, standing and the check-in button follow the clock without a reload
  const now = useLive({ reload: bookings.reload });
  useLive({ reload: standing.reload, reloadMs: 30_000, tickMs: 60_000 });
  const canCheckIn = openForCheckIn(bookings.data?.items || [], now).length > 0;

  const upcoming = (bookings.data?.items || [])
    .filter((b) => ['confirmed', 'in_progress'].includes(b.status) && b.booking_date >= todayLocal())
    .sort((a, b) => `${a.booking_date}${a.start_time}`.localeCompare(`${b.booking_date}${b.start_time}`));

  const leave = async (id) => {
    const { ok } = await action.run(() => operations.leaveWaitlist(id));
    if (ok) waitlist.reload();
  };

  return (
    <AppLayout
      title={`Hello, ${user.name.split(' ')[0]}`}
      description="Your next laundry slots and anything you need to know today."
      actions={
        <>
          {canCheckIn && <LinkButton to="/check-in">Scan QR to check in</LinkButton>}
          <LinkButton to="/machines" variant={canCheckIn ? 'secondary' : 'primary'}>Book a machine</LinkButton>
        </>
      }
    >
      <FacilityBanner facility={facility.data} />

      <div className="grid gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Card title="Upcoming bookings" padded={false} actions={<LinkButton to="/bookings" size="sm" variant="secondary">All bookings</LinkButton>}>
          {bookings.loading && !bookings.data && <LoadingState />}
          <ErrorMessage message={bookings.error ? getApiErrorMessage(bookings.error) : ''} className="m-5" />
          {bookings.data && upcoming.length === 0 && (
            <EmptyState title="No bookings yet" action={<LinkButton to="/machines">Find a free machine</LinkButton>}>
              Pick a washer or dryer and a start time.
            </EmptyState>
          )}
          <ul>
            {upcoming.map((booking) => (
              <li key={booking.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
                <div>
                  <p className="font-semibold">{booking.machine?.machine_number} <span className="font-normal text-ink-soft">{humanize(booking.machine?.machine_type)}</span></p>
                  <p className="text-sm tabular-nums text-ink-soft">{formatSlot(booking)}</p>
                </div>
                <div className="flex items-center gap-3">
                  <CheckInHint booking={booking} now={now} />
                  <Badge tone={BOOKING_STATUS_TONES[booking.status]}>{bookingStatusLabel(booking.status)}</Badge>
                </div>
              </li>
            ))}
          </ul>
        </Card>

        <div className="space-y-6">
          <Card title="Your standing" actions={<Link to="/standing" className="text-[13px] font-semibold text-rinse hover:text-rinse-deep">Details</Link>}>
            {standing.loading && !standing.data ? <LoadingState /> : <StandingSummary standing={standing.data} />}
          </Card>

          <Card title="Waiting for a slot" description="You are told when someone cancels." padded={false}>
            <ErrorMessage message={action.error} className="m-5" />
            {(waitlist.data || []).length === 0 && <EmptyState>Join a waitlist from the booking page when a day is full.</EmptyState>}
            <ul>
              {(waitlist.data || []).map((entry) => (
                <li key={entry.id} className="flex items-center justify-between gap-3 border-b border-rule px-5 py-3 text-sm last:border-0">
                  <span>{humanize(entry.machine_type)} on {formatDate(entry.booking_date)}{entry.notified_at ? ' (slot freed)' : ''}</span>
                  <Button size="sm" variant="ghost" onClick={() => leave(entry.id)}>Remove</Button>
                </li>
              ))}
            </ul>
          </Card>
        </div>
      </div>
    </AppLayout>
  );
}
