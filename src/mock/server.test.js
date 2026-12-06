import { beforeEach, describe, expect, it, vi } from 'vitest';

// A tiny localStorage for the node test environment
const store = new Map();
vi.stubGlobal('localStorage', {
  getItem: (key) => (store.has(key) ? store.get(key) : null),
  setItem: (key, value) => store.set(key, String(value)),
  removeItem: (key) => store.delete(key),
  clear: () => store.clear(),
});

const { default: client } = await import('@/api/client');
const { resetDb, getDb, commit } = await import('./db');
const { at, stamp } = await import('./clock');

// Monday 7 December 2026, 10:00 at the facility (UTC+7)
const MONDAY_10AM = new Date('2026-12-07T03:00:00Z');
const PASSWORD = 'password123';

async function signIn(email, password = PASSWORD) {
  const { data } = await client.post('/login', { email, password });
  localStorage.setItem('auth_token', data.token);
  return data;
}

const error = async (promise) => {
  try {
    await promise;
  } catch (e) {
    return e.response;
  }
  throw new Error('Expected the request to fail');
};

beforeEach(() => {
  store.clear();
  resetDb();
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(MONDAY_10AM);
});

describe('demo accounts', () => {
  it.each([
    ['admin@aiu.edu', 'admin'],
    ['staff@aiu.edu', 'staff'],
    ['student@aiu.edu', 'student'],
  ])('%s signs in with password123', async (email, role) => {
    const { user, token } = await signIn(email);
    expect(user.role).toBe(role);
    expect(token).toBeTruthy();
    expect(user.password).toBeUndefined();
  });

  it('rejects a wrong password and a missing token', async () => {
    const wrong = await error(client.post('/login', { email: 'admin@aiu.edu', password: 'nope' }));
    expect(wrong.status).toBe(422);
    expect(wrong.data.errors.email[0]).toMatch(/do not match/);

    localStorage.removeItem('auth_token');
    expect((await error(client.get('/user'))).status).toBe(401);
  });

  it('locks an email after five failed sign-ins', async () => {
    for (let i = 0; i < 5; i += 1) await error(client.post('/login', { email: 'staff@aiu.edu', password: 'bad' }));
    const locked = await error(client.post('/login', { email: 'staff@aiu.edu', password: PASSWORD }));
    expect(locked.status).toBe(429);
  });
});

describe('registration and profile', () => {
  it('registers a student, who then adds ID, room and phone', async () => {
    const { data } = await client.post('/register', { name: 'New Student', email: 'New@AIU.edu', password: 'secret123' });
    localStorage.setItem('auth_token', data.token);
    expect(data.user.role).toBe('student');
    expect(data.user.email).toBe('new@aiu.edu');

    const bad = await error(client.put('/user/profile', { student_id: '', dorm_room: 'A-1', phone: 'abc' }));
    expect(bad.status).toBe(422);
    expect(Object.keys(bad.data.errors)).toEqual(expect.arrayContaining(['student_id', 'phone']));

    const saved = await client.put('/user/profile', { student_id: '2026555', dorm_room: 'B-12', phone: '+66 81 234 5678' });
    expect(saved.data.data.student_id).toBe('2026555');
  });

  it('refuses a duplicate email and a weak password', async () => {
    const dup = await error(client.post('/register', { name: 'X', email: 'student@aiu.edu', password: 'secret123' }));
    expect(dup.data.errors.email).toBeTruthy();
    const weak = await error(client.post('/register', { name: 'X', email: 'x@aiu.edu', password: 'short' }));
    expect(weak.data.errors.password).toBeTruthy();
  });

  it('changes a password and keeps the current session', async () => {
    await signIn('student@aiu.edu');
    const wrong = await error(client.put('/user/password', { current_password: 'x', password: 'newpass123', password_confirmation: 'newpass123' }));
    expect(wrong.data.errors.current_password).toBeTruthy();
    await client.put('/user/password', { current_password: PASSWORD, password: 'newpass123', password_confirmation: 'newpass123' });
    expect((await client.get('/user')).status).toBe(200);
    await signIn('student@aiu.edu', 'newpass123');
  });
});

