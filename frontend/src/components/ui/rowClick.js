/** Put on a wrapper around the buttons of a clickable table row, so a button does not also open the row. */
export const stopRowClick = (event) => event.stopPropagation();
