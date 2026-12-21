// Alle Sportlink-gegevens komen uit de JSON-cache die voetbal.nl/update_teams_cache.php
// (via cron) op de server bijhoudt. Dit is het enige bestand dat weet waar die cache
// staat en hoe de velden heten.

import { pad } from './pad';

const BRON = pad(import.meta.env.DEV ? '/cache-voorbeeld' : '/voetbal.nl/cache');
const FOTO = pad('/voetbal.nl/teamfoto');

export const CATEGORIEEN = ['Senioren', 'Junioren', 'Pupillen', 'Zaalvoetbal'] as const;
export type Categorie = (typeof CATEGORIEEN)[number];

export interface Team {
  slug: string; naam: string; categorie: Categorie; teamcode: number; poulecode: number; klasse: string; alleenZaal?: boolean;
  zaalvoetbal?: string; // zaalvoetbalteam van ZVV VZV (SZVV): de competitie, bijv. "2e klasse"
}
export interface Wedstrijd {
  code: number; datum: Date; tijd: string; thuis: string; uit: string; thuiswedstrijd: boolean;
  accommodatie?: string; plaats?: string; veld?: string; kleedkamer?: string; verzameltijd?: string; eigen?: boolean;
  thuisLogo?: string; uitLogo?: string;
  zaal?: boolean; // zaalcompetitie van de jeugd of zaalvoetbal (SZVV)
  zaalvoetbal?: boolean; // zaalvoetbal (senioren/junioren): thuis/uit zoals SZVV het indeelt
  thuishal?: boolean; // zaal: in onze eigen sporthal ('t Zijveld): geen routeknop
  adres?: string; // zaalvoetbal: adres van de sporthal (van szvv.nl)
  concept?: boolean; // zaalvoetbal: SZVV heeft de datum nog niet definitief vastgesteld
  tijden?: string[]; // zaal: aanvangstijden van het koppel (twee wedstrijden tegen dezelfde tegenstander)
}

// Zaal: "2e wedstrijd 17:00" (leeg als er maar één wedstrijd is)
export const tweedeWedstrijd = (w: Wedstrijd) =>
  w.tijden && w.tijden.length > 1 ? `${w.tijden.length > 2 ? 'Ook' : '2e wedstrijd'} ${w.tijden.slice(1).join(' en ')}` : '';
// Alle aanvangstijden: "16:00 en 17:00"
export const alleTijden = (w: Wedstrijd) => (w.tijden ?? [w.tijd]).join(' en ');
export interface Uitslag {
  datum: Date; thuis: string; uit: string; uitslag: string; eigen: boolean; zaal?: boolean;
  tijd?: string; hal?: string; plaats?: string; // zaal: voor de kaart per speeldag en sporthal
}

// Weergavehulpjes die rekening houden met zaalwedstrijden
// Thuis of uit, ook in de zaal (onze eigen sporthal is thuis); "zaal" staat er als apart labeltje achter
// Zaal (jeugd én zaalvoetbal): alleen thuis in onze eigen sporthal 't Zijveld
export const waar = (w: Wedstrijd) => ((w.zaal ? w.thuishal : w.thuiswedstrijd) ? 'Thuis' : 'Uit');
export const ZAAL_LABEL = '<span class="zaal-label">Zaal</span>';
// Zaalvoetbal: nog niet definitief (SZVV zet de wedstrijd schuin, vet = definitief)
export const VOORBEHOUD_LABEL = '<span class="voorbehoud-label" title="De SZVV heeft datum, tijd en sporthal nog niet definitief vastgesteld">Onder voorbehoud</span>';
export const voorbehoud = (w: Wedstrijd) => (w.concept ? VOORBEHOUD_LABEL : '');
export const tegenstander = (w: Wedstrijd) => (w.thuiswedstrijd ? w.uit : w.thuis);
// Niet bij ons thuis (sportpark of eigen sporthal): dan een routeknop en de plaatsnaam erbij
export const elders = (w: Wedstrijd) => (w.zaal ? !w.thuishal : !w.thuiswedstrijd);

