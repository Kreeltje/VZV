// Route, delen via WhatsApp (of het deelmenu van de telefoon) en het programma als afbeelding.

import { dagLabel, perDag, routeAdres, routePunt, waar, tegenstander, elders, alleTijden, type Wedstrijd } from './sportlink';
import { pad } from './pad';

const isVzv = (naam: string) => /^VZV\b/i.test(naam);
const hoofdletter = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);

// Route naar het sportpark, bij voorkeur naar de exacte coördinaten: op naam zoeken ging mis
// (Apple Kaarten vond "Sportpark De Kuil" in Hilversum in plaats van Tuitjenhorn).
// Op de site zelf direct de kaarten-app, zonder doorverwijzing via de server: vanuit de
// geïnstalleerde webapp bleef Google Maps na een doorverwijzing hangen op "Upgraden".
// Alleen als de coördinaten nog niet bekend zijn, gaat een iPhone via route.php (die zoekt ze op).
export function routeUrl(w: Wedstrijd): string | null {
  const viaServer = w.code && !w.zaal ? pad(`/voetbal.nl/route.php?wedstrijd=${w.code}`) : null;
  const punt = routePunt(w);
  const agent = navigator.userAgent;
  const isIos = /iPhone|iPad|iPod/.test(agent);
  if (!punt && isIos && viaServer) return viaServer;
  const adres = punt ?? routeAdres(w);
  if (!adres) return viaServer;
  const doel = encodeURIComponent(adres);
  const google = `https://www.google.com/maps/dir/?api=1&destination=${doel}`;
  if (isIos) return `https://maps.apple.com/?daddr=${doel}&dirflg=d`;
  if (/Android/.test(agent)) {
    return `intent://www.google.com/maps/dir/?api=1&destination=${doel}#Intent;scheme=https;package=com.google.android.apps.maps;S.browser_fallback_url=${encodeURIComponent(google)};end`;
  }
  return google;
}

// Korte vorm van dezelfde link voor in gedeelde teksten: vzvvoetbal.nl/route/<code> (zie .htaccess)
// Zaalwedstrijden kent de server niet (geen Sportlink-code): daar een gewone kaartlink naar de sporthal.
const korteRoute = (w: Wedstrijd) => {
  if (w.zaal) {
    if (w.thuishal) return null;
    const adres = routeAdres(w);
    return adres ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(adres)}` : null;
  }
  return w.thuiswedstrijd || !w.code ? null : `${location.host.replace(/^www\./, '')}${pad(`/route/${w.code}`)}`;
};

export function wedstrijdTekst(w: Wedstrijd, teamnaam: string, teamUrl: string): string {
  const route = korteRoute(w);
  const plek = w.accommodatie && [w.accommodatie, w.plaats].filter(Boolean).join(', ');
  return [
    `${teamnaam} speelt ${waar(w).toLowerCase()}${w.zaal ? ' (zaal)' : ''}`,
    `${w.thuis} – ${w.uit}`,
    `${hoofdletter(dagLabel(w.datum))}, aftrap ${alleTijden(w)}`,
    w.verzameltijd ? `*Verzamelen: ${w.verzameltijd}*` : null,
    plek ? `${plek}` : null,
    w.kleedkamer ? `Kleedkamer ${w.kleedkamer}` : null,
    route ? `Route: ${route}` : null,
    '',
    `Meer: ${teamUrl}`,
  ].filter((r) => r !== null).join('\n');
}

export function uitslagTekst(u: { datum: Date; thuis: string; uit: string; uitslag: string }, teamUrl: string): string {
  return `Uitslag ${dagLabel(u.datum)}\n${u.thuis} – ${u.uit}: ${u.uitslag}\n\nMeer: ${teamUrl}`;
}

// Een of meer afgelaste wedstrijden, per dag gegroepeerd, met een link naar de actuele stand
export function afgelastTekst(lijst: Wedstrijd[], url: string): string {
  const dagen = perDag(lijst).map(({ dag, wedstrijden }) =>
    [hoofdletter(dag), ...wedstrijden.map((w) => `${w.tijd}  ${w.thuis} – ${w.uit}`)].join('\n'));
  return ['*AFGELAST*', '', dagen.join('\n\n'), '', `Actueel: ${url}`].join('\n');
}

// Deelmenu van de telefoon (met WhatsApp erin); op de computer direct WhatsApp Web
export async function deelTekst(tekst: string) {
  if (navigator.share) {
    try { await navigator.share({ text: tekst }); } catch { /* geannuleerd */ }
    return;
  }
  window.open(`https://wa.me/?text=${encodeURIComponent(tekst)}`, '_blank', 'noopener');
}

