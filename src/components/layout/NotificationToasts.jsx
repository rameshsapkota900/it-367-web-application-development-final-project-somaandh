import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { Link } from 'react-router-dom';
import { toastTone } from '@/utils/notifications';

const SHOW_MS = 12_000;

const TONES = {
  danger: 'border-l-danger',
  signal: 'border-l-signal',
  info: 'border-l-info',
  rinse: 'border-l-rinse',
};

function Toast({ item, onDismiss }) {
  useEffect(() => {
    const timer = setTimeout(() => onDismiss(item.id), SHOW_MS);
    return () => clearTimeout(timer);
  }, [item.id, onDismiss]);

  return (
    <li className={`toast-in pointer-events-auto rounded-xl border border-rule border-l-4 bg-paper p-4 shadow-[0_18px_40px_-18px_rgba(16,39,68,0.45)] ${TONES[toastTone(item.type)]}`}>
      <div className="flex items-start gap-3">
        <div className="min-w-0 flex-1">
          <p className="text-sm font-semibold text-ink">{item.title}</p>
          <p className="mt-1 line-clamp-4 text-[13px] leading-relaxed text-ink-soft">{item.message}</p>
          <Link to="/notifications" onClick={() => onDismiss(item.id)} className="mt-2 inline-block text-[13px] font-semibold text-rinse hover:text-rinse-deep">
            See all notifications
          </Link>
        </div>
        <button
          type="button"
          onClick={() => onDismiss(item.id)}
          aria-label="Dismiss"
          className="-mr-1 -mt-1 rounded-md p-1.5 text-ink-soft hover:bg-mist hover:text-ink focus-visible:outline-2 focus-visible:outline-rinse"
        >
          <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round" />
          </svg>
        </button>
      </div>
    </li>
  );
}

/** Pop-ups in the bottom-right corner for notifications that just arrived. They disappear on their own. */
export default function NotificationToasts({ toasts, onDismiss }) {
  // Rendered into <body>: inside the header, a blurred or transformed ancestor would pin it to the header
  return createPortal(
    <ul role="status" aria-live="polite" aria-label="New notifications" className="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-3">
      {toasts.map((item) => (
        <Toast key={item.id} item={item} onDismiss={onDismiss} />
      ))}
    </ul>,
    document.body,
  );
}