// Onze eigen sporthal: zaalwedstrijden daar zijn thuiswedstrijden
const THUISHAL = /zijveld/i;
export interface Standregel { positie: number; team: string; gespeeld: number; gewonnen: number; gelijk: number; verloren: number; punten: number; voor: number; tegen: number; eigen: boolean; }
export interface TeamDetail extends Team { foto: string; fotoOrigineel: string; programma: Wedstrijd[]; uitslagen: Uitslag[]; stand: Standregel[]; zaalStand: Standregel[]; zaalPoule: string; }

const isVzv = (naam: string) => /^VZV\b/i.test(naam);

// KNVB-indeling: t/m Onder 12 pupillen, Onder 13 t/m 19 junioren, de rest senioren.
function categorie(leeftijdscategorie: string): Categorie {
  const leeftijd = Number(/Onder (\d+)/i.exec(leeftijdscategorie ?? '')?.[1]);
  if (!leeftijd) return 'Senioren';
  return leeftijd <= 12 ? 'Pupillen' : 'Junioren';
}

// Sportlink geeft "2026-10-31T09:00:00+0100"; Safari wil "+01:00".
const datum = (s: string) => new Date(s.replace(/([+-]\d\d)(\d\d)$/, '$1:$2'));

async function haal<T>(bestand: string): Promise<T> {
  const res = await fetch(`${BRON}/${bestand}`);
  if (!res.ok) throw new Error(`${bestand}: ${res.status}`);
  return res.json();
}

// Correctielijst voor sportparken waarvan het adres in Sportlink niet klopt (naam => juist adres),
// en de coördinaten van de sportparken van komende uitwedstrijden (wedstrijdcode => "breedte,lengte",
// gemaakt door update_teams_cache.php). Worden geladen vóór de wedstrijden, zodat de routeknoppen ze hebben.
let correcties: Record<string, string> = {};
let punten: Record<string, string> = {};
let correctiesKlaar: Promise<void> | null = null;
const laadJson = (url: string) => fetch(url).then((r) => (r.ok ? r.json() : {})).catch(() => ({}));
const laadCorrecties = () =>
  (correctiesKlaar ??= Promise.all([laadJson(pad('/voetbal.nl/sportparken.json')), laadJson(`${BRON}/routes.json`)])
    .then(([c, p]) => { correcties = c; punten = p; }));

// Exacte plek van het sportpark ("52.71,4.83"), als die bekend is
export const routePunt = (w: Wedstrijd): string | null => punten[w.code] ?? null;

// Bestemming als de coördinaten (nog) niet bekend zijn: het gecorrigeerde adres, anders sportpark + plaats
export const routeAdres = (w: Wedstrijd) =>
  w.adres || (w.accommodatie && correcties[w.accommodatie]) || [w.accommodatie, w.plaats].filter(Boolean).join(', ') || null;

// "OUDKARSPEL" → "Oudkarspel", "SINT MAARTEN" → "Sint Maarten"
const plaatsnaam = (s?: string) => (s ? s.toLowerCase().replace(/(^|[\s-])\S/g, (l) => l.toUpperCase()) : undefined);

// Clublogo's worden door update_teams_cache.php opgeslagen als /voetbal.nl/logos/<clubcode>.png
const LOGO = pad('/voetbal.nl/logos');
const logo = (code?: string) => (code && /^[A-Z0-9]+$/i.test(code) ? `${LOGO}/${code}.png` : undefined);

