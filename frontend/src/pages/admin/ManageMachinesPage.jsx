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
import MachineFormModal from '@/components/forms/MachineFormModal';
import QrCodeModal from '@/components/forms/QrCodeModal';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import useAutoFilter from '@/hooks/useAutoFilter';
import * as machineService from '@/services/machine.service';
import { MACHINE_STATUS_TONES, MACHINE_TYPES } from '@/constants/statuses';
import { getApiErrorMessage } from '@/utils/apiError';
import { formatCurrency, humanize } from '@/utils/format';

const EMPTY = { search: '', machine_type: '', sort: 'machine_number' };
const SORTS = [
  { value: 'machine_number', label: 'Number' },
  { value: '-created_at', label: 'Newest first' },
  { value: 'price', label: 'Price, low to high' },
  { value: '-price', label: 'Price, high to low' },
  { value: 'capacity_kg', label: 'Capacity' },
];

export default function ManageMachinesPage() {
  const { values, setValues, update } = useForm(EMPTY);
  const [filters, setFilters] = useState({ ...EMPTY, page: 1 });
  // No Filter button: the list follows the fields (a search waits until you stop typing)
  useAutoFilter(values, (next) => setFilters({ ...next, page: 1 }));
  const [dialog, setDialog] = useState(null); // { type: 'form'|'qr'|'delete', machine }
  const [notice, setNotice] = useState('');
  const machines = useAsyncData(() => machineService.listMachines({ ...filters, search: filters.search || undefined, machine_type: filters.machine_type || undefined }), [filters]);
  const action = useAction();

  const close = () => {
    setDialog(null);
    action.reset();
  };
  const done = (text) => {
    close();
    setNotice(text);
    machines.reload();
  };
  const remove = async () => {
    const { ok } = await action.run(() => machineService.deleteMachine(dialog.machine.id));
    if (ok) done(`${dialog.machine.machine_number} removed. Its upcoming bookings were cancelled.`);
  };

  const columns = [
    { key: 'machine_number', header: 'Machine', render: (m) => <span className="font-semibold">{m.machine_number}</span> },
    { key: 'machine_type', header: 'Type', render: (m) => humanize(m.machine_type) },
    { key: 'capacity_kg', header: 'Capacity', render: (m) => `${m.capacity_kg} kg` },
    { key: 'cycle_minutes', header: 'Cycle', render: (m) => `${m.cycle_minutes} min` },
    { key: 'price', header: 'Price', render: (m) => formatCurrency(m.price) },
    { key: 'status', header: 'Status', render: (m) => <Badge tone={MACHINE_STATUS_TONES[m.status]}>{humanize(m.status)}</Badge> },
    {
      key: 'actions', header: 'Actions', width: '13rem',
      render: (m) => (
        <div className="flex flex-wrap gap-1.5" onClick={stopRowClick}>
          <Button size="sm" variant="ghost" onClick={() => setDialog({ type: 'qr', machine: m })}>QR code</Button>
          <Button size="sm" variant="danger" onClick={() => setDialog({ type: 'delete', machine: m })}>Remove</Button>
        </div>
      ),
    },
  ];

  return (
    <AppLayout fit title="Machines" description="Washers and dryers with their capacity, cycle time, price and check-in code. Click a machine to edit it." actions={<Button onClick={() => setDialog({ type: 'form', machine: null })}>Add machine</Button>}>
      <SuccessMessage message={notice} />
      <ErrorMessage message={machines.error ? getApiErrorMessage(machines.error) : ''} />
      <Card fill padded={false}>
        <FilterForm active={JSON.stringify(values) !== JSON.stringify(EMPTY)} onClear={() => setValues(EMPTY)}>
          <Field label="Search" name="search" placeholder="Machine number" value={values.search} onChange={update('search')} className="min-w-48 flex-1" />
          <SelectField label="Type" name="machine_type" value={values.machine_type} onChange={update('machine_type')} options={[{ value: '', label: 'All types' }, ...MACHINE_TYPES]} className="min-w-36" />
          <SelectField label="Sort by" name="sort" value={values.sort} onChange={update('sort')} options={SORTS} className="min-w-44" />
        </FilterForm>
        {machines.loading && !machines.data ? <LoadingState /> : <DataTable fill columns={columns} rows={machines.data?.items || []} empty="No machines found." onRowClick={(m) => setDialog({ type: 'form', machine: m })} />}
        <Pagination meta={machines.data?.meta} noun="machines" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>

      {dialog?.type === 'form' && <MachineFormModal machine={dialog.machine} onClose={close} onDone={done} />}
      {dialog?.type === 'qr' && <QrCodeModal machine={dialog.machine} onClose={close} />}
      <ConfirmDialog open={dialog?.type === 'delete'} title={`Remove ${dialog?.machine?.machine_number}?`} message="Booking history is kept. Upcoming bookings are cancelled with no strike and the students are told." confirmLabel="Remove machine" variant="danger" busy={action.busy} error={action.error} onConfirm={remove} onClose={close} />
    </AppLayout>
  );
}
