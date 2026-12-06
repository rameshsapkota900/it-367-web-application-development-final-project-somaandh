/**
 * Time helpers for the in-browser backend.
 *
 * The laundry room is in Thailand (UTC+7, no daylight saving), so every rule works on facility
 * wall-clock time. A "wall date" is a Date whose UTC fields read as the facility's clock, which makes
 * the arithmetic independent of the visitor's timezone. `iso()` turns it back into a real instant.
 */
const OFFSET_MS = 7 * 3600 * 1000;
const MINUTE = 60 * 1000;
const DAY = 24 * 60 * MINUTE;

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const DAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

const p2 = (n) => String(n).padStart(2, '0');

export const now = () => new Date(Date.now() + OFFSET_MS);

export const ymd = (d) => `${d.getUTCFullYear()}-${p2(d.getUTCMonth() + 1)}-${p2(d.getUTCDate())}`;
export const hms = (d) => `${p2(d.getUTCHours())}:${p2(d.getUTCMinutes())}:${p2(d.getUTCSeconds())}`;
export const hm = (d) => hms(d).slice(0, 5);

/** "2026-12-03" + "09:30" (or "09:30:00") as a wall date. */
export const at = (day, time = '00:00:00') => {
  const [y, m, d] = String(day).slice(0, 10).split('-').map(Number);
  const [h = 0, mi = 0, s = 0] = String(time).split(':').map(Number);
  return new Date(Date.UTC(y, m - 1, d, h, mi, s));
};

export const addMinutes = (d, minutes) => new Date(d.getTime() + minutes * MINUTE);
export const addDays = (d, days) => new Date(d.getTime() + days * DAY);
export const startOfDay = (d) => at(ymd(d));
export const endOfDay = (d) => new Date(startOfDay(d).getTime() + DAY - 1);
export const sameDay = (a, b) => ymd(a) === ymd(b);

/** Whole minutes from `from` to `to`, negative when `to` is earlier (truncated like Carbon). */
export const diffMinutes = (from, to) => Math.trunc((to.getTime() - from.getTime()) / MINUTE);

export const weekday = (d) => DAYS[d.getUTCDay()];
export const weekdayTitle = (d) => weekday(d).replace(/^\w/, (c) => c.toUpperCase());

/** "3 Dec 2026 09:30" */
export const label = (d) => `${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]} ${d.getUTCFullYear()} ${hm(d)}`;
export const shortDate = (d) => `${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]} ${d.getUTCFullYear()}`;

/** A real instant (ISO 8601) from a wall date. */
export const iso = (wall) => (wall ? new Date(wall.getTime() - OFFSET_MS).toISOString() : null);
/** A wall date from a stored ISO instant. */
export const fromIso = (value) => (value ? new Date(new Date(value).getTime() + OFFSET_MS) : null);
/** The current instant, stored as ISO text. */
export const stamp = () => new Date().toISOString();

export const normTime = (t) => {
  const text = String(t);
  return text.length === 5 ? `${text}:00` : text.slice(0, 8);
};

/** Move a date by whole years; 29 Feb becomes 28 Feb in a non-leap year. */
export const addYearsNoOverflow = (d, years) => {
  const year = d.getUTCFullYear() + years;
  const month = d.getUTCMonth();
  const lastDay = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
  return new Date(Date.UTC(year, month, Math.min(d.getUTCDate(), lastDay), d.getUTCHours(), d.getUTCMinutes(), d.getUTCSeconds()));
};
