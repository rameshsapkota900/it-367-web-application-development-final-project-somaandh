/**
 * Laravel returns different error shapes depending on the failure:
 *  - 422 ValidationException: { message, errors: { field: ['message'] } }
 *  - 403/500:                  { message: '...' }
 *  - 429 rate limit:           { message: 'Too Many Attempts.' }
 *  - network failure:          no response at all
 */
export function getApiErrorMessage(error, fallback = 'Something went wrong. Please try again.') {
  const data = error?.response?.data;

  if (error?.response?.status === 429 && !data?.errors) {
    return 'Too many requests in a short time. Wait a minute, then try again.';
  }

  const fieldMessages = Object.values(getFieldErrors(error)).flat().filter((m) => typeof m === 'string');
  // A validation response: show the real messages rather than "(and 2 more errors)"
  if (fieldMessages.length) {
    return fieldMessages.length === 1 ? fieldMessages[0] : [...new Set(fieldMessages)].join(' ');
  }

  if (typeof data?.message === 'string' && data.message) {
    return data.message;
  }

  if (error?.code === 'ERR_NETWORK' || error?.code === 'ECONNABORTED') {
    return 'Unable to reach the server. Please check your connection.';
  }

  return fallback;
}

export function getFieldErrors(error) {
  const errors = error?.response?.data?.errors;
  return errors && typeof errors === 'object' && !Array.isArray(errors) ? errors : {};
}
