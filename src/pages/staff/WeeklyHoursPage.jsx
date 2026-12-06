import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import DataTable from '@/components/ui/DataTable';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import HoursModal from '@/components/forms/HoursModal';
import useAsyncData from '@/hooks/useAsyncData';
import * as facilityService from '@/services/facility.service';
import { formatTime, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

/** The opening hours of each weekday. Holidays and closures are on their own page. */
export default function WeeklyHoursPage() {
  const hours = useAsyncData(() => facilityService.getOperatingHours(), []);
  const [editingDay, setEditingDay] = useState(null);
  const [notice, setNotice] = useState('');

  const saved = (text) => {
    setEditingDay(null);
    setNotice(text);
    hours.reload();
  };

  const columns = [
    { key: 'day_of_week', header: 'Day', render: (d) => <span className="font-semibold">{humanize(d.day_of_week.toLowerCase())}</span> },
    { key: 'opening_time', header: 'Opens', render: (d) => (d.is_closed ? <Badge>Closed</Badge> : formatTime(d.opening_time)) },
    { key: 'closing_time', header: 'Closes', render: (d) => (d.is_closed ? '—' : formatTime(d.closing_time)) },
    { key: 'edit', header: '', className: 'text-right', render: (d) => <Button size="sm" variant="secondary" onClick={() => setEditingDay(d)}>Edit</Button> },
  ];

  return (
    <AppLayout
      title="Weekly opening hours"
      description="A cycle must finish by closing time. Changes cancel affected bookings automatically, with no strike, and tell the students why."
      actions={<LinkButton to="/staff/hours" variant="secondary">Holidays and closures</LinkButton>}
    >
      <SuccessMessage message={notice} />
      <ErrorMessage message={hours.error ? getApiErrorMessage(hours.error) : ''} />

      <Card padded={false}>
        {hours.loading && !hours.data ? <LoadingState /> : <DataTable columns={columns} rows={hours.data || []} empty="No hours set." />}
      </Card>

      {editingDay && <HoursModal day={editingDay} onClose={() => setEditingDay(null)} onDone={saved} />}
    </AppLayout>
  );
}
