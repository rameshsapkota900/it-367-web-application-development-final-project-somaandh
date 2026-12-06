/**
 * Where a booking is in its QR check-in window, from the window the API sends
 * (check_in_opens_at / check_in_closes_at, ISO times in the facility timezone).
 *
 *  - "upcoming": the window has not opened yet
 *  - "open":     scan now
 *  - "closed":   the window has passed without a check-in; the QR code no longer works
 *  - null:       check-in does not apply (cancelled, finished, already checked in ...)
 *
 * The clock is passed in, so pages re-evaluate it every few seconds and a button
 * appears or disappears on time even between two refreshes.
 */
export function checkInStatus(booking, now = Date.now()) {
  if (booking?.status !== 'confirmed' || !booking.check_in_opens_at || !booking.check_in_closes_at) return null;

  const opens = Date.parse(booking.check_in_opens_at);
  const closes = Date.parse(booking.check_in_closes_at);
  if (Number.isNaN(opens) || Number.isNaN(closes)) return null;

  const state = now < opens ? 'upcoming' : now > closes ? 'closed' : 'open';

  return { state, opensAt: clockOf(booking.check_in_opens_at), closesAt: clockOf(booking.check_in_closes_at) };
}

/** "2026-12-02T17:05:00+07:00" → "17:05" (the facility's own clock, whatever the browser's timezone) */
export function clockOf(iso) {
  const match = /T(\d{2}:\d{2})/.exec(String(iso ?? ''));
  return match ? match[1] : '';
}

/** The bookings whose check-in window is open right now. */
export function openForCheckIn(bookings = [], now = Date.now()) {
  return bookings.filter((booking) => checkInStatus(booking, now)?.state === 'open');
}

/** The next booking whose window has not opened yet (earliest first), or null. */
export function nextCheckIn(bookings = [], now = Date.now()) {
  return bookings
    .filter((booking) => checkInStatus(booking, now)?.state === 'upcoming')
    .sort((a, b) => Date.parse(a.check_in_opens_at) - Date.parse(b.check_in_opens_at))[0] ?? null;
}
