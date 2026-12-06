import { fromIso, iso, now } from './clock';
import { getDb } from './db';
import {
  canBeCancelled, checkInWindow, closureLabel, isBanned, machineById, strikeCounting, strikeState, userById,
} from './services';

/** Response shapes: the same JSON the Laravel API Resources produced. */

const db = () => getDb();
const staffOrAdmin = (user) => Boolean(user) && ['staff', 'admin'].includes(user.role);

export function userResource(user, viewer) {
  if (!user) return null;
  const isPrivate = Boolean(viewer) && (viewer.id === user.id || staffOrAdmin(viewer));
  const banned = isBanned(user);
  return {
    id: user.id,
    name: user.name,
    email: user.email,
    role: user.role,
    ...(isPrivate && {
      phone: user.phone ?? null,
      student_id: user.student_id ?? null,
      dorm_room: user.dorm_room ?? null,
      employee_id: user.employee_id ?? null,
      is_active: Boolean(user.is_active),
      must_change_password: Boolean(user.must_change_password),
      is_banned: banned,
      banned_until: banned ? user.banned_until : null,
      ...(banned && { ban_reason: user.ban_reason }),
    }),
    ...(viewer?.role === 'admin' && { deleted_at: user.deleted_at ?? null }),
    created_at: user.created_at,
  };
}

export function machineResource(machine, viewer) {
  if (!machine) return null;
  const admin = viewer?.role === 'admin';
  return {
    id: machine.id,
    machine_number: machine.machine_number,
    machine_type: machine.machine_type,
    capacity_kg: Number(machine.capacity_kg),
    price: Number(machine.price),
    cycle_minutes: Number(machine.cycle_minutes),
    ...(admin && {
      qr_token: machine.qr_token,
      check_in_url: `/check-in?machine=${encodeURIComponent(machine.machine_number)}&token=${machine.qr_token}`,
    }),
    status: machine.status,
    is_available: machine.status === 'available',
    created_at: machine.created_at,
    updated_at: machine.updated_at,
  };
}

function checkInFields(booking) {
  if (booking.status !== 'confirmed') return { check_in_opens_at: null, check_in_closes_at: null, check_in_state: null };
  const [opens, closes] = checkInWindow(booking);
  const current = now();
  let state = 'open';
  if (current < opens) state = 'upcoming';
  else if (current > closes) state = 'closed';
  return { check_in_opens_at: iso(opens), check_in_closes_at: iso(closes), check_in_state: state };
}

export function bookingResource(booking, viewer, { withStudent = true, withMachine = true } = {}) {
  return {
    id: booking.id,
    student_id: booking.student_id,
    machine_id: booking.machine_id,
    booking_date: booking.booking_date,
    start_time: booking.start_time,
    end_time: booking.end_time,
    status: booking.status,
    cancellation_reason: booking.cancellation_reason,
    can_be_cancelled: canBeCancelled(booking),
    is_walk_in: Boolean(booking.is_walk_in),
    checked_in_at: booking.checked_in_at,
    check_in_method: booking.check_in_method,
    no_show_at: booking.no_show_at,
    ...checkInFields(booking),
    ...(withStudent && { student: userResource(userById(booking.student_id), viewer) }),
    ...(withMachine && { machine: machineResource(machineById(booking.machine_id), viewer) }),
    created_at: booking.created_at,
    updated_at: booking.updated_at,
  };
}

export const bookingSlotResource = (booking, viewer) => ({
  id: booking.id,
  machine_id: booking.machine_id,
  booking_date: booking.booking_date,
  start_time: booking.start_time,
  end_time: booking.end_time,
  status: booking.status,
  is_mine: booking.student_id === viewer?.id,
});

export function appealResource(appeal, viewer, { withUser = true, withStrike = true } = {}) {
  return {
    id: appeal.id,
    strike_id: appeal.strike_id,
    user_id: appeal.user_id,
    message: appeal.message,
    status: appeal.status,
    review_note: appeal.review_note,
    reviewed_by: appeal.reviewed_by,
    reviewed_at: appeal.reviewed_at,
    ...(withUser && { user: userResource(userById(appeal.user_id), viewer) }),
    ...(withStrike && { strike: strikeResource(db().strikes.find((s) => s.id === appeal.strike_id), viewer, { withAppeal: false, withBooking: false, withUser: false }) }),
    created_at: appeal.created_at,
  };
}

