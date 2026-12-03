export const BUTTON_VARIANTS = {
  primary: 'bg-rinse text-white hover:bg-rinse-deep',
  success: 'bg-rinse text-white hover:bg-rinse-deep',
  secondary: 'border border-rule bg-paper text-ink hover:border-ink-soft/50',
  danger: 'border border-danger/30 bg-paper text-danger hover:bg-danger-wash',
  ghost: 'text-ink-soft hover:bg-mist hover:text-ink',
};

export const BUTTON_SIZES = {
  sm: 'px-3 py-1.5 text-[13px]',
  md: 'px-4 py-2.5 text-sm',
  lg: 'px-5 py-3 text-[15px]',
};

export function buttonClasses({ variant = 'primary', size = 'md', className = '' } = {}) {
  return [
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg font-semibold transition-colors',
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rinse disabled:cursor-not-allowed disabled:opacity-50',
    BUTTON_VARIANTS[variant] || BUTTON_VARIANTS.primary,
    BUTTON_SIZES[size] || BUTTON_SIZES.md,
    className,
  ].join(' ');
}
