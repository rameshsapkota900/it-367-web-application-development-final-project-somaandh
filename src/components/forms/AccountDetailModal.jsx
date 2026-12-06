import { useState } from 'react';
import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import StandingSummary from '@/components/student/StandingSummary';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as adminService from '@/services/admin.service';
import { BOOKING_STATUS_TONES, bookingStatusLabel } from '@/constants/statuses';
import { formatDateTime, formatDuration, formatSlot } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

/** The person's details, one per row. */
function DetailRows({ rows }) {
  return (
    <dl className="mb-5 divide-y divide-rule rounded-[10px] border border-rule text-sm">
      {rows.map(([label, value]) => (
        <div key={label} className="flex items-baseline gap-4 px-4 py-2.5">
          <dt className="w-32 shrink-0 text-ink-soft">{label}</dt>
          <dd className="min-w-0 break-words font-medium text-ink">{value || <span className="font-normal text-ink-soft">Not added</span>}</dd>
        </div>
      ))}
    </dl>
  );
}

export default function AccountDetailModal({ kind, account, onClose, onChanged }) {
  const detail = useAsyncData(() => adminService.getAccount(kind, account.id), [account.id]);
  const [days, setDays] = useState(7);
  const [reason, setReason] = useState('');
  const action = useAction();
  const data = detail.data;

  const change = async (task, success) => {
    const { ok } = await action.run(task, success);
    if (ok) {
      setReason('');
      detail.reload();
      onChanged();
    }
  };

  return (
    <Modal open onClose={onClose} size="lg" title={account.name} description={account.email}>
      <ErrorMessage message={action.error || (detail.error ? getApiErrorMessage(detail.error) : '')} className="mb-4" />
      <SuccessMessage message={action.notice} className="mb-4" />
      {!data && !detail.error && <LoadingState />}
      {data && (
        <DetailRows
          rows={
            kind === 'staff'
              ? [['Phone number', data.phone ?? account.phone], ['Employee ID', data.employee_id ?? account.employee_id]]
              : [['Student ID', data.student_id ?? account.student_id], ['Room number', data.dorm_room ?? account.dorm_room], ['Phone number', data.phone ?? account.phone]]
          }
        />
      )}
      {data && kind === 'staff' && (
        <div className="space-y-5 text-sm">
          <p><strong>{formatDuration(data.duration_seconds_this_month)}</strong> this month. {data.is_clocked_in ? <Badge tone="yellow">On shift now</Badge> : 'Not on shift.'}</p>
          <div>
            <h3 className="font-semibold">Recent shifts</h3>
            <ul className="mt-1 space-y-1 text-ink-soft">
              {data.recent_shifts.length === 0 && <li>No shifts yet.</li>}
              {data.recent_shifts.map((s) => <li key={s.id}>{formatDateTime(s.clock_in)}: {s.duration_seconds != null ? formatDuration(s.duration_seconds) : 'open'}</li>)}
            </ul>
          </div>
        </div>
      )}
      {data && kind === 'students' && (
        <div className="space-y-5 text-sm">
          <StandingSummary standing={data.standing} />
          <p className="text-ink-soft">Missed bookings in total: {data.no_show_count}</p>
          <div>
            <h3 className="font-semibold">Recent bookings</h3>
            <ul className="mt-1 divide-y divide-rule">
              {data.recent_bookings.length === 0 && <li className="py-1 text-ink-soft">No bookings yet.</li>}
              {data.recent_bookings.slice(0, 5).map((b) => (
                <li key={b.id} className="flex items-center justify-between gap-3 py-2">
                  <span>{b.machine?.machine_number}, {formatSlot(b)}</span>
                  <Badge tone={BOOKING_STATUS_TONES[b.status]}>{bookingStatusLabel(b.status)}</Badge>
                </li>
              ))}
            </ul>
          </div>
          {data.standing.is_banned ? (
            <Button variant="secondary" disabled={action.busy} onClick={() => change(() => adminService.unbanStudent(account.id), 'Booking access restored.')}>Lift the booking pause</Button>
          ) : (
            <form className="space-y-3 rounded-[10px] border border-rule p-4" onSubmit={(e) => { e.preventDefault(); change(() => adminService.banStudent(account.id, Number(days), reason), 'Booking paused and the student notified.'); }}>
              <h3 className="font-semibold">Pause booking</h3>
              <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                <Field label="Days" name="days" type="number" min="1" max="365" required value={days} onChange={(e) => setDays(e.target.value)} error={action.fieldErrors.days} />
                <Field label="Reason" name="reason" required maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} error={action.fieldErrors.reason} />
              </div>
              <Button type="submit" variant="danger" disabled={action.busy}>Pause booking</Button>
            </form>
          )}
        </div>
      )}
    </Modal>
  );
}
