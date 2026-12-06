export default function EmptyState({ title, action, children }) {
  return (
    <div className="px-5 py-10 text-center">
      {title && <p className="font-semibold text-ink">{title}</p>}
      <p className="mx-auto mt-1 max-w-md text-sm text-ink-soft">{children}</p>
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
