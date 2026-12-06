import {
  addDays, at, fromIso, iso, normTime, now, stamp, ymd,
} from './clock';
import { DEFAULT_SETTINGS, getDb, newToken, nextId } from './db';
import {
  fieldError, forbidden, HttpError, isBlank, isDate, isEmail, isTime, like, maxLength, newestFirst, notFound, paginate,
  required, toBool, validator,
} from './http';
import {
  appealResource, attendanceResource, bookingResource, bookingSlotResource, closureResource, issueResource,
  machineResource, notificationResource, strikeResource, userResource, waitlistResource,
} from './resources';
import * as svc from './services';

/**
 * The API routes, one handler each. A handler gets { user, params, query, body } and returns
 * { status, body } (see `ok`, `created`, `noContent`). Rules live in services.js.
 */

const db = () => getDb();
const ok = (body, status = 200) => ({ status, body });
const created = (body) => ok(body, 201);
const noContent = () => ok('', 204);

const isStaffOrAdmin = (u) => ['staff', 'admin'].includes(u.role);
const requireAdmin = (u, message = 'This action is unauthorized.') => {
  if (u.role !== 'admin') throw forbidden(message);
};
const requireStaffOrAdmin = (u, message = 'This action is unauthorized.') => {
  if (!isStaffOrAdmin(u)) throw forbidden(message);
};

const routes = [];
const add = (method, path, handler, { auth = true } = {}) => {
  const names = [];
  const pattern = path.replace(/:([a-zA-Z]+)/g, (_, name) => {
    names.push(name);
    return '([^/]+)';
  });
  routes.push({ method, regex: new RegExp(`^${pattern}$`), names, handler, auth });
};
const get = (p, h, o) => add('GET', p, h, o);
const post = (p, h, o) => add('POST', p, h, o);
const put = (p, h, o) => add('PUT', p, h, o);
const patch = (p, h, o) => add('PATCH', p, h, o);
const del = (p, h, o) => add('DELETE', p, h, o);
const putPatch = (p, h, o) => { put(p, h, o); patch(p, h, o); };

export function findRoute(method, path) {
  for (const route of routes) {
    if (route.method !== method) continue;
    const match = route.regex.exec(path);
    if (match) {
      return { route, params: Object.fromEntries(route.names.map((name, i) => [name, decodeURIComponent(match[i + 1])])) };
    }
  }
  return null;
}

/* -------------------------------------------------------------- finders */

const findOr404 = (list, id, label) => {
  const row = list.find((r) => r.id === Number(id));
  if (!row) throw notFound(`${label} not found.`);
  return row;
};
const machineOr404 = (id) => findOr404(svc.liveMachines(), id, 'Machine');
const bookingOr404 = (id) => findOr404(db().bookings, id, 'Booking');

const passwordRules = (v, value, field = 'password') => {
  if (isBlank(value)) {
    v.add(field, `The ${field.replaceAll('_', ' ')} field is required.`);
    return;
  }
  if (String(value).length < 8) v.add(field, `The ${field.replaceAll('_', ' ')} field must be at least 8 characters.`);
  if (!/[A-Za-z]/.test(value)) v.add(field, `The ${field.replaceAll('_', ' ')} field must contain at least one letter.`);
  if (!/\d/.test(value)) v.add(field, `The ${field.replaceAll('_', ' ')} field must contain at least one number.`);
};

const sorted = (list, query, allowed, fallback) => {
  let field = query.sort || fallback;
  let direction = 'asc';
  if (field.startsWith('-')) {
    direction = 'desc';
    field = field.slice(1);
  }
  if (!allowed.includes(field)) {
    [field, direction] = fallback.startsWith('-') ? [fallback.slice(1), 'desc'] : [fallback, 'asc'];
  }
  const factor = direction === 'asc' ? 1 : -1;
  return [...list].sort((a, b) => {
    const left = a[field];
    const right = b[field];
    if (left === right) return (a.id - b.id) * factor;
    return (left < right ? -1 : 1) * factor;
  });
};

/* ------------------------------------------------------------------ auth */

const issueToken = (user) => {
  const token = newToken(40);
  db().tokens.push({ token, user_id: user.id, created_at: stamp() });
  return token;
};

post('/register', ({ body }) => {
  const v = validator();
  required(v, body, 'name');
  maxLength(v, body, 'name', 255);
  const email = String(body.email ?? '').trim().toLowerCase();
  if (isBlank(email)) v.add('email', 'The email field is required.');
  else if (!isEmail(email)) v.add('email', 'The email field must be a valid email address.');
  else if (db().users.some((u) => u.email.toLowerCase() === email)) v.add('email', 'The email has already been taken.');
  passwordRules(v, body.password);
  v.fail();

  const user = {
    id: nextId('users'),
    name: String(body.name).trim(),
    email,
    password: body.password,
    role: 'student',
    phone: null,
    student_id: null,
    dorm_room: null,
    employee_id: null,
    is_active: true,
    must_change_password: false,
    banned_until: null,
    ban_reason: null,
    deleted_at: null,
    created_at: stamp(),
  };
  db().users.push(user);
  return created({ user: userResource(user, user), token: issueToken(user) });
}, { auth: false });

post('/login', ({ body }) => {
  const v = validator();
  required(v, body, 'email');
  required(v, body, 'password');
  v.fail();

  const email = String(body.email).trim().toLowerCase();
  const attempts = db().failedLogins[email] || { count: 0, until: 0 };
  if (attempts.until > Date.now() && attempts.count >= 5) {
    const minutes = Math.ceil((attempts.until - Date.now()) / 60000);
    throw new HttpError(429, {
      message: `Too many failed sign-in attempts. Try again in ${minutes} minutes.`,
      errors: { email: [`Too many failed sign-in attempts. Try again in ${minutes} minutes.`] },
    });
  }

  const user = db().users.find((u) => !u.deleted_at && u.email.toLowerCase() === email);
  if (!user || user.password !== body.password) {
    db().failedLogins[email] = { count: (attempts.until > Date.now() ? attempts.count : 0) + 1, until: Date.now() + 15 * 60000 };
    throw fieldError('email', 'These credentials do not match our records.');
  }
  delete db().failedLogins[email];
  if (!user.is_active) throw fieldError('email', 'This account has been deactivated. Contact the laundry office.', 403);
  return ok({ user: userResource(user, user), token: issueToken(user) });
}, { auth: false });

post('/logout', ({ token }) => {
  db().tokens = db().tokens.filter((t) => t.token !== token);
  return ok({ message: 'Logged out.' });
});

post('/logout-all', ({ user }) => {
  const before = db().tokens.length;
  db().tokens = db().tokens.filter((t) => t.user_id !== user.id);
  return ok({ message: 'Logged out on all devices.', revoked_tokens: before - db().tokens.length });
});

get('/user', ({ user }) => ok({ data: userResource(user, user) }));

