import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import DataTable from '@/components/ui/DataTable';
import Pagination from '@/components/ui/Pagination';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import ShiftCard from '@/components/staff/ShiftCard';
import { useAuth } from '@/hooks/useAuth';
import useAsyncData from '@/hooks/useAsyncData';
import * as attendanceService from '@/services/attendance.service';
import { formatDateTime, formatDuration } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function AttendancePage() {
  const { user } = useAuth();
  const [page, setPage] = useState(1);
  const shifts = useAsyncData(() => attendanceService.listShifts({ page }), [page]);
  const isAdmin = user.role === 'admin';

  const columns = [
    ...(isAdmin ? [{ key: 'staff', header: 'Staff member', render: (s) => s.staff?.name }] : []),
    { key: 'clock_in', header: 'Clocked in', render: (s) => formatDateTime(s.clock_in) },
    { key: 'clock_out', header: 'Clocked out', render: (s) => (s.clock_out ? (
      <span>
        {formatDateTime(s.clock_out)}
        {s.auto_clocked_out && <span className="ml-2 text-xs text-ink-soft">(automatic, at closing time)</span>}
      </span>
    ) : <Badge tone="yellow">On shift</Badge>) },
    { key: 'duration_seconds', header: 'Hours', render: (s) => formatDuration(s.duration_seconds) },
  ];

  return (
    <AppLayout fit title={isAdmin ? 'Staff attendance' : 'Attendance'} description={isAdmin ? 'Shifts of every staff member. Only staff clock in and out.' : 'Your shifts.'}>
      {/* Clocking in and out is for staff only; an admin just reviews the staff's shifts */}
      {!isAdmin && <ShiftCard onChange={shifts.reload} />}
      <ErrorMessage message={shifts.error ? getApiErrorMessage(shifts.error) : ''} />
      <Card fill title="Shift history" padded={false}>
        {shifts.loading && !shifts.data ? <LoadingState /> : <DataTable fill columns={columns} rows={shifts.data?.items || []} empty="No shifts recorded yet." />}
        <Pagination meta={shifts.data?.meta} noun="shifts" onChange={setPage} />
      </Card>
    </AppLayout>
  );
}
