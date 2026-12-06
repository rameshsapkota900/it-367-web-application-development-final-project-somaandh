import { stamp } from './clock';

/**
 * The whole "database": plain tables kept in the browser's localStorage.
 * There is no server; everything the API used to store lives here.
 */
const STORAGE_KEY = 'aiu_laundry_local_db_v1';

export const DEMO_PASSWORD = 'password123';

export const DEFAULT_SETTINGS = {
  max_active_bookings: 2,
  max_active_bookings_on_final_warning: 1,
  cancellation_cutoff_minutes: 30,
  book_ahead_days: 7,
  start_time_step_minutes: 15,
  check_in_before_minutes: 10,
  check_in_after_minutes: 10,
  strike_expiry_days: 30,
  strikes_before_ban: 3,
  ban_days: 7,
  reminder_minutes: 30,
  no_show_policy_enabled: true,
};

const TABLES = [
  'users', 'tokens', 'machines', 'bookings', 'operating_hours', 'special_closures', 'strikes',
  'appeals', 'issues', 'waitlist', 'notifications', 'attendance', 'notes',
];

let db = null;
let lastRaw = null;

const randomToken = (length = 40) => {
  const bytes = new Uint8Array(length);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').slice(0, length);
};

export const newToken = randomToken;

export const newUuid = () =>
  (typeof crypto.randomUUID === 'function'
    ? crypto.randomUUID()
    : `${randomToken(8)}-${randomToken(4)}-4${randomToken(3)}-a${randomToken(3)}-${randomToken(12)}`);

function emptyDb() {
  const fresh = { seq: {}, settings: {}, meta: { lastJobsAt: 0 }, failedLogins: {} };
  TABLES.forEach((table) => { fresh[table] = []; });
  return fresh;
}

export function nextId(table) {
  const current = getDb();
  current.seq[table] = (current.seq[table] || 0) + 1;
  return current.seq[table];
}

function seed(fresh) {
  db = fresh;
  const created = stamp();
  const accounts = [
    { email: 'admin@aiu.edu', name: 'AIU Facilities Administrator', role: 'admin' },
    { email: 'staff@aiu.edu', name: 'Somchai (Laundry Attendant)', role: 'staff' },
    { email: 'student@aiu.edu', name: 'Alex Student', role: 'student' },
    { email: 'student2@aiu.edu', name: 'Sarah Dorm Resident', role: 'student' },
  ];
  accounts.forEach((account) => {
    fresh.users.push({
      id: nextId('users'),
      ...account,
      password: DEMO_PASSWORD,
      phone: null,
      student_id: null,
      dorm_room: null,
      employee_id: null,
      is_active: true,
      must_change_password: false,
      banned_until: null,
      ban_reason: null,
      deleted_at: null,
      created_at: created,
    });
  });

  // Washers and dryers; a booking lasts exactly one cycle
  const machines = [
    ['WM-01', 'washer', 12, 30, 30],
    ['WM-02', 'washer', 12, 30, 30],
    ['WM-03', 'washer', 15, 40, 40],
    ['WM-04', 'washer', 15, 40, 40],
    ['DR-01', 'dryer', 10, 30, 45],
    ['DR-02', 'dryer', 10, 30, 45],
    ['DR-03', 'dryer', 15, 40, 60],
    ['DR-04', 'dryer', 15, 40, 60],
  ];
  machines.forEach(([machine_number, machine_type, capacity_kg, price, cycle_minutes]) => {
    fresh.machines.push({
      id: nextId('machines'),
      machine_number,
      machine_type,
      capacity_kg,
      price,
      cycle_minutes,
      status: 'available',
      qr_token: randomToken(32),
      created_at: created,
      updated_at: created,
      deleted_at: null,
    });
  });

  // Sabbath: closed from Friday 19:00 to Saturday 19:00
  const hours = {
    monday: ['08:00:00', '22:00:00'],
    tuesday: ['08:00:00', '22:00:00'],
    wednesday: ['08:00:00', '22:00:00'],
    thursday: ['08:00:00', '22:00:00'],
    friday: ['08:00:00', '19:00:00'],
    saturday: ['19:00:00', '22:00:00'],
    sunday: ['08:00:00', '22:00:00'],
  };
  Object.entries(hours).forEach(([day_of_week, [opening_time, closing_time]]) => {
    fresh.operating_hours.push({ id: nextId('operating_hours'), day_of_week, opening_time, closing_time, is_closed: false });
  });
  return fresh;
}

function load() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (parsed && parsed.users && parsed.machines) {
        lastRaw = raw;
        return parsed;
      }
    }
  } catch {
    // A damaged copy is replaced by fresh demo data below
  }
  const fresh = seed(emptyDb());
  lastRaw = JSON.stringify(fresh);
  localStorage.setItem(STORAGE_KEY, lastRaw);
  return fresh;
}

export function getDb() {
  if (!db) db = load();
  return db;
}

/** Write the current state to localStorage. Called after every request that may have changed data. */
export function commit() {
  if (!db) return;
  lastRaw = JSON.stringify(db);
  localStorage.setItem(STORAGE_KEY, lastRaw);
}

/** Pick up changes made in another browser tab before handling a request. */
export function refreshFromStorage() {
  const raw = localStorage.getItem(STORAGE_KEY);
  if (db && raw && raw !== lastRaw) {
    try {
      db = JSON.parse(raw);
      lastRaw = raw;
    } catch {
      // keep the copy in memory
    }
  }
}

/** Throw away all saved data and start again with the demo data. */
export function resetDb() {
  db = null;
  lastRaw = null;
  localStorage.removeItem(STORAGE_KEY);
  return getDb();
}
