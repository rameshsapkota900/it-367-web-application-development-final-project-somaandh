import { describe, expect, it } from 'vitest';
import { checkInStatus, clockOf, nextCheckIn, openForCheckIn } from './checkIn';

// DR-01, 17:15 to 18:00 on 2 Dec 2026 (Bangkok): check-in from 17:05 to 17:25
const booking = {
  id: 1,
  status: 'confirmed',
  check_in_opens_at: '2026-12-02T17:05:00+07:00',
  check_in_closes_at: '2026-12-02T17:25:00+07:00',
};
const at = (clock) => Date.parse(`2026-12-02T${clock}:00+07:00`);

describe('checkInStatus', () => {
  it('is upcoming before the window, open inside it and closed after it', () => {
    expect(checkInStatus(booking, at('17:04')).state).toBe('upcoming');
    expect(checkInStatus(booking, at('17:05')).state).toBe('open');
    expect(checkInStatus(booking, at('17:25')).state).toBe('open');
    expect(checkInStatus(booking, at('17:26')).state).toBe('closed');
  });

  it('shows the window in the facility clock', () => {
    expect(checkInStatus(booking, at('17:00'))).toMatchObject({ opensAt: '17:05', closesAt: '17:25' });
  });

  it('does not apply to bookings that are not waiting for a check-in', () => {
    for (const status of ['in_progress', 'completed', 'cancelled', 'no_show']) {
      expect(checkInStatus({ ...booking, status }, at('17:10'))).toBeNull();
    }
    expect(checkInStatus({ status: 'confirmed' }, at('17:10'))).toBeNull();
    expect(checkInStatus(null)).toBeNull();
  });
});

describe('open and next check-ins', () => {
  const later = { ...booking, id: 2, check_in_opens_at: '2026-12-02T19:50:00+07:00', check_in_closes_at: '2026-12-02T20:10:00+07:00' };

  it('lists only the bookings that can be checked in now', () => {
    expect(openForCheckIn([booking, later], at('17:10')).map((b) => b.id)).toEqual([1]);
    expect(openForCheckIn([booking, later], at('18:00'))).toEqual([]);
  });

  it('finds the next window to open', () => {
    expect(nextCheckIn([later, booking], at('16:00')).id).toBe(1);
    expect(nextCheckIn([later, booking], at('18:00')).id).toBe(2);
    expect(nextCheckIn([later, booking], at('21:00'))).toBeNull();
  });

  it('reads the clock from an ISO time', () => {
    expect(clockOf('2026-12-02T07:45:00+07:00')).toBe('07:45');
    expect(clockOf('nonsense')).toBe('');
  });
});
