import {
  addDays, addMinutes, addYearsNoOverflow, at, diffMinutes, endOfDay, fromIso, hm, hms, iso, label, normTime,
  now, sameDay, shortDate, stamp, startOfDay, weekday, weekdayTitle, ymd,
} from './clock';
import { DEFAULT_SETTINGS, getDb, newUuid, nextId } from './db';
import { fieldError, invalid } from './http';

/**
 * The laundry rules, ported from the Laravel services: settings, opening hours and closures,
 * bookings, check-in, strikes, cancellations, announcements, attendance and the timed jobs.
 * Everything works on the plain tables in `db.js`.
 */

const db = () => getDb();
const ACTIVE = ['confirmed', 'in_progress'];

/* ------------------------------------------------------------------ settings */

export const settings = () => ({ ...DEFAULT_SETTINGS, ...db().settings });
export const setting = (key) => settings()[key];

/* --------------------------------------------------------------------- users */

export const userById = (id) => db().users.find((u) => u.id === Number(id)) || null;
export const liveUsers = () => db().users.filter((u) => !u.deleted_at);
export const machineById = (id) => db().machines.find((m) => m.id === Number(id)) || null;
export const liveMachines = () => db().machines.filter((m) => !m.deleted_at);
export const isBanned = (user) => Boolean(user.banned_until) && new Date(user.banned_until).getTime() > Date.now();

const touch = (row) => {
  row.updated_at = stamp();
  return row;
};

/* ------------------------------------------------------------- notifications */

export function notify(userId, { type, title, message, data = {} }) {
  const user = userById(userId);
  if (!user) return;
  db().notifications.push({
    id: newUuid(),
    user_id: user.id,
    type,
    title,
    message,
    data,
    read_at: null,
    created_at: stamp(),
  });
}

const notifyMany = (users, payload) => users.forEach((u) => notify(u.id, payload));

const slotText = (booking) => {
  const machine = machineById(booking.machine_id);
  return `${machine?.machine_number ?? 'the machine'} on ${shortDate(at(booking.booking_date))} at ${booking.start_time.slice(0, 5)}`;
};

const bookingData = (booking) => ({
  booking_id: booking.id,
  machine_id: booking.machine_id,
  booking_date: booking.booking_date,
  start_time: booking.start_time,
  end_time: booking.end_time,
});

/* ----------------------------------------------------------- opening hours */

export const hoursFor = (date) => db().operating_hours.find((h) => h.day_of_week.toLowerCase() === weekday(date)) || null;

/* ---------------------------------------------------------------- closures */

export function closureWindow(closure, reference = null) {
  let start = at(closure.start_day, closure.start_time);
  let end = at(closure.end_day, closure.end_time);
  if (closure.is_recurring && reference) {
    const shift = reference.getUTCFullYear() - start.getUTCFullYear();
    start = addYearsNoOverflow(start, shift);
    end = addYearsNoOverflow(end, shift);
    if (addYearsNoOverflow(end, -1) >= reference) {
      start = addYearsNoOverflow(start, -1);
      end = addYearsNoOverflow(end, -1);
    } else if (end < reference) {
      start = addYearsNoOverflow(start, 1);
      end = addYearsNoOverflow(end, 1);
    }
  }
  return [start, end];
}

export function closureOverlaps(closure, from, to) {
  const [start, end] = closureWindow(closure, from);
  return from < end && to > start;
}

export const closureLabel = (closure, reference) => {
  const [start, end] = closureWindow(closure, reference);
  return `${label(start)} – ${label(end)}`;
};

export const closureBlockingMessage = (closure, reference) => {
  const message = `The laundry room is closed for ${closure.closure_name} (${closureLabel(closure, reference)})`;
  return closure.reason ? `${message}: ${closure.reason}` : `${message}.`;
};

export function closuresAround(from, to) {
  return db().special_closures
    .filter((c) => c.is_recurring || (c.start_day <= ymd(to) && c.end_day >= ymd(from)))
    .sort((a, b) => (a.start_day < b.start_day ? -1 : a.start_day > b.start_day ? 1 : 0))
    .filter((c) => closureOverlaps(c, from, to));
}

export function closurePayload(closure, reference) {
  const [from, to] = closureWindow(closure, reference);
  return {
    id: closure.id,
    title: closure.closure_name,
    reason: closure.reason,
    type: closure.type,
    from: iso(from),
    to: iso(to),
    label: closureLabel(closure, reference),
    is_recurring: closure.is_recurring,
  };
}

/* --------------------------------------------------------------- schedule */

export const bookingStart = (b) => at(b.booking_date, b.start_time);
export const bookingEnd = (b) => at(b.booking_date, b.end_time);

export function slotProblem(machine, startAt, endAt) {
  const dayName = weekdayTitle(startAt);
  if (!sameDay(startAt, endAt)) {
    return { field: 'start_time', message: `This machine's ${machine.cycle_minutes}-minute cycle would finish after midnight.` };
  }
  const hours = hoursFor(startAt);
  if (hours) {
    if (hours.is_closed) return { field: 'booking_date', message: `The laundry room is closed on ${dayName}s.` };
    const opening = normTime(hours.opening_time);
    const closing = normTime(hours.closing_time);
    if (hms(startAt) < opening) {
      return { field: 'start_time', message: `The laundry opens at ${opening.slice(0, 5)} on ${dayName}.` };
    }
    if (hms(endAt) > closing) {
      const lastStart = hm(addMinutes(at(ymd(startAt), closing), -machine.cycle_minutes));
      return {
        field: 'start_time',
        message: `The laundry closes at ${closing.slice(0, 5)} on ${dayName}. With a ${machine.cycle_minutes}-minute cycle, the last start time for ${machine.machine_number} is ${lastStart}.`,
      };
    }
  }
  const closure = closuresAround(startAt, endAt)[0];
  if (closure) return { field: 'booking_date', message: closureBlockingMessage(closure, startAt) };
  return null;
}

