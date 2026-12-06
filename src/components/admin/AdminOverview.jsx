import { Link } from 'react-router-dom';
import Card from '@/components/ui/Card';
import KpiCard from '@/components/ui/KpiCard';
import LinkButton from '@/components/ui/LinkButton';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import FacilityBanner from '@/components/facility/FacilityBanner';
import useAsyncData from '@/hooks/useAsyncData';
import { getAnalytics } from '@/services/analytics.service';
import { getFacilityStatus } from '@/services/facility.service';
import * as operations from '@/services/operations.service';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatCurrency } from '@/utils/format';

/** The administrator's part of the home page: the laundry room at a glance, what needs attention, shortcuts. */
export default function AdminOverview() {
  const analytics = useAsyncData(() => getAnalytics(), []);
  const facility = useAsyncData(() => getFacilityStatus(), []);
  const appeals = useAsyncData(() => operations.listAppeals({ status: 'pending', per_page: 1 }), []);
  const issues = useAsyncData(() => operations.listIssues({ status: 'open', per_page: 1 }), []);
  const data = analytics.data;

  const waiting = [
    { to: '/admin/appeals', count: appeals.data?.meta?.total, label: 'strike appeals waiting for review' },
    { to: '/staff/issues', count: issues.data?.meta?.total, label: 'open machine issues' },
  ];

  return (
    <>
      <FacilityBanner facility={facility.data} />
      <ErrorMessage message={analytics.error ? getApiErrorMessage(analytics.error) : ''} />
      {analytics.loading && !data && <LoadingState />}
      {data && (
        <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
          <KpiCard label="Upcoming and active" value={(data.confirmed ?? 0) + (data.in_progress ?? 0)} hint="bookings" />
          <KpiCard label="Machines available" value={`${data.machines_available} / ${data.machines_total}`} hint={`${data.machines_maintenance} in maintenance`} />
          <KpiCard label="Estimated revenue" value={formatCurrency(data.total_revenue)} />
          <KpiCard label="Students" value={data.total_students} />
        </div>
      )}
      <div className="grid gap-6 xl:grid-cols-2">
        <Card title="Needs attention" padded={false}>
          <ul>
            {waiting.map((item) => (
              <li key={item.to} className="border-b border-rule last:border-0">
                <Link to={item.to} className="flex items-center justify-between gap-3 px-5 py-4 hover:bg-mist">
                  <span className="text-sm">{item.label[0].toUpperCase() + item.label.slice(1)}</span>
                  <span className={`font-display text-2xl font-semibold ${item.count ? 'text-signal' : 'text-ink-soft'}`}>{item.count ?? '…'}</span>
                </Link>
              </li>
            ))}
          </ul>
        </Card>
        <Card title="Manage">
          <div className="flex flex-wrap gap-2">
            <LinkButton to="/admin/machines">Add a machine</LinkButton>
            <LinkButton to="/admin/staff" variant="secondary">Add staff</LinkButton>
            <LinkButton to="/staff/hours" variant="secondary">Add a holiday</LinkButton>
            <LinkButton to="/admin/settings" variant="secondary">Booking rules</LinkButton>
          </div>
        </Card>
      </div>
    </>
  );
}
