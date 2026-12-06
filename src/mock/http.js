/** Errors and small helpers shared by the in-browser API. */

export class HttpError extends Error {
  constructor(status, body) {
    super(body?.message || `HTTP ${status}`);
    this.status = status;
    this.body = body;
  }
}

/** 422 with { message, errors: { field: [text] } }, the same shape Laravel used. */
export const invalid = (errors, status = 422) => {
  const first = Object.values(errors).flat()[0] || 'The given data was invalid.';
  const count = Object.values(errors).flat().length;
  return new HttpError(status, { message: count > 1 ? `${first} (and ${count - 1} more error${count > 2 ? 's' : ''})` : first, errors });
};

export const fieldError = (field, text, status = 422) => invalid({ [field]: [text] }, status);
export const forbidden = (message = 'This action is unauthorized.') => new HttpError(403, { message });
export const notFound = (message = 'Not found.') => new HttpError(404, { message });
export const unauthenticated = () => new HttpError(401, { message: 'Unauthenticated.' });

export const isBlank = (value) => value === undefined || value === null || String(value).trim() === '';

/** Collect messages per field; call `fail()` at the end to throw when anything was added. */
export function validator() {
  const errors = {};
  return {
    add(field, text) {
      (errors[field] ||= []).push(text);
    },
    has: (field) => Boolean(errors[field]),
    fail() {
      if (Object.keys(errors).length) throw invalid(errors);
    },
  };
}

const humanField = (field) => field.replaceAll('_', ' ');

export function required(v, body, field) {
  if (isBlank(body[field])) v.add(field, `The ${humanField(field)} field is required.`);
  return !isBlank(body[field]);
}

export function maxLength(v, body, field, max) {
  if (!isBlank(body[field]) && String(body[field]).length > max) {
    v.add(field, `The ${humanField(field)} field must not be greater than ${max} characters.`);
  }
}

export const isDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(String(value ?? ''));
export const isTime = (value) => /^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/.test(String(value ?? ''));
export const isEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value ?? ''));
export const toBool = (value) => value === true || value === 1 || value === '1' || value === 'true';

/** Laravel-style page: { data, meta, links }. */
export function paginate(list, query, defaultPerPage = 15, extraMeta = {}) {
  const perPage = Math.max(1, Math.min(100, Number(query?.per_page) || defaultPerPage));
  const total = list.length;
  const lastPage = Math.max(1, Math.ceil(total / perPage));
  const currentPage = Math.min(Math.max(1, Number(query?.page) || 1), lastPage);
  const start = (currentPage - 1) * perPage;
  return {
    data: list.slice(start, start + perPage),
    meta: {
      current_page: currentPage,
      last_page: lastPage,
      per_page: perPage,
      total,
      from: total ? start + 1 : null,
      to: total ? Math.min(start + perPage, total) : null,
      ...extraMeta,
    },
    links: { first: null, last: null, prev: null, next: null },
  };
}

/** Case-insensitive "contains" used by the search boxes. */
export const like = (text, term) => String(text ?? '').toLowerCase().includes(String(term).toLowerCase());

/** Sort a copy newest first by created_at, then id (the same tie-break the API used). */
export const newestFirst = (list) =>
  [...list].sort((a, b) => {
    if (a.created_at !== b.created_at) return a.created_at < b.created_at ? 1 : -1;
    return b.id - a.id;
  });
