import { useEffect, useId, useRef } from 'react';

const SIZES = { md: 'max-w-md', lg: 'max-w-2xl', auth: 'max-w-[398px]' };

/** Accessible dialog built on <dialog>: focus stays inside and Escape closes it. */
export default function Modal({ open, onClose, title, description, size = 'md', centerHeader = false, children }) {
  const ref = useRef(null);
  const titleId = useId();

  useEffect(() => {
    const dialog = ref.current;
    if (open && dialog && !dialog.open) dialog.showModal();
  }, [open]);

  if (!open) return null;

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
      onMouseDown={(event) => {
        if (event.target === ref.current) onClose(); // click on the backdrop
      }}
      className={`m-auto max-h-[92vh] w-[calc(100%-2rem)] ${SIZES[size]} overflow-y-auto rounded-2xl border border-rule bg-paper p-0 font-text text-ink shadow-2xl backdrop:bg-ink/45 backdrop:backdrop-blur-[2px]`}
    >
      <div className="p-6 sm:p-7">
        <div className={centerHeader ? 'relative text-center' : 'flex items-start justify-between gap-4'}>
          <div className={centerHeader ? 'mx-auto' : ''}>
            <h2 id={titleId} className="font-display text-2xl font-semibold tracking-tight">{title}</h2>
            {description && <p className="mt-1 text-sm text-ink-soft">{description}</p>}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className={`${centerHeader ? 'absolute -right-2 -top-1' : '-mr-2 -mt-1'} rounded-lg p-2 text-ink-soft hover:bg-mist hover:text-ink focus-visible:outline-2 focus-visible:outline-rinse`}
          >
            <svg viewBox="0 0 20 20" className="h-4 w-4" aria-hidden="true">
              <path d="M4 4l12 12M16 4L4 16" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
            </svg>
          </button>
        </div>
        <div className="mt-5">{children}</div>
      </div>
    </dialog>
  );
}