export function strikeResource(strike, viewer, { withAppeal = true, withBooking = false, withUser = true } = {}) {
  if (!strike) return null;
  const appeal = db().appeals.find((a) => a.strike_id === strike.id) || null;
  const within48h = Date.now() - new Date(strike.created_at).getTime() < 48 * 3600 * 1000;
  return {
    id: strike.id,
    user_id: strike.user_id,
    booking_id: strike.booking_id,
    reason: strike.reason,
    state: strikeState(strike),
    counts: strikeCounting(strike),
    issued_by: strike.issued_by,
    expires_at: strike.expires_at,
    waived_at: strike.waived_at,
    waive_reason: strike.waive_reason,
    can_appeal: strike.user_id === viewer?.id && appeal === null && !strike.waived_at && within48h,
    ...(withAppeal && { appeal: appeal ? appealResource(appeal, viewer, { withUser: false, withStrike: false }) : null }),
    ...(withBooking && strike.booking_id && { booking: bookingResource(db().bookings.find((b) => b.id === strike.booking_id), viewer, { withStudent: false }) }),
    ...(withUser && { user: userResource(userById(strike.user_id), viewer) }),
    created_at: strike.created_at,
  };
}

export const issueResource = (issue, viewer) => ({
  id: issue.id,
  machine_id: issue.machine_id,
  description: issue.description,
  severity: issue.severity,
  status: issue.status,
  resolution_note: issue.resolution_note,
  reported_by: issue.reported_by,
  resolved_by: issue.resolved_by,
  resolved_at: issue.resolved_at,
  machine: machineResource(machineById(issue.machine_id), viewer),
  reporter: userResource(userById(issue.reported_by), viewer),
  created_at: issue.created_at,
});

export const closureResource = (closure, viewer) => ({
  id: closure.id,
  closure_name: closure.closure_name,
  reason: closure.reason,
  type: closure.type,
  start_day: closure.start_day,
  start_time: closure.start_time,
  end_day: closure.end_day,
  end_time: closure.end_time,
  is_recurring: Boolean(closure.is_recurring),
  label: closureLabel(closure, now()),
  created_by: closure.created_by,
  creator: userResource(userById(closure.created_by), viewer),
  created_at: closure.created_at,
  updated_at: closure.updated_at,
});

export const notificationResource = (n) => ({
  id: n.id,
  type: n.type,
  title: n.title,
  message: n.message,
  details: n.data ?? {},
  read_at: n.read_at,
  is_read: n.read_at !== null,
  created_at: n.created_at,
});

export const attendanceResource = (shift, viewer) => ({
  id: shift.id,
  staff_id: shift.staff_id,
  clock_in: shift.clock_in,
  clock_out: shift.clock_out,
  duration_seconds: shift.duration_seconds !== null && shift.duration_seconds !== undefined ? Number(shift.duration_seconds) : null,
  total_hours: shift.duration_seconds === null || shift.duration_seconds === undefined ? null : Math.round((shift.duration_seconds / 3600) * 100) / 100,
  is_open: shift.clock_out === null,
  auto_clocked_out: Boolean(shift.auto_clocked_out),
  staff: userResource(userById(shift.staff_id), viewer),
  created_at: shift.created_at,
});

export const waitlistResource = (entry) => ({
  id: entry.id,
  machine_type: entry.machine_type,
  booking_date: entry.booking_date,
  notified_at: entry.notified_at,
  created_at: entry.created_at,
});

export const noteResource = (note, viewer) => ({
  id: note.id,
  title: note.title,
  body: note.body,
  is_pinned: Boolean(note.is_pinned),
  author: userResource(userById(note.user_id), viewer),
  created_at: note.created_at,
  updated_at: note.updated_at,
});

export { fromIso };
