const initials = (name = '') =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || '?';

/** A round badge with the person's initials. */
export default function Avatar({ name, className = 'h-9 w-9 text-[13px]' }) {
  return (
    <span aria-hidden="true" className={`flex shrink-0 items-center justify-center rounded-full bg-rinse font-semibold tracking-wide text-white ${className}`}>
      {initials(name)}
    </span>
  );
}