put('/user/profile', ({ user, body }) => {
  if (user.role !== 'student') throw forbidden();
  const v = validator();
  const studentId = String(body.student_id ?? '').trim();
  const room = String(body.dorm_room ?? '').trim();
  const phone = String(body.phone ?? '').trim();
  if (!studentId) v.add('student_id', 'The student id field is required.');
  else if (studentId.length > 30) v.add('student_id', 'The student id field must not be greater than 30 characters.');
  else if (db().users.some((u) => u.id !== user.id && u.student_id === studentId)) v.add('student_id', 'This student ID is already used by another account.');
  if (!room) v.add('dorm_room', 'The dorm room field is required.');
  else if (room.length > 50) v.add('dorm_room', 'The dorm room field must not be greater than 50 characters.');
  if (!phone) v.add('phone', 'The phone field is required.');
  else if (!/^\+?[0-9][0-9 ()-]{5,29}$/.test(phone)) v.add('phone', 'Enter a phone number with digits only (spaces, brackets, dashes and a leading + are fine).');
  v.fail();
  Object.assign(user, { student_id: studentId, dorm_room: room, phone });
  return ok({ data: userResource(user, user) });
});

put('/user/password', ({ user, body, token }) => {
  const v = validator();
  if (isBlank(body.current_password)) v.add('current_password', 'The current password field is required.');
  else if (body.current_password !== user.password) v.add('current_password', 'The password is incorrect.');
  v.fail();
  passwordRules(v, body.password);
  if (!v.has('password')) {
    if (body.password !== body.password_confirmation) v.add('password', 'The password field confirmation does not match.');
    else if (body.password === body.current_password) v.add('password', 'The password field and current password must be different.');
  }
  v.fail();
  user.password = body.password;
  user.must_change_password = false;
  db().tokens = db().tokens.filter((t) => t.user_id !== user.id || t.token === token);
  svc.notify(user.id, {
    type: 'password_changed',
    title: 'Password changed',
    message: 'Your password was changed and all other devices were signed out. If this was not you, contact the laundry administrator.',
  });
  return ok({ message: 'Password changed. Other devices have been signed out.', user: userResource(user, user) });
});

/* --------------------------------------------------------- notifications */

get('/notifications', ({ user, query }) => {
  const mine = newestFirst(db().notifications.filter((n) => n.user_id === user.id));
  const list = toBool(query.unread) ? mine.filter((n) => !n.read_at) : mine;
  const page = paginate(list, query, 20, { unread_count: mine.filter((n) => !n.read_at).length });
  return ok({ ...page, data: page.data.map(notificationResource) });
});

post('/notifications/read-all', ({ user }) => {
  const unread = db().notifications.filter((n) => n.user_id === user.id && !n.read_at);
  unread.forEach((n) => { n.read_at = stamp(); });
  return ok({ message: 'All notifications marked as read.', updated: unread.length });
});

patch('/notifications/:id/read', ({ user, params }) => {
  const note = db().notifications.find((n) => n.id === params.id && n.user_id === user.id);
  if (!note) throw notFound();
  note.read_at ||= stamp();
  return ok({ data: notificationResource(note) });
});

/* -------------------------------------------------------------- machines */

get('/machines/availability', ({ query }) => {
  const date = query.date ? at(query.date) : now();
  return ok({ data: svc.machineBoard(date, query.type || null), meta: { facility: svc.facilityStatus(date) } });
});

get('/machines', ({ user, query }) => {
  let list = svc.liveMachines();
  const type = query.machine_type || query.type;
  if (type) list = list.filter((m) => m.machine_type === type);
  if (query.status) list = list.filter((m) => m.status === query.status);
  if (query.search) list = list.filter((m) => like(m.machine_number, query.search));
  list = sorted(list, query, ['machine_number', 'machine_type', 'capacity_kg', 'price', 'status', 'created_at'], 'machine_number');
  const page = paginate(list, query, 10);
  return ok({ ...page, data: page.data.map((m) => machineResource(m, user)) });
});

function machineFields(body, v, existing = null) {
  const partial = existing !== null;
  const has = (f) => !partial || body[f] !== undefined;
  if (has('machine_number')) {
    if (required(v, body, 'machine_number')) {
      const number = String(body.machine_number).trim();
      if (number.length > 50) v.add('machine_number', 'The machine number field must not be greater than 50 characters.');
      else if (svc.liveMachines().some((m) => m.id !== existing?.id && m.machine_number.toLowerCase() === number.toLowerCase())) {
        v.add('machine_number', 'The machine number has already been taken.');
      }
    }
  }
  if (has('machine_type') && !['washer', 'dryer'].includes(body.machine_type)) v.add('machine_type', 'The selected machine type is invalid.');
  if (has('capacity_kg')) {
    const n = Number(body.capacity_kg);
    if (!Number.isInteger(n) || n < 1 || n > 50) v.add('capacity_kg', 'The capacity kg field must be a whole number between 1 and 50.');
  }
  if (has('price')) {
    const n = Number(body.price);
    if (isBlank(body.price) || Number.isNaN(n) || n < 0 || n > 999.99) v.add('price', 'The price field must be a number between 0 and 999.99.');
  }
  if (has('cycle_minutes')) {
    const n = Number(body.cycle_minutes);
    if (!Number.isInteger(n) || n < 10 || n > 180 || n % 5 !== 0) v.add('cycle_minutes', 'The cycle minutes field must be a multiple of 5 between 10 and 180.');
  }
}

post('/machines', ({ user, body }) => {
  requireAdmin(user);
  const v = validator();
  machineFields(body, v);
  if (body.status !== undefined && !['available', 'in_use', 'maintenance', 'out_of_service'].includes(body.status)) v.add('status', 'The selected status is invalid.');
  v.fail();
  const machine = {
    id: nextId('machines'),
    machine_number: String(body.machine_number).trim(),
    machine_type: body.machine_type,
    capacity_kg: Number(body.capacity_kg),
    price: Number(body.price),
    cycle_minutes: Number(body.cycle_minutes),
    status: body.status || 'available',
    qr_token: newToken(32),
    created_at: stamp(),
    updated_at: stamp(),
    deleted_at: null,
  };
  db().machines.push(machine);
  return created({ data: machineResource(machine, user) });
});

get('/machines/:id', ({ user, params }) => ok({ data: machineResource(machineOr404(params.id), user) }));

putPatch('/machines/:id', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const machine = machineOr404(params.id);
  const v = validator();
  machineFields(body, v, machine);
  if (body.status !== undefined) {
    const allowed = user.role === 'admin' ? ['available', 'in_use', 'maintenance', 'out_of_service'] : ['available', 'in_use', 'maintenance'];
    if (!allowed.includes(body.status)) v.add('status', 'The selected status is invalid.');
  }
  v.fail();
  const wasBookable = !['maintenance', 'out_of_service'].includes(machine.status);
  ['machine_number', 'machine_type', 'status'].forEach((f) => { if (body[f] !== undefined) machine[f] = typeof body[f] === 'string' ? body[f].trim() : body[f]; });
  ['capacity_kg', 'price', 'cycle_minutes'].forEach((f) => { if (body[f] !== undefined) machine[f] = Number(body[f]); });
  machine.updated_at = stamp();
  const bookable = !['maintenance', 'out_of_service'].includes(machine.status);
  const cancelled = wasBookable && !bookable
    ? svc.cancelUpcomingForMachine(machine, `${machine.machine_number} is ${machine.status === 'maintenance' ? 'under maintenance' : 'out of service'}`, user.id)
    : 0;
  return ok({ data: machineResource(machine, user), meta: { cancelled_bookings: cancelled } });
});

