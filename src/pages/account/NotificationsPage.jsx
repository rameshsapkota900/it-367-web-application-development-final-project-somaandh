import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Button from '@/components/ui/Button';
import Pagination from '@/components/ui/Pagination';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import EmptyState from '@/components/ui/EmptyState';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as operations from '@/services/operations.service';
import { formatDateTime } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function NotificationsPage() {
  const [filters, setFilters] = useState({ page: 1, unread: 0 });
  const { data, loading, error, reload } = useAsyncData(() => operations.listNotifications(filters), [filters]);
  const action = useAction();
  const unread = data?.meta?.unread_count ?? 0;

  const change = async (task) => {
    const { ok } = await action.run(task);
    if (ok) {
      await reload();
      window.dispatchEvent(new CustomEvent('notifications:changed'));
    }
  };

  return (
    <AppLayout
      title="Notifications"
      description="Booking reminders, closures, strikes and messages about your account."
      actions={
        <>
          <Button variant="secondary" onClick={() => setFilters({ page: 1, unread: filters.unread ? 0 : 1 })}>
            {filters.unread ? 'Show all' : 'Show unread only'}
          </Button>
          <Button disabled={!unread || action.busy} onClick={() => change(operations.markAllNotificationsRead)}>Mark all as read</Button>
        </>
      }
    >
      <ErrorMessage message={action.error || (error ? getApiErrorMessage(error) : '')} />
      <Card padded={false}>
        {loading && !data && <LoadingState />}
        {data && data.items.length === 0 && <EmptyState title="You're all caught up">There is nothing to read here.</EmptyState>}
        <ul>
          {data?.items.map((item) => (
            <li key={item.id} className={`flex flex-wrap items-start justify-between gap-3 border-b border-rule px-5 py-4 last:border-0 ${item.is_read ? '' : 'bg-rinse-wash/40'}`}>
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{item.title}</p>
                <p className="mt-0.5 max-w-[75ch] text-sm text-ink-soft">{item.message}</p>
                <p className="mt-1 text-xs text-ink-soft">{formatDateTime(item.created_at)}</p>
              </div>
              {!item.is_read && (
                <Button size="sm" variant="ghost" onClick={() => change(() => operations.markNotificationRead(item.id))}>Mark as read</Button>
              )}
            </li>
          ))}
        </ul>
        <Pagination meta={data?.meta} noun="notifications" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>
    </AppLayout>
  );
}
