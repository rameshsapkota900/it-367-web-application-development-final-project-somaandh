import { useLayoutEffect, useRef, useState } from 'react';
import EmptyState from './EmptyState';

// A column never gets narrower than this; below it the table scrolls sideways instead of squeezing
const MIN_COLUMN_PX = 170;

// With more rows than this the table stops growing: the page around it stays where it is
// and only the rows scroll (the header row stays visible)
const MAX_VISIBLE_ROWS = 9;

/**
 * columns: [{ key, header, render?(row), className?, width? }]
 * Every column gets the same share of the full width, except a column with a `width` (for example
 * a row of buttons), which keeps that width while the others share the rest equally.
 * onRowClick(row): the whole row opens something (Enter and Space work too). Buttons inside
 * a row should stop their click from reaching the row (see rowClick.js).
 * More than 9 rows: the table is as tall as 9 rows and the rows scroll under a fixed header.
 * fill: inside a fit page (Card fill) on a large screen the table takes all the space between the
 * filters and the page buttons instead, and scrolls inside it however many rows there are.
 */
export default function DataTable({ columns, rows, empty = 'Nothing to show yet.', rowKey = 'id', onRowClick, fill = false }) {
  const scroller = useRef(null);
  const [maxHeight, setMaxHeight] = useState(null);
  const scrolls = rows.length > MAX_VISIBLE_ROWS;

  // Height of the header plus the first nine rows, as they are really drawn (rows can differ in height)
  useLayoutEffect(() => {
    const element = scroller.current;
    if (!scrolls || !element) {
      setMaxHeight(null);
      return undefined;
    }

    const measure = () => {
      const head = element.querySelector('thead');
      const body = element.querySelectorAll('tbody tr');
      if (!head || body.length <= MAX_VISIBLE_ROWS) return;
      const first = body[0];
      const last = body[MAX_VISIBLE_ROWS - 1];
      setMaxHeight(head.offsetHeight + (last.offsetTop + last.offsetHeight - first.offsetTop));
    };

    measure();
    window.addEventListener('resize', measure);
    return () => window.removeEventListener('resize', measure);
  }, [scrolls, rows, columns.length]);

  if (!rows.length) return <EmptyState>{empty}</EmptyState>;

  return (
    <div
      ref={scroller}
      className={`overflow-auto ${fill ? 'lg:min-h-0 lg:flex-1 lg:!max-h-none' : ''}`}
      style={scrolls && maxHeight ? { maxHeight } : undefined} tabIndex={scrolls || fill ? 0 : undefined}
      role={scrolls || fill ? 'region' : undefined}
      aria-label={scrolls || fill ? 'Table, scrolls' : undefined}
    >
      <table className="w-full table-fixed text-left text-sm" style={{ minWidth: columns.length * MIN_COLUMN_PX }}>
        <colgroup>
          {columns.map((column) => (
            <col key={column.key} style={column.width ? { width: column.width } : undefined} />
          ))}
        </colgroup>
        <thead>
          <tr>
            {columns.map((column) => (
              <th
                key={column.key}
                scope="col"
                className={`sticky top-0 z-10 bg-mist px-5 py-3 text-[13px] font-semibold text-ink-soft shadow-[inset_0_-1px_0_var(--color-rule)] ${column.className || ''}`}
              >
                {column.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr
              key={row[rowKey]}
              className={`border-b border-rule last:border-0 ${onRowClick ? 'cursor-pointer transition-colors hover:bg-mist/70 focus-visible:bg-mist/70 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-rinse' : ''}`}
              {...(onRowClick && {
                tabIndex: 0,
                onClick: () => onRowClick(row),
                onKeyDown: (event) => {
                  // Only when the row itself has focus, not a button inside it
                  if (event.target === event.currentTarget && (event.key === 'Enter' || event.key === ' ')) {
                    event.preventDefault();
                    onRowClick(row);
                  }
                },
              })}
            >
              {columns.map((column) => (
                <td key={column.key} className={`break-words px-5 py-3.5 align-top text-ink ${column.className || ''}`}>
                  {column.render ? column.render(row) : (row[column.key] ?? '—')}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
