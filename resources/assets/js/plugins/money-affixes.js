// Keep Persian currency words physically to the left of a left-to-right number.
// NBSP keeps a visible gap without allowing the unit to wrap away from the amount.
export function moneyAffixes(currency) {
    const symbol = currency.symbol || '';
    if (/تومان|ریال/.test(symbol)) {
        return { prefix: symbol.trim() + '\u00a0\u200e', suffix: '' };
    }
    return {
        prefix: currency.symbol_first ? symbol : '',
        suffix: currency.symbol_first ? '' : symbol,
    };
}
