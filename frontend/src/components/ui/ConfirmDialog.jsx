import Modal from './Modal';
import Button from './Button';
import ErrorMessage from './ErrorMessage';

export default function ConfirmDialog({ open, title, message, confirmLabel = 'Confirm', variant = 'primary', busy, error, onConfirm, onClose }) {
  return (
    <Modal open={open} onClose={onClose} title={title}>
      <p className="text-sm leading-relaxed text-ink-soft">{message}</p>
      <ErrorMessage message={error} className="mt-4" />
      <div className="mt-6 flex justify-end gap-2">
        <Button variant="secondary" onClick={onClose}>Go back</Button>
        <Button variant={variant} disabled={busy} onClick={onConfirm}>{busy ? 'Working…' : confirmLabel}</Button>
      </div>
    </Modal>
  );
}
