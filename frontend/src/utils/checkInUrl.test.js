import { describe, expect, it } from 'vitest';
import { checkInUrl } from './checkInUrl';

describe('checkInUrl', () => {
  it('joins the site origin and the API path with a single slash', () => {
    expect(checkInUrl('http://localhost:5173/', '/check-in?machine=WM-01&token=abc')).toBe('http://localhost:5173/check-in?machine=WM-01&token=abc');
  });
});
