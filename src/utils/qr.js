/**
 * The machine code from a scanned QR text such as
 * "https://site/check-in?machine=WM-01&token=abc". Only the machine number and
 * token are used (never the address itself), so a foreign link cannot redirect
 * the student anywhere. Returns null when the text is not a check-in code.
 */
export function parseCheckInCode(text) {
  try {
    const url = new URL(String(text).trim(), 'http://local.invalid');
    if (!url.pathname.endsWith('/check-in')) return null;

    const machine = url.searchParams.get('machine');
    const token = url.searchParams.get('token');
    return machine && token ? { machine, token } : null;
  } catch {
    return null;
  }
}
