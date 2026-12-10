const DECIMAL_MONEY_PATTERN = /^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/;
const QUANTITY_PATTERN = /^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/;

const decimalToScaledInteger = (value, scale, pattern) => {
    const normalized = String(value ?? '').trim();
    if (!pattern.test(normalized)) return null;

    const [whole, fraction = ''] = normalized.split('.');
    return (BigInt(whole) * scale) + BigInt((fraction + '0'.repeat(String(scale).length - 1)).slice(0, String(scale).length - 1) || '0');
};

export const calculateSaleProductTotalCents = (items = []) => items.reduce((total, item) => {
    const priceCents = decimalToScaledInteger(item.price, 100n, DECIMAL_MONEY_PATTERN);
    const quantityMilli = decimalToScaledInteger(item.quantity, 1000n, QUANTITY_PATTERN);

    if (priceCents === null || quantityMilli === null || priceCents <= 0n || quantityMilli <= 0n) {
        return total;
    }

    return total + ((priceCents * quantityMilli + 500n) / 1000n);
}, 0n);
