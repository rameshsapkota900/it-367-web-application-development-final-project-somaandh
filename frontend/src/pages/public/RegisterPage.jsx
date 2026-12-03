import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import AuthLayout from '@/components/layout/AuthLayout';
import Field from '@/components/ui/Field';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import { useAuth } from '@/hooks/useAuth';
import { homePathFor } from '@/constants/roles';
import { getApiErrorMessage, getFieldErrors } from '@/utils/apiError';

export default function RegisterPage() {
  const { register } = useAuth();
  const navigate = useNavigate();

  const [form, setForm] = useState({
    name: '',
    email: '',
    password: '',
    passwordConfirmation: '',
  });
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitting, setSubmitting] = useState(false);

  const update = (field) => (event) => setForm((current) => ({ ...current, [field]: event.target.value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    setError('');
    setFieldErrors({});

    if (form.password !== form.passwordConfirmation) {
      setFieldErrors({ password_confirmation: ['Passwords do not match.'] });
      return;
    }

    setSubmitting(true);
    try {
      const user = await register(form);
      navigate(homePathFor(user.role), { replace: true });
    } catch (err) {
      setFieldErrors(getFieldErrors(err));
      setError(getApiErrorMessage(err, 'Registration failed.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <AuthLayout
      title="Register"
      subtitle="Create a student account to start booking."
      footer={<>Already registered? <Link to="/login" className="text-blue-600 hover:underline">Login</Link></>}
    >
      <form onSubmit={handleSubmit} className="space-y-4">
        <ErrorMessage message={error} />
        <Field label="Full Name" name="name" value={form.name} onChange={update('name')} error={fieldErrors.name} autoComplete="name" required />
        <Field label="Email" name="email" type="email" value={form.email} onChange={update('email')} error={fieldErrors.email} autoComplete="email" required />
        <Field label="Password" name="password" type="password" value={form.password} onChange={update('password')} error={fieldErrors.password} autoComplete="new-password" required />
        <Field
          label="Confirm Password"
          name="password_confirmation"
          type="password"
          value={form.passwordConfirmation}
          onChange={update('passwordConfirmation')}
          error={fieldErrors.password_confirmation}
          autoComplete="new-password"
          required
        />
        <Button type="submit" variant="success" className="w-full" disabled={submitting}>
          {submitting ? 'Creating account…' : 'Register'}
        </Button>
      </form>
    </AuthLayout>
  );
}
