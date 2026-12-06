import { useCallback, useState } from 'react';
import { getApiErrorMessage, getFieldErrors } from '@/utils/apiError';

/**
 * State for a form submit or button action: busy flag, server error,
 * per-field errors and a success notice.
 *   const { run, busy, error, fieldErrors } = useAction();
 *   const { ok } = await run(() => service.save(form), 'Saved.');
 */
export default function useAction() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [notice, setNotice] = useState('');

  const reset = useCallback(() => {
    setError('');
    setFieldErrors({});
    setNotice('');
  }, []);

  const run = useCallback(async (task, success) => {
    setBusy(true);
    setError('');
    setFieldErrors({});
    setNotice('');
    try {
      const result = await task();
      if (success) setNotice(typeof success === 'function' ? success(result) : success);
      return { ok: true, result };
    } catch (err) {
      setFieldErrors(getFieldErrors(err));
      setError(getApiErrorMessage(err));
      return { ok: false };
    } finally {
      setBusy(false);
    }
  }, []);

  return { run, busy, error, fieldErrors, notice, reset };
}
