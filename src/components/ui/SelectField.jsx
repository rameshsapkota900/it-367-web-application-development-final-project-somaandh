import { useId } from 'react';
import FieldShell from './FieldShell';
import { inputClasses } from './fieldStyles';

export default function SelectField({ label, name, options = [], error, hint, className = '', ...props }) {
  const id = `${name}-${useId()}`;
  return (
    <FieldShell id={id} label={label} hint={hint} error={error} className={className}>
      <select id={id} name={name} aria-invalid={Boolean(error)} className={inputClasses(error)} {...props}>
        {options.map((option) => (
          <option key={option.value} value={option.value}>{option.label}</option>
        ))}
      </select>
    </FieldShell>
  );
}
