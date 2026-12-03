/**
 * The laundry room is in Thailand, so "today" and "now" are always facility
 * time, whatever timezone the visitor's device uses.
 */
export const FACILITY_TIMEZONE = 'Asia/Bangkok';

/** A Date whose local fields (hours, day ...) read as the time at the facility. */
export function facilityNow(instant = new Date()) {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-GB', {
      timeZone: FACILITY_TIMEZONE,
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
    })
      .formatToParts(instant)
      .map((part) => [part.type, Number(part.value)]),
  );
  return new Date(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute, parts.second);
}

/** Today's date at the facility as YYYY-MM-DD. */
export function todayLocal(instant = new Date()) {
  const now = facilityNow(instant);
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/** Add minutes to an "HH:mm" string and return an "HH:mm" string. */
export function addMinutesToTime(time, minutes) {
  const [hours, mins] = String(time).split(':').map(Number);
  if (Number.isNaN(hours) || Number.isNaN(mins)) return '';

  const total = hours * 60 + mins + Number(minutes || 0);
  const nextHours = String(Math.floor(total / 60) % 24).padStart(2, '0');
  const nextMins = String(total % 60).padStart(2, '0');
  return `${nextHours}:${nextMins}`;
}