post('/machines/:id/qr-token', ({ user, params }) => {
  requireAdmin(user);
  const machine = machineOr404(params.id);
  machine.qr_token = newToken(32);
  machine.updated_at = stamp();
  return ok({ data: machineResource(machine, user) });
});

del('/machines/:id', ({ user, params }) => {
  requireAdmin(user);
  const machine = machineOr404(params.id);
  svc.cancelUpcomingForMachine(machine, `${machine.machine_number} was removed from service`, user.id);
  machine.deleted_at = stamp();
  return noContent();
});

get('/machines/:id/bookings', ({ user, params, query }) => {
  const machine = machineOr404(params.id);
  let list = db().bookings.filter((b) => b.machine_id === machine.id);
  list = query.booking_date ? list.filter((b) => b.booking_date === query.booking_date) : list.filter((b) => b.booking_date >= ymd(now()));
  list.sort((a, b) => (`${a.booking_date}${a.start_time}` < `${b.booking_date}${b.start_time}` ? -1 : 1));
  const page = paginate(list, query, 20);
  const see = isStaffOrAdmin(user);
  return ok({ ...page, data: page.data.map((b) => (see ? bookingResource(b, user) : bookingSlotResource(b, user))) });
});

post('/machines/:id/issues', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const machine = machineOr404(params.id);
  const v = validator();
  required(v, body, 'description');
  maxLength(v, body, 'description', 1000);
  if (body.severity !== undefined && !['low', 'medium', 'high', 'critical'].includes(body.severity)) v.add('severity', 'The selected severity is invalid.');
  v.fail();
  const issue = {
    id: nextId('issues'),
    machine_id: machine.id,
    reported_by: user.id,
    description: String(body.description).trim(),
    severity: body.severity || 'medium',
    status: 'open',
    resolution_note: null,
    resolved_by: null,
    resolved_at: null,
    created_at: stamp(),
  };
  db().issues.push(issue);
  let cancelled = 0;
  if (toBool(body.set_maintenance) && machine.status !== 'maintenance') {
    machine.status = 'maintenance';
    cancelled = svc.cancelUpcomingForMachine(machine, `${machine.machine_number} is under maintenance`, user.id);
  }
  svc.liveUsers().filter((u) => u.is_active && u.role === 'admin' && u.id !== user.id).forEach((admin) => {
    svc.notify(admin.id, {
      type: 'machine_issue_reported',
      title: `Issue on ${machine.machine_number}`,
      message: `${user.name} reported a ${issue.severity} issue: ${issue.description}`,
      data: { issue_id: issue.id, machine_id: machine.id, severity: issue.severity },
    });
  });
  return created({ data: issueResource(issue, user), meta: { cancelled_bookings: cancelled } });
});

get('/machine-issues', ({ user, query }) => {
  requireStaffOrAdmin(user);
  let list = db().issues;
  if (query.status) list = list.filter((i) => i.status === query.status);
  if (query.machine_id) list = list.filter((i) => i.machine_id === Number(query.machine_id));
  const page = paginate(newestFirst(list), query, 20);
  return ok({ ...page, data: page.data.map((i) => issueResource(i, user)) });
});

patch('/machine-issues/:id', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const issue = findOr404(db().issues, params.id, 'Issue');
  const v = validator();
  if (!['open', 'in_progress', 'resolved'].includes(body.status)) v.add('status', 'The selected status is invalid.');
  maxLength(v, body, 'resolution_note', 1000);
  v.fail();
  const resolved = body.status === 'resolved';
  Object.assign(issue, {
    status: body.status,
    resolution_note: body.resolution_note !== undefined ? body.resolution_note : issue.resolution_note,
    resolved_by: resolved ? user.id : null,
    resolved_at: resolved ? stamp() : null,
  });
  let cancelled = 0;
  const machine = svc.machineById(issue.machine_id);
  if (machine) {
    if (body.status === 'in_progress' && machine.status !== 'maintenance') {
      machine.status = 'maintenance';
      cancelled = svc.cancelUpcomingForMachine(machine, `${machine.machine_number} is under maintenance`, user.id);
    } else if (resolved && machine.status === 'maintenance') {
      const stillBeingFixed = db().issues.some((i) => i.machine_id === machine.id && i.status === 'in_progress' && i.id !== issue.id);
      if (!stillBeingFixed) machine.status = 'available';
    }
  }
  return ok({ data: issueResource(issue, user), meta: { cancelled_bookings: cancelled } });
});

/* -------------------------------------------------------------- bookings */

get('/bookings/available-slots', ({ query }) => {
  const v = validator();
  const machine = svc.liveMachines().find((m) => m.id === Number(query.machine_id));
  if (isBlank(query.machine_id)) v.add('machine_id', 'The machine id field is required.');
  else if (!machine) v.add('machine_id', 'The selected machine id is invalid.');
  if (isBlank(query.date)) v.add('date', 'The date field is required.');
  else if (!isDate(query.date)) v.add('date', 'The date field must match the format Y-m-d.');
  v.fail();
  return ok({ data: svc.availableSlots(machine, at(query.date)) });
});

get('/bookings', ({ user, query }) => {
  let list = db().bookings;
  if (user.role === 'student') list = list.filter((b) => b.student_id === user.id);
  else if (query.student_id) list = list.filter((b) => b.student_id === Number(query.student_id));
  if (query.machine_id) list = list.filter((b) => b.machine_id === Number(query.machine_id));
  if (query.status) list = list.filter((b) => b.status === query.status);
  if (query.booking_date) list = list.filter((b) => b.booking_date === query.booking_date);
  if (query.search) {
    list = list.filter((b) => {
      if (like(svc.machineById(b.machine_id)?.machine_number, query.search)) return true;
      const student = svc.userById(b.student_id);
      return isStaffOrAdmin(user) && student && (like(student.name, query.search) || like(student.email, query.search));
    });
  }
  list = sorted(list, query, ['booking_date', 'start_time', 'created_at', 'status'], '-created_at');
  const page = paginate(list, query, 15);
  return ok({ ...page, data: page.data.map((b) => bookingResource(b, user)) });
});

