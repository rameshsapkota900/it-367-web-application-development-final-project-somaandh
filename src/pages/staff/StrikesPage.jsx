import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import DataTable from '@/components/ui/DataTable';
import Pagination from '@/components/ui/Pagination';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as operations from '@/services/operations.service';
import { formatDateTime, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function StrikesPage() {
  const [filters, setFilters] = useState({ state: '', page: 1 });
  const [waiving, setWaiving] = useState(null);
  const [reason, setReason] = useState('');
  const [notice, setNotice] = useState('');
  const strikes = useAsyncData(() => operations.listStrikes({ page: filters.page, state: filters.state || undefined }), [filters]);
  const action = useAction();

  const close = () => {
    setWaiving(null);
    setReason('');
    action.reset();
  };

  const submit = async (event) => {
    event.preventDefault();
    const { ok } = await action.run(() => operations.waiveStrike(waiving.id, reason));
    if (ok) {
      close();
      setNotice('Strike removed.');
      strikes.reload();
    }
  };

  const columns = [
    { key: 'user', header: 'Student', render: (s) => (<><p className="font-semibold">{s.user?.name}</p><p className="text-[13px] text-ink-soft">{s.user?.email}</p></>) },
    { key: 'reason', header: 'Reason', render: (s) => (<><p>{s.reason}</p>{s.waive_reason && <p className="text-[13px] text-ink-soft">Removed: {s.waive_reason}</p>}</>) },
    { key: 'created_at', header: 'Given', render: (s) => formatDateTime(s.created_at) },
    { key: 'state', header: 'State', render: (s) => <Badge tone={s.state === 'active' ? 'red' : s.state === 'waived' ? 'green' : 'gray'}>{humanize(s.state)}</Badge> },
    { key: 'actions', header: '', render: (s) => s.state !== 'waived' && <Button size="sm" variant="secondary" onClick={() => setWaiving(s)}>Remove</Button> },
  ];

  return (
    <AppLayout fit title="Strikes" description="Strikes from missed bookings. Remove one when the student has a good reason.">
      <SuccessMessage message={notice} />
      <ErrorMessage message={strikes.error ? getApiErrorMessage(strikes.error) : ''} />
      <Card fill padded={false}>
        <div className="border-b border-rule px-5 py-4">
          <SelectField label="Show" name="state" className="max-w-56" value={filters.state} onChange={(e) => setFilters({ state: e.target.value, page: 1 })} options={[{ value: '', label: 'All strikes' }, { value: 'active', label: 'Counting now' }]} />
        </div>
        {strikes.loading && !strikes.data ? <LoadingState /> : <DataTable fill columns={columns} rows={strikes.data?.items || []} empty="No strikes recorded." />}
        <Pagination meta={strikes.data?.meta} noun="strikes" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>
      {waiving && (
        <Modal open onClose={close} title="Remove strike" description={`${waiving.user?.name}: ${waiving.reason}`}>
          <form onSubmit={submit} className="space-y-4">
            <ErrorMessage message={action.error} />
            <Field label="Reason for removing it" name="reason" required maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} error={action.fieldErrors.reason} />
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={close}>Cancel</Button>
              <Button type="submit" disabled={action.busy}>Remove strike</Button>
            </div>
          </form>
        </Modal>
      )}
    </AppLayout>
  );
}
