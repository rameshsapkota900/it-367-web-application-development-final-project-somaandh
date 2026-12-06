import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import NotificationToasts from '@/components/layout/NotificationToasts';
import { useAuth } from '@/hooks/useAuth';
import * as operations from '@/services/operations.service';
import { formatDateTime } from '@/utils/format';
import { takeFresh } from '@/utils/notifications';

/** How often the bell asks for new notifications while the tab is visible. */
const POLL_MS = 5_000;

/** Most pop-ups on screen at once; older ones make room. */
const MAX_TOASTS = 3;

/**
 * Unread count with the latest notifications. It checks every 5 s while the tab is visible (and
 * straight away on page changes, when the tab regains focus or the connection returns). A notice
 * that arrives pops up in the corner, and `notifications:arrived` tells open pages to refresh.
 */
export default function NotificationBell() {
  const { user } = useAuth();
  const userId = user?.id;
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [toasts, setToasts] = useState([]);
  const location = useLocation();
  const panel = useRef(null);

  const load = useCallback(async () => {
    try {
      const { items: latest, meta } = await operations.listNotifications({ per_page: 5 });
      setItems(latest);
      setUnread(meta?.unread_count ?? 0);

      const fresh = takeFresh(userId, latest);
      if (fresh.length > 0) {
        setToasts((current) => [...fresh.slice().reverse(), ...current].slice(0, MAX_TOASTS));
        window.dispatchEvent(new CustomEvent('notifications:arrived'));
      }
    } catch {
      // The bell stays quiet if the list cannot be loaded
    }
  }, [userId]);

  const dismiss = useCallback((id) => setToasts((current) => current.filter((toast) => toast.id !== id)), []);

  // Close the panel on every page change
  useEffect(() => {
    setOpen(false);
    load();
  }, [load, location.pathname]);

  // Near real time: check every POLL_MS while the tab is visible, and straight away
  // when the person returns to the tab, comes back online or does something that sends a notice.
  // (Hidden tabs do not poll, which keeps well inside the 120 requests/minute limit.)
  useEffect(() => {
    const tick = () => {
      if (document.visibilityState === 'visible') load();
    };
    const timer = setInterval(tick, POLL_MS);
    document.addEventListener('visibilitychange', tick);
    window.addEventListener('online', load);
    window.addEventListener('notifications:changed', load);
    return () => {
      clearInterval(timer);
      document.removeEventListener('visibilitychange', tick);
      window.removeEventListener('online', load);
      window.removeEventListener('notifications:changed', load);
    };
  }, [load]);

  useEffect(() => {
    if (!open) return undefined;
    const close = (event) => {
      if (event.key === 'Escape' || (event.type === 'mousedown' && !panel.current?.contains(event.target))) setOpen(false);
    };
    document.addEventListener('mousedown', close);
    document.addEventListener('keydown', close);
    return () => {
      document.removeEventListener('mousedown', close);
      document.removeEventListener('keydown', close);
    };
  }, [open]);

  const markAll = async () => {
    try {
      await operations.markAllNotificationsRead();
    } catch {
      // Keep the list as it is; the next refresh shows the real state
    }
    setToasts([]);
    await load();
  };

  return (
    <div className="relative" ref={panel}>
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
        className="relative rounded-full p-2.5 text-ink-soft transition-colors hover:bg-mist hover:text-ink focus-visible:outline-2 focus-visible:outline-rinse"
      >
        <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.7" aria-hidden="true">
          <path d="M6 9a6 6 0 1112 0c0 5 2 6 2 7H4c0-1 2-2 2-7z" strokeLinejoin="round" />
          <path d="M10 20a2 2 0 004 0" strokeLinecap="round" />
        </svg>
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-signal px-1 text-center text-[10px] font-semibold leading-4 text-white">
            {unread > 9 ? '9+' : unread}
          </span>
        )}
      </button>

      {open && (
        <div className="absolute right-0 z-30 mt-2 w-80 max-w-[calc(100vw-2.5rem)] overflow-hidden rounded-2xl border border-rule bg-paper shadow-xl">
          <div className="flex items-center justify-between border-b border-rule px-4 py-3">
            <p className="text-sm font-semibold">Notifications</p>
            {unread > 0 && (
              <button type="button" onClick={markAll} className="text-[13px] font-semibold text-rinse hover:text-rinse-deep">
                Mark all as read
              </button>
            )}
          </div>
          <ul className="max-h-80 overflow-y-auto">
            {items.length === 0 && <li className="px-4 py-6 text-center text-sm text-ink-soft">No notifications yet.</li>}
            {items.map((item) => (
              <li key={item.id} className={`border-b border-rule px-4 py-3 last:border-0 ${item.is_read ? '' : 'bg-rinse-wash/40'}`}>
                <p className="text-sm font-semibold">{item.title}</p>
                <p className="mt-0.5 line-clamp-3 text-[13px] text-ink-soft">{item.message}</p>
                <p className="mt-1 text-xs text-ink-soft">{formatDateTime(item.created_at)}</p>
              </li>
            ))}
          </ul>
          <Link to="/notifications" className="block border-t border-rule px-4 py-3 text-center text-[13px] font-semibold text-ink hover:bg-mist">
            See all notifications
          </Link>
        </div>
      )}

      <NotificationToasts toasts={toasts} onDismiss={dismiss} />
    </div>
  );
}
