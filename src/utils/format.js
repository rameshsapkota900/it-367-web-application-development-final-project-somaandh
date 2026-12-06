import { FACILITY_TIMEZONE } from './time';

export const formatCurrency = (value) =>
  `฿${new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(Number(value || 0))}`;

export const formatDuration = (seconds) => {
  if (seconds == null || !Number.isFinite(Number(seconds))) return '—';

  const totalMinutes = Math.round(Number(seconds) / 60);
  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;

  if (hours === 0) return `${minutes} min`;
  if (minutes === 0) return `${hours} hr`;
  return `${hours} hr ${minutes} min`;
};

export const formatDateTime = (value) =>
  value
    ? new Date(value).toLocaleString('en-GB', { timeZone: FACILITY_TIMEZONE, day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
    : '—';

export const humanize = (value) =>
  value ? String(value).replaceAll('_', ' ').replace(/^\w/, (c) => c.toUpperCase()) : '—';

/** "09:00:00" → "09:00" */
export const formatTime = (value) => (value ? String(value).slice(0, 5) : '—');

/** "2026-11-30" → "Mon 30 Nov" (read as a local date, never shifted by timezone) */
export const formatDate = (value) => {
  if (!value) return '—';
  const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }).replace(',', '');
};

/** A booking's "Mon 30 Nov, 09:00 to 09:30" */
export const formatSlot = (booking) =>
  `${formatDate(booking.booking_date)}, ${formatTime(booking.start_time)} to ${formatTime(booking.end_time)}`;
