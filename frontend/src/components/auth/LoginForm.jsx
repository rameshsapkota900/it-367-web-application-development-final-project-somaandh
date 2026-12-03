import Field from '@/components/ui/Field';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import PasswordField from './PasswordField';
import { useAuth } from '@/hooks/useAuth';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';

export default function LoginForm() {
  const { login } = useAuth();
  const { values, update } = useForm({ email: '', password: '' });
  const { run, busy, error, fieldErrors } = useAction();

  // After a successful sign-in the route redirects to the right page
  const submit = (event) => {
    event.preventDefault();
    run(() => login(values));
  };

  return (
    <form onSubmit={submit} className="space-y-4">
      <ErrorMessage message={error} />
      <Field label="Email" name="email" type="email" autoComplete="email" value={values.email} onChange={update('email')} error={fieldErrors.email && ' '} required autoFocus />
      <PasswordField label="Password" name="password" autoComplete="current-password" value={values.password} onChange={update('password')} error={fieldErrors.password} required />
      <Button type="submit" size="lg" className="w-full" disabled={busy}>
        {busy ? 'Signing in…' : 'Sign in'}
      </Button>
    </form>
  );
}