function freeSlots(machine, date, hours, takenBookings, closures, step, limit = null) {
  const dayStart = hours ? at(ymd(date), hours.opening_time) : startOfDay(date);
  const dayEnd = hours ? at(ymd(date), hours.closing_time) : endOfDay(date);
  const taken = takenBookings.map((b) => [at(ymd(date), b.start_time), at(ymd(date), b.end_time)]);
  const current = now();
  const slots = [];
  for (let start = dayStart; addMinutes(start, machine.cycle_minutes) <= dayEnd; start = addMinutes(start, step)) {
    const end = addMinutes(start, machine.cycle_minutes);
    if (start < current || !sameDay(start, end)) continue;
    const busy = taken.some(([from, to]) => start < to && end > from);
    const closed = closures.some((c) => closureOverlaps(c, start, end));
    if (!busy && !closed) {
      slots.push({ start_time: hm(start), end_time: hm(end) });
      if (limit !== null && slots.length >= limit) break;
    }
  }
  return slots;
}

export function availableSlots(machine, dateInput) {
  const date = startOfDay(dateInput);
  const step = Number(setting('start_time_step_minutes'));
  const result = {
    date: ymd(date),
    machine_id: machine.id,
    cycle_minutes: machine.cycle_minutes,
    step_minutes: step,
    slots: [],
    closed_reason: null,
  };
  if (['maintenance', 'out_of_service'].includes(machine.status)) {
    result.closed_reason = `${machine.machine_number} is under maintenance.`;
    return result;
  }
  const hours = hoursFor(date);
  if (hours?.is_closed) {
    result.closed_reason = `The laundry room is closed on ${weekdayTitle(date)}s.`;
    return result;
  }
  const bookings = db().bookings.filter((b) => b.machine_id === machine.id && b.booking_date === ymd(date) && ACTIVE.includes(b.status));
  const closures = closuresAround(date, endOfDay(date));
  result.slots = freeSlots(machine, date, hours, bookings, closures, step);
  if (result.slots.length === 0 && closures.length) result.closed_reason = closureBlockingMessage(closures[0], date);
  return result;
}

export function nextFreeSlot(machineType, from, excludeMachineId = null, days = 7) {
  const machines = liveMachines()
    .filter((m) => m.machine_type === machineType && !['maintenance', 'out_of_service'].includes(m.status) && m.id !== excludeMachineId)
    .sort((a, b) => a.machine_number.localeCompare(b.machine_number));
  if (!machines.length) return null;

  const first = startOfDay(from);
  const last = addDays(first, days - 1);
  const step = Number(setting('start_time_step_minutes'));
  const closures = closuresAround(first, endOfDay(last));

  for (let date = first; date <= last; date = addDays(date, 1)) {
    const hours = hoursFor(date);
    if (hours?.is_closed) continue;
    let best = null;
    machines.forEach((machine) => {
      const taken = db().bookings.filter((b) => b.machine_id === machine.id && b.booking_date === ymd(date) && ACTIVE.includes(b.status));
      const slot = freeSlots(machine, date, hours, taken, closures, step, 1)[0];
      if (slot && (best === null || slot.start_time < best.start_time)) {
        best = { machine_id: machine.id, machine_number: machine.machine_number, booking_date: ymd(date), start_time: slot.start_time };
      }
    });
    if (best) return best;
  }
  return null;
}

export function facilityStatus(date) {
  const current = now();
  const hours = hoursFor(date);
  const currentClosure = closuresAround(current, addMinutes(current, 1 / 60))[0] || null;
  let isOpenNow = false;
  const todayHours = hoursFor(current);
  if (todayHours && !todayHours.is_closed && currentClosure === null) {
    isOpenNow = hms(current) >= normTime(todayHours.opening_time) && hms(current) < normTime(todayHours.closing_time);
  }
  const upcoming = closuresAround(current, addDays(current, 30))
    .filter((c) => !(currentClosure && c.id === currentClosure.id))
    .slice(0, 5)
    .map((c) => closurePayload(c, current));

  return {
    date: ymd(date),
    now: iso(current),
    is_open_now: isOpenNow,
    hours: hours
      ? {
          day_of_week: hours.day_of_week.toLowerCase(),
          opens_at: normTime(hours.opening_time).slice(0, 5),
          closes_at: normTime(hours.closing_time).slice(0, 5),
          is_closed: Boolean(hours.is_closed),
        }
      : null,
    current_closure: currentClosure ? closurePayload(currentClosure, current) : null,
    closures_on_date: closuresAround(startOfDay(date), endOfDay(date)).map((c) => closurePayload(c, date)),
    upcoming_closures: upcoming,
  };
}

