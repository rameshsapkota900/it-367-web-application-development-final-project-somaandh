import {
  LineChart, Line, XAxis, YAxis, Tooltip, CartesianGrid, ResponsiveContainer,
} from 'recharts';
import AppLayout from '@/components/layout/AppLayout';
import LinkButton from '@/components/ui/LinkButton';
import KpiCard from '@/components/ui/KpiCard';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAsyncData from '@/hooks/useAsyncData';
import { getAnalytics } from '@/services/analytics.service';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatCurrency } from '@/utils/format';

export default function StaffDashboard() {
  const { data: analytics, loading, error } = useAsyncData(getAnalytics, []);

  const chartData = (analytics?.bookings_by_day || []).map((day) => ({
    date: day.date,
    bookings: day.count,
  }));

  return (
    <AppLayout>
      <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
        <h1 className="text-3xl font-bold text-gray-800">Staff Dashboard</h1>
        <div className="flex gap-3">
          <LinkButton to="/staff/bookings" size="sm">All Bookings</LinkButton>
          <LinkButton to="/staff/attendance" variant="success" size="sm">Attendance</LinkButton>
        </div>
      </div>

      <ErrorMessage message={error ? getApiErrorMessage(error, 'Failed to load analytics.') : ''} />
      {loading && <LoadingState label="Loading analytics…" />}

      {analytics && (
        <>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <KpiCard label="Total Bookings" value={analytics.total_bookings} icon="📋" tone="blue" />
            <KpiCard label="Revenue (THB)" value={formatCurrency(analytics.total_revenue)} icon="💰" tone="emerald" />
            <KpiCard label="Available" value={analytics.machines_available} icon="✅" tone="green" />
            <KpiCard label="In Maintenance" value={analytics.machines_maintenance ?? 0} icon="🔧" tone="yellow" />
          </div>

          <section className="bg-white rounded-lg shadow p-6">
            <h2 className="text-lg font-semibold text-gray-700 mb-4">Bookings — Last 7 Days</h2>
            {chartData.length > 0 ? (
              <ResponsiveContainer width="100%" height={260}>
                <LineChart data={chartData} margin={{ top: 5, right: 20, left: 0, bottom: 5 }}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0" />
                  <XAxis dataKey="date" tick={{ fontSize: 12 }} />
                  <YAxis allowDecimals={false} tick={{ fontSize: 12 }} />
                  <Tooltip />
                  <Line type="monotone" dataKey="bookings" stroke="#3b82f6" strokeWidth={2} dot={{ r: 4 }} />
                </LineChart>
              </ResponsiveContainer>
            ) : (
              <p className="text-gray-400">No data available.</p>
            )}
          </section>
        </>
      )}
    </AppLayout>
  );
}
