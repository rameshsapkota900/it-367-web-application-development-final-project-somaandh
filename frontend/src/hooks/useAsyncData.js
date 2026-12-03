import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Small data-fetching hook shared by every page.
 * Keeps loading/error/reload logic in one place and always uses the latest fetcher.
 */
export default function useAsyncData(fetcher, deps = []) {
  const [data, setData] = useState(undefined);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const fetcherRef = useRef(fetcher);
  fetcherRef.current = fetcher;

  // Only the newest request may update the page: a slow older answer (an earlier
  // date or filter) must never overwrite a newer one, and nothing updates after unmount.
  const latest = useRef(0);

  useEffect(
    () => () => {
      latest.current = -1;
    },
    [],
  );

  const reload = useCallback(async () => {
    const mine = latest.current + 1;
    latest.current = mine;
    setLoading(true);
    setError(null);
    try {
      const result = await fetcherRef.current();
      if (latest.current === mine) setData(result);
      return result;
    } catch (err) {
      if (latest.current === mine) setError(err);
      return undefined;
    } finally {
      if (latest.current === mine) setLoading(false);
    }
  }, []);

  useEffect(() => {
    reload();
    // Dependency list comes from the caller; `reload` is stable.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);

  return { data, loading, error, reload, setData };
}