export function machineBoard(date, type = null) {
  const current = now();
  const isToday = sameDay(date, current);
  const facility = facilityStatus(date);
  const machines = liveMachines()
    .filter((m) => (type ? m.machine_type === type : true) && m.status !== 'out_of_service')
    .sort((a, b) => a.machine_number.localeCompare(b.machine_number));

  return machines.map((machine) => {
    const slots = db().bookings
      .filter((b) => b.machine_id === machine.id && b.booking_date === ymd(date) && ACTIVE.includes(b.status))
      .sort((a, b) => (a.start_time < b.start_time ? -1 : 1))
      .map((b) => ({ start_time: b.start_time.slice(0, 5), end_time: b.end_time.slice(0, 5), status: b.status }));
    const nowHm = hm(current);
    const currentSlot = isToday ? slots.find((s) => s.start_time <= nowHm && s.end_time > nowHm) : null;
    const next = slots.find((s) => !isToday || s.start_time > nowHm);

    let badge = 'available';
    let detail = next ? `Next booking ${next.start_time}` : 'No bookings';
    if (isToday && facility.current_closure) {
      badge = 'closed_holiday';
      detail = `${facility.current_closure.title} · until ${facility.current_closure.label}`;
    } else if (isToday && !facility.is_open_now) {
      badge = 'closed';
      detail = facility.hours ? `Opens ${facility.hours.opens_at}` : 'Closed';
    } else if (machine.status === 'maintenance') {
      badge = 'maintenance';
      detail = 'Under maintenance';
    } else if (currentSlot || (isToday && machine.status === 'in_use')) {
      badge = 'in_use';
      detail = currentSlot ? `Free at ${currentSlot.end_time}` : 'In use';
    } else if (isToday && next && Math.abs(diffMinutes(at(ymd(date), next.start_time), current)) <= 30) {
      badge = 'reserved_soon';
      detail = `Booked at ${next.start_time}`;
    }

    return {
      id: machine.id,
      machine_number: machine.machine_number,
      machine_type: machine.machine_type,
      capacity_kg: machine.capacity_kg,
      cycle_minutes: machine.cycle_minutes,
      price: Number(machine.price),
      status: machine.status,
      badge,
      detail,
      booked_slots: slots,
    };
  });
}

/* --------------------------------------------------------- check-in window */

export function checkInWindow(booking) {
  const start = bookingStart(booking);
  return [addMinutes(start, -Number(setting('check_in_before_minutes'))), addMinutes(start, Number(setting('check_in_after_minutes')))];
}

export function canBeCancelled(booking) {
  if (booking.status !== 'confirmed') return false;
  return diffMinutes(now(), bookingStart(booking)) >= Number(setting('cancellation_cutoff_minutes'));
}

/* ------------------------------------------------------------- cancellations */

export function slotFreed(booking) {
  if (!(bookingStart(booking) > now())) return;
  const machine = machineById(booking.machine_id);
  const entry = db().waitlist
    .filter((w) => w.machine_type === machine.machine_type
      && w.booking_date === booking.booking_date
      && !w.notified_at
      && w.user_id !== booking.student_id
      && userById(w.user_id)?.is_active
      && !userById(w.user_id)?.deleted_at)
    .sort((a, b) => (a.created_at < b.created_at ? -1 : 1))[0];
  if (!entry) return;
  entry.notified_at = stamp();
  notify(entry.user_id, {
    type: 'waitlist_slot_available',
    title: 'A slot is free',
    message: `A ${entry.machine_type} slot just became free on ${shortDate(at(entry.booking_date))}. Book it before someone else does.`,
    data: { machine_type: entry.machine_type, booking_date: entry.booking_date },
  });
}

export function cancelBySystem(booking, reason, offerSlotToWaitlist = false, byUserId = null) {
  const machine = machineById(booking.machine_id);
  Object.assign(booking, { status: 'cancelled_by_system', cancellation_reason: reason, cancelled_by: byUserId });
  touch(booking);
  const suggestion = nextFreeSlot(machine.machine_type, new Date(Math.max(at(booking.booking_date).getTime(), now().getTime())));
  let message = `Your booking for ${slotText(booking)} was cancelled: ${reason}.`;
  if (suggestion) {
    message += ` The next free ${machine.machine_type} slot is ${suggestion.machine_number} on ${shortDate(at(suggestion.booking_date))} at ${suggestion.start_time}.`;
  }
  message += ' This does not count as a missed booking.';
  notify(booking.student_id, {
    type: 'booking_cancelled_by_system',
    title: 'Booking cancelled',
    message,
    data: { ...bookingData(booking), reason, suggestion },
  });
  if (offerSlotToWaitlist) slotFreed(booking);
}

export function cancelMany(bookings, reason, offerSlotsToWaitlist = false, byUserId = null) {
  bookings.forEach((b) => cancelBySystem(b, reason, offerSlotsToWaitlist, byUserId));
  return bookings.length;
}

const upcomingConfirmed = () =>
  db().bookings
    .filter((b) => b.status === 'confirmed' && b.booking_date >= ymd(now()) && bookingStart(b) > now())
    .sort((a, b) => (`${a.booking_date}${a.start_time}` < `${b.booking_date}${b.start_time}` ? -1 : 1));

export function cancelUpcomingForMachine(machine, reason, byUserId = null) {
  return cancelMany(upcomingConfirmed().filter((b) => b.machine_id === machine.id), reason, false, byUserId);
}

/* ------------------------------------------------------------------- strikes */

export const strikeCounting = (s) =>
  !s.waived_at && !s.reset_at && new Date(s.expires_at).getTime() > Date.now();

