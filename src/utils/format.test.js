import { describe, expect, it } from 'vitest';
import { formatCurrency, formatDuration } from './format';

describe('formatCurrency', () => {
  it('omits unnecessary decimal places while retaining fractional prices', () => {
    expect(formatCurrency(30)).toBe('฿30');
    expect(formatCurrency(30.5)).toBe('฿30.5');
  });
});

describe('formatDuration', () => {
  it('formats hours and remaining minutes', () => {
    expect(formatDuration(3661)).toBe('1 hr 1 min');
  });

  it('formats whole hours and durations under an hour', () => {
    expect(formatDuration(7200)).toBe('2 hr');
    expect(formatDuration(1800)).toBe('30 min');
  });

  it('returns a placeholder for missing durations', () => {
    expect(formatDuration(null)).toBe('—');
  });
});
