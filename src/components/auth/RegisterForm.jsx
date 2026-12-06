import Field from '@/components/ui/Field';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import PasswordField from './PasswordField';
import { useAuth } from '@/hooks/useAuth';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';

const EMPTY = { name: '', email: '', password: '' };

export default function RegisterForm() {
  const { register } = useAuth();
  const { values, update } = useForm(EMPTY);
  const { run, busy, error, fieldErrors } = useAction();
  const submit = (event) => {
    event.preventDefault();
    run(() => register(values));
  };

  return (
    <form onSubmit={submit} className="space-y-4">
      <ErrorMessage message={error} />
      <Field label="Full name" name="name" autoComplete="name" value={values.name} onChange={update('name')} error={fieldErrors.name} required autoFocus />
      <Field label="Email" name="email" type="email" autoComplete="email" value={values.email} onChange={update('email')} error={fieldErrors.email} required />
      <PasswordField label="Password" name="password" autoComplete="new-password" minLength={8} value={values.password} onChange={update('password')} error={fieldErrors.password} required />
      <p className="-mt-2 text-[13px] text-ink-soft">At least 8 characters, with letters and numbers.</p>
      <Button type="submit" size="lg" className="w-full" disabled={busy}>
        {busy ? 'Creating your account…' : 'Create account'}
      </Button>
    </form>
  );
}
