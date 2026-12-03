import { useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Field from '@/components/ui/Field';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import LoadingState from '@/components/ui/LoadingState';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as machineService from '@/services/machine.service';
import * as bookingService from '@/services/booking.service';
import * as operations from '@/services/operations.service';
import { todayLocal } from '@/utils/time';
import { formatCurrency, formatDate, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

const addDays = (iso, days) => {
  const [y, m, d] = iso.split('-').map(Number);
  const date = new Date(y, m - 1, d + days);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

export default function BookMachinePage() {
  const { id } = useParams();
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const today = todayLocal();
  const [date, setDate] = useState(searchParams.get('date') >= today ? searchParams.get('date') : today);
  const [slot, setSlot] = useState(null);
  const machine = useAsyncData(() => machineService.getMachine(id), [id]);
  const slots = useAsyncData(() => bookingService.getAvailableSlots(id, date), [id, date]);
  const booking = useAction();
  const waitlist = useAction();
  const info = machine.data;
  const available = slots.data?.date === date ? slots.data.slots : [];

  const chooseDate = (value) => {
    setDate(value || today);
    setSlot(null);
    booking.reset();
    waitlist.reset();
  };

  const confirm = async () => {
    const { ok, result } = await booking.run(() => bookingService.createBooking({ machine_id: Number(id), booking_date: date, start_time: slot.start_time }));
    if (ok) navigate(`/bookings/${result.id}/confirm`, { replace: true, state: { booking: result } });
    else {
      setSlot(null);
      slots.reload(); // someone may have taken the slot
    }
  };

  return (
    <AppLayout
      title={info ? `Book ${info.machine_number}` : 'Book a machine'}
      description={info ? `${humanize(info.machine_type)}, ${info.capacity_kg} kg. ${info.cycle_minutes}-minute cycle, ${formatCurrency(info.price)}.` : undefined}
      actions={<LinkButton to="/machines" variant="secondary">All machines</LinkButton>}
    >
      <ErrorMessage message={machine.error ? getApiErrorMessage(machine.error, 'Machine not found.') : ''} />

      <div className="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <Card title="Choose a start time" description="Only times that are free and finish before closing are shown.">
          <Field label="Date" name="booking_date" type="date" className="max-w-56" min={today} max={addDays(today, 7)} value={date} onChange={(e) => chooseDate(e.target.value)} />

          <div className="mt-5">
            {slots.loading && <LoadingState label="Finding free times…" />}
            <ErrorMessage message={slots.error ? getApiErrorMessage(slots.error) : ''} />
            {!slots.loading && !slots.error && available.length === 0 && (
              <div className="rounded-[10px] bg-mist p-5">
                <p className="font-semibold">No free times on {formatDate(date)}</p>
                <p className="mt-1 text-sm text-ink-soft">{slots.data?.closed_reason ?? 'Every slot is taken or the room is closed for the rest of the day.'}</p>
                {info && !slots.data?.closed_reason && (
                  <Button className="mt-4" variant="secondary" disabled={waitlist.busy}
                    onClick={() => waitlist.run(() => operations.joinWaitlist(info.machine_type, date), 'You are on the waitlist. You will be told if a slot frees up.')}>
                    Tell me if a {info.machine_type} slot frees up
                  </Button>
                )}
                <SuccessMessage message={waitlist.notice} className="mt-3" />
                <ErrorMessage message={waitlist.error} className="mt-3" />
              </div>
            )}
            {!slots.loading && available.length > 0 && (
              <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                {available.map((option) => (
                  <li key={option.start_time}>
                    <button
                      type="button"
                      onClick={() => setSlot(option)}
                      aria-pressed={slot?.start_time === option.start_time}
                      className={`w-full rounded-[10px] border py-2.5 text-sm font-semibold tabular-nums focus-visible:outline-2 focus-visible:outline-rinse ${
                        slot?.start_time === option.start_time ? 'border-rinse bg-rinse text-white' : 'border-rule bg-paper hover:border-rinse'
                      }`}
                    >
                      {option.start_time}
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </Card>

        <Card title="Your booking" className="h-fit">
          <ErrorMessage message={booking.error} className="mb-4" />
          {slot && info ? (
            <>
              <p className="font-display text-4xl font-semibold tabular-nums tracking-tight">{slot.start_time} – {slot.end_time}</p>
              <p className="mt-1 text-sm text-ink-soft">{formatDate(date)} on {info.machine_number}</p>
              <p className="mt-1 text-sm text-ink-soft">Price {formatCurrency(info.price)}</p>
              <Button size="lg" className="mt-5 w-full" disabled={booking.busy} onClick={confirm}>
                {booking.busy ? 'Booking…' : 'Confirm booking'}
              </Button>
              <p className="mt-3 text-[13px] text-ink-soft">You can cancel up to 30 minutes before the start.</p>
            </>
          ) : (
            <p className="text-sm text-ink-soft">Pick a start time to see when your cycle finishes.</p>
          )}
        </Card>
      </div>
    </AppLayout>
  );
}