// Afbeelding delen (eventueel met tekst eronder); waar dat niet kan (meestal op de computer)
// wordt hij gedownload
export async function deelAfbeelding(blob: Blob, bestandsnaam: string, tekst?: string): Promise<'gedeeld' | 'gedownload'> {
  const bestand = new File([blob], bestandsnaam, { type: 'image/png' });
  if (navigator.canShare?.({ files: [bestand] })) {
    try { await navigator.share(tekst ? { files: [bestand], text: tekst } : { files: [bestand] }); } catch { /* geannuleerd */ }
    return 'gedeeld';
  }
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = bestandsnaam;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 10000);
  return 'gedownload';
}

// Korte tekst die met de affiche meegaat; de rest staat al op de affiche.
// Alleen de tijden (vet, *…* in WhatsApp) en bij uitwedstrijden een aanklikbare route.
export function afficheTekst(w: Wedstrijd, _teamnaam: string, _teamUrl: string): string {
  const route = korteRoute(w);
  const tijden = w.verzameltijd ? `Verzamelen ${w.verzameltijd} · aftrap ${alleTijden(w)}` : `Aftrap ${alleTijden(w)}`;
  return [
    `${waar(w).toUpperCase()}${w.zaal ? ' (ZAAL)' : ''} tegen ${tegenstander(w)}`,
    `*${tijden}*`,
    route ? `Route: ${route}` : null,
  ].filter(Boolean).join('\n');
}

// ---------- "Delen" bij een wedstrijd: eerst de verzameltijd vragen, dan de affiche delen ----------

const tijdNaarMin = (t: string) => { const [u, m] = t.split(':').map(Number); return u * 60 + m; };
const minNaarTijd = (n: number) => `${String(Math.floor(n / 60)).padStart(2, '0')}:${String(n % 60).padStart(2, '0')}`;
const OMKLEDEN = 30; // minuten voor omkleden en warmlopen

async function reistijd(code: number): Promise<{ minuten: number; km: number } | null> {
  try {
    const res = await fetch(`${pad('/voetbal.nl/reistijd.php')}?wedstrijd=${code}`);
    return res.ok ? await res.json() : null;
  } catch { return null; }
}

// Laatst ingevulde verzameltijd per wedstrijd onthouden
const bewaardeTijd = (code: number) => { try { return localStorage.getItem(`vzv-verzamel-${code}`); } catch { return null; } };
const bewaarTijd = (code: number, tijd: string) => { try { localStorage.setItem(`vzv-verzamel-${code}`, tijd); } catch {} };

let venster: HTMLDialogElement | null = null;
function maakVenster(): HTMLDialogElement {
  if (venster) return venster;
  venster = document.createElement('dialog');
  venster.className = 'deel-venster';
  venster.innerHTML = `
    <form method="dialog">
      <h2 class="kop">Wedstrijd delen</h2>
      <p class="deel-wedstrijd" data-wedstrijd></p>
      <label class="deel-vink"><input type="checkbox" name="met" checked> Verzameltijd op de affiche</label>
      <div class="deel-tijd" data-tijd>
        <label class="deel-veld">Verzameltijd
          <input type="time" name="verzameltijd">
        </label>
        <p class="deel-hint" data-hint></p>
      </div>
      <div class="deel-knoppen">
        <button type="button" class="knop deel-annuleer" data-annuleer>Annuleren</button>
        <button type="submit" class="knop knop-rood">Delen</button>
      </div>
    </form>`;
  document.body.append(venster);
  venster.querySelector('[data-annuleer]')!.addEventListener('click', () => venster!.close());
  venster.addEventListener('click', (e) => { if (e.target === venster) venster!.close(); });
  return venster;
}