export const strikeState = (s) => {
  if (s.waived_at) return 'waived';
  if (s.reset_at) return 'used_for_ban';
  if (new Date(s.expires_at).getTime() <= Date.now()) return 'expired';
  return 'active';
};

export const countingStrikes = (user) => db().strikes.filter((s) => s.user_id === user.id && strikeCounting(s)).length;

export function bookingLimit(user) {
  const threshold = Number(setting('strikes_before_ban'));
  return countingStrikes(user) >= threshold - 1 && threshold > 1
    ? Number(setting('max_active_bookings_on_final_warning'))
    : Number(setting('max_active_bookings'));
}

export function unban(user, notifyUser = true) {
  const wasBanned = Boolean(user.banned_until);
  Object.assign(user, { banned_until: null, ban_reason: null });
  if (notifyUser && wasBanned) {
    notify(user.id, {
      type: 'booking_restored',
      title: 'Booking access restored',
      message: 'Your booking access is restored. Please check in on time to avoid new strikes.',
    });
  }
}

export function ban(user, days, reason, fromStrikes = false) {
  let until = new Date(Date.now() + days * 86400000);
  if (isBanned(user) && new Date(user.banned_until) > until) until = new Date(user.banned_until);
  Object.assign(user, { banned_until: until.toISOString(), ban_reason: reason });
  if (fromStrikes) {
    db().strikes.filter((s) => s.user_id === user.id && strikeCounting(s)).forEach((s) => { s.reset_at = stamp(); });
  }
  const future = db().bookings.filter((b) => b.student_id === user.id && b.status === 'confirmed' && b.booking_date >= ymd(now()) && bookingStart(b) > now());
  const until_ = label(fromIso(until.toISOString()));
  cancelMany(future, `booking suspended until ${shortDate(fromIso(until.toISOString()))}`, true);
  notify(user.id, {
    type: 'booking_suspended',
    title: 'Booking suspended',
    message: `Booking is suspended until ${until_} (${reason}). You can still log in and view your bookings, and you can appeal a strike within 48 hours.`,
    data: { banned_until: until.toISOString(), reason },
  });
  return until;
}

export function issueStrike(student, booking, reason, issuer = null) {
  const strike = {
    id: nextId('strikes'),
    user_id: student.id,
    booking_id: booking?.id ?? null,
    reason,
    issued_by: issuer?.id ?? null,
    expires_at: new Date(Date.now() + Number(setting('strike_expiry_days')) * 86400000).toISOString(),
    reset_at: null,
    waived_at: null,
    waived_by: null,
    waive_reason: null,
    created_at: stamp(),
  };
  db().strikes.push(strike);

  const count = countingStrikes(student);
  const threshold = Number(setting('strikes_before_ban'));
  const banDays = Number(setting('ban_days'));
  if (count >= threshold) {
    ban(student, banDays, `${threshold} missed bookings in ${setting('strike_expiry_days')} days`, true);
  } else {
    const isFinal = count >= threshold - 1;
    const missed = `You missed your booking${booking ? ` for ${slotText(booking)}` : ''}.`;
    const remaining = threshold - count;
    notify(student.id, {
      type: isFinal ? 'strike_final_warning' : 'strike_warning',
      title: isFinal ? 'Final warning' : 'Missed booking',
      message: isFinal
        ? `${missed} One more missed booking suspends booking for ${banDays} days.`
        : `${missed} Cancel at least 30 minutes ahead if you can't come. ${remaining} more missed bookings within the strike period will suspend booking for ${banDays} days.`,
      data: { strike_id: strike.id, count, threshold, expires_at: strike.expires_at },
    });
  }
  return strike;
}

export function waiveStrike(strike, by, reason) {
  if (strike.waived_at) throw fieldError('strike', 'This strike has already been waived.');
  const banMarker = strike.reset_at;
  Object.assign(strike, { waived_at: stamp(), waived_by: by.id, waive_reason: reason });
  const student = userById(strike.user_id);
  const marked = db().strikes.filter((s) => s.user_id === student.id && s.reset_at).sort((a, b) => (a.reset_at < b.reset_at ? 1 : -1));
  const latestMarker = banMarker ? marked[0]?.reset_at : null;
  if (banMarker && isBanned(student) && latestMarker && latestMarker === banMarker) {
    db().strikes
      .filter((s) => s.user_id === student.id && s.reset_at === banMarker && !s.waived_at && new Date(s.expires_at) > new Date())
      .forEach((s) => { s.reset_at = null; });
    unban(student);
  }
  return strike;
}

export function standing(user) {
  const threshold = Number(setting('strikes_before_ban'));
  const counting = countingStrikes(user);
  let level = 'good';
  if (isBanned(user)) level = 'banned';
  else if (counting >= threshold - 1 && counting > 0) level = 'final_warning';
  else if (counting > 0) level = 'warning';
  return {
    counting_strikes: counting,
    strikes_before_ban: threshold,
    strike_window_days: Number(setting('strike_expiry_days')),
    level,
    is_banned: isBanned(user),
    banned_until: isBanned(user) ? user.banned_until : null,
    ban_reason: isBanned(user) ? user.ban_reason : null,
    active_booking_limit: bookingLimit(user),
    no_show_policy_enabled: Boolean(setting('no_show_policy_enabled')),
  };
}

/* ------------------------------------------------------------------ bookings */

const ensureNotBanned = (student) => {
  if (isBanned(student)) {
    throw fieldError('student_id', `Booking is suspended until ${label(fromIso(student.banned_until))}.`);
  }
};

