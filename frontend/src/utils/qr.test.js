import { describe, expect, it } from 'vitest';
import { parseCheckInCode } from './qr';

describe('parseCheckInCode', () => {
  it('reads the machine and token from a printed code', () => {
    expect(parseCheckInCode('https://laundry.example.com/check-in?machine=WM-01&token=abc123')).toEqual({ machine: 'WM-01', token: 'abc123' });
    expect(parseCheckInCode('http://localhost:5173/check-in?machine=DR%2002&token=t')).toEqual({ machine: 'DR 02', token: 't' });
  });

  it('rejects other QR codes', () => {
    expect(parseCheckInCode('https://example.com/menu')).toBeNull();
    expect(parseCheckInCode('https://example.com/check-in?machine=WM-01')).toBeNull();
    expect(parseCheckInCode('WIFI:S:dorm;T:WPA;P:secret;;')).toBeNull();
    expect(parseCheckInCode('')).toBeNull();
  });
});