export function wedstrijdDeler(w: Wedstrijd, teamnaam: string, teamUrl: string): () => void {
  const bestandsnaam = `${teamnaam.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-wedstrijd.png`;
  // Affiches per verzameltijd, zodat delen direct na de tik op "Delen" kan
  const affiches = new Map<string, Promise<Blob>>();
  const affiche = (tijd: string) => {
    if (!affiches.has(tijd)) affiches.set(tijd, wedstrijdAffiche({ ...w, verzameltijd: tijd || undefined }, teamnaam));
    return affiches.get(tijd)!;
  };

  return () => {
    const v = maakVenster();
    const form = v.querySelector('form')!;
    const invoer = form.querySelector<HTMLInputElement>('[name="verzameltijd"]')!;
    const hint = v.querySelector<HTMLElement>('[data-hint]')!;
    const met = form.querySelector<HTMLInputElement>('[name="met"]')!;
    const tijdBlok = v.querySelector<HTMLElement>('[data-tijd]')!;
    v.querySelector('[data-wedstrijd]')!.textContent = `${w.thuis} – ${w.uit} · ${dagLabel(w.datum)}, ${w.tijd}`;
    // Gekozen verzameltijd, of leeg als die niet op de affiche moet
    const gekozen = () => (met.checked ? invoer.value : '');
    met.checked = true;
    invoer.disabled = false;
    tijdBlok.classList.remove('uit');
    met.onchange = () => {
      invoer.disabled = !met.checked;
      tijdBlok.classList.toggle('uit', !met.checked);
      affiche(gekozen());
    };

    // Voorstel: wat Sportlink zegt, wat eerder is ingevuld, of aanvang − reistijd − 30 minuten
    let zelfGewijzigd = false;
    const aanvang = tijdNaarMin(w.tijd);
    const begin = bewaardeTijd(w.code) ?? w.verzameltijd ?? minNaarTijd(aanvang - OMKLEDEN);
    invoer.value = begin;
    affiche(begin);
    hint.textContent = w.zaal && !w.thuishal
      ? `Voorstel: ${OMKLEDEN} minuten voor de aftrap. Reken zelf de reistijd naar de sporthal erbij.`
      : w.thuiswedstrijd || w.zaal
        ? `Voorstel: ${OMKLEDEN} minuten voor de aftrap.`
        : 'Reistijd wordt berekend…';
    if (!w.thuiswedstrijd && !w.zaal) {
      // Reistijd altijd tonen; het voorstel alleen invullen als er nog geen tijd bekend is
      const eerder = bewaardeTijd(w.code) ? ' Ingevuld is je eerder gekozen tijd.' : w.verzameltijd ? ' Ingevuld is de tijd uit Sportlink.' : '';
      reistijd(w.code).then((r) => {
        if (!r) { hint.textContent = `Reistijd onbekend; voorstel is ${OMKLEDEN} minuten voor de aftrap.${eerder}`; return; }
        hint.textContent = `Reistijd vanaf Sportpark VZV ± ${r.minuten} min (${String(r.km).replace('.', ',')} km) + ${OMKLEDEN} min omkleden en warmlopen.${eerder}`;
        if (zelfGewijzigd || eerder) return;
        // Afronden op hele 5 minuten, naar voren
        const voorstel = Math.floor((aanvang - r.minuten - OMKLEDEN) / 5) * 5;
        invoer.value = minNaarTijd(voorstel);
        affiche(gekozen());
      });
    }

    let wacht: ReturnType<typeof setTimeout>;
    invoer.oninput = () => {
      zelfGewijzigd = true;
      clearTimeout(wacht);
      wacht = setTimeout(() => affiche(gekozen()), 250);
    };
    form.onsubmit = async (e) => {
      e.preventDefault();
      const tijd = gekozen();
      if (tijd) bewaarTijd(w.code, tijd);
      const metTijd = { ...w, verzameltijd: tijd || undefined };
      try {
        const hoe = await deelAfbeelding(await affiche(tijd), bestandsnaam, afficheTekst(metTijd, teamnaam, teamUrl));
        // Op de computer is de affiche gedownload; open daarna WhatsApp met de tekst
        if (hoe === 'gedownload') await deelTekst(wedstrijdTekst(metTijd, teamnaam, teamUrl));
      } catch {
        await deelTekst(wedstrijdTekst(metTijd, teamnaam, teamUrl));
      }
      v.close();
    };
    v.showModal();
  };
}