const ensureMachineBookable = (machine) => {
  if (machine.status === 'maintenance') throw fieldError('machine_id', 'This machine is currently under maintenance and cannot be booked.');
  if (machine.status === 'out_of_service') throw fieldError('machine_id', 'This machine is out of service.');
};

const ensureSlotOpen = (machine, startAt, endAt, field = null) => {
  const problem = slotProblem(machine, startAt, endAt);
  if (problem) throw fieldError(field || problem.field, problem.message);
};

const ensureNoOverlap = (machine, startAt, endAt, field = 'start_time', ignoreId = null) => {
  const clash = db().bookings.some((b) => b.id !== ignoreId
    && b.machine_id === machine.id
    && b.booking_date === ymd(startAt)
    && ACTIVE.includes(b.status)
    && b.start_time < hms(endAt)
    && b.end_time > hms(startAt));
  if (clash) throw fieldError(field, 'This machine is already reserved for the selected time slot.');
};

export function validateQuota(student) {
  const limit = bookingLimit(student);
  const today = ymd(now());
  const time = hms(now());
  const active = db().bookings.filter((b) => b.student_id === student.id
    && ACTIVE.includes(b.status)
    && (b.booking_date > today || (b.booking_date === today && b.end_time > time))).length;
  if (active >= limit) {
    const message = limit < Number(setting('max_active_bookings'))
      ? `While you are on a final warning you may hold only ${limit} active booking.`
      : `You have reached the maximum allowed limit of ${limit} active bookings.`;
    throw fieldError('student_id', message);
  }
}

function addBooking(fields) {
  const booking = {
    id: nextId('bookings'),
    cancellation_reason: null,
    cancelled_by: null,
    is_walk_in: false,
    checked_in_at: null,
    check_in_method: null,
    checked_in_by: null,
    no_show_at: null,
    reminder_sent_at: null,
    check_in_notified_at: null,
    finished_notified_at: null,
    created_at: stamp(),
    updated_at: stamp(),
    ...fields,
  };
  db().bookings.push(booking);
  return booking;
}

export function createBooking(student, data) {
  ensureNotBanned(student);
  const machine = machineById(data.machine_id);
  ensureMachineBookable(machine);

  const date = at(data.booking_date);
  const aheadDays = Number(setting('book_ahead_days'));
  if (date > addDays(startOfDay(now()), aheadDays)) {
    throw fieldError('booking_date', `You can book at most ${aheadDays} days ahead.`);
  }

  const startAt = at(data.booking_date, normTime(data.start_time));
  const step = Number(setting('start_time_step_minutes'));
  if (startAt.getUTCSeconds() !== 0 || startAt.getUTCMinutes() % step !== 0) {
    throw fieldError('start_time', `Start times must be on a ${step}-minute step (e.g. 09:00, 09:${String(step).padStart(2, '0')}).`);
  }
  const endAt = addMinutes(startAt, machine.cycle_minutes);
  if (!sameDay(startAt, endAt)) {
    throw fieldError('start_time', `This machine's ${machine.cycle_minutes}-minute cycle would finish after midnight.`);
  }
  if (startAt < now()) throw fieldError('start_time', 'The selected start time has already passed.');
  ensureSlotOpen(machine, startAt, endAt);

  ensureNotBanned(student);
  validateQuota(student);
  ensureNoOverlap(machine, startAt, endAt);

  const booking = addBooking({
    student_id: student.id,
    machine_id: machine.id,
    booking_date: ymd(startAt),
    start_time: hms(startAt),
    end_time: hms(endAt),
    status: 'confirmed',
  });
  notify(student.id, {
    type: 'booking_confirmed',
    title: 'Booking confirmed',
    message: `Your booking for ${slotText(booking)} is confirmed. It ends at ${booking.end_time.slice(0, 5)}.`,
    data: bookingData(booking),
  });
  return booking;
}

export function createWalkIn(student, machine, staff) {
  ensureNotBanned(student);
  ensureMachineBookable(machine);
  const startAt = new Date(Math.floor(now().getTime() / 60000) * 60000);
  const endAt = addMinutes(startAt, machine.cycle_minutes);
  if (!sameDay(startAt, endAt)) {
    throw fieldError('machine_id', `This machine's ${machine.cycle_minutes}-minute cycle would finish after midnight.`);
  }
  ensureSlotOpen(machine, startAt, endAt, 'machine_id');
  ensureNoOverlap(machine, startAt, endAt, 'machine_id');
  const booking = addBooking({
    student_id: student.id,
    machine_id: machine.id,
    booking_date: ymd(startAt),
    start_time: hms(startAt),
    end_time: hms(endAt),
    status: 'in_progress',
    is_walk_in: true,
    checked_in_at: stamp(),
    check_in_method: 'staff',
    checked_in_by: staff.id,
  });
  machine.status = 'in_use';
  return booking;
}

export function cancelBooking(booking, reason = null, by = null, enforceCutoff = true) {
  if (['cancelled', 'cancelled_by_system'].includes(booking.status)) throw fieldError('status', 'This booking is already cancelled.');
  if (['completed', 'no_show', 'in_progress'].includes(booking.status)) {
    const label_ = booking.status === 'in_progress' ? 'A booking that has started' : 'Past completed bookings';
    throw fieldError('status', `${label_} cannot be cancelled.`);
  }
  const cutoff = Number(setting('cancellation_cutoff_minutes'));
  if (enforceCutoff && diffMinutes(now(), bookingStart(booking)) < cutoff) {
    throw fieldError('status', `Bookings cannot be cancelled less than ${cutoff} minutes before the scheduled time slot.`);
  }
  Object.assign(booking, { status: 'cancelled', cancellation_reason: reason || 'Cancelled by student', cancelled_by: by?.id ?? null });
  touch(booking);
  slotFreed(booking);
  return booking;
}

