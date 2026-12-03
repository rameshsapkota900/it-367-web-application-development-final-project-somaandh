const TONES = {
  gray: 'bg-mist text-ink-soft',
  green: 'bg-rinse-wash text-rinse-deep',
  blue: 'bg-info-wash text-info',
  yellow: 'bg-signal-wash text-signal',
  red: 'bg-danger-wash text-danger',
};

export default function Badge({ tone = 'gray', children }) {
  return (
    <span className={`inline-block whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-semibold ${TONES[tone] || TONES.gray}`}>
      {children}
    </span>
  );
}
