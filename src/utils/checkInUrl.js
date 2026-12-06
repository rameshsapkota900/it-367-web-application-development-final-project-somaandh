/** Absolute address encoded in a machine's QR code, from the API's relative check_in_url. */
export function checkInUrl(origin, path) {
  return `${String(origin).replace(/\/$/, '')}/${String(path).replace(/^\//, '')}`;
}
