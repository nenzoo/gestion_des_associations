export const CURRENCY_CODE = 'MAD';
export const CURRENCY_SYMBOL = 'DH';

/**
 * Formate un entier en centimes en dirham marocain (DH) par traitement exact
 * sans aucun calcul flottant.
 *
 * Conventions marocaines : séparateur de milliers par espace, virgule décimale,
 * symbole « DH » en suffixe (ex. « 1 840,00 DH », « +600,00 DH », « −472,00 DH »).
 */
export function formatCentsToMad(
  centsInput,
  { withSign = false, sign = null, omitZeroCents = false } = {}
) {
  const safeCents = Number.isSafeInteger(centsInput) ? centsInput : 0;
  const isNegative = safeCents < 0;
  const absCents = Math.abs(safeCents);
  const units = Math.trunc(absCents / 100);
  const remainder = absCents % 100;

  const groupedUnits = String(units).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const formattedNumber =
    omitZeroCents && remainder === 0
      ? groupedUnits
      : `${groupedUnits},${String(remainder).padStart(2, '0')}`;

  if (withSign && (sign === '+' || sign === '-')) {
    const prefix = sign === '+' ? '+' : '−';
    return `${prefix}${formattedNumber} ${CURRENCY_SYMBOL}`;
  }

  if (isNegative) {
    return `−${formattedNumber} ${CURRENCY_SYMBOL}`;
  }

  return `${formattedNumber} ${CURRENCY_SYMBOL}`;
}

/**
 * Formate une chaîne décimale issue de l'API (ex. "0.00", "15.00", "12.50")
 * en dirham marocain (DH) sans conversion ni calcul flottant.
 */
export function formatDecimalToMad(
  rawDecimal,
  { omitZeroCents = true, freeLabel = 'Gratuit' } = {}
) {
  const cleaned = String(rawDecimal ?? '0.00')
    .trim()
    .replace(/[\u00A0\u202F\s]/g, '')
    .replace(',', '.');

  const isNegative = cleaned.startsWith('-');
  const unsigned = isNegative ? cleaned.slice(1) : cleaned;
  const [rawInt = '0', rawDec = '00'] = unsigned.split('.');

  const normalizedInt = rawInt.replace(/^0+(?=\d)/, '') || '0';
  const normalizedDec = rawDec.slice(0, 2).padEnd(2, '0');

  if (
    freeLabel !== null &&
    normalizedInt === '0' &&
    normalizedDec === '00' &&
    !isNegative
  ) {
    return freeLabel;
  }

  const groupedUnits = normalizedInt.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const formattedNumber =
    omitZeroCents && normalizedDec === '00'
      ? groupedUnits
      : `${groupedUnits},${normalizedDec}`;

  return `${isNegative ? '−' : ''}${formattedNumber} ${CURRENCY_SYMBOL}`;
}
