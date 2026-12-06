import { firstError } from './fieldStyles';

/** Label, hint and server error around any form control. */
export default function FieldShell({ id, label, hint, error, className = '', children }) {
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-[13px] font-semibold text-ink">
        {label}
      </label>
      {children}
      {error ? (
        <p id={`${id}-error`} className="mt-1.5 text-[13px] text-danger">{firstError(error)}</p>
      ) : (
        hint && <p className="mt-1.5 text-[13px] text-ink-soft">{hint}</p>
      )}
    </div>
  );
}
