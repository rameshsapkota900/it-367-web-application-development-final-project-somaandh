import { useLocation, useParams } from 'react-router-dom';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import LinkButton from '@/components/ui/LinkButton';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAsyncData from '@/hooks/useAsyncData';
import * as bookingService from '@/services/booking.service';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatCurrency, formatDate, formatTime } from '@/utils/format';
import { addMinutesToTime } from '@/utils/time';
import { clockOf } from '@/utils/checkIn';

export default function ConfirmationPage() {
  const { id } = useParams();
  const fromState = useLocation().state?.booking;
  // Works after a fresh booking, and on refresh by loading the booking by id.
  const { data: booking, loading, error } = useAsyncData(
    () => (fromState && String(fromState.id) === id ? Promise.resolve(fromState) : bookingService.getBooking(id)),
    [id],
  );

  return (
    <AppLayout title="Booking confirmed" description="Keep this reference. A reminder arrives before your turn.">
      <ErrorMessage message={error ? getApiErrorMessage(error, 'Could not load the booking.') : ''} />
      {loading && <LoadingState />}
      {booking && (
        <Card className="max-w-2xl">
          <p className="text-sm text-ink-soft">Reference #{booking.id}</p>
          <p className="mt-1 font-display text-4xl font-semibold tabular-nums tracking-tight">
            {formatTime(booking.start_time)} – {formatTime(booking.end_time)}
          </p>
          <p className="mt-1 text-[15px]">
            {formatDate(booking.booking_date)} on <strong>{booking.machine?.machine_number}</strong>
            {booking.machine?.price != null && `, ${formatCurrency(booking.machine.price)}`}
          </p>
          <p className="mt-5 rounded-[10px] bg-mist p-4 text-sm text-ink-soft">
            When you arrive, scan the QR code on {booking.machine?.machine_number} to check in. Check-in opens at{' '}
            <strong>{clockOf(booking.check_in_opens_at) || addMinutesToTime(formatTime(booking.start_time), 1430)}</strong> and closes at{' '}
            <strong>{clockOf(booking.check_in_closes_at) || addMinutesToTime(formatTime(booking.start_time), 10)}</strong>. After that the QR code no longer works and the booking
            counts as missed. If your phone cannot scan, ask the laundry attendant.
          </p>
          <div className="mt-6 flex flex-wrap gap-2">
            <LinkButton to="/bookings">My bookings</LinkButton>
            <LinkButton to="/machines" variant="secondary">Book another machine</LinkButton>
          </div>
        </Card>
      )}
    </AppLayout>
  );
}
