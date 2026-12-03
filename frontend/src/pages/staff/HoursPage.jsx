import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import LinkButton from '@/components/ui/LinkButton';
import ConfirmDialog from '@/components/ui/ConfirmDialog';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import ClosureModal from '@/components/forms/ClosureModal';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as facilityService from '@/services/facility.service';
import { humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function HoursPage() {
  const closures = useAsyncData(() => facilityService.listClosures(), []);
  const [editingClosure, setEditingClosure] = useState(null); // {} = new
  const [removing, setRemoving] = useState(null);
  const [notice, setNotice] = useState('');
  const action = useAction();

  const saved = (text) => {
    setEditingClosure(null);
    setNotice(text);
    closures.reload();
  };

  const remove = async () => {
    const { ok } = await action.run(() => facilityService.deleteClosure(removing.id));
    if (ok) {
      setRemoving(null);
      saved('Closure removed. Those times can be booked again.');
    }
  };

  return (
    <AppLayout title="Holidays and closures" description="Changes cancel affected bookings automatically, with no strike, and tell the students why."
      actions={(
        <>
          <LinkButton to="/staff/hours/weekly" variant="secondary">Weekly hours</LinkButton>
          <Button onClick={() => setEditingClosure({})}>Add holiday or closure</Button>
        </>
      )}>
      <SuccessMessage message={notice} />
      <ErrorMessage message={closures.error ? getApiErrorMessage(closures.error) : ''} />

      <Card title="Holidays and closures" padded={false}>
        {closures.loading && !closures.data && <LoadingState />}
        {closures.data?.length === 0 && <EmptyState>No closures added.</EmptyState>}
        <ul>
          {closures.data?.map((closure) => (
            <li key={closure.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
              <div className="border-l-[3px] border-signal pl-4">
                <p className="font-semibold">{closure.closure_name}</p>
                <p className="text-[13px] tabular-nums text-ink-soft">{closure.label}{closure.is_recurring ? ', every year' : ''}</p>
                {closure.reason && <p className="mt-1 max-w-[60ch] text-sm">{closure.reason}</p>}
              </div>
              <div className="flex items-center gap-2">
                <Badge tone="yellow">{humanize(closure.type)}</Badge>
                <Button size="sm" variant="secondary" onClick={() => setEditingClosure(closure)}>Edit</Button>
                <Button size="sm" variant="ghost" onClick={() => setRemoving(closure)}>Delete</Button>
              </div>
            </li>
          ))}
        </ul>
      </Card>

      {editingClosure && <ClosureModal closure={editingClosure} onClose={() => setEditingClosure(null)} onDone={saved} />}
      <ConfirmDialog open={Boolean(removing)} title="Delete this closure?" message={`${removing?.closure_name ?? ''}. Bookings already cancelled are not restored.`} confirmLabel="Delete" variant="danger" busy={action.busy} error={action.error} onConfirm={remove} onClose={() => { setRemoving(null); action.reset(); }} />
    </AppLayout>
  );
}
