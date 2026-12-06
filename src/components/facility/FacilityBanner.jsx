/** Open / closed / holiday status from GET /facility/status. */
export default function FacilityBanner({ facility }) {
  if (!facility) return null;

  const closure = facility.current_closure;
  const tone = closure ? 'bg-signal-wash text-signal' : facility.is_open_now ? 'bg-rinse-wash text-rinse-deep' : 'bg-paper text-ink border border-rule';

  let title = facility.is_open_now ? 'The laundry room is open' : 'The laundry room is closed right now';
  let detail = facility.hours && !facility.hours.is_closed ? `Today ${facility.hours.opens_at} to ${facility.hours.closes_at}.` : 'No opening hours today.';

  if (closure) {
    title = `Closed for ${closure.title}`;
    detail = [closure.label, closure.reason].filter(Boolean).join('. ');
  }

  return (
    <div role="status" className={`rounded-2xl px-5 py-4 ${tone}`}>
      <p className="font-semibold">{title}</p>
      <p className="text-sm opacity-90">{detail}</p>
    </div>
  );
}
