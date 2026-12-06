import { useEffect, useState } from 'react';

/**
 * Live pages: the current time, refreshed every `tickMs`, and (optionally) a reload of
 * the page data every `reloadMs` while the tab is visible and as soon as the student
 * comes back to the tab. Hidden tabs stay quiet, which keeps well inside the API limit.
 */
export default function useLive({ reload, reloadMs = 20_000, tickMs = 5_000 } = {}) {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), tickMs);
    return () => clearInterval(timer);
  }, [tickMs]);

  useEffect(() => {
    if (!reload) return undefined;

    const refresh = () => {
      if (document.visibilityState === 'visible') reload();
    };
    const timer = setInterval(refresh, reloadMs);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('notifications:changed', refresh);
    window.addEventListener('notifications:arrived', refresh);
    return () => {
      clearInterval(timer);
      document.removeEventListener('visibilitychange', refresh);
      window.removeEventListener('notifications:changed', refresh);
      window.removeEventListener('notifications:arrived', refresh);
    };
  }, [reload, reloadMs]);

  return now;
}
