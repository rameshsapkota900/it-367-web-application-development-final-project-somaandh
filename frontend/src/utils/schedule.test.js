import { describe, expect, it } from 'vitest';
import {
  closureSegmentsForDay,
  dayKey,
  describeStatus,
  formatClock,
  hoursByDay,
  nextOpening,
  sabbathWindow,
  toMinutes,
  weekDays,
} from './schedule';

// The seeded AIU hours: 08:00–22:00, Friday until 19:00, Saturday from 19:00 (Sabbath)
const HOURS = hoursByDay([
  { day_of_week: 'monday', opening_time: '08:00:00', closing_time: '22:00:00', is_closed: false },
  { day_of_week: 'tuesday', opening_time: '08:00:00', closing_time: '22:00:00', is_closed: false },
  { day_of_week: 'wednesday', opening_time: '08:00:00', closing_time: '22:00:00', is_closed: false },
  { day_of_week: 'thursday', opening_time: '08:00:00', closing_time: '22:00:00', is_closed: false },
  { day_of_week: 'friday', opening_time: '08:00:00', closing_time: '19:00:00', is_closed: false },
  { day_of_week: 'saturday', opening_time: '19:00:00', closing_time: '22:00:00', is_closed: false },
  { day_of_week: 'sunday', opening_time: '08:00:00', closing_time: '22:00:00', is_closed: false },
]);

// Day 1 = Monday 30 Nov 2026, day 7 = Sunday 6 Dec 2026 (local time)
const at = (day, time) => {
  const [h, m] = time.split(':').map(Number);
  return new Date(2026, 10, 29 + day, h, m);
};

describe('time helpers', () => {
  it('converts between clock strings and minutes', () => {
    expect(toMinutes('08:30:00')).toBe(510);
    expect(toMinutes('nonsense')).toBeNull();
    expect(formatClock(510)).toBe('08:30');
    expect(formatClock(1440)).toBe('24:00');
  });

  it('knows the weekday and builds a Monday-first week', () => {
    expect(dayKey(at(1, '10:00'))).toBe('monday');
    const week = weekDays(at(3, '10:00'));
    expect(week.map((d) => d.key)).toEqual(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']);
    expect(week.find((d) => d.isToday).key).toBe('wednesday');
  });
});

describe('describeStatus', () => {
  it('is open during opening hours', () => {
    expect(describeStatus({ hours: HOURS, now: at(1, '10:00') })).toEqual({
      state: 'open',
      title: 'Open now',
      detail: 'Closes at 22:00 today.',
    });
  });

  it('opens later today before opening time', () => {
    expect(describeStatus({ hours: HOURS, now: at(1, '06:30') }).detail).toBe('Opens today at 08:00.');
  });

  it('opens tomorrow after closing time', () => {
    expect(describeStatus({ hours: HOURS, now: at(1, '22:30') }).detail).toBe('Opens tomorrow at 08:00.');
  });

  it('names the Sabbath from Friday 19:00 to Saturday 19:00', () => {
    const fridayEvening = describeStatus({ hours: HOURS, now: at(5, '19:30') });
    expect(fridayEvening.title).toBe('Closed for the Sabbath');
    expect(fridayEvening.detail).toBe('Opens tomorrow at 19:00.');

    const saturdayMorning = describeStatus({ hours: HOURS, now: at(6, '11:00') });
    expect(saturdayMorning.title).toBe('Closed for the Sabbath');
    expect(saturdayMorning.detail).toBe('Opens today at 19:00.');
  });

  it('shows a holiday with its reason and end', () => {
    const status = describeStatus({
      hours: HOURS,
      now: at(1, '10:00'),
      currentClosure: { title: 'Songkran Holiday', reason: 'Staff on leave', label: '13 Apr 2026 00:00 – 15 Apr 2026 23:59' },
    });
    expect(status).toEqual({
      state: 'closure',
      title: 'Closed for Songkran Holiday',
      detail: 'Staff on leave. Closed until 15 Apr 2026 23:59.',
    });
  });

  it('says so when no hours are available', () => {
    expect(describeStatus({ hours: {}, now: at(1, '10:00') }).state).toBe('unknown');
  });
});

describe('nextOpening and sabbathWindow', () => {
  it('finds the next opening across closed days', () => {
    const onlySunday = { sunday: { open: 540, close: 1200, closed: false } };
    expect(nextOpening(onlySunday, at(1, '10:00'))).toEqual({ key: 'sunday', daysAhead: 6, open: 540 });
  });

  it('reads the Sabbath window from the weekly hours', () => {
    expect(sabbathWindow(HOURS)).toEqual({ from: 1140, to: 1140 });
    expect(sabbathWindow({ ...HOURS, friday: { open: 480, close: 1320, closed: false } })).toBeNull();
  });
});

describe('closureSegmentsForDay', () => {
  const closure = { closure_name: 'Electrical work', reason: 'Power off', start_day: '2026-11-30', start_time: '13:00:00', end_day: '2026-12-01', end_time: '10:00:00', is_recurring: false };

  it('clips a closure to each day it covers', () => {
    expect(closureSegmentsForDay([closure], at(1, '00:00'))).toEqual([{ start: 780, end: 1440, title: 'Electrical work', reason: 'Power off' }]);
    expect(closureSegmentsForDay([closure], at(2, '00:00'))).toEqual([{ start: 0, end: 600, title: 'Electrical work', reason: 'Power off' }]);
    expect(closureSegmentsForDay([closure], at(3, '00:00'))).toEqual([]);
  });

  it('covers 1 January with a yearly closure that runs over New Year', () => {
    const newYear = { closure_name: 'New Year break', reason: null, start_day: '2025-12-30', start_time: '00:00:00', end_day: '2026-01-02', end_time: '23:59:59', is_recurring: true };
    expect(closureSegmentsForDay([newYear], new Date(2027, 0, 1))).toHaveLength(1);
    expect(closureSegmentsForDay([newYear], new Date(2027, 5, 1))).toHaveLength(0);
  });

  it('moves yearly closures into the current year', () => {
    const songkran = { closure_name: 'Songkran', reason: null, start_day: '2025-11-30', start_time: '00:00:00', end_day: '2025-11-30', end_time: '23:59:59', is_recurring: true };
    expect(closureSegmentsForDay([songkran], at(1, '00:00'))).toHaveLength(1);
  });
});
