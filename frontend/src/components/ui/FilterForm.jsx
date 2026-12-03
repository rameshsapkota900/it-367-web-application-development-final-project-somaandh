import { Children } from 'react';
import Button from './Button';

/**
 * Filters apply by themselves (see useAutoFilter), so there is no Filter button.
 * The fields share the width equally; Clear sits at the end of the row and is enabled
 * only while a filter is set (`active`), so the row does not jump around.
 */
export default function FilterForm({ onClear, active = false, children }) {
  const fields = Children.toArray(children).length;

  return (
    <form
      onSubmit={(event) => event.preventDefault()}
      style={{ '--filter-fields': fields }}
      className="grid grid-cols-1 items-end gap-4 border-b border-rule px-5 py-4 sm:grid-cols-2 lg:[grid-template-columns:repeat(var(--filter-fields),minmax(0,1fr))_auto]"
    >
      {children}
      {onClear && (
        <div className="sm:col-span-2 lg:col-span-1">
          <Button variant="ghost" onClick={onClear} disabled={!active}>Clear</Button>
        </div>
      )}
    </form>
  );
}
