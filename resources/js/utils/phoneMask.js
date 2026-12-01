/**
 * Formats Brazilian phone/celular digits into (XX) XXXXX-XXXX or (XX) XXXX-XXXX.
 */
export function formatPhoneMask(raw = '') {
    const digits = String(raw).replace(/\D/g, '').slice(0, 11);
    if (!digits) return '';
    if (digits.length <= 2) return `(${digits}`;
    if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
    if (digits.length <= 10) {
        return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
    }
    return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7, 11)}`;
}

/**
 * Extracts raw numeric digits from a masked phone string.
 */
export function stripPhoneDigits(raw = '') {
    return String(raw).replace(/\D/g, '');
}