post('/bookings', ({ user, body }) => {
  const v = validator();
  const machine = svc.liveMachines().find((m) => m.id === Number(body.machine_id));
  if (isBlank(body.machine_id)) v.add('machine_id', 'The machine id field is required.');
  else if (!machine) v.add('machine_id', 'The selected machine id is invalid.');
  if (isBlank(body.booking_date)) v.add('booking_date', 'The booking date field is required.');
  else if (!isDate(body.booking_date)) v.add('booking_date', 'The booking date field must match the format Y-m-d.');
  else if (body.booking_date < ymd(now())) v.add('booking_date', 'The booking date field must be a date after or equal to today.');
  if (isBlank(body.start_time)) v.add('start_time', 'The start time field is required.');
  else if (!isTime(body.start_time)) v.add('start_time', 'The start time field must match the format H:i:s.');
  v.fail();

  let student = user;
  if (isStaffOrAdmin(user) && !isBlank(body.student_id)) {
    student = svc.userById(body.student_id);
    if (!student || student.deleted_at) throw fieldError('student_id', 'The selected student id is invalid.');
  }
  const booking = svc.createBooking(student, body);
  return created({ data: bookingResource(booking, user) });
});

get('/bookings/:id', ({ user, params }) => {
  const booking = bookingOr404(params.id);
  if (booking.student_id !== user.id && !isStaffOrAdmin(user)) throw forbidden();
  return ok({ data: bookingResource(booking, user) });
});

putPatch('/bookings/:id', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const booking = bookingOr404(params.id);
  if (body.status !== undefined && !['confirmed', 'in_progress', 'completed', 'cancelled'].includes(body.status)) {
    throw fieldError('status', 'The selected status is invalid.');
  }
  const status = body.status ?? null;
  const active = ['confirmed', 'in_progress'].includes(booking.status);
  if (status === 'cancelled' && active) svc.cancelBooking(booking, 'Cancelled by staff', user, false);
  else if (status && ['confirmed', 'in_progress'].includes(status) && !active) svc.reactivateBooking(booking, status);
  else if (status) { booking.status = status; booking.updated_at = stamp(); }
  return ok({ data: bookingResource(booking, user) });
});

patch('/bookings/:id/cancel', ({ user, params, body }) => {
  const booking = bookingOr404(params.id);
  if (booking.student_id !== user.id && !isStaffOrAdmin(user)) throw forbidden();
  if (body.cancellation_reason && String(body.cancellation_reason).length > 255) throw fieldError('cancellation_reason', 'The cancellation reason field must not be greater than 255 characters.');
  svc.cancelBooking(booking, body.cancellation_reason || null, user);
  return ok({ data: bookingResource(booking, user) });
});

del('/bookings/:id', ({ user, params }) => {
  requireAdmin(user);
  const booking = bookingOr404(params.id);
  db().bookings = db().bookings.filter((b) => b.id !== booking.id);
  return noContent();
});

post('/check-in', ({ user, body }) => {
  const v = validator();
  required(v, body, 'machine_number');
  required(v, body, 'token');
  v.fail();
  return ok({ data: bookingResource(svc.qrCheckIn(user, String(body.machine_number), String(body.token)), user) });
});

const staffBookingAction = (path, method, action) => method(`/bookings/:id/${path}`, ({ user, params }) => {
  requireStaffOrAdmin(user);
  return ok({ data: bookingResource(action(bookingOr404(params.id), user), user) });
});
staffBookingAction('mark-arrived', post, (b, u) => svc.markArrived(b, u));
staffBookingAction('undo-check-in', post, (b) => svc.undoCheckIn(b));
staffBookingAction('no-show', patch, (b, u) => svc.markNoShow(b, u));
staffBookingAction('undo-no-show', patch, (b, u) => svc.undoNoShow(b, u));

post('/walk-ins', ({ user, body }) => {
  requireStaffOrAdmin(user);
  const v = validator();
  const machine = svc.liveMachines().find((m) => m.id === Number(body.machine_id));
  const student = svc.liveUsers().find((u) => u.id === Number(body.student_id) && u.role === 'student');
  if (!machine) v.add('machine_id', 'The selected machine id is invalid.');
  if (!student) v.add('student_id', 'The selected student id is invalid.');
  v.fail();
  return created({ data: bookingResource(svc.createWalkIn(student, machine, user), user) });
});

get('/students/lookup', ({ user, query }) => {
  requireStaffOrAdmin(user, 'Only staff or administrators can look up students.');
  const term = String(query.search ?? '');
  if (term.length < 2) throw fieldError('search', 'The search field must be at least 2 characters.');
  const students = svc.liveUsers()
    .filter((u) => u.role === 'student' && u.is_active && (like(u.name, term) || like(u.email, term)))
    .sort((a, b) => a.name.localeCompare(b.name))
    .slice(0, 10)
    .map((u) => ({ id: u.id, name: u.name, email: u.email }));
  return ok({ data: students });
});

get('/staff/today', ({ user }) => {
  requireStaffOrAdmin(user, 'Only staff or administrators can view the daily board.');
  const today = db().bookings
    .filter((b) => b.booking_date === ymd(now()))
    .sort((a, b) => (a.start_time < b.start_time ? -1 : 1));
  const groups = [];
  today.forEach((booking) => {
    let group = groups.find((g) => g.machine.id === booking.machine_id);
    if (!group) {
      const m = svc.machineById(booking.machine_id);
      group = { machine: { id: m.id, machine_number: m.machine_number, machine_type: m.machine_type, status: m.status }, bookings: [] };
      groups.push(group);
    }
    group.bookings.push(bookingResource(booking, user));
  });
  const counts = {};
  today.forEach((b) => { counts[b.status] = (counts[b.status] || 0) + 1; });
  return ok({ data: groups, meta: { date: ymd(now()), counts } });
});

/* -------------------------------------------------------------- waitlist */

get('/waitlist', ({ user }) => {
  const list = newestFirst(db().waitlist.filter((w) => w.user_id === user.id && w.booking_date >= ymd(now())));
  return ok({ data: list.map(waitlistResource) });
});

post('/waitlist', ({ user, body }) => {
  const v = validator();
  if (!['washer', 'dryer'].includes(body.machine_type)) v.add('machine_type', 'The selected machine type is invalid.');
  if (!isDate(body.booking_date)) v.add('booking_date', 'The booking date field must match the format Y-m-d.');
  else if (body.booking_date < ymd(now())) v.add('booking_date', 'The booking date field must be a date after or equal to today.');
  v.fail();
  const existing = db().waitlist.find((w) => w.user_id === user.id && w.machine_type === body.machine_type && w.booking_date === body.booking_date);
  if (existing) return ok({ data: waitlistResource(existing) });
  const entry = { id: nextId('waitlist'), user_id: user.id, machine_type: body.machine_type, booking_date: body.booking_date, notified_at: null, created_at: stamp() };
  db().waitlist.push(entry);
  return created({ data: waitlistResource(entry) });
});

del('/waitlist/:id', ({ user, params }) => {
  const entry = findOr404(db().waitlist, params.id, 'Waitlist entry');
  if (entry.user_id !== user.id) throw forbidden('This is not your waitlist entry.');
  db().waitlist = db().waitlist.filter((w) => w.id !== entry.id);
  return noContent();
});

