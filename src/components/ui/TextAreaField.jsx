import { useId } from 'react';
import FieldShell from './FieldShell';
import { inputClasses } from './fieldStyles';

export default function TextAreaField({ label, name, error, hint, className = '', rows = 3, ...props }) {
  const id = `${name}-${useId()}`;
  return (
    <FieldShell id={id} label={label} hint={hint} error={error} className={className}>
      <textarea id={id} name={name} rows={rows} aria-invalid={Boolean(error)} className={inputClasses(error)} {...props} />
    </FieldShell>
  );
}
