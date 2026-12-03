import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import SelectField from '@/components/ui/SelectField';
import TextAreaField from '@/components/ui/TextAreaField';
import Pagination from '@/components/ui/Pagination';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as operations from '@/services/operations.service';
import { formatDateTime, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function AppealsPage() {
  const [filters, setFilters] = useState({ status: 'pending', page: 1 });
  const [review, setReview] = useState(null); // { appeal, status }
  const [note, setNote] = useState('');
  const [notice, setNotice] = useState('');
  const appeals = useAsyncData(() => operations.listAppeals({ page: filters.page, status: filters.status || undefined }), [filters]);
  const action = useAction();

  const close = () => {
    setReview(null);
    setNote('');
    action.reset();
  };

  const submit = async (event) => {
    event.preventDefault();
    const { ok } = await action.run(() => operations.reviewAppeal(review.appeal.id, review.status, note));
    if (ok) {
      setNotice(review.status === 'approved' ? 'Appeal approved and the strike removed.' : 'Appeal rejected.');
      close();
      appeals.reload();
    }
  };

  return (
    <AppLayout title="Appeals" description="Students asking to have a strike removed.">
      <SuccessMessage message={notice} />
      <ErrorMessage message={appeals.error ? getApiErrorMessage(appeals.error) : ''} />
      <Card padded={false}>
        <div className="border-b border-rule px-5 py-4">
          <SelectField label="Show" name="status" className="max-w-56" value={filters.status} onChange={(e) => setFilters({ status: e.target.value, page: 1 })}
            options={[{ value: 'pending', label: 'Waiting for review' }, { value: 'approved', label: 'Approved' }, { value: 'rejected', label: 'Rejected' }, { value: '', label: 'All' }]} />
        </div>
        {appeals.loading && !appeals.data && <LoadingState />}
        {appeals.data?.items.length === 0 && <EmptyState>No appeals here.</EmptyState>}
        <ul>
          {appeals.data?.items.map((appeal) => (
            <li key={appeal.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{appeal.user?.name}</p>
                <p className="text-[13px] text-ink-soft">{appeal.strike?.reason}. Sent {formatDateTime(appeal.created_at)}.</p>
                <blockquote className="mt-2 max-w-[70ch] border-l-[3px] border-rule pl-3 text-sm">{appeal.message}</blockquote>
                {appeal.review_note && <p className="mt-1 text-[13px] text-ink-soft">Note: {appeal.review_note}</p>}
              </div>
              {appeal.status === 'pending' ? (
                <div className="flex gap-2">
                  <Button size="sm" onClick={() => setReview({ appeal, status: 'approved' })}>Approve</Button>
                  <Button size="sm" variant="danger" onClick={() => setReview({ appeal, status: 'rejected' })}>Reject</Button>
                </div>
              ) : (
                <Badge tone={appeal.status === 'approved' ? 'green' : 'red'}>{humanize(appeal.status)}</Badge>
              )}
            </li>
          ))}
        </ul>
        <Pagination meta={appeals.data?.meta} noun="appeals" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>
      {review && (
        <Modal open onClose={close} title={review.status === 'approved' ? 'Approve appeal' : 'Reject appeal'} description={review.appeal.user?.name}>
          <form onSubmit={submit} className="space-y-4">
            <ErrorMessage message={action.error} />
            <TextAreaField label="Note to the student (optional)" name="review_note" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={close}>Cancel</Button>
              <Button type="submit" variant={review.status === 'approved' ? 'primary' : 'danger'} disabled={action.busy}>{review.status === 'approved' ? 'Approve' : 'Reject'}</Button>
            </div>
          </form>
        </Modal>
      )}
    </AppLayout>
  );
}
