import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Field from '@/components/ui/Field';
import SelectField from '@/components/ui/SelectField';
import FilterForm from '@/components/ui/FilterForm';
import DataTable from '@/components/ui/DataTable';
import { stopRowClick } from '@/components/ui/rowClick';
import Pagination from '@/components/ui/Pagination';
import ConfirmDialog from '@/components/ui/ConfirmDialog';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import AccountFormModal from '@/components/forms/AccountFormModal';
import AccountDetailModal from '@/components/forms/AccountDetailModal';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import useAutoFilter from '@/hooks/useAutoFilter';
import * as adminService from '@/services/admin.service';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatDateTime } from '@/utils/format';

const EMPTY = { search: '', status: '', standing: '' };

/** Staff or student accounts: add, edit, deactivate, soft delete and restore. */
export default function AccountsPage({ kind }) {
  const isStaff = kind === 'staff';
  const noun = isStaff ? 'staff member' : 'student';
  const { values, setValues, update } = useForm(EMPTY);
  const [filters, setFilters] = useState({ ...EMPTY, page: 1 });
  // No Filter button: the list follows the fields (a search waits until you stop typing)
  useAutoFilter(values, (next) => setFilters({ ...next, page: 1 }));
  const [dialog, setDialog] = useState(null);
  const [notice, setNotice] = useState('');
  const accounts = useAsyncData(() => adminService.listAccounts(kind, Object.fromEntries(Object.entries(filters).filter(([, v]) => v))), [filters]);
  const action = useAction();

  const close = () => {
    setDialog(null);
    action.reset();
  };
  const done = (text) => {
    close();
    setNotice(text);
    accounts.reload();
  };

  const ask = (account, title, message, confirmLabel, success, task, variant = 'primary') =>
    setDialog({ type: 'confirm', account, title, message, confirmLabel, success, task, variant });

  const confirm = async () => {
    const { ok } = await action.run(dialog.task);
    if (ok) done(dialog.success);
  };

  const columns = [
    { key: 'name', header: 'Name', render: (a) => (<><p className="font-semibold">{a.name}</p><p className="text-[13px] text-ink-soft">{a.email}</p></>) },
    {
      key: 'details',
      header: isStaff ? 'Employee ID' : 'Student ID and room',
      render: (a) => (isStaff ? a.employee_id : [a.student_id, a.dorm_room].filter(Boolean).join(' · ')) || '—',
    },
    { key: 'phone', header: 'Phone', render: (a) => a.phone || '—' },
    {
      key: 'state', header: 'State',
      render: (a) => (
        <div className="flex flex-wrap gap-1.5">
          {a.deleted_at ? <Badge tone="gray">Deleted</Badge> : a.is_active ? <Badge tone="green">Active</Badge> : <Badge tone="red">Deactivated</Badge>}
          {a.must_change_password && <Badge tone="yellow">Temporary password</Badge>}
          {a.is_banned && <span title={formatDateTime(a.banned_until)}><Badge tone="red">Booking paused</Badge></span>}
        </div>
      ),
    },
    {
      key: 'actions', header: 'Actions', width: '17rem',
      render: (a) =>
        a.deleted_at ? (
          <div onClick={stopRowClick}><Button size="sm" variant="secondary" onClick={() => ask(a, `Restore ${a.name}?`, 'The account comes back as it was.', 'Restore', `${a.name} restored.`, () => adminService.setAccountState(kind, a.id, 'restore'))}>Restore</Button></div>
        ) : (
          <div className="flex flex-wrap gap-1.5" onClick={stopRowClick}>
            <Button size="sm" variant="secondary" onClick={() => setDialog({ type: 'form', account: a })}>Edit</Button>
            {a.is_active ? (
              <Button size="sm" variant="ghost" onClick={() => ask(a, `Deactivate ${a.name}?`, isStaff ? 'They are signed out at once, their open shift is closed. History is kept.' : 'They are signed out at once and cannot sign in. History is kept.', 'Deactivate', `${a.name} deactivated.`, () => adminService.setAccountState(kind, a.id, 'deactivate'), 'danger')}>Deactivate</Button>
            ) : (
              <Button size="sm" variant="ghost" onClick={() => ask(a, `Activate ${a.name}?`, 'They can sign in again.', 'Activate', `${a.name} activated.`, () => adminService.setAccountState(kind, a.id, 'activate'))}>Activate</Button>
            )}
            <Button size="sm" variant="danger" onClick={() => ask(a, `Delete ${a.name}?`, 'The account is hidden and signed out. You can restore it later.', 'Delete', `${a.name} deleted.`, () => adminService.deleteAccount(kind, a.id), 'danger')}>Delete</Button>
          </div>
        ),
    },
  ];

  return (
    <AppLayout fit
      title={isStaff ? 'Staff' : 'Students'}
      description={isStaff ? 'Laundry attendants. New staff choose their own password at first sign-in. Click a row for details.' : 'Students register themselves. Review standing and pause booking when needed. Click a row for details.'}
      actions={isStaff && <Button onClick={() => setDialog({ type: 'form', account: null })}>Add staff</Button>}
    >
      <SuccessMessage message={notice} />
      <ErrorMessage message={accounts.error ? getApiErrorMessage(accounts.error) : ''} />
      <Card fill padded={false}>
        <FilterForm active={JSON.stringify(values) !== JSON.stringify(EMPTY)} onClear={() => setValues(EMPTY)}>
          <Field label="Search" name="search" placeholder="Name, email or ID" value={values.search} onChange={update('search')} className="min-w-52 flex-1" />
          <SelectField label="State" name="status" value={values.status} onChange={update('status')} className="min-w-40"
            options={[{ value: '', label: 'Current' }, { value: 'active', label: 'Active' }, { value: 'deactivated', label: 'Deactivated' }, { value: 'deleted', label: 'Deleted' }]} />
          {!isStaff && (
            <SelectField label="Standing" name="standing" value={values.standing} onChange={update('standing')} className="min-w-40"
              options={[{ value: '', label: 'Any' }, { value: 'good', label: 'Good' }, { value: 'warned', label: 'Warned' }, { value: 'banned', label: 'Booking paused' }]} />
          )}
        </FilterForm>
        {accounts.loading && !accounts.data ? <LoadingState /> : <DataTable fill columns={columns} rows={accounts.data?.items || []} empty={`No ${noun}s found.`} onRowClick={(a) => setDialog({ type: 'detail', account: a })} />}
        <Pagination meta={accounts.data?.meta} noun="accounts" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>

      {dialog?.type === 'form' && <AccountFormModal kind={kind} account={dialog.account} onClose={close} onDone={done} onCreated={accounts.reload} />}
      {dialog?.type === 'detail' && <AccountDetailModal kind={kind} account={dialog.account} onClose={close} onChanged={accounts.reload} />}
      <ConfirmDialog open={dialog?.type === 'confirm'} title={dialog?.title} message={dialog?.message} confirmLabel={dialog?.confirmLabel} variant={dialog?.variant} busy={action.busy} error={action.error} onConfirm={confirm} onClose={close} />
    </AppLayout>
  );
}