/* --------------------------------------------------------------- strikes */

get('/me/standing', ({ user }) => {
  const strikes = newestFirst(db().strikes.filter((s) => s.user_id === user.id)).slice(0, 20);
  return ok({
    data: { ...svc.standing(user), strikes: strikes.map((s) => strikeResource(s, user, { withBooking: true, withUser: false })) },
  });
});

get('/strikes', ({ user, query }) => {
  requireStaffOrAdmin(user, 'Only staff or administrators can list strikes.');
  let list = db().strikes;
  if (query.user_id) list = list.filter((s) => s.user_id === Number(query.user_id));
  if (query.state === 'active') list = list.filter(svc.strikeCounting);
  const page = paginate(newestFirst(list), query, 20);
  return ok({ ...page, data: page.data.map((s) => strikeResource(s, user)) });
});

patch('/strikes/:id/waive', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const strike = findOr404(db().strikes, params.id, 'Strike');
  const v = validator();
  required(v, body, 'reason');
  maxLength(v, body, 'reason', 255);
  v.fail();
  return ok({ data: strikeResource(svc.waiveStrike(strike, user, body.reason), user) });
});

post('/strikes/:id/appeal', ({ user, params, body }) => {
  const strike = findOr404(db().strikes, params.id, 'Strike');
  if (strike.user_id !== user.id) throw forbidden();
  const v = validator();
  const message = String(body.message ?? '').trim();
  if (!message) v.add('message', 'The message field is required.');
  else if (message.length < 10) v.add('message', 'The message field must be at least 10 characters.');
  else if (message.length > 1000) v.add('message', 'The message field must not be greater than 1000 characters.');
  v.fail();
  if (db().appeals.some((a) => a.strike_id === strike.id)) throw fieldError('strike', 'You have already appealed this strike.');
  if (strike.waived_at) throw fieldError('strike', 'This strike has already been removed.');
  if (Date.now() - new Date(strike.created_at).getTime() > 48 * 3600 * 1000) throw fieldError('strike', 'Appeals must be made within 48 hours of the strike.');
  const appeal = {
    id: nextId('appeals'), strike_id: strike.id, user_id: user.id, message, status: 'pending',
    review_note: null, reviewed_by: null, reviewed_at: null, created_at: stamp(),
  };
  db().appeals.push(appeal);
  svc.liveUsers().filter((u) => u.role === 'admin' && u.is_active).forEach((admin) => {
    svc.notify(admin.id, {
      type: 'appeal_submitted',
      title: 'New strike appeal',
      message: `${user.name} appealed a strike: "${message}"`,
      data: { appeal_id: appeal.id, strike_id: strike.id },
    });
  });
  return created({ data: appealResource(appeal, user, { withUser: false, withStrike: false }) });
});

get('/appeals', ({ user, query }) => {
  requireAdmin(user);
  let list = db().appeals;
  if (query.status) list = list.filter((a) => a.status === query.status);
  const page = paginate(newestFirst(list), query, 20);
  return ok({ ...page, data: page.data.map((a) => appealResource(a, user)) });
});

patch('/appeals/:id', ({ user, params, body }) => {
  requireAdmin(user);
  const appeal = findOr404(db().appeals, params.id, 'Appeal');
  const v = validator();
  if (!['approved', 'rejected'].includes(body.status)) v.add('status', 'The selected status is invalid.');
  maxLength(v, body, 'review_note', 500);
  v.fail();
  if (appeal.status !== 'pending') throw fieldError('status', 'This appeal has already been reviewed.');
  Object.assign(appeal, { status: body.status, review_note: body.review_note || null, reviewed_by: user.id, reviewed_at: stamp() });
  const strike = db().strikes.find((s) => s.id === appeal.strike_id);
  if (appeal.status === 'approved' && strike && !strike.waived_at) svc.waiveStrike(strike, user, 'Appeal approved');
  const approved = appeal.status === 'approved';
  svc.notify(appeal.user_id, {
    type: `appeal_${appeal.status}`,
    title: approved ? 'Appeal approved' : 'Appeal rejected',
    message: `${approved ? 'Your appeal was approved and the strike was removed.' : 'Your appeal was rejected.'}${appeal.review_note ? ` Note: ${appeal.review_note}` : ''}`,
    data: { appeal_id: appeal.id, status: appeal.status },
  });
  return ok({ data: appealResource(appeal, user) });
});

/* ------------------------------------------------------ hours and closures */

const DAY_ORDER = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

get('/operating-hours', () => {
  const rows = [...db().operating_hours].sort((a, b) => DAY_ORDER.indexOf(a.day_of_week.toLowerCase()) - DAY_ORDER.indexOf(b.day_of_week.toLowerCase()));
  return ok({ data: rows.map((h) => ({ ...h, opening_time: normTime(h.opening_time), closing_time: normTime(h.closing_time), is_closed: Boolean(h.is_closed) })) });
}, { auth: false });

put('/operating-hours/:id', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const hours = findOr404(db().operating_hours, params.id, 'Operating hour');
  const v = validator();
  if (!isTime(body.opening_time)) v.add('opening_time', 'The opening time field must match the format H:i.');
  if (!isTime(body.closing_time)) v.add('closing_time', 'The closing time field must match the format H:i.');
  else if (isTime(body.opening_time) && normTime(body.closing_time) <= normTime(body.opening_time)) v.add('closing_time', 'The closing time must be after the opening time.');
  if (body.is_closed === undefined) v.add('is_closed', 'The is closed field is required.');
  v.fail();
  Object.assign(hours, { opening_time: normTime(body.opening_time), closing_time: normTime(body.closing_time), is_closed: toBool(body.is_closed) });
  const cancelled = svc.applyHoursChange(hours);
  svc.announceHoursChanged(hours);
  return ok({ data: hours, meta: { cancelled_bookings: cancelled } });
});

get('/special-closures', ({ query }) => {
  let list = db().special_closures;
  const upcoming = toBool(query.upcoming);
  if (upcoming) list = list.filter((c) => c.end_day >= ymd(now()) || c.is_recurring);
  if (query.type) list = list.filter((c) => c.type === query.type);
  list = upcoming ? [...list].sort((a, b) => (a.start_day < b.start_day ? -1 : a.start_day > b.start_day ? 1 : 0)) : newestFirst(list);
  return ok({ data: list.map((c) => closureResource(c, null)) });
}, { auth: false });

