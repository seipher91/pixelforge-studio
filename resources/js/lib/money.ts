// Amounts arrive from the server as picodollar strings (1 USD = 10^12 pico).
// BigInt keeps them exact; we only round when turning them into text.

const PICO_DECIMALS = 12;

export type Pico = string | number | bigint;

/**
 * "$0.467344": rounded half-up to `decimals` places, for display.
 */
export function formatUsd(pico: Pico, decimals = 6): string {
    let value = BigInt(pico);
    const negative = value < 0n;

    if (negative) {
        value = -value;
    }

    const unit = 10n ** BigInt(PICO_DECIMALS - decimals);
    const rounded = (value + unit / 2n) / unit;
    const scale = 10n ** BigInt(decimals);
    const fraction = (rounded % scale).toString().padStart(decimals, '0');

    return `${negative ? '-' : ''}$${rounded / scale}.${fraction}`;
}

/**
 * "0.467343750 USD": the exact amount, at least to the nanodollar, for tooltips.
 */
export function exactUsd(pico: Pico): string {
    let value = BigInt(pico);
    const negative = value < 0n;

    if (negative) {
        value = -value;
    }

    const scale = 10n ** BigInt(PICO_DECIMALS);
    const fraction = (value % scale)
        .toString()
        .padStart(PICO_DECIMALS, '0')
        .replace(/0{1,3}$/, '');

    return `${negative ? '-' : ''}${value / scale}.${fraction} USD`;
}

/**
 * Parse an exact decimal USD string ("12.50") into picodollars.
 */
export function usdToPico(usd: string): bigint {
    const [whole, fraction = ''] = usd.split('.');

    return (
        BigInt(whole) * 10n ** BigInt(PICO_DECIMALS) +
        BigInt(fraction.padEnd(PICO_DECIMALS, '0'))
    );
}
