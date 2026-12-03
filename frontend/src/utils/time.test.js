import { describe, expect, it } from 'vitest';
import { addMinutesToTime, facilityNow, todayLocal } from './time';

describe('addMinutesToTime', () => {
  it('adds minutes within the same hour', () => {
    expect(addMinutesToTime('09:30', 30)).toBe('10:00');
  });

  it('wraps past midnight', () => {
    expect(addMinutesToTime('23:30', 60)).toBe('00:30');
  });

  it('returns an empty string for invalid input', () => {
    expect(addMinutesToTime('not-a-time', 60)).toBe('');
  });
});

describe('todayLocal', () => {
  it('returns a YYYY-MM-DD string', () => {
    expect(todayLocal()).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });
});

describe('facility time', () => {
  // 19:00 UTC on 27 Nov is already 02:00 on 28 Nov in Thailand
  const instant = new Date('2026-11-27T19:00:00Z');

  it('uses the date in Thailand, not the device date', () => {
    expect(todayLocal(instant)).toBe('2026-11-28');
  });

  it('reads the clock in Thailand', () => {
    expect(facilityNow(instant).getHours()).toBe(2);
  });
});
