// fill: on a large screen the card takes the rest of the height of a fit page and its body is a column
// (filters on top, a table that scrolls in the middle, page buttons at the bottom)
const FILL = 'lg:flex lg:min-h-0 lg:flex-1 lg:flex-col lg:[&>div:last-child]:flex lg:[&>div:last-child]:min-h-0 lg:[&>div:last-child]:flex-1 lg:[&>div:last-child]:flex-col';

export default function Card({ title, description, actions, padded = true, fill = false, className = '', children }) {
  return (
    <section className={`overflow-hidden rounded-xl border border-rule bg-paper shadow-[0_1px_0_rgba(16,39,68,0.03)] ${fill ? FILL : ''} ${className}`}>
      {(title || actions) && (
        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
          <div>
            {title && <h2 className="font-display text-[17px] font-semibold tracking-[-0.01em] text-ink">{title}</h2>}
            {description && <p className="text-[13px] text-ink-soft">{description}</p>}
          </div>
          {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </header>
      )}
      <div className={padded ? 'p-5' : ''}>{children}</div>
    </section>
  );
}
