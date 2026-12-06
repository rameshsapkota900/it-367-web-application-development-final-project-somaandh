import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as attendanceService from '@/services/attendance.service';
import { formatDateTime, formatDuration } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

/** The signed-in person's open shift with clock in / clock out. */
export default function ShiftCard({ onChange }) {
  const shift = useAsyncData(() => attendanceService.getCurrentShift(), []);
  const action = useAction();
  const current = shift.data;

  const toggle = async () => {
    const { ok } = await action.run(() => (current ? attendanceService.clockOut() : attendanceService.clockIn()), (result) =>
      current ? `Clocked out. ${formatDuration(result.duration_seconds)} recorded.` : 'Clocked in.');
    if (ok) {
      await shift.reload();
      onChange?.();
    }
  };

  return (
    <div className="rounded-2xl border border-rule bg-paper px-5 py-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="font-semibold">{shift.loading && shift.data === undefined ? 'Checking your shift…' : current ? 'You are on shift' : 'You are not clocked in'}</p>
          <p className="text-[13px] text-ink-soft">{current ? `Since ${formatDateTime(current.clock_in)}. An open shift ends automatically when the laundry closes.` : action.notice || 'Clock in when you start work. This is possible only while the laundry is open.'}</p>
        </div>
        <Button variant={current ? 'danger' : 'primary'} disabled={action.busy || (shift.loading && shift.data === undefined)} onClick={toggle}>
          {current ? 'Clock out' : 'Clock in'}
        </Button>
      </div>
      <ErrorMessage message={action.error || (shift.error ? getApiErrorMessage(shift.error) : '')} className="mt-3" />
    </div>
  );
}