function closureFields(body, v, existing = null) {
  const merged = { ...(existing || {}), ...body };
  if (isBlank(merged.closure_name)) v.add('closure_name', 'The closure name field is required.');
  else if (String(merged.closure_name).length > 150) v.add('closure_name', 'The closure name field must not be greater than 150 characters.');
  if (merged.reason && String(merged.reason).length > 500) v.add('reason', 'The reason field must not be greater than 500 characters.');
  if (merged.type !== undefined && !['holiday', 'maintenance', 'event', 'emergency'].includes(merged.type)) v.add('type', 'The selected type is invalid.');
  if (!isDate(merged.start_day)) v.add('start_day', 'The start day field must match the format Y-m-d.');
  if (!isDate(merged.end_day)) v.add('end_day', 'The end day field must match the format Y-m-d.');
  else if (isDate(merged.start_day) && merged.end_day < merged.start_day) v.add('end_day', 'The closure cannot end before it starts.');
  if (!isTime(merged.start_time)) v.add('start_time', 'The start time must be in HH:MM format.');
  if (!isTime(merged.end_time)) v.add('end_time', 'The end time must be in HH:MM format.');
  if (!v.has('end_day') && !v.has('end_time') && !v.has('start_time') && isDate(merged.start_day) && isDate(merged.end_day)
    && at(merged.end_day, normTime(merged.end_time)) <= at(merged.start_day, normTime(merged.start_time))) {
    v.add('end_time', 'The closure must end after it starts.');
  }
  return {
    closure_name: String(merged.closure_name ?? '').trim(),
    reason: merged.reason ? String(merged.reason).trim() : null,
    type: merged.type || 'holiday',
    start_day: merged.start_day,
    start_time: isTime(merged.start_time) ? normTime(merged.start_time) : null,
    end_day: merged.end_day,
    end_time: isTime(merged.end_time) ? normTime(merged.end_time) : null,
    is_recurring: toBool(merged.is_recurring),
  };
}

const affectedPayload = (closure) => {
  const bookings = svc.affectedBookings(closure);
  const students = [];
  bookings.forEach((b) => {
    if (!students.some((s) => s.id === b.student_id)) students.push({ id: b.student_id, name: svc.userById(b.student_id)?.name ?? null });
  });
  return { data: { count: bookings.length, bookings: bookings.map((b) => bookingSlotResource(b, null)), students } };
};

post('/special-closures/preview', ({ user, body }) => {
  requireStaffOrAdmin(user);
  const v = validator();
  const fields = closureFields(body, v);
  v.fail();
  return ok(affectedPayload({ id: 0, ...fields }));
});

post('/special-closures', ({ user, body }) => {
  requireStaffOrAdmin(user);
  const v = validator();
  const fields = closureFields(body, v);
  v.fail();
  const closure = { id: nextId('special_closures'), ...fields, created_by: user.id, created_at: stamp(), updated_at: stamp() };
  db().special_closures.push(closure);
  const cancelled = svc.cancelAffectedByClosure(closure);
  svc.announceClosureAdded(closure);
  return created({ data: closureResource(closure, user), meta: { cancelled_bookings: cancelled } });
});

put('/special-closures/:id', ({ user, params, body }) => {
  requireStaffOrAdmin(user);
  const closure = findOr404(db().special_closures, params.id, 'Closure');
  const v = validator();
  const fields = closureFields(body, v, closure);
  v.fail();
  Object.assign(closure, fields, { updated_at: stamp() });
  const cancelled = svc.cancelAffectedByClosure(closure);
  svc.announceClosureChanged(closure);
  return ok({ data: closureResource(closure, user), meta: { cancelled_bookings: cancelled } });
});

get('/special-closures/:id/affected-bookings', ({ user, params }) => {
  requireStaffOrAdmin(user);
  return ok(affectedPayload(findOr404(db().special_closures, params.id, 'Closure')));
});

del('/special-closures/:id', ({ user, params }) => {
  requireStaffOrAdmin(user);
  const closure = findOr404(db().special_closures, params.id, 'Closure');
  db().special_closures = db().special_closures.filter((c) => c.id !== closure.id);
  svc.announceClosureRemoved(closure);
  return noContent();
});

get('/facility/status', ({ query }) => {
  if (query.date && !isDate(query.date)) throw fieldError('date', 'The date field must match the format Y-m-d.');
  return ok({ data: svc.facilityStatus(query.date ? at(query.date) : now()) });
}, { auth: false });

/* ------------------------------------------------------------ attendance */

const ensureStaffMember = (user, action) => {
  if (user.role !== 'staff') {
    throw forbidden(user.role === 'admin'
      ? `Attendance is for staff only: administrators do not ${action}.`
      : `Students cannot ${action}: attendance is for staff only.`);
  }
};

get('/attendance', ({ user, query }) => {
  if (user.role === 'student') throw forbidden('Students are not authorized to view staff attendance records.');
  svc.closeOverdueShifts();
  const staffIds = new Set(db().users.filter((u) => u.role === 'staff').map((u) => u.id));
  let list = db().attendance.filter((s) => staffIds.has(s.staff_id));
  if (user.role === 'staff') list = list.filter((s) => s.staff_id === user.id);
  else if (query.staff_id) list = list.filter((s) => s.staff_id === Number(query.staff_id));
  if (toBool(query.open)) list = list.filter((s) => !s.clock_out);
  if (query.date_from) list = list.filter((s) => ymd(fromIso(s.clock_in)) >= query.date_from);
  if (query.date_to) list = list.filter((s) => ymd(fromIso(s.clock_in)) <= query.date_to);
  list = [...list].sort((a, b) => (a.clock_in < b.clock_in ? 1 : -1));
  const page = paginate(list, query, 15);
  return ok({ ...page, data: page.data.map((s) => attendanceResource(s, user)) });
});

get('/attendance/current', ({ user }) => {
  ensureStaffMember(user, 'have shifts');
  svc.closeOverdueShifts();
  const active = db().attendance.filter((s) => s.staff_id === user.id && !s.clock_out).sort((a, b) => (a.clock_in < b.clock_in ? 1 : -1))[0] || null;
  const resource = active ? attendanceResource(active, user) : null;
  return ok({ has_active_shift: active !== null, shift: resource, data: resource });
});

post('/attendance/clock-in', ({ user }) => {
  ensureStaffMember(user, 'clock in');
  svc.closeOverdueShifts();
  const problem = svc.clockInProblem(now());
  if (problem) throw fieldError('attendance', problem);
  if (db().attendance.some((s) => s.staff_id === user.id && !s.clock_out)) {
    throw fieldError('attendance', 'You are already clocked in to an active shift. Please clock out first.');
  }
  const shift = {
    id: nextId('attendance'), staff_id: user.id, clock_in: stamp(), clock_out: null, duration_seconds: null, auto_clocked_out: false, created_at: stamp(),
  };
  db().attendance.push(shift);
  return created({ data: attendanceResource(shift, user) });
});

post('/attendance/clock-out', ({ user }) => {
  ensureStaffMember(user, 'clock out');
  const shift = db().attendance.filter((s) => s.staff_id === user.id && !s.clock_out).sort((a, b) => (a.clock_in < b.clock_in ? 1 : -1))[0];
  if (!shift) throw fieldError('attendance', 'No active clocked-in shift found to clock out from.');
  const out = svc.shiftClockOutTime(shift, now());
  Object.assign(shift, { clock_out: iso(out), duration_seconds: svc.elapsedSeconds(shift, out) });
  return ok({ data: attendanceResource(shift, user) });
});

