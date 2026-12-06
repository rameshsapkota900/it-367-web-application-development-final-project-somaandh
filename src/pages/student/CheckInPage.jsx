import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import ErrorMessage from '@/components/ui/ErrorMessage';
import LoadingState from '@/components/ui/LoadingState';
import QrScanner from '@/components/student/QrScanner';
import useAction from '@/hooks/useAction';
import useAsyncData from '@/hooks/useAsyncData';
import useLive from '@/hooks/useLive';
import * as bookingService from '@/services/booking.service';
import { checkInStatus, nextCheckIn, openForCheckIn } from '@/utils/checkIn';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatTime } from '@/utils/format';
import { todayLocal } from '@/utils/time';

/**
 * Check in to a booking. The student scans the machine's QR code here (camera or a
 * photo), or with the phone's own camera, which opens /check-in?machine=…&token=…
 *
 * Scanning is only offered while one of today's bookings is inside its check-in window
 * (10 minutes before to 10 minutes after the start). Outside it the page says when
 * the window opens, or that it has closed and the booking was missed.
 */
export default function CheckInPage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const machine = params.get('machine');
  const token = params.get('token');
  const { run, busy, error, reset } = useAction();
  const [booking, setBooking] = useState(null);

  const today = useAsyncData(() => bookingService.listBookings({ booking_date: todayLocal(), per_page: 50, sort: 'start_time' }), []);
  const now = useLive({ reload: today.reload, reloadMs: 30_000, tickMs: 5_000 });

  const bookings = today.data?.items || [];
  const open = openForCheckIn(bookings, now);
  const next = nextCheckIn(bookings, now);
  const missed = bookings.filter((b) => checkInStatus(b, now)?.state === 'closed');

  const checkIn = async (code) => {
    const { ok, result } = await run(() => bookingService.checkIn(code.machine, code.token));
    if (ok) {
      setBooking(result);
      today.reload();
    }
  };

  // A code scanned inside the app is checked in straight away
  const scanned = (code) => {
    navigate(`/check-in?machine=${encodeURIComponent(code.machine)}&token=${encodeURIComponent(code.token)}`, { replace: true });
    checkIn(code);
  };

  const scanAgain = () => {
    reset();
    setBooking(null);
    navigate('/check-in', { replace: true });
  };

  const forMachine = (number) => open.find((b) => b.machine?.machine_number === number);

  let body;
  if (booking) {
    body = (
      <div role="status">
        <p className="font-display text-3xl font-semibold tracking-tight text-rinse-deep">You&apos;re checked in</p>
        <p className="mt-2 text-[15px]">
          {booking.machine?.machine_number} is yours until <strong>{formatTime(booking.end_time)}</strong>.
        </p>
        <div className="mt-5"><LinkButton to="/dashboard">Done</LinkButton></div>
      </div>
    );
  } else if (today.loading && !today.data) {
    body = <LoadingState label="Looking for today's bookings…" />;
  } else if (today.error) {
    body = <ErrorMessage message={getApiErrorMessage(today.error)} />;
  } else if (open.length === 0) {
    // Nothing to check in to right now: the QR code would be refused, so no scanner
    body = (
      <div role="status">
        <p className="font-display text-2xl font-semibold tracking-tight">Check-in is not open</p>
        {next ? (
          <p className="mt-2 text-[15px]">
            Your next booking is <strong>{next.machine?.machine_number}</strong> at {formatTime(next.start_time)}. Check-in opens at{' '}
            <strong>{checkInStatus(next, now).opensAt}</strong> and closes at {checkInStatus(next, now).closesAt}.
          </p>
        ) : (
          <p className="mt-2 text-[15px] text-ink-soft">You have no booking waiting for check-in today.</p>
        )}
        {missed.length > 0 && (
          <p className="mt-3 rounded-[10px] bg-danger-wash p-3 text-sm text-danger">
            Check-in closed for {missed.map((b) => `${b.machine?.machine_number} at ${formatTime(b.start_time)} (closed ${checkInStatus(b, now).closesAt})`).join(', ')}.
            A booking that is not checked in within 10 minutes of its start is counted as missed.
          </p>
        )}
        <div className="mt-5 flex flex-wrap gap-2">
          <LinkButton to="/bookings" variant="secondary">My bookings</LinkButton>
          <LinkButton to="/machines">Book a machine</LinkButton>
        </div>
      </div>
    );
  } else if (machine && token) {
    const target = forMachine(machine);
    body = (
      <>
        <p className="text-sm text-ink-soft">Machine</p>
        <p className="font-display text-4xl font-semibold tracking-tight">{machine}</p>
        <ErrorMessage message={error} className="mt-4" />
        {busy ? (
          <LoadingState label="Checking in…" />
        ) : (
          <div className="mt-5 flex flex-wrap gap-2">
            <Button size="lg" onClick={() => checkIn({ machine, token })}>{error ? 'Try again' : `Check in to ${machine}`}</Button>
            <Button size="lg" variant="secondary" onClick={scanAgain}>Scan another code</Button>
          </div>
        )}
        <p className="mt-3 text-[13px] text-ink-soft">
          {target ? `Check-in for ${machine} closes at ${checkInStatus(target, now).closesAt}.` : `Your open booking is on ${open.map((b) => b.machine?.machine_number).join(', ')}.`}
        </p>
      </>
    );
  } else {
    body = (
      <>
        <p className="mb-4 rounded-[10px] bg-rinse-wash p-3 text-sm">
          Check in to{' '}
          {open.map((b, i) => (
            <span key={b.id}>
              {i > 0 && ', '}
              <strong>{b.machine?.machine_number}</strong> before {checkInStatus(b, now).closesAt}
            </span>
          ))}
          .
        </p>
        <QrScanner onCode={scanned} />
        <p className="mt-5 text-center text-[13px] text-ink-soft">
          Cannot scan? Take a photo of the code instead, or ask the laundry attendant to mark you as arrived.
        </p>
      </>
    );
  }

  return (
    <AppLayout title="Check in" description="Scan the QR code on your machine within 10 minutes of your start time, or the booking counts as missed.">
      <Card className="max-w-xl">{body}</Card>
    </AppLayout>
  );
}
