/**
 * Weekly opening-hours helpers for the public pages.
 * All times are minutes since midnight in the browser's local time.
 */

export const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

export const DAY_NAMES = {
  monday: 'Monday',
  tuesday: 'Tuesday',
  wednesday: 'Wednesday',
  thursday: 'Thursday',
  friday: 'Friday',
  saturday: 'Saturday',
  sunday: 'Sunday',
};

/** "08:30:00" → 510 */
export function toMinutes(time) {
  const [hours, minutes] = String(time ?? '').split(':').map(Number);
  if (Number.isNaN(hours)) return null;
  return hours * 60 + (Number.isNaN(minutes) ? 0 : minutes);
}

/** 510 → "08:30", 1440 → "24:00" */
export function formatClock(minutes) {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

/** Date → "monday" */
export function dayKey(date) {
  return DAYS[(date.getDay() + 6) % 7];
}

/** Date → "2026-11-30" in local time */
export function isoDate(date) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

/** Minutes since local midnight */
export function minutesOfDay(date) {
  return date.getHours() * 60 + date.getMinutes();
}

/**
 * Rows from GET /api/operating-hours → { monday: { open, close, closed } , ... }
 */
export function hoursByDay(rows = []) {
  const map = {};
  for (const row of rows) {
    const key = String(row.day_of_week).toLowerCase();
    map[key] = {
      open: toMinutes(row.opening_time),
      close: toMinutes(row.closing_time),
      closed: Boolean(row.is_closed),
    };
  }
  return map;
}

/** The seven days of the current week (Monday first). */
export function weekDays(now = new Date()) {
  const monday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - ((now.getDay() + 6) % 7));
  return DAYS.map((key, index) => {
    const date = new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + index);
    return { key, date, isToday: isoDate(date) === isoDate(now) };
  });
}

/**
 * The parts of a day covered by holidays/closures, clipped to that day.
 * Yearly recurring closures are moved into the day's year.
 */
export function closureSegmentsForDay(closures = [], date) {
  const dayStart = new Date(date.getFullYear(), date.getMonth(), date.getDate());
  const dayEnd = new Date(dayStart.getFullYear(), dayStart.getMonth(), dayStart.getDate() + 1);
  const segments = [];

  for (const closure of closures) {
    const from = new Date(`${closure.start_day}T${String(closure.start_time).slice(0, 8)}`);
    const to = new Date(`${closure.end_day}T${String(closure.end_time).slice(0, 8)}`);
    if (Number.isNaN(from.getTime()) || Number.isNaN(to.getTime())) continue;

    // A yearly closure is checked in this year and last year (one that runs over New Year)
    const yearShifts = closure.is_recurring
      ? [date.getFullYear() - from.getFullYear() - 1, date.getFullYear() - from.getFullYear()]
      : [0];

    for (const shift of yearShifts) {
      const occurrenceFrom = new Date(from.getFullYear() + shift, from.getMonth(), from.getDate(), from.getHours(), from.getMinutes());
      const occurrenceTo = new Date(to.getFullYear() + shift, to.getMonth(), to.getDate(), to.getHours(), to.getMinutes());

      if (occurrenceFrom >= dayEnd || occurrenceTo <= dayStart) continue;

      const start = occurrenceFrom <= dayStart ? 0 : minutesOfDay(occurrenceFrom);
      const end = occurrenceTo >= dayEnd ? 1440 : Math.max(minutesOfDay(occurrenceTo), start);
      segments.push({ start, end, title: closure.closure_name, reason: closure.reason || null });
    }
  }

  return segments;
}

/** Is the given minute inside the day's opening hours? */
function isOpenAt(hours, minute) {
  return Boolean(hours) && !hours.closed && hours.open !== null && minute >= hours.open && minute < hours.close;
}

/**
 * Plain-language status for the header of the landing page.
 * Returns { state: 'open' | 'closed' | 'closure' | 'unknown', title, detail }.
 */
export function describeStatus({ hours = {}, currentClosure = null, now = new Date() }) {
  if (currentClosure) {
    // The API label reads "13 Apr 2026 00:00 – 15 Apr 2026 23:59"; the part after the dash is the end
    const until = currentClosure.label?.split(' – ')[1];
    const parts = [];
    if (currentClosure.reason) parts.push(`${currentClosure.reason.replace(/\.$/, '')}.`);
    parts.push(until ? `Closed until ${until}.` : 'Closed until further notice.');

    return { state: 'closure', title: `Closed for ${currentClosure.title}`, detail: parts.join(' ') };
  }

  const key = dayKey(now);
  const today = hours[key];
  const minute = minutesOfDay(now);

  if (!Object.keys(hours).length) {
    return { state: 'unknown', title: 'Opening hours unavailable', detail: 'Refresh the page to try again.' };
  }

  if (isOpenAt(today, minute)) {
    return { state: 'open', title: 'Open now', detail: `Closes at ${formatClock(today.close)} today.` };
  }

  // Sabbath: from Friday closing until Saturday opening
  const sabbath = (key === 'friday' && today && minute >= today.close) || (key === 'saturday' && today && minute < today.open);
  const next = nextOpening(hours, now);

  if (!next) {
    return { state: 'closed', title: 'Closed now', detail: 'No opening hours are set for the coming week.' };
  }

  const when = next.daysAhead === 0 ? 'today' : next.daysAhead === 1 ? 'tomorrow' : DAY_NAMES[next.key];
  const detail = `Opens ${when} at ${formatClock(next.open)}.`;

  return { state: 'closed', title: sabbath ? 'Closed for the Sabbath' : 'Closed now', detail };
}

/** The next moment the room opens, searching up to a week ahead. */
export function nextOpening(hours = {}, now = new Date()) {
  const minute = minutesOfDay(now);

  for (let daysAhead = 0; daysAhead < 8; daysAhead++) {
    const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() + daysAhead);
    const key = dayKey(date);
    const day = hours[key];

    if (!day || day.closed || day.open === null) continue;
    if (daysAhead === 0 && minute >= day.open) continue;

    return { key, daysAhead, open: day.open };
  }

  return null;
}

/**
 * The Sabbath window as it appears in the weekly hours (Friday closing → Saturday opening),
 * or null when the hours do not show one.
 */
export function sabbathWindow(hours = {}) {
  const friday = hours.friday;
  const saturday = hours.saturday;
  if (!friday || !saturday || friday.closed || saturday.closed) return null;
  if (friday.close >= 20 * 60 || saturday.open < 12 * 60) return null;
  return { from: friday.close, to: saturday.open };
}
