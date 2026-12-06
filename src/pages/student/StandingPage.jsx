import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import TextAreaField from '@/components/ui/TextAreaField';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import StandingSummary from '@/components/student/StandingSummary';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as operations from '@/services/operations.service';
import { formatDateTime, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

const STATE_TONES = { active: 'red', waived: 'green', used_for_ban: 'yellow', expired: 'gray' };

export default function StandingPage() {
  const standing = useAsyncData(() => operations.getStanding(), []);
  const [appealing, setAppealing] = useState(null);
  const [message, setMessage] = useState('');
  const [notice, setNotice] = useState('');
  const action = useAction();
  const strikes = standing.data?.strikes || [];

  const close = () => {
    setAppealing(null);
    setMessage('');
    action.reset();
  };

  const submit = async (event) => {
    event.preventDefault();
    const { ok } = await action.run(() => operations.appealStrike(appealing.id, message));
    if (ok) {
      close();
      setNotice('Your appeal was sent. An administrator will review it.');
      standing.reload();
    }
  };

  return (
    <AppLayout title="Missed bookings" description="Strikes count for 30 days. You can appeal a strike once, within 48 hours.">
      <SuccessMessage message={notice} />
      <ErrorMessage message={standing.error ? getApiErrorMessage(standing.error) : ''} />
      {standing.loading && !standing.data && <LoadingState />}
      {standing.data && (
        <>
          <Card title="Your standing"><StandingSummary standing={standing.data} /></Card>
          <Card title="Strike history" padded={false}>
            {strikes.length === 0 && <EmptyState>You have no strikes. Keep checking in on time.</EmptyState>}
            <ul>
              {strikes.map((strike) => (
                <li key={strike.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
                  <div>
                    <p className="font-semibold">{strike.reason}</p>
                    <p className="text-[13px] text-ink-soft">Given {formatDateTime(strike.created_at)}. Expires {formatDateTime(strike.expires_at)}.</p>
                    {strike.waive_reason && <p className="mt-1 text-[13px] text-ink-soft">Removed: {strike.waive_reason}</p>}
                    {strike.appeal && (
                      <p className="mt-1 text-[13px] text-ink-soft">Appeal {strike.appeal.status}{strike.appeal.review_note ? `: ${strike.appeal.review_note}` : ''}</p>
                    )}
                  </div>
                  <div className="flex items-center gap-3">
                    <Badge tone={STATE_TONES[strike.state]}>{humanize(strike.state)}</Badge>
                    {strike.can_appeal && <Button size="sm" variant="secondary" onClick={() => setAppealing(strike)}>Appeal</Button>}
                  </div>
                </li>
              ))}
            </ul>
          </Card>
        </>
      )}

      {appealing && (
        <Modal open onClose={close} title="Appeal this strike" description={appealing.reason}>
          <form onSubmit={submit} className="space-y-4">
            <ErrorMessage message={action.error} />
            <TextAreaField label="What happened?" name="message" rows={4} minLength={10} maxLength={1000} required value={message} onChange={(e) => setMessage(e.target.value)} error={action.fieldErrors.message} />
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={close}>Cancel</Button>
              <Button type="submit" disabled={action.busy}>{action.busy ? 'Sending…' : 'Send appeal'}</Button>
            </div>
          </form>
        </Modal>
      )}
    </AppLayout>
  );
}
