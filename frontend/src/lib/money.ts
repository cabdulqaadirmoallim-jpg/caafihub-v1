import CH from 'virtual:ch-core';

/* Same currency source as the Blade UI: <meta name="ch-currency"> set by Laravel (config caafihub.currency), else USD. */
export function currency(): string {
  return document.querySelector('meta[name="ch-currency"]')?.getAttribute('content') || 'USD';
}
export const money = (cents: number) => CH.money(cents, currency());