describe('booking rules', () => {
  const book = (machine_id, start_time, booking_date = '2026-12-07') => client.post('/bookings', { machine_id, booking_date, start_time });

  it('books a slot, blocks an overlap and enforces the quota of two', async () => {
    await signIn('student@aiu.edu');
    const created = await book(1, '11:00');
    expect(created.status).toBe(201);
    expect(created.data.data.end_time).toBe('11:30:00');
    expect(created.data.data.machine.machine_number).toBe('WM-01');

    const clash = await error(book(1, '11:15'));
    expect(clash.status).toBe(422);
    expect(clash.data.errors.start_time[0]).toMatch(/already reserved/);

    await book(2, '12:00');
    const third = await error(book(3, '13:00'));
    expect(third.data.errors.student_id[0]).toMatch(/maximum allowed limit of 2/);
  });

  it('rejects past times, off-step times and closed hours', async () => {
    await signIn('student@aiu.edu');
    expect((await error(book(1, '09:00'))).data.errors.start_time[0]).toMatch(/already passed/);
    expect((await error(book(1, '11:10'))).data.errors.start_time[0]).toMatch(/15-minute step/);
    // Friday 11 December: closes 19:00; a 40-minute cycle cannot start at 18:30
    const late = await error(book(3, '18:30', '2026-12-11'));
    expect(late.data.errors.start_time[0]).toMatch(/closes at 19:00/);
    // Saturday 12 December opens at 19:00
    const sabbath = await error(book(1, '10:00', '2026-12-12'));
    expect(sabbath.data.errors.start_time[0]).toMatch(/opens at 19:00/);
  });

  it('lists free slots and the live board', async () => {
    await signIn('student@aiu.edu');
    await book(1, '11:00');
    const slots = (await client.get('/bookings/available-slots', { params: { machine_id: 1, date: '2026-12-07' } })).data.data;
    expect(slots.slots.find((s) => s.start_time === '11:00')).toBeUndefined();
    expect(slots.slots.find((s) => s.start_time === '11:30')).toBeTruthy();
    const board = (await client.get('/machines/availability')).data;
    expect(board.data).toHaveLength(8);
    expect(board.meta.facility.is_open_now).toBe(true);
  });

  it('cancels with the 30-minute cutoff, newest booking first', async () => {
    await signIn('student@aiu.edu');
    const far = (await book(1, '15:00')).data.data;
    const soon = (await book(2, '10:15')).data.data;
    const list = (await client.get('/bookings')).data.data;
    expect(list[0].id).toBe(soon.id);

    const tooLate = await error(client.patch(`/bookings/${soon.id}/cancel`, {}));
    expect(tooLate.data.errors.status[0]).toMatch(/less than 30 minutes/);
    const done = await client.patch(`/bookings/${far.id}/cancel`, { cancellation_reason: 'Changed plans' });
    expect(done.data.data.status).toBe('cancelled');
  });
});

describe('check-in, no-shows and strikes', () => {
  it('checks in by QR inside the window and keeps the machine in use', async () => {
    await signIn('student@aiu.edu');
    await client.post('/bookings', { machine_id: 1, booking_date: '2026-12-07', start_time: '10:15' });
    const machine = getDb().machines[0];

    const early = await error(client.post('/check-in', { machine_number: 'WM-01', token: machine.qr_token }));
    expect(early.data.errors.token[0]).toMatch(/Check-in opens at 10:05/);

    vi.setSystemTime(new Date('2026-12-07T03:08:00Z')); // 10:08, inside the window
    const wrong = await error(client.post('/check-in', { machine_number: 'WM-01', token: 'bad' }));
    expect(wrong.data.errors.token[0]).toMatch(/not valid/);

    const checked = await client.post('/check-in', { machine_number: 'WM-01', token: machine.qr_token });
    expect(checked.data.data.status).toBe('in_progress');
    expect(getDb().machines[0].status).toBe('in_use');

    vi.setSystemTime(new Date('2026-12-07T03:20:00Z'));
    await client.get('/user');
    expect(getDb().machines[0].status).toBe('in_use');
  });

  it('turns a missed booking into a strike, then a ban after three', async () => {
    await signIn('student@aiu.edu');
    const at10 = ['10:15', '10:45', '11:15'];
    // Create three bookings on different machines, then let time pass beyond the windows
    await client.post('/bookings', { machine_id: 1, booking_date: '2026-12-07', start_time: at10[0] });
    await client.post('/bookings', { machine_id: 2, booking_date: '2026-12-07', start_time: at10[1] });

    vi.setSystemTime(new Date('2026-12-07T04:30:00Z')); // 11:30 facility time
    await client.get('/user');
    const standing = (await client.get('/me/standing')).data.data;
    expect(standing.counting_strikes).toBe(2);
    expect(standing.level).toBe('final_warning');
    expect(standing.strikes[0].can_appeal).toBe(true);

    await client.post('/bookings', { machine_id: 3, booking_date: '2026-12-07', start_time: '11:45' });
    vi.setSystemTime(new Date('2026-12-07T05:30:00Z'));
    await client.get('/user');
    const after = (await client.get('/me/standing')).data.data;
    expect(after.is_banned).toBe(true);
    const blocked = await error(client.post('/bookings', { machine_id: 4, booking_date: '2026-12-08', start_time: '09:00' }));
    expect(blocked.data.errors.student_id[0]).toMatch(/suspended/);
  });

  it('lets staff mark someone as arrived and undo it', async () => {
    await signIn('student@aiu.edu');
    const booking = (await client.post('/bookings', { machine_id: 1, booking_date: '2026-12-07', start_time: '10:15' })).data.data;
    await signIn('staff@aiu.edu');
    const tooEarly = await error(client.post(`/bookings/${booking.id}/mark-arrived`));
    expect(tooEarly.data.errors.status[0]).toMatch(/Check-in opens at 10:05/);
    vi.setSystemTime(new Date('2026-12-07T03:08:00Z'));
    const arrived = await client.post(`/bookings/${booking.id}/mark-arrived`);
    expect(arrived.data.data.check_in_method).toBe('staff');
    const undone = await client.post(`/bookings/${booking.id}/undo-check-in`);
    expect(undone.data.data.status).toBe('confirmed');
  });
});