// ---------- Wedstrijdaffiche (staand 4:5, past goed in WhatsApp en Instagram) ----------

// Breekt een naam over maximaal twee regels en verkleint de letter als het niet past
function naamRegels(ctx: CanvasRenderingContext2D, naam: string, breedte: number, grootte: number): { regels: string[]; grootte: number } {
  for (let g = grootte; g >= 30; g -= 4) {
    ctx.font = `italic 800 ${g}px "Barlow Condensed", sans-serif`;
    const woorden = naam.toUpperCase().split(/\s+/);
    const regels: string[] = [];
    let regel = '';
    for (const woord of woorden) {
      const proef = regel ? `${regel} ${woord}` : woord;
      if (ctx.measureText(proef).width <= breedte || !regel) regel = proef;
      else { regels.push(regel); regel = woord; }
    }
    regels.push(regel);
    if (regels.length <= 2 && regels.every((r) => ctx.measureText(r).width <= breedte)) return { regels, grootte: g };
  }
  ctx.font = 'italic 800 30px "Barlow Condensed", sans-serif';
  return { regels: [pas(ctx, naam.toUpperCase(), breedte)], grootte: 30 };
}

// De vier strepen uit het logo, in exact dezelfde verhouding als op de site (zie .strepen in global.css):
// [boven, dikte] in logo-pixels; schaal 1 = even groot als in het logo. Hoogte in totaal 59,62 x schaal.
// Schuin weglopend: elke streep schuift 25 logo-pixels op; richting -1 spiegelt dat voor de linkerkant.
const LOGO_STREPEN: [number, number][] = [[0, 15.1], [21.23, 10.65], [39.38, 7.53], [55.11, 4.51]];
const SCHUIN = Math.tan((20 * Math.PI) / 180); // zelfde schuinte als op de site (skewX -20deg)
function logoStrepen(ctx: CanvasRenderingContext2D, x: number, y: number, breedte: number, schaal: number, richting = 1) {
  ctx.fillStyle = KLEUR.rood;
  LOGO_STREPEN.forEach(([boven, dikte], i) => {
    const sy = y + boven * schaal, h = dikte * schaal, sx = x + richting * i * 25 * schaal, d = h * SCHUIN;
    ctx.beginPath();
    ctx.moveTo(sx + d, sy);
    ctx.lineTo(sx + breedte + d, sy);
    ctx.lineTo(sx + breedte, sy + h);
    ctx.lineTo(sx, sy + h);
    ctx.closePath();
    ctx.fill();
  });
}

