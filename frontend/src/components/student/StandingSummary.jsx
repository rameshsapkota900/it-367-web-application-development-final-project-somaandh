import Badge from '@/components/ui/Badge';
import { formatDateTime } from '@/utils/format';

const LEVELS = {
  good: { label: 'Good standing', tone: 'green' },
  warning: { label: 'Warning', tone: 'yellow' },
  final_warning: { label: 'Final warning', tone: 'red' },
  banned: { label: 'Booking paused', tone: 'red' },
};

export default function StandingSummary({ standing }) {
  if (!standing) return <p className="text-sm text-ink-soft">Your standing could not be loaded.</p>;

  const level = LEVELS[standing.level] ?? LEVELS.good;

  return (
    <div>
      <Badge tone={level.tone}>{level.label}</Badge>
      <p className="mt-3 text-sm text-ink-soft">
        {standing.is_banned
          ? `You can book again after ${formatDateTime(standing.banned_until)}. ${standing.ban_reason ?? ''}`
          : `${standing.counting_strikes} of ${standing.strikes_before_ban} strikes in the last ${standing.strike_window_days} days. You may hold ${standing.active_booking_limit} upcoming ${standing.active_booking_limit === 1 ? 'booking' : 'bookings'}.`}
      </p>
      {!standing.no_show_policy_enabled && (
        <p className="mt-2 text-[13px] text-ink-soft">Automatic strikes for missed bookings are not switched on yet.</p>
      )}
    </div>
  );
}