const naarWedstrijd = (r: any, eigenTeam?: string): Wedstrijd => {
  const thuiswedstrijd = eigenTeam ? r.thuisteam === eigenTeam : isVzv(r.thuisteam);
  return {
    code: Number(r.wedstrijdcode),
    datum: datum(r.wedstrijddatum),
    tijd: r.aanvangstijd,
    thuis: r.thuisteam,
    uit: r.uitteam,
    thuiswedstrijd,
    accommodatie: r.accommodatie || undefined,
    plaats: plaatsnaam(r.plaats),
    adres: r.adres || undefined, // zaal: volledig adres van de sporthal (lijst van SZVV)
    veld: r.veld || undefined,
    // De kleedkamer van óns team: bij een uitwedstrijd die van het uitteam
    kleedkamer: (thuiswedstrijd ? r.kleedkamerthuisteam : r.kleedkameruitteam) || undefined,
    verzameltijd: r.verzameltijd || undefined,
    thuisLogo: logo(r.thuisteamclubrelatiecode),
    uitLogo: logo(r.uitteamclubrelatiecode),
    zaal: r.zaal === true || undefined,
    thuishal: (r.zaal === true && THUISHAL.test(r.accommodatie ?? '')) || undefined,
  };
};

// Zaalcompetitie (SZVV), gemaakt door voetbal.nl/zaal.php. Ontbreekt het bestand, dan gewoon niets.
let zaalLijst: Promise<any[]> | null = null;
const zaalRijen = () => (zaalLijst ??= haal<any[]>('zaal.json').catch(() => []));

// Zaalvoetbal van ZVV VZV (senioren, vrouwen, junioren), gemaakt door voetbal.nl/zaalvoetbal.php
interface ZaalvoetbalRij { code: number; datum: string; tijd: string; team: string; thuis: string; uit: string; thuiswedstrijd: boolean; hal: string; adres?: string | null; plaats?: string | null; competitie: string; uitslag: string | null; concept?: boolean; }
interface Zaalvoetbal { teams: { naam: string; competitie: string }[]; wedstrijden: ZaalvoetbalRij[]; standen: Record<string, Standregel[]>; }
let zaalvoetbalData: Promise<Zaalvoetbal> | null = null;
export const zaalvoetbal = () => (zaalvoetbalData ??= haal<Zaalvoetbal>('zaalvoetbal.json')
  .then((z) => ({ teams: z.teams ?? [], wedstrijden: z.wedstrijden ?? [], standen: z.standen ?? {} }))
  .catch(() => ({ teams: [], wedstrijden: [], standen: {} })));
// Eigen slugs, zodat "VZV 1" in de zaal niet botst met VZV 1 op het veld
export const zaalvoetbalSlug = (naam: string) => `zaal-${maakSlug(naam)}`;

// Met eigenTeam: thuis/uit vanuit dat team (VZV 2 – VZV 3 is voor VZV 3 een uitwedstrijd)
const zaalvoetbalWedstrijd = (r: ZaalvoetbalRij, eigenTeam?: string): Wedstrijd => ({
  code: r.code, datum: new Date(r.datum), tijd: r.tijd, thuis: r.thuis, uit: r.uit,
  thuiswedstrijd: typeof eigenTeam === 'string' ? r.thuis === eigenTeam : r.thuiswedstrijd, accommodatie: r.hal || undefined, plaats: r.plaats || undefined, adres: r.adres || undefined,
  zaal: true, zaalvoetbal: true, thuishal: THUISHAL.test(r.hal) || undefined, eigen: true, concept: r.concept === true || undefined,
});

