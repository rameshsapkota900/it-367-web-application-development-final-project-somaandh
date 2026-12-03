import { useEffect, useRef } from 'react';

/**
 * Filters that apply by themselves: no Filter button.
 * `apply(values)` is called when the values change. A choice (select, date) applies at once;
 * a text box (`textKeys`) waits `delay` ms after the last key, so the list is not reloaded
 * on every letter. The first render does nothing (the page already loaded its data).
 */
export default function useAutoFilter(values, apply, { textKeys = ['search'], delay = 350 } = {}) {
  const applyRef = useRef(apply);
  applyRef.current = apply;

  const previous = useRef(values);
  const started = useRef(false);
  const signature = JSON.stringify(values);

  useEffect(() => {
    if (!started.current) {
      started.current = true;
      previous.current = values;
      return undefined;
    }

    const changed = Object.keys(values).filter((key) => values[key] !== previous.current[key]);
    previous.current = values;
    if (changed.length === 0) return undefined;

    const onlyTyping = changed.every((key) => textKeys.includes(key));
    const timer = setTimeout(() => applyRef.current(values), onlyTyping ? delay : 0);

    // Another change before the timer fires replaces it (typing, or a choice after typing)
    return () => clearTimeout(timer);
    // `signature` stands for `values`; textKeys and delay are constants for a page
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [signature]);
}
