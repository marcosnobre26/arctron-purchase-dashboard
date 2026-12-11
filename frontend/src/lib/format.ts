/**
 * Formats a decimal string as Brazilian currency WITHOUT converting it to a
 * Number (avoids the float precision problem the API deliberately sidesteps).
 */
export function formatMoney(value: string): string {
  const trimmed = value.trim();
  const negative = trimmed.startsWith('-');
  const unsigned = negative ? trimmed.slice(1) : trimmed;

  const dot = unsigned.indexOf('.');
  const integer = dot === -1 ? unsigned : unsigned.slice(0, dot);
  const rawFraction = dot === -1 ? '' : unsigned.slice(dot + 1);

  // Pad (or truncate) the fraction to exactly two digits.
  const fraction = (rawFraction + '00').slice(0, 2);

  // Insert thousands separators (groups of three, right to left).
  let intPart = integer === '' ? '0' : integer;
  const groups: string[] = [];
  while (intPart.length > 3) {
    groups.unshift(intPart.slice(-3));
    intPart = intPart.slice(0, -3);
  }
  groups.unshift(intPart);

  return `${negative ? '-' : ''}R$ ${groups.join('.')},${fraction}`;
}

/**
 * Compares two non-negative decimal strings numerically (no Number involved).
 * Returns a negative number if a < b, zero if equal, positive if a > b.
 */
export function compareAmount(a: string, b: string): number {
  const [aInt, aFrac] = splitAmount(a);
  const [bInt, bFrac] = splitAmount(b);

  const aIntNorm = aInt.replace(/^0+/, '') || '0';
  const bIntNorm = bInt.replace(/^0+/, '') || '0';

  if (aIntNorm.length !== bIntNorm.length) {
    return aIntNorm.length - bIntNorm.length;
  }
  if (aIntNorm !== bIntNorm) {
    return aIntNorm < bIntNorm ? -1 : 1;
  }

  if (aFrac !== bFrac) {
    return aFrac < bFrac ? -1 : 1;
  }
  return 0;
}

/**
 * Formats an ISO-8601 timestamp as pt-BR date/time (e.g. "10/12/2026 14:00").
 */
export function formatDate(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return iso;
  }
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

/**
 * Formats an integer count with pt-BR thousands separators.
 */
export function formatCount(value: number): string {
  return new Intl.NumberFormat('pt-BR').format(value);
}

/**
 * Splits a non-negative decimal string into [integer, fraction] with the
 * fraction padded to exactly two digits.
 */
function splitAmount(value: string): [string, string] {
  const trimmed = value.trim();
  const dot = trimmed.indexOf('.');
  const integer = dot === -1 ? trimmed : trimmed.slice(0, dot);
  const rawFraction = dot === -1 ? '' : trimmed.slice(dot + 1);
  return [integer, (rawFraction + '00').slice(0, 2)];
}
