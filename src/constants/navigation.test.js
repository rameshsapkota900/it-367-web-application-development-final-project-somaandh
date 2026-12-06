import { describe, expect, it } from 'vitest';
import { navGroupsFor } from './navigation';

const paths = (role) => navGroupsFor(role).flatMap((group) => group.links.map((link) => link.to));

describe('navigation per role', () => {
  it('never shows admin pages to students or staff', () => {
    expect(paths('student').filter((p) => p.startsWith('/admin') || p.startsWith('/staff'))).toEqual([]);
    expect(paths('staff').filter((p) => p.startsWith('/admin'))).toEqual([]);
  });

  it('gives every role its account page, and keeps notifications out of the sidebar (the bell opens them)', () => {
    for (const role of ['student', 'staff', 'admin']) {
      expect(paths(role)).toContain('/account');
      expect(paths(role)).not.toContain('/notifications');
    }
    expect(paths('student')).toContain('/dashboard');
    expect(paths('admin')).toContain('/admin/settings');
  });

  it('returns nothing for an unknown role', () => {
    expect(navGroupsFor('guest')).toEqual([]);
  });
});
