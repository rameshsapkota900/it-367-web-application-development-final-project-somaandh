import { useId } from 'react';
import FieldShell from './FieldShell';
import { inputClasses } from './fieldStyles';

export default function Field({ label, name, error, hint, className = '', type = 'text', ...props }) {
  const id = `${name}-${useId()}`;
  return (
    <FieldShell id={id} label={label} hint={hint} error={error} className={className}>
      <input
        id={id}
        name={name}
        type={type}
        aria-invalid={Boolean(error)}
        aria-describedby={error ? `${id}-error` : undefined}
        className={inputClasses(error)}
        {...props}
      />
    </FieldShell>
  );
}