/* ------------------------------------------------------ dashboard summary */

get('/dashboard/summary', ({ user }) => {
  requireStaffOrAdmin(user, 'Only staff or administrators may see the laundry summary.');
  const machines = svc.liveMachines();
  const bookings = db().bookings;
  const count = (list, key) => list.reduce((acc, row) => ({ ...acc, [row[key]]: (acc[row[key]] || 0) + 1 }), {});
  const machineStatuses = count(machines, 'status');
  const bookingStatuses = count(bookings, 'status');
  const typeDemand = { washer: 0, dryer: 0 };
  bookings.forEach((b) => {
    const m = svc.machineById(b.machine_id);
    if (m) typeDemand[m.machine_type] += 1;
  });
  const revenue = bookings
    .filter((b) => ['confirmed', 'completed'].includes(b.status))
    .reduce((sum, b) => sum + Number(svc.machineById(b.machine_id)?.price || 0), 0);
  const trend = [];
  for (let i = 6; i >= 0; i -= 1) {
    const date = ymd(addDays(now(), -i));
    trend.push({ date, count: bookings.filter((b) => b.booking_date === date).length });
  }
  const activeToday = new Set(bookings.filter((b) => b.booking_date === ymd(now()) && ['confirmed', 'in_progress'].includes(b.status)).map((b) => b.machine_id)).size;
  const utilization = machines.length ? Math.round((activeToday / machines.length) * 1000) / 10 : 0;
  const totalStudents = svc.liveUsers().filter((u) => u.role === 'student').length;
  const available = machineStatuses.available || 0;

  return ok({
    data: {
      total_bookings: bookings.length,
      total_machines: machines.length,
      machines_total: machines.length,
      machines_available: available,
      machines_in_use: machineStatuses.in_use || 0,
      machines_maintenance: machineStatuses.maintenance || 0,
      total_students: totalStudents,
      total_revenue: revenue,
      utilization_rate: utilization,
      confirmed: bookingStatuses.confirmed || 0,
      completed: bookingStatuses.completed || 0,
      cancelled: bookingStatuses.cancelled || 0,
      in_progress: bookingStatuses.in_progress || 0,
      no_show: bookingStatuses.no_show || 0,
      cancelled_by_system: bookingStatuses.cancelled_by_system || 0,
      summary: {
        total_bookings: bookings.length,
        total_machines: machines.length,
        available_machines: available,
        total_students: totalStudents,
        estimated_revenue: revenue,
        utilization_rate_percentage: utilization,
      },
      machine_status_breakdown: { available, in_use: machineStatuses.in_use || 0, maintenance: machineStatuses.maintenance || 0 },
      machine_type_demand: typeDemand,
      booking_status_distribution: bookingStatuses,
      bookings_by_day: trend,
      daily_trend: trend,
      generated_at: iso(now()),
    },
  });
});

/* ----------------------------------------------------------------- admin */

const SETTING_RULES = {
  max_active_bookings: [1, 10],
  max_active_bookings_on_final_warning: [0, 10],
  cancellation_cutoff_minutes: [0, 1440],
  book_ahead_days: [1, 60],
  start_time_step_minutes: [5, 60],
  check_in_before_minutes: [0, 60],
  check_in_after_minutes: [1, 60],
  strike_expiry_days: [1, 365],
  strikes_before_ban: [1, 10],
  ban_days: [1, 365],
  reminder_minutes: [5, 1440],
};

get('/admin/settings', ({ user }) => {
  requireAdmin(user, 'Only administrators can view settings.');
  return ok({ data: svc.settings() });
});

put('/admin/settings', ({ user, body }) => {
  requireAdmin(user);
  const v = validator();
  const known = Object.keys(DEFAULT_SETTINGS).filter((k) => body[k] !== undefined);
  if (!known.length) {
    v.add('settings', 'Send at least one setting to change.');
    v.fail();
  }
  known.forEach((key) => {
    if (key === 'no_show_policy_enabled') return;
    const label = key.replaceAll('_', ' ');
    const n = Number(body[key]);
    const [min, max] = SETTING_RULES[key];
    if (!Number.isInteger(n)) v.add(key, `The ${label} field must be an integer.`);
    else if (n < min) v.add(key, `The ${label} field must be at least ${min}.`);
    else if (n > max) v.add(key, `The ${label} field must not be greater than ${max}.`);
    else if (key === 'start_time_step_minutes' && ![5, 10, 15, 20, 30, 60].includes(n)) v.add(key, `The selected ${label} is invalid.`);
  });
  v.fail();
  const merged = { ...svc.settings(), ...Object.fromEntries(known.map((k) => [k, body[k]])) };
  if (Number(merged.max_active_bookings_on_final_warning) > Number(merged.max_active_bookings)) {
    v.add('max_active_bookings_on_final_warning', 'The limit during a final warning cannot be higher than the normal limit.');
  }
  if (Number(merged.reminder_minutes) < Number(merged.check_in_before_minutes)) {
    v.add('reminder_minutes', 'The reminder must come at or before the moment check-in opens.');
  }
  v.fail();
  known.forEach((key) => {
    db().settings[key] = typeof DEFAULT_SETTINGS[key] === 'boolean' ? toBool(body[key]) : Number(body[key]);
  });
  svc.runDueJobs(true);
  return ok({ data: svc.settings() });
});

const accountOr404 = (id, role, { withDeleted = false } = {}) => {
  const user = db().users.find((u) => u.id === Number(id) && u.role === role && (withDeleted || !u.deleted_at));
  if (!user) throw notFound(`${role.replace(/^\w/, (c) => c.toUpperCase())} account not found.`);
  return user;
};

function guardAccount(target, actor, action) {
  if (target.id === actor.id) throw fieldError('user', `You cannot ${action} your own account.`);
  if (target.role === 'admin' && db().users.filter((u) => u.role === 'admin' && u.is_active && !u.deleted_at).length <= 1) {
    throw fieldError('user', `You cannot ${action} the last active admin.`);
  }
}

function endAccess(target) {
  db().tokens = db().tokens.filter((t) => t.user_id !== target.id);
  db().attendance.filter((s) => s.staff_id === target.id && !s.clock_out).forEach((shift) => {
    const out = now();
    Object.assign(shift, { clock_out: iso(out), duration_seconds: svc.elapsedSeconds(shift, out) });
  });
  db().waitlist = db().waitlist.filter((w) => w.user_id !== target.id);
  db().bookings
    .filter((b) => b.student_id === target.id && b.status === 'confirmed' && b.booking_date >= ymd(now()) && svc.bookingStart(b) > now())
    .forEach((b) => svc.cancelBySystem(b, 'The account was closed', true));
}

