import { useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import SelectField from '@/components/ui/SelectField';
import TextAreaField from '@/components/ui/TextAreaField';
import Pagination from '@/components/ui/Pagination';
import LoadingState from '@/components/ui/LoadingState';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import EmptyState from '@/components/ui/EmptyState';
import ReportIssueModal from '@/components/forms/ReportIssueModal';
import useAsyncData from '@/hooks/useAsyncData';
import useAction from '@/hooks/useAction';
import * as operations from '@/services/operations.service';
import * as machineService from '@/services/machine.service';
import { ISSUE_TONES, SEVERITY_TONES } from '@/constants/statuses';
import { formatDateTime, humanize } from '@/utils/format';
import { getApiErrorMessage } from '@/utils/apiError';

export default function IssuesPage() {
  const [filters, setFilters] = useState({ status: '', page: 1 });
  const [reporting, setReporting] = useState(false);
  const [resolving, setResolving] = useState(null);
  const [note, setNote] = useState('');
  const [notice, setNotice] = useState('');
  const issues = useAsyncData(() => operations.listIssues({ ...filters, status: filters.status || undefined }), [filters]);
  const machines = useAsyncData(() => machineService.listMachines({ per_page: 100 }), []);
  const action = useAction();

  const setStatus = async (issue, status, resolutionNote) => {
    const { ok } = await action.run(() => operations.updateIssue(issue.id, { status, resolution_note: resolutionNote }));
    if (ok) {
      setResolving(null);
      setNote('');
      setNotice(
        status === 'resolved'
          ? 'Issue resolved. The machine is available again.'
          : `Work started. ${issue.machine?.machine_number ?? 'The machine'} is now under maintenance.`,
      );
      issues.reload();
    }
  };

  return (
    <AppLayout title="Machine issues" description="Problems reported on washers and dryers." actions={<Button onClick={() => setReporting(true)}>Report an issue</Button>}>
      <SuccessMessage message={notice} />
      <ErrorMessage message={issues.error ? getApiErrorMessage(issues.error) : ''} />
      <Card padded={false}>
        <div className="border-b border-rule px-5 py-4">
          <SelectField label="Status" name="status" className="max-w-56" value={filters.status} onChange={(e) => setFilters({ status: e.target.value, page: 1 })}
            options={[{ value: '', label: 'All' }, { value: 'open', label: 'Open' }, { value: 'in_progress', label: 'In progress' }, { value: 'resolved', label: 'Resolved' }]} />
        </div>
        {issues.loading && !issues.data && <LoadingState />}
        {issues.data?.items.length === 0 && <EmptyState>No issues here. All machines are behaving.</EmptyState>}
        <ul>
          {issues.data?.items.map((issue) => (
            <li key={issue.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-rule px-5 py-4 last:border-0">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{issue.machine?.machine_number}: {issue.description}</p>
                <p className="text-[13px] text-ink-soft">Reported by {issue.reporter?.name ?? 'unknown'} on {formatDateTime(issue.created_at)}</p>
                {issue.resolution_note && <p className="mt-1 text-[13px] text-ink-soft">Resolution: {issue.resolution_note}</p>}
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={SEVERITY_TONES[issue.severity]}>{humanize(issue.severity)}</Badge>
                <Badge tone={ISSUE_TONES[issue.status]}>{humanize(issue.status)}</Badge>
                {issue.status === 'open' && <Button size="sm" variant="secondary" disabled={action.busy} onClick={() => setStatus(issue, 'in_progress')}>Start work</Button>}
                {issue.status !== 'resolved' && <Button size="sm" onClick={() => setResolving(issue)}>Resolve</Button>}
              </div>
            </li>
          ))}
        </ul>
        <Pagination meta={issues.data?.meta} noun="issues" onChange={(page) => setFilters((f) => ({ ...f, page }))} />
      </Card>

      {reporting && (
        <ReportIssueModal machines={machines.data?.items || []} onClose={() => setReporting(false)} onDone={(text) => { setReporting(false); setNotice(text); issues.reload(); }} />
      )}
      {resolving && (
        <Modal open onClose={() => setResolving(null)} title="Resolve issue" description={`${resolving.machine?.machine_number}: ${resolving.description}`}>
          <form onSubmit={(e) => { e.preventDefault(); setStatus(resolving, 'resolved', note); }} className="space-y-4">
            <ErrorMessage message={action.error} />
            <TextAreaField label="How was it fixed? (optional)" name="resolution_note" value={note} onChange={(e) => setNote(e.target.value)} />
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={() => setResolving(null)}>Cancel</Button>
              <Button type="submit" disabled={action.busy}>Mark resolved</Button>
            </div>
          </form>
        </Modal>
      )}
    </AppLayout>
  );
}