describe('roles and admin tools', () => {
  it('keeps admin routes away from students and staff', async () => {
    await signIn('student@aiu.edu');
    expect((await error(client.get('/admin/students'))).status).toBe(403);
    expect((await error(client.get('/admin/settings'))).status).toBe(403);
    await signIn('staff@aiu.edu');
    expect((await error(client.get('/admin/students'))).status).toBe(403);
  });

  it('saves settings that apply at once', async () => {
    await signIn('admin@aiu.edu');
    const saved = await client.put('/admin/settings', { max_active_bookings: 3 });
    expect(saved.data.data.max_active_bookings).toBe(3);
    const bad = await error(client.put('/admin/settings', { max_active_bookings: 99 }));
    expect(bad.status).toBe(422);
  });

  it('creates a holiday that cancels bookings and tells everyone', async () => {
    await signIn('student@aiu.edu');
    await client.post('/bookings', { machine_id: 1, booking_date: '2026-12-08', start_time: '09:00' });
    await signIn('admin@aiu.edu');
    const preview = await client.post('/special-closures/preview', {
      closure_name: 'Founders Day', start_day: '2026-12-08', start_time: '00:00', end_day: '2026-12-08', end_time: '23:59',
    });
    expect(preview.data.data.count).toBe(1);
    const closure = await client.post('/special-closures', {
      closure_name: 'Founders Day', reason: 'University holiday', start_day: '2026-12-08', start_time: '00:00', end_day: '2026-12-08', end_time: '23:59',
    });
    expect(closure.data.meta.cancelled_bookings).toBe(1);

    const adminNotes = (await client.get('/notifications')).data;
    expect(adminNotes.data[0].title).toMatch(/Laundry closed/);
    await signIn('student@aiu.edu');
    const studentNotes = (await client.get('/notifications')).data;
    expect(studentNotes.meta.unread_count).toBeGreaterThanOrEqual(2);
    const day = await client.get('/special-closures', { params: { upcoming: 1 } });
    expect(day.data.data[0].closure_name).toBe('Founders Day');
  });

  it('follows a machine issue into maintenance and back', async () => {
    await signIn('staff@aiu.edu');
    const issue = (await client.post('/machines/1/issues', { description: 'Door will not lock', severity: 'high' })).data.data;
    await client.patch(`/machine-issues/${issue.id}`, { status: 'in_progress' });
    expect(getDb().machines[0].status).toBe('maintenance');
    await client.patch(`/machine-issues/${issue.id}`, { status: 'resolved', resolution_note: 'Replaced latch' });
    expect(getDb().machines[0].status).toBe('available');
  });

  it('runs staff attendance and the account tools', async () => {
    await signIn('staff@aiu.edu');
    const shift = await client.post('/attendance/clock-in');
    expect(shift.data.data.is_open).toBe(true);
    expect((await error(client.post('/attendance/clock-in'))).status).toBe(422);
    vi.setSystemTime(new Date('2026-12-07T05:00:00Z'));
    const out = await client.post('/attendance/clock-out');
    expect(out.data.data.duration_seconds).toBe(7200);

    await signIn('admin@aiu.edu');
    const created = await client.post('/admin/staff', { name: 'Niran', email: 'niran@aiu.edu' });
    expect(created.data.meta.temporary_password).toBeTruthy();
    const students = (await client.get('/admin/students')).data;
    expect(students.data).toHaveLength(2);
    const detail = (await client.get(`/admin/students/${students.data[0].id}`)).data.data;
    expect(detail.standing.level).toBe('good');
    await client.patch(`/admin/students/${students.data[0].id}/deactivate`);
    await signIn('student2@aiu.edu').catch(() => {});
  });

  it('reports the dashboard numbers', async () => {
    await signIn('admin@aiu.edu');
    const summary = (await client.get('/dashboard/summary')).data.data;
    expect(summary.total_machines).toBe(8);
    expect(summary.bookings_by_day).toHaveLength(7);
  });
});

describe('storage', () => {
  it('keeps data between page loads', async () => {
    await signIn('student@aiu.edu');
    await client.post('/bookings', { machine_id: 1, booking_date: '2026-12-07', start_time: '11:00' });
    commit();
    const saved = JSON.parse(localStorage.getItem('aiu_laundry_local_db_v1'));
    expect(saved.bookings).toHaveLength(1);
    expect(at('2026-12-07', '10:00').toISOString()).toBe('2026-12-07T10:00:00.000Z');
    expect(typeof stamp()).toBe('string');
  });
});
