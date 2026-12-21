// Pushmeldingen bij afgelastingen, per team aan of uit te zetten op de teampagina.
// De server (voetbal.nl/push/) houdt bij wie welk team volgt en stuurt de meldingen;
// op dit toestel onthouden we alleen voor welke teams de meldingen aan staan (voor de knop).

import { pad } from './pad';

// Publieke VAPID-sleutel; de bijbehorende geheime sleutel staat in voetbal.nl/push/sleutels.php
const PUBLIEKE_SLEUTEL = 'BEQ6tC-rq41gZULa2X82YPfCk_RdkzUbV6CpWbS2KJKO5XxwjKeQGgbuaQOqw87pYcbcrfFfrrawKGf1xzKEmeM';
const OPSLAG = 'vzv-meldingen';

const isIos = /iPhone|iPad|iPod/.test(navigator.userAgent);
const losseApp = matchMedia('(display-mode: standalone)').matches || (navigator as any).standalone === true;

// 'ja' = kan; 'beginscherm' = iPhone/iPad, alleen vanuit de app op het beginscherm; 'nee' = deze browser kan het niet
export function pushMogelijk(): 'ja' | 'beginscherm' | 'nee' {
  if ('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window) return 'ja';
  return isIos && !losseApp ? 'beginscherm' : 'nee';
}

export const pushGeblokkeerd = () => 'Notification' in window && Notification.permission === 'denied';

function gevolgd(): string[] {
  try { return JSON.parse(localStorage.getItem(OPSLAG) ?? '[]'); } catch { return []; }
}
function zetGevolgd(teams: string[]) {
  try { localStorage.setItem(OPSLAG, JSON.stringify(teams)); } catch {}
}

const sleutelBytes = () => Uint8Array.from(atob(PUBLIEKE_SLEUTEL.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

export async function meldingenAan(slug: string): Promise<boolean> {
  if (pushMogelijk() !== 'ja' || Notification.permission !== 'granted' || !gevolgd().includes(slug)) return false;
  const registratie = await navigator.serviceWorker.getRegistration(pad('/'));
  return !!(await registratie?.pushManager.getSubscription());
}

// Moet direct vanuit een tik worden aangeroepen: iPhones vragen alleen dan om toestemming
export async function zetMeldingen(slug: string, aan: boolean): Promise<'aan' | 'uit' | 'geweigerd' | 'fout'> {
  try {
    if (aan && (await Notification.requestPermission()) !== 'granted') return 'geweigerd';
    const registratie = await navigator.serviceWorker.ready;
    let abonnement = await registratie.pushManager.getSubscription();
    if (!abonnement) {
      if (!aan) {
        zetGevolgd(gevolgd().filter((t) => t !== slug));
        return 'uit';
      }
      abonnement = await registratie.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: sleutelBytes() });
    }

    const res = await fetch(pad('/voetbal.nl/push/aanmelden.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ...abonnement.toJSON(), team: slug, actie: aan ? 'aan' : 'uit' }),
    });
    if (!res.ok) return 'fout';

    const teams = gevolgd().filter((t) => t !== slug);
    zetGevolgd(aan ? [...teams, slug] : teams);
    return aan ? 'aan' : 'uit';
  } catch {
    return 'fout';
  }
}
