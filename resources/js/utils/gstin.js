export const GSTIN_PATTERN = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/;

export function normalizeGstin(value) {
    return String(value || '').trim().toUpperCase();
}

/**
 * Returns an error message when invalid for the given GST registration state, else null.
 */
export function validatePartyGstin(gstNumber, isGstRegistered) {
    const gstin = normalizeGstin(gstNumber);

    if (!isGstRegistered) {
        if (!gstin) {
            return null;
        }
        if (gstin.length !== 15 || !GSTIN_PATTERN.test(gstin)) {
            return 'Enter a valid 15-character GSTIN, or leave it blank for unregistered parties.';
        }
        return null;
    }

    if (!gstin) {
        return 'GSTIN is required when GST Registered is checked.';
    }
    if (gstin.length !== 15 || !GSTIN_PATTERN.test(gstin)) {
        return 'Enter a valid 15-character GSTIN (e.g. 22AAAAA0000A1Z5).';
    }

    return null;
}
