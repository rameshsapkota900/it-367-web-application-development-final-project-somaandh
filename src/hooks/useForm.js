import { useState } from 'react';

/** Controlled form values; update('name') returns an onChange handler (handles checkboxes). */
export default function useForm(initial) {
  const [values, setValues] = useState(initial);
  const update = (key) => (event) => {
    const { type, checked, value } = event.target;
    setValues((current) => ({ ...current, [key]: type === 'checkbox' ? checked : value }));
  };
  return { values, setValues, update };
}
