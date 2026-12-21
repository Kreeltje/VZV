// Alle interne adressen lopen via pad(), zodat de site ook in een submap kan draaien
// (bijvoorbeeld /test/ met `npm run build:test`).
const basis = import.meta.env.BASE_URL.replace(/\/$/, '');

export const pad = (adres: string) => basis + adres;
