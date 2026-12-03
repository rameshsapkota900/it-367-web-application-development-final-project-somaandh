// Which notifications has this person already seen on this browser? The bell compares every
// answer with what it knew before, and whatever is new and unread gets a pop-up.
const known = new Map();

/**
 * The notifications in `latest` (newest first) that are new since the last call for this user and
 * still unread. The very first call only remembers what is there: nothing old pops up on sign-in.
 */
export function takeFresh(userId, latest = []) {
  if (!known.has(userId)) {
    known.set(userId, new Set(latest.map((item) => item.id)));
    return [];
  }

  const seen = known.get(userId);
  const fresh = latest.filter((item) => !seen.has(item.id) && !item.is_read);
  latest.forEach((item) => seen.add(item.id));

  return fresh;
}

/** Forget everything (tests, and a new session). */
export function resetKnown() {
  known.clear();
}

/** The colour of a pop-up: red for problems, amber for "do something soon", blue for news, green for good news. */
export function toastTone(type = '') {
  if (/^(strike_|booking_ban|booking_cancelled_by_system|appeal_)/.test(type) || type === 'account_deactivated') return 'danger';
  if (/^(booking_reminder|check_in_window_open|waitlist_slot_available)/.test(type)) return 'signal';
  if (/^(schedule_announcement|machine_issue|shift_auto_closed)/.test(type)) return 'info';
  return 'rinse';
}
