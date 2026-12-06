export const inputClasses = (error) =>
  [
    'w-full rounded-[10px] border bg-paper px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-soft/60',
    'focus:border-rinse focus:outline-none focus:ring-2 focus:ring-rinse/25 disabled:bg-mist disabled:text-ink-soft',
    error ? 'border-danger' : 'border-rule',
  ].join(' ');

export const firstError = (error) => (Array.isArray(error) ? error[0] : error);
