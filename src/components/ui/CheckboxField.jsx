export default function CheckboxField({ label, hint, name, className = '', ...props }) {
  return (
    <label className={`flex cursor-pointer items-start gap-3 ${className}`}>
      <input type="checkbox" name={name} className="mt-0.5 h-4 w-4 accent-rinse" {...props} />
      <span>
        <span className="block text-sm font-semibold text-ink">{label}</span>
        {hint && <span className="block text-[13px] text-ink-soft">{hint}</span>}
      </span>
    </label>
  );
}
