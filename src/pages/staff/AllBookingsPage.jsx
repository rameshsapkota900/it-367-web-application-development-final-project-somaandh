import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import FilterForm from '@/components/ui/FilterForm';
import DataTable from '@/components/ui/DataTable';
import Pagination from '@/components/ui/Pagination';
import ConfirmDialog from '@/components/ui/ConfirmDialog';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import { useAuth } from '@/hooks/useAuth';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import useAutoFilter from '@/hooks/useAutoFilter';
import * as bookingService from '@/services/booking.service';
import { BOOKING_STATUSES, BOOKING_STATUS_TONES, bookingStatusLabel } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatSlot } from '@/utils/format';

const EMPTY = { search: '', status: '', booking_date: '' };

export default function AllBookingsPage() {
  const { user } = useAuth();
  const { values, setValues, update } = useForm(EMPTY);
  const [filters, setFilters] = useState({ ...EMPTY, page: 1 });
  // No Filter button: the list follows the fields (a search waits until you stop typing)
  useAutoFilter(values, (next) => setFilters({ ...next, page: 1 }));
  const [confirm, setConfirm] = useState(null);
  const [notice, setNotice] = useState('');
  const bookings = useAsyncData(() => bookingService.listBookings(Object.fromEntries(Object.entries(filters).filter(([, v]) => v))), [filters]);
  const action = useAction();

  const close = () => {
    setConfirm(null);
    action.reset();
  };

  const runConfirmed = async () => {
    const { ok } = await action.run(confirm.task);
    if (ok) {
      setNotice(confirm.success);
      close();
      bookings.reload();
    }
  };

  const ask = (title, message, success, task, variant = 'primary') => setConfirm({ title, message, success, task, variant });

  const columns = [
    { key: 'student', header: 'Student', render: (b) => (<><p className="font-semibold">{b.student?.name}</p><p className="text-[13px] text-ink-soft">{b.student?.email}</p></>) },
    { key: 'machine', header: 'Machine', render: (b) => b.machine?.machine_number },
    { key: 'slot', header: 'When', render: (b) => <span className="whitespace-nowrap tabular-nums">{formatSlot(b)}</span> },
    {
      key: 'status', header: 'Status',
      render: (b) => (<><Badge tone={BOOKING_STATUS_TONES[b.status]}>{bookingStatusLabel(b.status)}</Badge>{b.cancellation_reason && <p className="mt-1 max-w-56 text-xs text-ink-soft">{b.cancellation_reason}</p>}</>),
    },
    {
      key: 'actions', header: 'Actions',
      render: (b) => (
        <div className="flex gap-1.5">
          {b.status === 'confirmed' && (
            <Button size="sm" variant="danger" onClick={() => ask('Cancel this booking?', `${b.student?.name}, ${b.machine?.machine_number}, ${formatSlot(b)}.`, 'Booking cancelled.', () => bookingService.cancelBooking(b.id, 'Cancelled by the laundry staff'), 'danger')}>Cancel</Button>
          )}
          {b.status === 'in_progress' && (
            <Button size="sm" variant="secondary" onClick={() => ask('Mark as completed?', `${b.student?.name} on ${b.machine?.machine_number}.`, 'Booking completed.', () => bookingService.updateBooking(b.id, { status: 'completed' }))}>Complete</Button>
          )}
          {user.role === 'admin' && (
            <Button size="sm" variant="ghost" onClick={() => ask('Delete this booking record?', 'This permanently removes the record.', 'Booking deleted.', () => bookingService.deleteBooking(b.id), 'danger')}>Delete</Button>
          )}
        </div>
      ),
    },
  ];

  return (
    <AppLayout fit title="Bookings" description="Every booking, newest date first.">
      <SuccessMessage message={notice} />
      <ErrorMessage message={bookings.error ? getApiErrorMessage(bookings.error) : ''} />
      <Card fill padded={false}>
        <FilterForm active={JSON.stringify(values) !== JSON.stringify(EMPTY)} onClear={() => setValues(EMPTY)}>
          <Field label="Search" name="search" placeholder="Student or machine" value={values.search} onChange={update('search')} className="min-w-52 flex-1" />
          <SelectField label="Status" name="status" value={values.status} onChange={update('status')} options={[{ value: '', label: 'All statuses' }, ...BOOKING_STATUSES]} className="min-w-44" />
          <Field label="Date" name="booking_date" type="date" value={values.booking_date} onChange={update('booking_date')} />
        </FilterForm>
        {bookings.loading && !bookings.data ? <LoadingState /> : <DataTable fill columns={columns} rows={bookings.data?.items || []} empty="No bookings match these filters." />}
        <Pagination meta={bookings.data?.meta} noun="bookings" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>
      <ConfirmDialog open={Boolean(confirm)} title={confirm?.title} message={confirm?.message} variant={confirm?.variant} busy={action.busy} error={action.error} onConfirm={runConfirmed} onClose={close} />
    </AppLayout>
  );
}
