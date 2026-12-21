// Leest de teksten die in het beheer (/beheer/) worden aangepast.
// Ze staan op de server in /inhoud/; zolang daar nog niets staat, gelden de standaardteksten.

import { pad } from './pad';

const STANDAARD = pad('/beheer/standaard');
const BRON = import.meta.env.DEV ? STANDAARD : pad('/inhoud');

export interface Persoon { naam: string; email: string; telefoon: string; }
export interface Bestuurslid extends Persoon { functie: string; }
export interface Mededeling { actief: boolean; tot?: string; html: string; }
export interface Lidmaatschap { intro: string; letop: string; }
export interface Vriendenclub { html: string; }
export interface Contributie { seizoen: string; rijen: { geboortejaar: string; bedrag: string }[]; }

// Het voetbalseizoen begint op 1 juli: in december 2026 is het 2026/2027, in juli 2027 2027/2028
export function huidigSeizoen(nu = new Date()): number {
  return nu.getMonth() >= 6 ? nu.getFullYear() : nu.getFullYear() - 1;
}

// Is de tabel van een vorig seizoen, dan schuiven alle jaartallen in "geboortejaar" evenveel jaren op
// ("2018 – 2020" wordt "2019 – 2021") en wordt het seizoen bijgewerkt. De bedragen blijven staan.
// opgeschoven: hoeveel jaar er is opgeschoven (0 = de tabel was al van dit seizoen).
export function contributieVanNu(c: Contributie, nu = new Date()): Contributie & { opgeschoven: number } {
  const van = Number(/\b(19|20)\d{2}\b/.exec(c.seizoen ?? '')?.[0]);
  const jaren = van ? huidigSeizoen(nu) - van : 0;
  if (jaren <= 0) return { ...c, opgeschoven: 0 };
  return {
    seizoen: `${van + jaren}/${van + jaren + 1}`,
    rijen: c.rijen.map((r) => ({ ...r, geboortejaar: r.geboortejaar.replace(/\b(19|20)\d{2}\b/g, (j) => String(Number(j) + jaren)) })),
    opgeschoven: jaren,
  };
}
export interface Gedragsregel { slug: string; titel: string; html: string; personen: Persoon[]; }

export async function inhoud<T>(sleutel: string): Promise<T> {
  for (const map of [BRON, STANDAARD]) {
    const res = await fetch(`${map}/${sleutel}.json`).catch(() => null);
    if (res?.ok) return res.json();
  }
  throw new Error(`Geen inhoud voor ${sleutel}`);
}

// HTML uit het beheer is op de server al opgeschoond; hier alleen nog escapen voor gewone tekst.
export const esc = (s: unknown) =>
  String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

export const telLink = (nr: string) => `tel:+31${nr.replace(/\D/g, '').replace(/^0/, '')}`;

export const persoonKaart = (p: Persoon, boven = '') => `
  <div class="persoon-kaart">
    ${boven ? `<p class="label">${esc(boven)}</p>` : ''}
    <p class="persoon-naam">${esc(p.naam)}</p>
    ${p.email ? `<a href="mailto:${esc(p.email)}">${esc(p.email)}</a>` : ''}
    ${p.telefoon ? `<a href="${telLink(p.telefoon)}">${esc(p.telefoon)}</a>` : ''}
  </div>`;
