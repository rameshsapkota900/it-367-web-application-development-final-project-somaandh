import { useId, useState } from 'react';
import AppLayout from '@/components/layout/AppLayout';
import Card from '@/components/ui/Card';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import ConfirmDialog from '@/components/ui/ConfirmDialog';
import ErrorMessage from '@/components/ui/ErrorMessage';
import SuccessMessage from '@/components/ui/SuccessMessage';
import PasswordField from '@/components/auth/PasswordField';
import { firstError } from '@/components/ui/fieldStyles';
import { useAuth } from '@/hooks/useAuth';
import useAction from '@/hooks/useAction';
import useForm from '@/hooks/useForm';
import { formatDate, humanize } from '@/utils/format';

const EMPTY = { currentPassword: '', password: '', passwordConfirmation: '' };

const initials = (name = '') =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || '?';

/** What a new password needs, checked as the person types. */
const passwordRules = ({ currentPassword, password, passwordConfirmation }) => [
  { label: '8+ characters', ok: password.length >= 8 },
  { label: 'Letter and number', ok: /[A-Za-z]/.test(password) && /\d/.test(password) },
  { label: 'Not the current one', ok: password !== '' && password !== currentPassword },
  { label: 'Both match', ok: password !== '' && password === passwordConfirmation },
];

function Rule({ ok, children }) {
  return (
    <li className={`flex items-center gap-2 whitespace-nowrap rounded-full px-3 py-1.5 text-[13px] transition-colors ${ok ? 'bg-rinse-wash font-medium text-rinse-deep' : 'bg-mist text-ink-soft'}`}>
      <svg viewBox="0 0 20 20" fill="none" aria-hidden="true" className="h-4 w-4 shrink-0">
        <circle cx="10" cy="10" r="8.5" stroke="currentColor" strokeWidth="1.5" opacity={ok ? 1 : 0.4} fill={ok ? 'currentColor' : 'none'} fillOpacity={ok ? 0.15 : 0} />
        {ok && <path d="M6.5 10.2l2.4 2.4 4.6-4.8" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />}
      </svg>
      <span className="sr-only">{ok ? 'Done: ' : 'Not yet: '}</span>
      {children}
    </li>
  );
}

const ICONS = {
  mail: (
    <>
      <rect x="3" y="5" width="18" height="14" rx="2" />
      <path d="M3.5 6.5l8.5 6.5 8.5-6.5" strokeLinejoin="round" />
    </>
  ),
  calendar: (
    <>
      <rect x="4" y="5" width="16" height="15" rx="2" />
      <path d="M4 10h16M8 3v4M16 3v4" strokeLinecap="round" />
    </>
  ),
  id: (
    <>
      <rect x="3" y="5" width="18" height="14" rx="2" />
      <circle cx="9" cy="11" r="2" />
      <path d="M6 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14.5 10h4M14.5 13.5h3" strokeLinecap="round" />
    </>
  ),
  room: (
    <>
      <path d="M4 11l8-6.5 8 6.5" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M6 10v9h12v-9M10 19v-5h4v5" strokeLinejoin="round" />
    </>
  ),
  phone: (
    <path d="M6.5 4h3l1.5 4-2 1.3a10 10 0 005.7 5.7L16 13l4 1.5v3a2 2 0 01-2.2 2A15 15 0 014.5 6.2 2 2 0 016.5 4z" strokeLinejoin="round" />
  ),
};

function Detail({ icon, label, children }) {
  return (
    <li className="flex items-center gap-4 px-6 py-2 text-[15px] text-ink">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true" className="h-5 w-5 shrink-0 text-ink-soft">
        {ICONS[icon]}
      </svg>
      <span className="min-w-0 break-all">
        {label && <span className="mr-2 text-ink-soft">{label}</span>}
        {children || <span className="text-ink-soft">{label ? 'not added' : 'Not added'}</span>}
      </span>
    </li>
  );
}

/** One detail per row: the label on the left, the input on the right. */
function DetailInput({ label, name, error, ...props }) {
  const id = `${name}-${useId()}`;
  const message = firstError(error);

  return (
    <div>
      <div className="flex items-center gap-3">
        <label htmlFor={id} className="w-[92px] shrink-0 text-[13px] font-semibold text-ink">{label}</label>
        <input
          id={id}
          name={name}
          aria-invalid={Boolean(message)}
          className={`min-w-0 flex-1 rounded-[10px] border bg-paper px-3 py-2 text-sm text-ink focus:border-rinse focus:outline-none focus:ring-2 focus:ring-rinse/25 ${message ? 'border-danger' : 'border-rule'}`}
          {...props}
        />
      </div>
      {message && <p role="alert" className="mt-1 pl-[104px] text-[13px] text-danger">{message}</p>}
    </div>
  );
}

/**
 * Who you are on the left (a student also adds their student ID, room and phone number here);
 * your password and your devices on the right. All visible at once: the page is exactly one screen
 * tall (fit) on a large screen; on a phone the cards stack.
 */
