import { describe, expect, it } from 'vitest';
import { getApiErrorMessage, getFieldErrors } from './apiError';

describe('getApiErrorMessage', () => {
  it('uses a plain Laravel message', () => {
    expect(getApiErrorMessage({ response: { data: { message: 'Forbidden.' } } })).toBe('Forbidden.');
  });

  it('falls back to the first validation error when there is no message', () => {
    const error = { response: { data: { errors: { end_time: ['An end time is required.'] } } } };
    expect(getApiErrorMessage(error)).toBe('An end time is required.');
  });

  it('reports network failures clearly', () => {
    expect(getApiErrorMessage({ code: 'ERR_NETWORK' })).toContain('Unable to reach the server');
  });

  it('uses the caller fallback for unknown errors', () => {
    expect(getApiErrorMessage(new Error('boom'), 'Custom fallback')).toBe('Custom fallback');
  });
});

describe('getFieldErrors', () => {
  it('returns the errors map and ignores non-object shapes', () => {
    expect(getFieldErrors({ response: { data: { errors: { email: ['Taken.'] } } } })).toEqual({ email: ['Taken.'] });
    expect(getFieldErrors({ response: { data: { errors: 'nope' } } })).toEqual({});
    expect(getFieldErrors(null)).toEqual({});
  });
});

describe('getApiErrorMessage for validation and rate limits', () => {
  it('shows the field messages instead of "(and 1 more error)"', () => {
    const error = { response: { status: 422, data: { message: 'A (and 1 more error)', errors: { a: ['A is wrong.'], b: ['B is wrong.'] } } } };
    expect(getApiErrorMessage(error)).toBe('A is wrong. B is wrong.');
  });

  it('explains a rate limit in plain words', () => {
    const error = { response: { status: 429, data: { message: 'Too Many Attempts.' } } };
    expect(getApiErrorMessage(error)).toMatch(/Wait a minute/);
  });
});