export function reactivateBooking(booking, status) {
  const machine = machineById(booking.machine_id);
  const student = userById(booking.student_id);
  const startAt = bookingStart(booking);
  const endAt = bookingEnd(booking);
  ensureMachineBookable(machine);
  if (startAt > now()) {
    ensureNotBanned(student);
    ensureSlotOpen(machine, startAt, endAt, 'status');
    validateQuota(student);
  }
  ensureNoOverlap(machine, startAt, endAt, 'status', booking.id);
  Object.assign(booking, { status, cancellation_reason: null, cancelled_by: null });
  return touch(booking);
}

/* ------------------------------------------------------------------- check-in */

const machineReportedBroken = (booking) => {
  const from = addMinutes(bookingStart(booking), -30);
  const to = bookingEnd(booking);
  return db().issues.some((i) => i.machine_id === booking.machine_id && fromIso(i.created_at) >= from && fromIso(i.created_at) <= to);
};

function releaseMachineIfIdle(machineId) {
  const stillInUse = db().bookings.some((b) => b.machine_id === machineId && b.status === 'in_progress');
  const machine = machineById(machineId);
  if (!stillInUse && machine?.status === 'in_use') machine.status = 'available';
}

function doCheckIn(booking, method, staff) {
  Object.assign(booking, { status: 'in_progress', checked_in_at: stamp(), check_in_method: method, checked_in_by: staff?.id ?? null });
  touch(booking);
  const machine = machineById(booking.machine_id);
  if (machine) machine.status = 'in_use';
  return booking;
}

export function qrCheckIn(student, machineNumber, token) {
  const machine = liveMachines().find((m) => m.machine_number === machineNumber);
  if (!machine || machine.qr_token !== token) throw fieldError('token', 'This QR code is not valid. Ask the staff to check you in.');

  const current = now();
  const todays = db().bookings
    .filter((b) => b.student_id === student.id && b.status === 'confirmed' && b.booking_date === ymd(current))
    .sort((a, b) => (a.start_time < b.start_time ? -1 : 1));

  const inWindow = todays.find((b) => {
    const [opens, closes] = checkInWindow(b);
    return current >= opens && current <= closes;
  });
  if (inWindow && inWindow.machine_id === machine.id) return doCheckIn(inWindow, 'qr', null);
  if (inWindow) throw fieldError('machine_number', `This booking is for ${machineById(inWindow.machine_id).machine_number}.`);

  const onThis = todays.filter((b) => b.machine_id === machine.id);
  const upcoming = onThis.find((b) => checkInWindow(b)[0] > current);
  if (upcoming) throw fieldError('token', `Check-in opens at ${hm(checkInWindow(upcoming)[0])}.`);
  const missed = onThis[onThis.length - 1];
  if (missed) throw fieldError('token', `The check-in window closed at ${hm(checkInWindow(missed)[1])}. Ask the staff for help.`);
  throw fieldError('machine_number', `You have no booking on ${machine.machine_number} today.`);
}

export function markArrived(booking, staff) {
  if (booking.status !== 'confirmed') throw fieldError('status', 'Only a confirmed booking can be checked in.');
  const [opens] = checkInWindow(booking);
  if (opens > now()) throw fieldError('status', `Check-in opens at ${hm(opens)}.`);
  if (bookingEnd(booking) < now()) throw fieldError('status', 'This booking has already ended.');
  return doCheckIn(booking, 'staff', staff);
}

export function undoCheckIn(booking) {
  if (booking.status !== 'in_progress' || booking.is_walk_in) {
    throw fieldError('status', 'Only a checked-in booking (not a walk-in) can be undone.');
  }
  Object.assign(booking, { status: 'confirmed', checked_in_at: null, check_in_method: null, checked_in_by: null });
  touch(booking);
  releaseMachineIfIdle(booking.machine_id);
  return booking;
}

function recordNoShow(booking, staff, giveStrike = true) {
  if (booking.status !== 'confirmed') {
    if (staff) throw fieldError('status', 'This booking has just changed. Reload and try again.');
    return null;
  }
  Object.assign(booking, { status: 'no_show', no_show_at: stamp() });
  touch(booking);
  if (giveStrike) {
    const machine = machineById(booking.machine_id);
    issueStrike(
      userById(booking.student_id),
      booking,
      `Missed booking on ${machine.machine_number}, ${shortDate(at(booking.booking_date))} ${booking.start_time.slice(0, 5)}`,
      staff,
    );
  }
  slotFreed(booking);
  return booking;
}

export function markNoShow(booking, staff) {
  if (booking.status !== 'confirmed') throw fieldError('status', 'Only a confirmed booking can be marked as a no-show.');
  if (!setting('no_show_policy_enabled')) throw fieldError('status', 'The no-show policy is switched off, so no strikes are given.');
  const [, closes] = checkInWindow(booking);
  if (closes > now()) {
    throw fieldError('status', `The check-in window is open until ${hm(closes)}. A booking can be a no-show after that.`);
  }
  if (machineReportedBroken(booking)) {
    cancelBySystem(booking, `${machineById(booking.machine_id).machine_number} was reported broken`);
    return booking;
  }
  return recordNoShow(booking, staff) || booking;
}

