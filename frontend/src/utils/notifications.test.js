import { beforeEach, describe, expect, it } from 'vitest';
import { resetKnown, takeFresh, toastTone } from './notifications';

const note = (id, extra = {}) => ({ id, title: `Notice ${id}`, is_read: false, ...extra });

describe('takeFresh', () => {
  beforeEach(resetKnown);

  it('shows nothing on the first look: old notices do not pop up when someone signs in', () => {
    expect(takeFresh(1, [note('a'), note('b')])).toEqual([]);
  });

  it('returns only what is new since the last look, newest first', () => {
    takeFresh(1, [note('b'), note('a')]);

    const fresh = takeFresh(1, [note('d'), note('c'), note('b'), note('a')]);

    expect(fresh.map((n) => n.id)).toEqual(['d', 'c']);
  });

  it('tells about a notice only once', () => {
    takeFresh(1, [note('a')]);
    expect(takeFresh(1, [note('b'), note('a')])).toHaveLength(1);
    expect(takeFresh(1, [note('b'), note('a')])).toEqual([]);
  });

  it('ignores a new notice that is already read (read on another device)', () => {
    takeFresh(1, [note('a')]);

    expect(takeFresh(1, [note('b', { is_read: true }), note('a')])).toEqual([]);
  });

  it('keeps people apart on a shared browser', () => {
    takeFresh(1, [note('a')]);
    takeFresh(2, [note('x')]);

    expect(takeFresh(2, [note('y'), note('x')]).map((n) => n.id)).toEqual(['y']);
    expect(takeFresh(1, [note('a')])).toEqual([]);
  });
});

describe('toastTone', () => {
  it('colours problems, reminders, news and good news differently', () => {
    expect(toastTone('strike_warning')).toBe('danger');
    expect(toastTone('strike_final_warning')).toBe('danger');
    expect(toastTone('booking_cancelled_by_system')).toBe('danger');
    expect(toastTone('booking_reminder')).toBe('signal');
    expect(toastTone('check_in_window_open')).toBe('signal');
    expect(toastTone('schedule_announcement')).toBe('info');
    expect(toastTone('laundry_finished')).toBe('rinse');
    expect(toastTone('booking_confirmed')).toBe('rinse');
    expect(toastTone(undefined)).toBe('rinse');
  });
});