export default function AccountPage() {
  const { user, changePassword, updateProfile, logoutEverywhere } = useAuth();
  const { values, setValues, update } = useForm(EMPTY);
  const password = useAction();
  const profile = useAction();
  const sessions = useAction();
  const [confirmingSignOut, setConfirmingSignOut] = useState(false);
  const isStudent = user.role === 'student';
  const [editing, setEditing] = useState(false);
  const { values: details, setValues: setDetails, update: updateDetails } = useForm({
    student_id: user.student_id ?? '',
    dorm_room: user.dorm_room ?? '',
    phone: user.phone ?? '',
  });

  const rules = passwordRules(values);
  const canSave = values.currentPassword !== '' && rules.every((rule) => rule.ok);

  const detailsMissing = isStudent && (!user.student_id || !user.dorm_room || !user.phone);
  const detailsChanged = details.student_id.trim() !== (user.student_id ?? '') || details.dorm_room.trim() !== (user.dorm_room ?? '') || details.phone.trim() !== (user.phone ?? '');
  const canSaveDetails = details.student_id.trim() !== '' && details.dorm_room.trim() !== '' && details.phone.trim() !== '' && detailsChanged;

  let subtitle = null;
  if (isStudent && user.student_id) subtitle = `Student ID ${user.student_id}`;
  else if (user.employee_id) subtitle = `Employee ID ${user.employee_id}`;

  const submit = async (event) => {
    event.preventDefault();
    if (!canSave) return;
    const { ok } = await password.run(() => changePassword(values), 'Password changed. Your other devices have been signed out.');
    if (ok) setValues(EMPTY);
  };

  const startEditing = () => {
    profile.reset();
    setDetails({ student_id: user.student_id ?? '', dorm_room: user.dorm_room ?? '', phone: user.phone ?? '' });
    setEditing(true);
  };

  const cancelEditing = () => {
    profile.reset();
    setEditing(false);
  };

  const saveDetails = async (event) => {
    event.preventDefault();
    if (!canSaveDetails) return;
    const { ok } = await profile.run(() => updateProfile(details), 'Saved.');
    if (ok) setEditing(false);
  };

  const signOutEverywhere = async () => {
    const { ok } = await sessions.run(logoutEverywhere);
    if (ok) setConfirmingSignOut(false);
  };

  return (
    <AppLayout fit title="Account">
      {user.must_change_password && (
        <p role="alert" className="shrink-0 rounded-xl bg-signal-wash px-5 py-3 text-sm font-semibold text-signal">
          You are using a temporary password. Choose your own password to continue.
        </p>
      )}

      <div className="grid gap-6 lg:min-h-0 lg:flex-1 lg:grid-cols-[minmax(320px,0.95fr)_minmax(0,2fr)] lg:grid-rows-1">
        {/* Who you are */}
        <section className="flex flex-col overflow-hidden rounded-xl border border-rule bg-paper shadow-[0_1px_0_rgba(16,39,68,0.03)] lg:min-h-0 lg:overflow-y-auto">
          <div className="h-14 shrink-0 bg-rinse" aria-hidden="true" />
          <div className="flex flex-col items-center px-6 text-center">
            <span aria-hidden="true" className="-mt-9 flex h-[72px] w-[72px] items-center justify-center rounded-full bg-mist font-display text-2xl font-semibold text-rinse ring-4 ring-paper">
              {initials(user.name)}
            </span>
            <h2 className="mt-2.5 break-words font-display text-xl font-semibold tracking-[-0.015em] text-ink">{user.name}</h2>
            {subtitle && <p className="mt-0.5 text-sm text-ink-soft">{subtitle}</p>}
            <div className="mt-2.5 flex flex-wrap items-center justify-center gap-1.5">
              <Badge tone="blue">{humanize(user.role)}</Badge>
              <Badge tone="green">Active</Badge>
              {user.is_banned && <Badge tone="red">Booking paused</Badge>}
            </div>
          </div>
          <ul className="mt-3 divide-y divide-rule border-t border-rule">
            <Detail icon="mail">{user.email}</Detail>
            {isStudent && !editing && (
              <>
                <Detail icon="id" label="Student ID">{user.student_id}</Detail>
                <Detail icon="room" label="Room">{user.dorm_room}</Detail>
                <Detail icon="phone" label="Phone">{user.phone}</Detail>
              </>
            )}
            <Detail icon="calendar">{user.created_at ? `Member since ${formatDate(user.created_at)}` : null}</Detail>
          </ul>

          {isStudent ? (
            editing ? (
              <form onSubmit={saveDetails} noValidate className="mt-auto border-t border-rule px-6 py-3.5">
                <h3 className="text-sm font-semibold text-ink">Your student details</h3>
                <p className="mt-0.5 text-[13px] text-ink-soft">The office uses these to find you.</p>
                <ErrorMessage message={Object.keys(profile.fieldErrors).length ? '' : profile.error} />
                <div className="mt-2.5 space-y-2">
                  <DetailInput label="Student ID" name="student_id" autoComplete="off" maxLength={30} value={details.student_id} onChange={updateDetails('student_id')} error={profile.fieldErrors.student_id} required autoFocus />
                  <DetailInput label="Room number" name="dorm_room" autoComplete="off" maxLength={50} value={details.dorm_room} onChange={updateDetails('dorm_room')} error={profile.fieldErrors.dorm_room} required />
                  <DetailInput label="Phone number" name="phone" type="tel" autoComplete="tel" maxLength={30} value={details.phone} onChange={updateDetails('phone')} error={profile.fieldErrors.phone} required />
                </div>
                <div className="mt-2.5 grid grid-cols-2 gap-2">
                  <Button type="button" variant="secondary" onClick={cancelEditing} disabled={profile.busy}>Cancel</Button>
                  <Button type="submit" disabled={profile.busy || !canSaveDetails}>
                    {profile.busy ? 'Saving…' : 'Save'}
                  </Button>
                </div>
              </form>
            ) : (
              <div className="mt-auto border-t border-rule px-6 py-3.5">
                {(profile.notice || detailsMissing) && (
                  <p role="status" className={`mb-2 text-[13px] font-medium ${profile.notice ? 'text-rinse' : 'text-signal'}`}>
                    {profile.notice || 'Add your student ID, room and phone.'}
                  </p>
                )}
                <Button variant="secondary" className="w-full" onClick={startEditing}>
                  {detailsMissing ? 'Add details' : 'Edit details'}
                </Button>
              </div>
            )
          ) : (
            <p className="mt-auto border-t border-rule bg-mist px-6 py-3 text-[13px] italic text-ink-soft">Ask the office to correct anything wrong.</p>
          )}
        </section>

        <div className="flex min-w-0 flex-col gap-4 lg:min-h-0 lg:overflow-y-auto">
          {/* Your password */}
          <Card title="Password" description="Changing it signs out your other devices." className="shrink-0" padded={false}>
            <form onSubmit={submit} noValidate className="p-4">
              <ErrorMessage message={password.error} />
              <SuccessMessage message={password.notice} className="mb-3" />

              <div className="grid gap-x-8 gap-y-4 md:grid-cols-2">
                <div className="space-y-2.5">
                  <PasswordField
                    label={user.must_change_password ? 'Temporary password' : 'Current password'}
                    name="current_password"
                    autoComplete="current-password"
                    value={values.currentPassword}
                    onChange={update('currentPassword')}
                    error={password.fieldErrors.current_password}
                    required
                  />
                  <PasswordField
                    label="New password"
                    name="password"
                    autoComplete="new-password"
                    value={values.password}
                    onChange={update('password')}
                    error={password.fieldErrors.password}
                    required
                  />
                  <PasswordField
                    label="Confirm new password"
                    name="password_confirmation"
                    autoComplete="new-password"
                    value={values.passwordConfirmation}
                    onChange={update('passwordConfirmation')}
                    required
                  />
                </div>

                <div className="flex flex-col justify-between gap-4">
                  <ul aria-label="Password requirements" className="flex flex-col items-start gap-2">
                    {rules.map((rule) => (
                      <Rule key={rule.label} ok={rule.ok}>{rule.label}</Rule>
                    ))}
                  </ul>
                  <Button type="submit" className="w-full" disabled={password.busy || !canSave}>
                    {password.busy ? 'Saving…' : 'Change password'}
                  </Button>
                </div>
              </div>
            </form>
          </Card>

          {/* Your devices */}
          <Card title="Devices" className="shrink-0" padded={false}>
            <div className="space-y-3 p-4">
              <div className="flex items-center justify-between gap-3 rounded-lg border border-rinse/15 bg-rinse-wash/60 px-4 py-3">
                <div className="flex min-w-0 items-center gap-3">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" aria-hidden="true" className="h-5 w-5 shrink-0 text-rinse">
                    <rect x="3" y="4" width="18" height="12" rx="2" />
                    <path d="M8 20h8M12 16v4" strokeLinecap="round" />
                  </svg>
                  <p className="min-w-0 text-sm text-ink-soft"><span className="font-semibold text-ink">This device.</span> You are signed in here now.</p>
                </div>
                <Badge tone="green">Current session</Badge>
              </div>

              <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-md text-sm leading-relaxed text-ink-soft">
                  On a shared computer, or lost a phone? End every session at once. You will sign in again on each device, including this one.
                </p>
                <Button variant="danger" className="w-full sm:w-auto" onClick={() => setConfirmingSignOut(true)}>Sign out on all devices</Button>
              </div>
            </div>
          </Card>
        </div>
      </div>

      <ConfirmDialog
        open={confirmingSignOut}
        title="Sign out on all devices?"
        message="Every device that is signed in to your account, including this one, will be signed out."
        confirmLabel="Sign out everywhere"
        variant="danger"
        busy={sessions.busy}
        error={sessions.error}
        onConfirm={signOutEverywhere}
        onClose={() => { setConfirmingSignOut(false); sessions.reset(); }}
      />
    </AppLayout>
  );
}