function accountRoutes(kind, role) {
  get(`/admin/${kind}`, ({ user, query }) => {
    requireAdmin(user);
    let list = db().users.filter((u) => u.role === role);
    switch (query.status) {
      case 'active': list = list.filter((u) => !u.deleted_at && u.is_active); break;
      case 'deactivated': list = list.filter((u) => !u.deleted_at && !u.is_active); break;
      case 'deleted': list = list.filter((u) => u.deleted_at); break;
      case 'all': break;
      default: list = list.filter((u) => !u.deleted_at);
    }
    if (query.search) list = list.filter((u) => like(u.name, query.search) || like(u.email, query.search) || like(u.employee_id, query.search));
    if (role === 'student' && query.standing) {
      const counting = (u) => svc.countingStrikes(u) > 0;
      if (query.standing === 'banned') list = list.filter(svc.isBanned);
      else if (query.standing === 'warned') list = list.filter(counting);
      else if (query.standing === 'good') list = list.filter((u) => !counting(u) && !svc.isBanned(u));
    }
    const page = paginate(newestFirst(list), query, 15);
    return ok({ ...page, data: page.data.map((u) => userResource(u, user)) });
  });

  get(`/admin/${kind}/:id`, ({ user, params }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role, { withDeleted: true });
    if (role === 'student') {
      const recent = newestFirst(db().bookings.filter((b) => b.student_id === target.id)).slice(0, 10);
      const strikes = newestFirst(db().strikes.filter((s) => s.user_id === target.id)).slice(0, 20);
      return ok({
        data: {
          ...userResource(target, user),
          standing: svc.standing(target),
          recent_bookings: recent.map((b) => bookingResource(b, user, { withStudent: false })),
          strikes: strikes.map((s) => strikeResource(s, user, { withUser: false })),
          no_show_count: db().bookings.filter((b) => b.student_id === target.id && b.status === 'no_show').length,
        },
      });
    }
    svc.closeOverdueShifts();
    const shifts = db().attendance.filter((s) => s.staff_id === target.id).sort((a, b) => (a.clock_in < b.clock_in ? 1 : -1));
    const monthStart = ymd(now()).slice(0, 7);
    const seconds = shifts.filter((s) => ymd(fromIso(s.clock_in)).startsWith(monthStart)).reduce((sum, s) => sum + Number(s.duration_seconds || 0), 0);
    return ok({
      data: {
        ...userResource(target, user),
        recent_shifts: shifts.slice(0, 10).map((s) => attendanceResource(s, user)),
        duration_seconds_this_month: seconds,
        hours_this_month: Math.round((seconds / 3600) * 100) / 100,
        is_clocked_in: shifts.some((s) => !s.clock_out),
      },
    });
  });

  putPatch(`/admin/${kind}/:id`, ({ user, params, body }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role);
    const v = validator();
    if (body.name !== undefined) { required(v, body, 'name'); maxLength(v, body, 'name', 255); }
    if (body.email !== undefined) {
      const email = String(body.email).trim().toLowerCase();
      if (!email) v.add('email', 'The email field is required.');
      else if (!isEmail(email)) v.add('email', 'The email field must be a valid email address.');
      else if (db().users.some((u) => u.id !== target.id && u.email.toLowerCase() === email)) v.add('email', 'The email has already been taken.');
    }
    maxLength(v, body, 'phone', 30);
    maxLength(v, body, 'employee_id', 30);
    v.fail();
    if (body.name !== undefined) target.name = String(body.name).trim();
    if (body.email !== undefined) target.email = String(body.email).trim().toLowerCase();
    if (body.phone !== undefined) target.phone = body.phone || null;
    if (body.employee_id !== undefined) target.employee_id = body.employee_id || null;
    return ok({ data: userResource(target, user) });
  });

  patch(`/admin/${kind}/:id/deactivate`, ({ user, params }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role);
    guardAccount(target, user, 'deactivate');
    target.is_active = false;
    endAccess(target);
    svc.notify(target.id, {
      type: 'account_deactivated',
      title: 'Account deactivated',
      message: 'Your AIU Laundry account has been deactivated by an administrator. Contact the laundry office if you think this is a mistake.',
    });
    return ok({ data: userResource(target, user) });
  });

  patch(`/admin/${kind}/:id/activate`, ({ user, params }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role);
    target.is_active = true;
    return ok({ data: userResource(target, user) });
  });

  del(`/admin/${kind}/:id`, ({ user, params }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role);
    guardAccount(target, user, 'delete');
    endAccess(target);
    target.deleted_at = stamp();
    return noContent();
  });

  patch(`/admin/${kind}/:id/restore`, ({ user, params }) => {
    requireAdmin(user);
    const target = accountOr404(params.id, role, { withDeleted: true });
    target.deleted_at = null;
    return ok({ data: userResource(target, user) });
  });
}

accountRoutes('staff', 'staff');
accountRoutes('students', 'student');

post('/admin/staff', ({ user, body }) => {
  requireAdmin(user);
  const v = validator();
  required(v, body, 'name');
  maxLength(v, body, 'name', 255);
  const email = String(body.email ?? '').trim().toLowerCase();
  if (!email) v.add('email', 'The email field is required.');
  else if (!isEmail(email)) v.add('email', 'The email field must be a valid email address.');
  else if (db().users.some((u) => u.email.toLowerCase() === email)) v.add('email', 'The email has already been taken.');
  maxLength(v, body, 'phone', 30);
  maxLength(v, body, 'employee_id', 30);
  if (!isBlank(body.password)) passwordRules(v, body.password);
  v.fail();
  const generated = isBlank(body.password) ? `${newToken(6)}A7${newToken(4)}` : null;
  const staff = {
    id: nextId('users'),
    name: String(body.name).trim(),
    email,
    password: generated ?? body.password,
    role: 'staff',
    phone: body.phone || null,
    student_id: null,
    dorm_room: null,
    employee_id: body.employee_id || null,
    is_active: true,
    must_change_password: true,
    banned_until: null,
    ban_reason: null,
    deleted_at: null,
    created_at: stamp(),
  };
  db().users.push(staff);
  svc.notify(staff.id, {
    type: 'staff_account_created',
    title: 'Your staff account is ready',
    message: 'An administrator created your AIU Laundry staff account. Sign in with the temporary password you were given; you will be asked to choose your own password.',
  });
  return created({ data: userResource(staff, user), meta: { temporary_password: generated, must_change_password: true } });
});

post('/admin/students/:id/ban', ({ user, params, body }) => {
  requireAdmin(user);
  const target = accountOr404(params.id, 'student');
  const v = validator();
  const days = Number(body.days);
  if (!Number.isInteger(days) || days < 1 || days > 365) v.add('days', 'The days field must be a whole number between 1 and 365.');
  required(v, body, 'reason');
  maxLength(v, body, 'reason', 255);
  v.fail();
  svc.ban(target, days, body.reason);
  return ok({ data: userResource(target, user) });
});

post('/admin/students/:id/unban', ({ user, params }) => {
  requireAdmin(user);
  const target = accountOr404(params.id, 'student');
  svc.unban(target);
  return ok({ data: userResource(target, user) });
});

