export default function KpiCard({ label, value, hint }) {
  return (
    <div className="rounded-2xl border border-rule bg-paper p-5">
      <p className="text-[13px] text-ink-soft">{label}</p>
      <p className="mt-1 font-display text-3xl font-semibold tabular-nums tracking-tight text-ink">{value ?? 0}</p>
      {hint && <p className="mt-1 text-[13px] text-ink-soft">{hint}</p>}
    </div>
  );
}