export async function wedstrijdAffiche(w: Wedstrijd, teamnaam: string): Promise<Blob> {
  const B = 1080, H = 1350;
  await Promise.all([
    document.fonts.load('italic 800 120px "Barlow Condensed"'),
    document.fonts.load('700 34px "Barlow Condensed"'),
    document.fonts.load('600 30px Barlow'),
    document.fonts.load('700 30px Barlow'),
  ]).catch(() => {});
  const [clubLogo, thuisLogo, uitLogo] = await Promise.all([
    laadAfbeelding(pad('/logo.png')).catch(() => null),
    w.thuisLogo ? laadAfbeelding(w.thuisLogo).catch(() => null) : null,
    w.uitLogo ? laadAfbeelding(w.uitLogo).catch(() => null) : null,
  ]);

  const canvas = document.createElement('canvas');
  canvas.width = B;
  canvas.height = H;
  const ctx = canvas.getContext('2d')!;
  ctx.textBaseline = 'alphabetic';

  // Witte kop met clublogo, rode streep, daaronder zwart
  ctx.fillStyle = KLEUR.wit;
  ctx.fillRect(0, 0, B, 170);
  if (clubLogo) ctx.drawImage(clubLogo, 60, 35, (clubLogo.width / clubLogo.height) * 100, 100);
  ctx.textAlign = 'right';
  ctx.fillStyle = KLEUR.rood;
  ctx.font = '700 34px "Barlow Condensed", sans-serif';
  const soortTekst = `${waar(w).toUpperCase()}WEDSTRIJD`;
  ctx.fillText(soortTekst, B - 60, 80);
  if (w.zaal) {
    // Zwart blokje "ZAAL" vóór "THUISWEDSTRIJD"/"UITWEDSTRIJD"
    const tw = ctx.measureText(soortTekst).width;
    ctx.font = '700 26px "Barlow Condensed", sans-serif';
    const bw = ctx.measureText('ZAAL').width + 24;
    const bx = B - 60 - tw - 14 - bw;
    ctx.fillStyle = KLEUR.inkt;
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(bx, 50, bw, 40, 6); else ctx.rect(bx, 50, bw, 40);
    ctx.fill();
    ctx.fillStyle = KLEUR.wit;
    ctx.textAlign = 'center';
    ctx.fillText('ZAAL', bx + bw / 2, 79);
    ctx.textAlign = 'right';
  }
  ctx.fillStyle = KLEUR.inkt;
  ctx.font = 'italic 800 52px "Barlow Condensed", sans-serif';
  ctx.fillText(teamnaam.toUpperCase(), B - 60, 136);
  ctx.fillStyle = KLEUR.rood;
  ctx.fillRect(0, 170, B, 12);
  ctx.fillStyle = KLEUR.inkt;
  ctx.fillRect(0, 182, B, H - 182);

  // Logo's in witte cirkels met "VS" ertussen
  const cy = 420, r = 140;
  const kolommen = [B / 2 - 270, B / 2 + 270];
  [[thuisLogo, w.thuis], [uitLogo, w.uit]].forEach(([img, naam], i) => {
    const cx = kolommen[i];
    ctx.fillStyle = KLEUR.wit;
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fill();
    // Een VZV-team krijgt altijd ons eigen logo (ook als Sportlink er geen heeft, zoals in de zaal)
    const eigen = isVzv(String(naam)) && clubLogo;
    if (eigen) {
      const bw = r * 1.6, bh = (clubLogo.height / clubLogo.width) * bw;
      ctx.drawImage(clubLogo, cx - bw / 2, cy - bh / 2, bw, bh);
    } else if (img) {
      const plaatje = img as HTMLImageElement;
      const schaal = Math.min((r * 1.25) / plaatje.width, (r * 1.25) / plaatje.height);
      const bw = plaatje.width * schaal, bh = plaatje.height * schaal;
      ctx.drawImage(plaatje, cx - bw / 2, cy - bh / 2, bw, bh);
    } else {
      // Geen logo bekend: eerste letters van de club
      ctx.fillStyle = KLEUR.inkt;
      ctx.textAlign = 'center';
      ctx.font = 'italic 800 96px "Barlow Condensed", sans-serif';
      ctx.fillText(String(naam).split(/\s+/)[0].slice(0, 4).toUpperCase(), cx, cy + 34);
    }

    // Teamnaam onder het logo; ons eigen team in rood
    const { regels, grootte } = naamRegels(ctx, String(naam), 420, 52);
    ctx.textAlign = 'center';
    ctx.fillStyle = isVzv(String(naam)) ? KLEUR.rood : KLEUR.wit;
    regels.forEach((regel, j) => ctx.fillText(regel, cx, cy + r + 70 + j * (grootte + 4)));
  });
  ctx.textAlign = 'center';
  ctx.fillStyle = KLEUR.wit;
  ctx.font = 'italic 800 84px "Barlow Condensed", sans-serif';
  ctx.fillText('VS', B / 2, cy + 30);

  // Dag, en daaronder groot de verzameltijd (voor de team-app het belangrijkst) en de aftrap
  ctx.fillStyle = KLEUR.wit;
  ctx.font = 'italic 800 64px "Barlow Condensed", sans-serif';
  ctx.fillText(dagLabel(w.datum).toUpperCase(), B / 2, 790);
  // Strepen uit het logo, links en rechts naast de tijden (lopen buiten de rand door)
  logoStrepen(ctx, -80, 876, 200, 1.5, -1);
  logoStrepen(ctx, 945, 876, 200, 1.5);
  const tijden: [string, string, string][] = w.verzameltijd
    ? [['VERZAMELEN', w.verzameltijd, KLEUR.wit], ['AFTRAP', w.tijd, KLEUR.rood]]
    : [['AFTRAP', w.tijd, KLEUR.rood]];
  tijden.forEach(([label, tijd, kleur], i) => {
    const x = tijden.length === 2 ? (i === 0 ? B / 2 - 215 : B / 2 + 215) : B / 2;
    ctx.fillStyle = '#9a9a96';
    ctx.font = '700 32px "Barlow Condensed", sans-serif';
    ctx.fillText(label, x, 850);
    ctx.fillStyle = kleur;
    ctx.font = 'italic 800 150px "Barlow Condensed", sans-serif';
    ctx.fillText(tijd, x, 975);
  });
  if (tijden.length === 2) {
    // Rode scheidingsstreep tussen de twee tijden
    ctx.fillStyle = KLEUR.rood;
    ctx.beginPath();
    ctx.moveTo(B / 2 + 14, 830);
    ctx.lineTo(B / 2 + 24, 830);
    ctx.lineTo(B / 2 - 14, 980);
    ctx.lineTo(B / 2 - 24, 980);
    ctx.closePath();
    ctx.fill();
  }

  // Praktische informatie in blokjes: de locatie over de volle breedte, de korte gegevens eronder
  const blokje = (x: number, y: number, bw: number, label: string, waarde: string) => {
    ctx.fillStyle = '#2a2a27';
    ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(x, y, bw, 104, 10); else ctx.rect(x, y, bw, 104);
    ctx.fill();
    ctx.textAlign = 'left';
    ctx.fillStyle = KLEUR.rood;
    ctx.font = '700 21px Barlow, sans-serif';
    ctx.fillText(label, x + 22, y + 38);
    ctx.fillStyle = KLEUR.wit;
    ctx.font = '700 32px Barlow, sans-serif';
    ctx.fillText(pas(ctx, waarde, bw - 44), x + 22, y + 82);
  };
  const locatie = [w.accommodatie, elders(w) ? w.plaats : ''].filter(Boolean).join(', ');
  const kort = [
    ['2E WEDSTRIJD', w.tijden && w.tijden.length > 1 ? w.tijden.slice(1).join(' en ') : ''],
    ['KLEEDKAMER', w.kleedkamer],
  ].filter(([, waarde]) => waarde) as [string, string][];
  let y = 1030 + (locatie ? 0 : 60) + (kort.length ? 0 : 60);
  if (locatie) { blokje(60, y, B - 120, 'LOCATIE', locatie); y += 120; }
  const gat = 16;
  const bw = (B - 120 - gat * (kort.length - 1)) / Math.max(kort.length, 1);
  kort.forEach(([label, waarde], i) => blokje(60 + i * (bw + gat), y, bw, label, waarde));

  // Voet
  ctx.fillStyle = KLEUR.rood;
  ctx.fillRect(0, H - 70, B, 70);
  ctx.textAlign = 'center';
  ctx.fillStyle = KLEUR.wit;
  ctx.font = 'italic 800 34px "Barlow Condensed", sans-serif';
  ctx.fillText('VZVVOETBAL.NL', B / 2, H - 23);

  return new Promise((ok, fout) => canvas.toBlob((b) => (b ? ok(b) : fout(new Error('Afbeelding maken mislukt'))), 'image/png'));
}

