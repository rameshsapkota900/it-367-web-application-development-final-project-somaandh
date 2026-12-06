import { useState } from 'react';
import Modal from '@/components/ui/Modal';
import Field from '@/components/ui/Field';
import Button from '@/components/ui/Button';
import ErrorMessage from '@/components/ui/ErrorMessage';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import * as adminService from '@/services/admin.service';

export default function AccountFormModal({ kind, account, onClose, onDone, onCreated }) {
  const isStaff = kind === 'staff';
  const [created, setCreated] = useState(null);
  const { values, update } = useForm({
    name: account?.name ?? '',
    email: account?.email ?? '',
    phone: account?.phone ?? '',
    employee_id: account?.employee_id ?? '',
    password: '',
  });
  const { run, busy, error, fieldErrors } = useAction();

  const submit = async (event) => {
    event.preventDefault();
    const fields = isStaff ? ['name', 'email', 'phone', 'employee_id'] : ['name', 'email', 'phone'];
    const payload = Object.fromEntries(fields.map((key) => [key, values[key] || null]));
    const { ok, result } = await run(() =>
      account ? adminService.updateAccount(kind, account.id, payload) : adminService.createStaff({ ...payload, password: values.password || null }),
    );
    if (!ok) return;
    if (account) onDone(`${values.name} updated.`);
    else {
      setCreated(result);
      onCreated();
    }
  };

  if (created) {
    return (
      <Modal open onClose={() => onDone(`${created.user.name} added.`)} title="Staff account created">
        {created.temporaryPassword ? (
          <>
            <p className="text-sm text-ink-soft">Give {created.user.name} this temporary password now. It is shown only once, and they must change it at first sign-in.</p>
            <p className="mt-4 select-all rounded-[10px] bg-mist px-4 py-3 text-center font-display text-2xl font-semibold tracking-wide">{created.temporaryPassword}</p>
            <p className="mt-2 text-center text-[13px] text-ink-soft">Sign in with {created.user.email}</p>
          </>
        ) : (
          <p className="text-sm text-ink-soft">They sign in with the password you set and must change it the first time.</p>
        )}
        <div className="mt-5 flex justify-end"><Button onClick={() => onDone(`${created.user.name} added.`)}>Done</Button></div>
      </Modal>
    );
  }

  return (
    <Modal open onClose={onClose} size="lg" title={account ? `Edit ${account.name}` : 'Add a staff member'}>
      <form onSubmit={submit} className="space-y-4">
        <ErrorMessage message={error} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Full name" name="name" required value={values.name} onChange={update('name')} error={fieldErrors.name} />
          <Field label="Email" name="email" type="email" required value={values.email} onChange={update('email')} error={fieldErrors.email} />
          <Field label="Phone" name="phone" type="tel" value={values.phone} onChange={update('phone')} error={fieldErrors.phone} />
          {isStaff ? (
            <Field label="Employee ID" name="employee_id" value={values.employee_id} onChange={update('employee_id')} error={fieldErrors.employee_id} />
          ) : (
            <>
              <Field label="Temporary password (optional)" name="password" type="text" autoComplete="off" hint="Leave empty to generate one." value={values.password} onChange={update('password')} error={fieldErrors.password} />
            </>
          )}
          {!account && (
            <Field label="Temporary password (optional)" name="password" type="text" autoComplete="off" hint="Leave empty to generate one." value={values.password} onChange={update('password')} error={fieldErrors.password} />
          )}
        </div>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" disabled={busy}>{busy ? 'Saving…' : account ? 'Save changes' : 'Add staff'}</Button>
        </div>
      </form>
    </Modal>
  );
}