export function undoNoShow(booking, staff) {
  if (booking.status !== 'no_show') throw fieldError('status', 'This booking is not marked as a no-show.');
  Object.assign(booking, {
    status: bookingEnd(booking) < now() ? 'completed' : 'in_progress',
    no_show_at: null,
    checked_in_at: stamp(),
    check_in_method: 'staff',
    checked_in_by: staff.id,
  });
  touch(booking);
  const strike = db().strikes.find((s) => s.booking_id === booking.id && s.user_id === booking.student_id && !s.waived_at);
  if (strike) waiveStrike(strike, staff, 'No-show undone by staff');
  return booking;
}

/** Mark every confirmed booking whose check-in window has closed as a no-show (or excuse it). */
export function processMissedBookings() {
  const threshold = addMinutes(now(), -Number(setting('check_in_after_minutes')));
  db().bookings
    .filter((b) => b.status === 'confirmed' && bookingStart(b) <= threshold)
    .sort((a, b) => (`${a.booking_date}${a.start_time}` < `${b.booking_date}${b.start_time}` ? -1 : 1))
    .forEach((booking) => {
      const student = userById(booking.student_id);
      if (!student || student.deleted_at) {
        cancelBySystem(booking, 'The student account no longer exists');
      } else if (machineReportedBroken(booking)) {
        cancelBySystem(booking, `${machineById(booking.machine_id).machine_number} was reported broken`);
      } else {
        const stale = bookingStart(booking) < addMinutes(threshold, -24 * 60);
        recordNoShow(booking, null, !stale);
      }
    });
}

/* ------------------------------------------------------------------ closures */

export function affectedBookings(closure) {
  return upcomingConfirmed().filter((b) => closureOverlaps(closure, bookingStart(b), bookingEnd(b)));
}

export function applyHoursChange(hours) {
  const day = hours.day_of_week.toLowerCase();
  const affected = upcomingConfirmed()
    .filter((b) => weekday(at(b.booking_date)) === day)
    .filter((b) => slotProblem(machineById(b.machine_id), bookingStart(b), bookingEnd(b)) !== null);
  const dayTitle = day.replace(/^\w/, (c) => c.toUpperCase());
  const reason = hours.is_closed
    ? `the laundry room is now closed on ${dayTitle}s`
    : `opening hours on ${dayTitle}s changed to ${normTime(hours.opening_time).slice(0, 5)}–${normTime(hours.closing_time).slice(0, 5)}`;
  return cancelMany(affected, reason);
}

const announce = (title, message, data) =>
  notifyMany(liveUsers().filter((u) => u.is_active && ['student', 'staff', 'admin'].includes(u.role)), {
    type: 'schedule_announcement',
    title,
    message,
    data,
  });

const closureText = (closure) => {
  const text = `${closureLabel(closure, now())}${closure.is_recurring ? ', every year' : ''}.`;
  return closure.reason ? `${text} ${closure.reason}.` : text;
};

export function cancelAffectedByClosure(closure) {
  const reason = closure.reason ? `${closure.closure_name} – ${closure.reason}` : `${closure.closure_name} (${closureLabel(closure, now())})`;
  return cancelMany(affectedBookings(closure), reason);
}

export const announceClosureAdded = (c) =>
  announce(`Laundry closed: ${c.closure_name}`, `${closureText(c)} Bookings in that time are cancelled automatically and never count as missed.`, { closure_id: c.id });
export const announceClosureChanged = (c) =>
  announce(`Closure changed: ${c.closure_name}`, `${closureText(c)} Bookings that no longer fit are cancelled automatically and never count as missed.`, { closure_id: c.id });
export const announceClosureRemoved = (c) =>
  announce(`Closure removed: ${c.closure_name}`, `The laundry is open again for ${closureLabel(c, now())}.`, { closure_id: c.id });

export function announceHoursChanged(hours) {
  const day = hours.day_of_week.toLowerCase().replace(/^\w/, (c) => c.toUpperCase());
  const message = hours.is_closed
    ? `The laundry is now closed on ${day}s.`
    : `On ${day}s the laundry is open ${normTime(hours.opening_time).slice(0, 5)} to ${normTime(hours.closing_time).slice(0, 5)}.`;
  announce(`Opening hours changed: ${day}`, message, { day_of_week: hours.day_of_week.toLowerCase() });
}

/* ---------------------------------------------------------------- attendance */

const MAX_UNRESTRICTED_SHIFT_HOURS = 16;

const attendanceWindow = (hours, day) => [at(ymd(day), hours.opening_time), at(ymd(day), hours.closing_time)];

export function clockInProblem(current) {
  const hours = hoursFor(current);
  if (!hours) return null;
  if (hours.is_closed) return 'The laundry is closed today, so you cannot clock in.';
  const [opens, closes] = attendanceWindow(hours, current);
  if (current < opens) return `You can clock in from ${hm(opens)}, when the laundry opens.`;
  if (current >= closes) return `The laundry closed at ${hm(closes)}, so you can no longer clock in today.`;
  return null;
}