// ---------- Programma als afbeelding (compact, in clubstijl) ----------

const KLEUR = { rood: '#e3000f', roodDonker: '#a8000b', roodLicht: '#fde7e8', inkt: '#1a1a18', grijs: '#555551', lijn: '#e6e6e3', vlak: '#f4f4f2', wit: '#ffffff' };
const BREED = 1080;
const MARGE = 48;
const KOP = 190;
const DAGKOP = 70;
const REGEL = 74;
const TUSSEN = 20;
const VOET = 96;

function laadAfbeelding(src: string): Promise<HTMLImageElement> {
  return new Promise((ok, fout) => {
    const img = new Image();
    img.onload = () => ok(img);
    img.onerror = fout;
    img.src = src;
  });
}

// Kort de tekst in met "…" tot hij in de breedte past
function pas(ctx: CanvasRenderingContext2D, tekst: string, breedte: number): string {
  if (ctx.measureText(tekst).width <= breedte) return tekst;
  while (tekst.length > 1 && ctx.measureText(tekst + '…').width > breedte) tekst = tekst.slice(0, -1);
  return tekst.trimEnd() + '…';
}

export async function programmaAfbeelding(wedstrijden: Wedstrijd[]): Promise<Blob> {
  const dagen = perDag(wedstrijden);
  const hoogte = KOP + dagen.reduce((h, d) => h + DAGKOP + d.wedstrijden.length * REGEL + TUSSEN, 0) + VOET;

  // Zorg dat de clubletters geladen zijn voordat er getekend wordt
  await Promise.all([
    document.fonts.load('italic 800 72px "Barlow Condensed"'),
    document.fonts.load('700 36px "Barlow Condensed"'),
    document.fonts.load('600 28px Barlow'),
    document.fonts.load('500 34px Barlow'),
    document.fonts.load('700 34px Barlow'),
  ]).catch(() => {});
  const logo = await laadAfbeelding(pad('/logo.png')).catch(() => null);

  const canvas = document.createElement('canvas');
  canvas.width = BREED;
  canvas.height = hoogte;
  const ctx = canvas.getContext('2d')!;
  ctx.fillStyle = KLEUR.wit;
  ctx.fillRect(0, 0, BREED, hoogte);
  ctx.textBaseline = 'middle';

  // Kop: logo, titel en periode
  if (logo) ctx.drawImage(logo, MARGE, 36, (logo.width / logo.height) * 100, 100);
  const eerste = wedstrijden.reduce((a, w) => (w.datum < a ? w.datum : a), wedstrijden[0].datum);
  const laatste = wedstrijden.reduce((a, w) => (w.datum > a ? w.datum : a), wedstrijden[0].datum);
  const periode = new Intl.DateTimeFormat('nl-NL', { day: 'numeric', month: 'long' });
  ctx.textAlign = 'right';
  ctx.fillStyle = KLEUR.inkt;
  ctx.font = 'italic 800 72px "Barlow Condensed", sans-serif';
  ctx.fillText('PROGRAMMA', BREED - MARGE, 72);
  ctx.fillStyle = KLEUR.grijs;
  ctx.font = '600 28px Barlow, sans-serif';
  ctx.fillText(dagLabel(eerste) === dagLabel(laatste) ? hoofdletter(dagLabel(eerste)) : `${periode.format(eerste)} t/m ${periode.format(laatste)}`, BREED - MARGE, 128);
  ctx.fillStyle = KLEUR.rood;
  ctx.fillRect(0, KOP - 22, BREED, 10);

  let y = KOP;
  for (const { dag, wedstrijden: lijst } of dagen) {
    // Dagbalk
    ctx.fillStyle = KLEUR.inkt;
    ctx.fillRect(MARGE, y, BREED - 2 * MARGE, DAGKOP);
    ctx.fillStyle = KLEUR.wit;
    ctx.textAlign = 'left';
    ctx.font = '700 36px "Barlow Condensed", sans-serif';
    ctx.fillText(dag.toUpperCase(), MARGE + 24, y + DAGKOP / 2 + 1);
    y += DAGKOP;

    lijst.forEach((w, i) => {
      if (i % 2) { ctx.fillStyle = KLEUR.vlak; ctx.fillRect(MARGE, y, BREED - 2 * MARGE, REGEL); }
      const midden = y + REGEL / 2 + 1;

      // Tijd
      ctx.textAlign = 'left';
      ctx.fillStyle = KLEUR.rood;
      ctx.font = '700 34px Barlow, sans-serif';
      if (w.tijden && w.tijden.length > 1) {
        // Zaalkoppel: eerste tijd groot, de tweede klein eronder
        ctx.fillText(w.tijd, MARGE + 20, midden - 12);
        ctx.font = '700 22px Barlow, sans-serif';
        ctx.fillText(`+ ${w.tijden.slice(1).join(', ')}`, MARGE + 20, midden + 20);
      } else ctx.fillText(w.tijd, MARGE + 20, midden);

      const rechts = BREED - MARGE - 20;

      // Zaal: teams iets omhoog, met de sporthal klein eronder en een zwart labeltje "ZAAL" erachter
      const teamsY = w.zaal ? midden - 12 : midden;
      ctx.font = '700 20px Barlow, sans-serif';
      const labelB = w.zaal ? ctx.measureText('ZAAL').width + 18 : 0;

      // Wedstrijd: het VZV-team vet, de tegenstander normaal
      let x = MARGE + 140;
      const ruimte = rechts - x - (w.zaal ? labelB + 12 : 0);
      ctx.textAlign = 'left';
      const delen: [string, string][] = [
        [isVzv(w.thuis) ? '700' : '500', w.thuis],
        ['500', ' – '],
        [isVzv(w.uit) ? '700' : '500', w.uit],
      ];
      let over = ruimte;
      for (const [gewicht, tekst] of delen) {
        ctx.font = `${gewicht} 34px Barlow, sans-serif`;
        ctx.fillStyle = gewicht === '700' ? KLEUR.inkt : KLEUR.grijs;
        const stuk = pas(ctx, tekst, over);
        ctx.fillText(stuk, x, teamsY);
        const w2 = ctx.measureText(stuk).width;
        x += w2;
        over -= w2;
        if (stuk !== tekst || over <= 0) break;
      }

      if (w.zaal) {
        const lx = x + 12;
        ctx.fillStyle = KLEUR.inkt;
        ctx.beginPath();
        if (ctx.roundRect) ctx.roundRect(lx, teamsY - 14, labelB, 28, 5); else ctx.rect(lx, teamsY - 14, labelB, 28);
        ctx.fill();
        ctx.fillStyle = KLEUR.wit;
        ctx.font = '700 20px Barlow, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('ZAAL', lx + labelB / 2, teamsY + 1);
        ctx.textAlign = 'left';
        if (w.accommodatie) {
          ctx.fillStyle = KLEUR.grijs;
          ctx.font = '600 22px Barlow, sans-serif';
          const plek = [w.accommodatie, elders(w) ? w.plaats : ''].filter(Boolean).join(', ');
          ctx.fillText(pas(ctx, plek, rechts - (MARGE + 140)), MARGE + 140, midden + 20);
        }
      }

      ctx.fillStyle = KLEUR.lijn;
      ctx.fillRect(MARGE, y + REGEL - 1, BREED - 2 * MARGE, 1);
      y += REGEL;
    });
    y += TUSSEN;
  }

  // Voet
  ctx.fillStyle = KLEUR.inkt;
  ctx.fillRect(0, hoogte - VOET, BREED, VOET);
  ctx.fillStyle = KLEUR.rood;
  ctx.fillRect(0, hoogte - VOET, BREED, 8);
  ctx.textAlign = 'left';
  ctx.fillStyle = KLEUR.wit;
  ctx.font = 'italic 800 34px "Barlow Condensed", sans-serif';
  ctx.fillText('VZVVOETBAL.NL', MARGE, hoogte - VOET / 2 + 4);
  ctx.textAlign = 'right';
  ctx.fillStyle = '#bbbbb8';
  ctx.font = '500 22px Barlow, sans-serif';
  ctx.fillText('Wijzigingen voorbehouden · kijk op de site of in de app', BREED - MARGE, hoogte - VOET / 2 + 4);

  return new Promise((ok, fout) => canvas.toBlob((b) => (b ? ok(b) : fout(new Error('Afbeelding maken mislukt'))), 'image/png'));
}