const dagSleutel = (d: Date) => `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;

// In de zaal speelt een team per zaterdag twee keer tegen dezelfde tegenstander (heen en terug).
// Die twee worden één regel met beide aanvangstijden. Net als op het veld staat de thuisploeg voorop:
// in onze eigen sporthal ons team, elders de tegenstander. Veldwedstrijden blijven zoals ze zijn.
function koppelZaal(lijst: Wedstrijd[], eigenTeam?: string): Wedstrijd[] {
  const uit: Wedstrijd[] = [];
  const koppels = new Map<string, Wedstrijd>();
  for (const w of [...lijst].sort((a, b) => a.datum.getTime() - b.datum.getTime())) {
    if (!w.zaal || w.zaalvoetbal) { uit.push(w); continue; }
    const sleutel = [dagSleutel(w.datum), [w.thuis, w.uit].sort().join('|'), w.accommodatie].join('#');
    const koppel = koppels.get(sleutel);
    if (koppel) { koppel.tijden!.push(w.tijd); continue; }
    const onsThuis = eigenTeam ? w.thuis === eigenTeam : isVzv(w.thuis);
    // Ons team voorop als we in onze eigen hal spelen, anders de tegenstander
    const omdraaien = onsThuis !== !!w.thuishal;
    const nieuw: Wedstrijd = {
      ...w,
      thuis: omdraaien ? w.uit : w.thuis,
      uit: omdraaien ? w.thuis : w.uit,
      thuisLogo: omdraaien ? w.uitLogo : w.thuisLogo,
      uitLogo: omdraaien ? w.thuisLogo : w.uitLogo,
      thuiswedstrijd: !!w.thuishal, // "tegenstander" klopt zo
      tijden: [w.tijd],
    };
    koppels.set(sleutel, nieuw);
    uit.push(nieuw);
  }
  return uit;
}

// Uitslagen van de zaal: elke wedstrijd apart, met thuis en uit zoals de SZVV ze indeelt (bij een koppel
// is de ene keer de een thuis, de andere keer de ander). De pagina zet ze per speeldag en sporthal bij elkaar.
function zaalUitslagen(rijen: any[]): Uitslag[] {
  return rijen.map((r) => ({
    datum: datum(r.wedstrijddatum), thuis: r.thuisteam, uit: r.uitteam,
    uitslag: String(r.uitslag).split('-').map((s) => s.trim()).join(' - '), eigen: true, zaal: true, // zoals Sportlink: "3 - 0"
    tijd: r.aanvangstijd || undefined, hal: r.accommodatie || undefined, plaats: plaatsnaam(r.plaats),
  }));
}

// "VZV O12-3" -> "vzv-o12-3" (zoals update_teams_cache.php de slugs maakt)
const maakSlug = (naam: string) => naam.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

export async function teams(): Promise<Team[]> {
  const [rijen, zaal, zv] = await Promise.all([haal<any[]>('teams.json'), zaalRijen(), zaalvoetbal()]);
  const lijst: Team[] = rijen.map((r) => ({
    slug: r.slug,
    naam: r.teamnaam,
    categorie: categorie(r.leeftijdscategorie),
    teamcode: r.teamcode,
    poulecode: r.poulecode,
    klasse: r.klassepoule ?? '',
  }));

  // Teams die alleen in de zaalcompetitie spelen (niet in Sportlink) krijgen ook een teampagina,
  // zolang ze nog zaalwedstrijden hebben. Ze komen direct na hun leeftijdsgenoten in de lijst.
  const bekend = new Set(lijst.map((t) => t.naam));
  const nu = Date.now() - 86400000;
  const zaalTeams = [...new Set(zaal.filter((r) => datum(r.wedstrijddatum).getTime() > nu || r.uitslag)
    .flatMap((r) => [r.thuisteam, r.uitteam]).filter((n: string) => isVzv(n) && !bekend.has(n)))].sort();
  for (const naam of zaalTeams as string[]) {
    const leeftijd = Number(/\bO(\d+)/i.exec(naam)?.[1]) || 0;
    const team: Team = {
      slug: maakSlug(naam), naam,
      categorie: categorie(leeftijd ? `Onder ${leeftijd}` : ''),
      teamcode: 0, poulecode: 0, klasse: 'Zaalcompetitie SZVV', alleenZaal: true,
    };
    const groep = naam.replace(/-\d+$/, '');
    const na = lijst.map((t) => t.naam.startsWith(groep)).lastIndexOf(true);
    lijst.splice(na >= 0 ? na + 1 : lijst.length, 0, team);
  }

  // Zaalvoetbalteams (alleen in het seizoen; daarbuiten is de lijst leeg)
  for (const z of zv.teams) {
    lijst.push({
      slug: zaalvoetbalSlug(z.naam), naam: z.naam, categorie: 'Zaalvoetbal',
      teamcode: 0, poulecode: 0, klasse: `Zaalvoetbal · ${z.competitie}`, zaalvoetbal: z.competitie,
    });
  }
  return lijst;
}

export async function programma(): Promise<Wedstrijd[]> {
  // Zaalvoetbal (senioren/junioren) hoort hier bewust niet bij: dat staat op /zaalvoetbal/ en de teampagina's
  const [rijen, zaal] = await Promise.all([haal<any[]>('clubprogramma.json'), zaalRijen(), laadCorrecties()]);
  // Zaalwedstrijden over dezelfde periode als het clubprogramma: vandaag en de komende 6 dagen
  const vandaag = new Date();
  vandaag.setHours(0, 0, 0, 0);
  const tot = vandaag.getTime() + 7 * 86400000;
  const zaalNu = zaal.map((r) => naarWedstrijd(r))
    .filter((w) => w.datum.getTime() >= vandaag.getTime() && w.datum.getTime() < tot);
  return koppelZaal([...rijen.filter((r) => r.status === 'Te spelen').map((r) => naarWedstrijd(r)), ...zaalNu]);
}

export async function afgelastingen(): Promise<Wedstrijd[]> {
  return (await haal<any[]>('afgelastingen.json')).map((r) => naarWedstrijd(r));
}

export async function team(slug: string): Promise<TeamDetail> {
  const t = (await teams()).find((x) => x.slug === slug);
  if (!t) throw new Error(`Onbekend team: ${slug}`);
  if (t.zaalvoetbal !== undefined) return zaalvoetbalTeam(t);

  // Poulebestanden bevatten de hele poule; wedstrijden van dit team krijgen eigen: true.
  const vanTeam = (r: any) => r.thuisteam === t.naam || r.uitteam === t.naam;
  // Een team dat alleen zaalvoetbal speelt, heeft geen Sportlink-poule
  const poule = (soort: string) => (t.alleenZaal ? Promise.resolve([]) : haal<any[]>(`${soort}_${t.poulecode}.json`).catch(() => []));
  const [prog, uitsl, stand, club, zaal, zaalStanden] = await Promise.all([
    poule('programma'),
    poule('uitslagen'),
    poule('standen'),
    programma().catch(() => [] as Wedstrijd[]),
    zaalRijen(),
    haal<Record<string, any[]>>('zaal-standen.json').catch(() => ({} as Record<string, any[]>)),
    laadCorrecties(),
  ]);

  // Veld, kleedkamer en verzameltijd staan alleen in het clubprogramma.
  const details = new Map(club.map((w) => [w.code, w]));

  // Zaalwedstrijden van dit team: nog te spelen in het programma, gespeeld bij de uitslagen
  const zaalVanTeam = zaal.filter(vanTeam);
  // Stand van de zaalpoule: de poule staat bij de wedstrijden ("JO12-4"), anders zoeken op teamnaam
  const zaalPoule = String(zaalVanTeam.find((r) => r.poule)?.poule
    ?? Object.keys(zaalStanden).find((p) => zaalStanden[p].some((r) => r.team === t.naam)) ?? '');
  const zaalStand: Standregel[] = (zaalStanden[zaalPoule] ?? []).map((r) => ({ ...r, eigen: r.team === t.naam }));

  return {
    ...t,
    foto: t.alleenZaal ? '' : `${FOTO}/${t.teamcode}-web.jpg`,
    fotoOrigineel: t.alleenZaal ? '' : `${FOTO}/${t.teamcode}.jpg`,
    programma: koppelZaal([
      ...prog.map((r) => {
        const w = naarWedstrijd(r, t.naam);
        const extra = details.get(w.code);
        // Het clubprogramma rekent thuis/uit vanuit "een VZV-team"; voor de kleedkamer telt dit team
        const kleedkamer = extra && extra.thuiswedstrijd === w.thuiswedstrijd ? extra.kleedkamer : undefined;
        return { ...w, veld: extra?.veld, kleedkamer, verzameltijd: extra?.verzameltijd, eigen: vanTeam(r) };
      }),
      ...zaalVanTeam.filter((r) => !r.uitslag).map((r) => ({ ...naarWedstrijd(r, t.naam), eigen: true })),
    ], t.naam),
    uitslagen: [
      ...uitsl.map((r) => ({ datum: datum(r.wedstrijddatum), thuis: r.thuisteam, uit: r.uitteam, uitslag: r.uitslag, eigen: vanTeam(r) })),
      ...zaalUitslagen(zaalVanTeam.filter((r) => r.uitslag)),
    ].sort((a, b) => b.datum.getTime() - a.datum.getTime()),
    stand: stand.map((r) => ({
      positie: Number(r.positie),
      team: r.teamnaam,
      gespeeld: Number(r.gespeeldewedstrijden),
      gewonnen: Number(r.gewonnen),
      gelijk: Number(r.gelijk),
      verloren: Number(r.verloren),
      punten: Number(r.punten),
      voor: Number(r.doelpuntenvoor),
      tegen: Number(r.doelpuntentegen),
      eigen: r.teamnaam === t.naam,
    })),
    // Alleen tonen als ons team er echt in staat
    zaalStand: zaalStand.some((r) => r.eigen) ? zaalStand : [],
    zaalPoule,
  };
}

// Teampagina van een zaalvoetbalteam: alles komt uit zaalvoetbal.json
async function zaalvoetbalTeam(t: Team): Promise<TeamDetail> {
  const [zv] = await Promise.all([zaalvoetbal(), laadCorrecties()]);
  // Op naam van beide teams: een onderling duel (VZV 2 – VZV 3) hoort bij allebei
  const eigen = zv.wedstrijden.filter((r) => r.thuis === t.naam || r.uit === t.naam);
  return {
    ...t, foto: '', fotoOrigineel: '',
    programma: eigen.filter((r) => !r.uitslag).map((r) => zaalvoetbalWedstrijd(r, t.naam)),
    uitslagen: eigen.filter((r) => r.uitslag).map((r) => ({
      // Geen zaal-labeltje: op de pagina van een zaalteam is alles zaal
      datum: new Date(r.datum), thuis: r.thuis, uit: r.uit, uitslag: r.uitslag!, eigen: true,
    })).reverse(),
    stand: (zv.standen[t.zaalvoetbal!] ?? []).map((r) => ({ ...r, eigen: r.team === t.naam })),
    zaalStand: [], zaalPoule: '',
  };
}

// Hulpjes voor weergave

const dagFmt = new Intl.DateTimeFormat('nl-NL', { weekday: 'long', day: 'numeric', month: 'long' });
const kortFmt = new Intl.DateTimeFormat('nl-NL', { weekday: 'short', day: 'numeric', month: 'short' });

export const dagLabel = (d: Date) => dagFmt.format(d);
export const kortLabel = (d: Date) => kortFmt.format(d);

export const esc = (s: unknown) =>
  String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

export function perDag(lijst: Wedstrijd[]): { dag: string; wedstrijden: Wedstrijd[] }[] {
  const groepen = new Map<string, Wedstrijd[]>();
  for (const w of [...lijst].sort((a, b) => a.datum.getTime() - b.datum.getTime())) {
    const sleutel = dagLabel(w.datum);
    groepen.set(sleutel, [...(groepen.get(sleutel) ?? []), w]);
  }
  return [...groepen].map(([dag, wedstrijden]) => ({ dag, wedstrijden }));
}
