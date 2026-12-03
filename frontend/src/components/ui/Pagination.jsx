import Button from './Button';

export default function Pagination({ meta, onChange, noun = 'entries' }) {
  if (!meta || meta.last_page <= 1) return null;

  return (
    <div className="flex items-center justify-between gap-3 border-t border-rule px-5 py-3 text-[13px] text-ink-soft">
      <span>
        Page {meta.current_page} of {meta.last_page} ({meta.total} {noun})
      </span>
      <div className="flex gap-2">
        <Button size="sm" variant="secondary" disabled={meta.current_page <= 1} onClick={() => onChange(meta.current_page - 1)}>
          Previous
        </Button>
        <Button size="sm" variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => onChange(meta.current_page + 1)}>
          Next
        </Button>
      </div>
    </div>
  );
}
