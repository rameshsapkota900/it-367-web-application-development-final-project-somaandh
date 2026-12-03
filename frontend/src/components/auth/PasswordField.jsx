import { useState } from 'react';
import Field from '@/components/ui/Field';

/** Password input with a show/hide switch. */
export default function PasswordField(props) {
  const [visible, setVisible] = useState(false);

  return (
    <div className="relative">
      <Field {...props} type={visible ? 'text' : 'password'} />
      <button
        type="button"
        onClick={() => setVisible((value) => !value)}
        className="absolute right-0 top-0 text-[13px] font-semibold text-ink-soft hover:text-ink"
        aria-pressed={visible}
      >
        {visible ? 'Hide' : 'Show'}
      </button>
    </div>
  );
}
