export default function LoadingState({ label = 'Loading…', fullScreen = false }) {
  return (
    <div role="status" className={`flex items-center justify-center gap-3 text-sm text-ink-soft ${fullScreen ? 'min-h-screen' : 'py-10'}`}>
      <span className="h-4 w-4 animate-spin rounded-full border-2 border-rule border-t-rinse" aria-hidden="true" />
      {label}
    </div>
  );
}