export function shiftMustEndBy(shift, current) {
  const clockIn = fromIso(shift.clock_in);
  const hours = hoursFor(clockIn);
  if (!hours) return addMinutes(clockIn, MAX_UNRESTRICTED_SHIFT_HOURS * 60);
  if (hours.is_closed) return current;
  return attendanceWindow(hours, clockIn)[1];
}

export function shiftClockOutTime(shift, current) {
  const limit = shiftMustEndBy(shift, current);
  return limit && limit < current ? limit : current;
}

export const elapsedSeconds = (shift, endWall) => Math.max(0, Math.floor((endWall.getTime() - fromIso(shift.clock_in).getTime()) / 1000));

export function closeOverdueShifts() {
  const current = now();
  db().attendance.filter((s) => !s.clock_out).forEach((shift) => {
    const limit = shiftMustEndBy(shift, current);
    if (!limit || current < limit) return;
    const clockIn = fromIso(shift.clock_in);
    const clockOut = limit < clockIn ? clockIn : limit;
    Object.assign(shift, { clock_out: iso(clockOut), duration_seconds: elapsedSeconds(shift, clockOut), auto_clocked_out: true });
    const recorded = `${Math.floor(shift.duration_seconds / 3600)} h ${Math.floor((shift.duration_seconds % 3600) / 60)} min`;
    notify(shift.staff_id, {
      type: 'shift_auto_closed',
      title: 'You were clocked out automatically',
      message: `Your shift ended automatically at ${hm(clockOut)} because the laundry closed. ${recorded} was recorded. Clock out yourself next time to end it earlier.`,
      data: { attendance_id: shift.id, clock_out: shift.clock_out, duration_seconds: shift.duration_seconds },
    });
  });
}

/* --------------------------------------------------------------- timed jobs */

function updateStatuses() {
  const today = ymd(now());
  const time = hms(now());
  const finishing = setting('no_show_policy_enabled') ? ['in_progress'] : ['confirmed', 'in_progress'];
  db().bookings
    .filter((b) => finishing.includes(b.status) && (b.booking_date < today || (b.booking_date === today && b.end_time <= time)))
    .forEach((b) => { b.status = 'completed'; touch(b); });

  const active = new Set(
    db().bookings
      .filter((b) => b.booking_date === today && b.end_time > time && (b.status === 'in_progress' || (b.status === 'confirmed' && b.start_time <= time)))
      .map((b) => b.machine_id),
  );
  db().machines.filter((m) => m.status === 'in_use' && !active.has(m.id)).forEach((m) => { m.status = 'available'; });

  const running = new Set(db().bookings.filter((b) => b.booking_date === today && b.status === 'in_progress' && b.end_time > time).map((b) => b.machine_id));
  db().machines.filter((m) => m.status === 'available' && running.has(m.id)).forEach((m) => { m.status = 'in_use'; });
}

function sendReminders() {
  const current = now();
  const reminderMinutes = Number(setting('reminder_minutes'));
  const before = Number(setting('check_in_before_minutes'));
  const after = Number(setting('check_in_after_minutes'));
  const checkInEnabled = Boolean(setting('no_show_policy_enabled'));

  db().bookings
    .filter((b) => b.status === 'confirmed' && b.booking_date >= ymd(current) && b.booking_date <= ymd(addDays(current, 1)))
    .forEach((booking) => {
      const minutes = diffMinutes(current, bookingStart(booking));
      if (!booking.reminder_sent_at && minutes > 0 && minutes <= reminderMinutes) {
        booking.reminder_sent_at = stamp();
        notify(booking.student_id, {
          type: 'booking_reminder',
          title: 'Laundry reminder',
          message: `Reminder: your booking for ${slotText(booking)} starts soon. Cancel now if you cannot come.`,
          data: bookingData(booking),
        });
      }
      if (checkInEnabled && !booking.check_in_notified_at && minutes <= before && minutes > -after) {
        booking.check_in_notified_at = stamp();
        notify(booking.student_id, {
          type: 'check_in_open',
          title: 'Check in now',
          message: `Check-in is open for ${slotText(booking)}. Scan the QR code on the machine, or ask the staff to mark you as arrived.`,
          data: bookingData(booking),
        });
      }
    });

  db().bookings
    .filter((b) => ['in_progress', 'completed'].includes(b.status) && b.checked_in_at && !b.finished_notified_at
      && b.booking_date <= ymd(current) && b.booking_date >= ymd(addDays(current, -1)))
    .filter((b) => bookingEnd(b) <= current && bookingEnd(b) >= addMinutes(current, -360))
    .forEach((booking) => {
      booking.finished_notified_at = stamp();
      notify(booking.student_id, {
        type: 'laundry_finished',
        title: 'Your laundry is done',
        message: `Your cycle on ${machineById(booking.machine_id).machine_number} has finished. Please collect your laundry so the next student can start.`,
        data: bookingData(booking),
      });
    });
}

function releaseExpiredBans() {
  db().users.filter((u) => u.banned_until && new Date(u.banned_until).getTime() <= Date.now()).forEach((u) => unban(u));
}

/** Run the time-based jobs; at most once every 5 seconds, like the middleware that did this on the server. */
export function runDueJobs(force = false) {
  const state = db().meta;
  if (!force && Date.now() - state.lastJobsAt < 5000) return false;
  state.lastJobsAt = Date.now();
  if (setting('no_show_policy_enabled')) processMissedBookings();
  updateStatuses();
  sendReminders();
  releaseExpiredBans();
  closeOverdueShifts();
  return true;
}

export { invalid };
