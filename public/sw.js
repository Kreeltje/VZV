// Service worker: maakt de site installeerbaar als app en houdt hem bruikbaar bij slecht bereik.
// Pagina's en Sportlink-gegevens komen altijd eerst van het netwerk (zodat ze actueel zijn);
// alleen als dat niet lukt, wordt de laatst bekende versie getoond.
// Scripts, opmaak en afbeeldingen veranderen niet (nieuwe build = nieuwe naam) en komen uit de cache.

const CACHE = 'vzv-v1';
const BASIS = new URL('./', self.location).pathname; // '/' of '/test/'

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll([BASIS, BASIS + 'logo.png'])));
  self.skipWaiting();
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((namen) => Promise.all(namen.filter((n) => n !== CACHE).map((n) => caches.delete(n))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (e) => {
  const verzoek = e.request;
  const url = new URL(verzoek.url);
  if (verzoek.method !== 'GET' || url.origin !== location.origin) return;
  // Beheer, aanmelden, agenda en het verversen van de cache altijd rechtstreeks
  // (de korte routelinks /route/<code> sturen door naar Google Maps)
  if (url.pathname.startsWith(BASIS + 'beheer/') || url.pathname.startsWith(BASIS + 'route/') || url.pathname.endsWith('.php')) return;
  // Originele teamfoto's zijn soms ~7 MB: niet bewaren op de telefoon
  if (url.pathname.includes('/teamfoto/') && !url.pathname.endsWith('-web.jpg')) return;

  if (url.pathname.startsWith(BASIS + '_astro/') || url.pathname.startsWith(BASIS + 'icons/')) {
    e.respondWith(eerstCache(verzoek));
  } else {
    e.respondWith(eerstNetwerk(verzoek));
  }
});

// ---------- Pushmeldingen bij afgelastingen (verstuurd door voetbal.nl/push/) ----------

self.addEventListener('push', (e) => {
  let bericht = {};
  try { bericht = e.data ? e.data.json() : {}; } catch { /* geen geldige inhoud */ }
  e.waitUntil(self.registration.showNotification(bericht.titel || 'VZV', {
    body: bericht.tekst || '',
    icon: BASIS + 'icons/icon-192.png',
    tag: bericht.tag,
    data: { url: BASIS + String(bericht.url || '').replace(/^\//, '') },
  }));
});

// Tik op de melding: open de teampagina (in een al geopend venster van de site, als dat er is)
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const doel = new URL(e.notification.data?.url || BASIS, self.location.origin).href;
  e.waitUntil((async () => {
    const vensters = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const venster = vensters.find((v) => new URL(v.url).origin === self.location.origin);
    if (venster) {
      await venster.focus();
      return venster.navigate(doel);
    }
    return self.clients.openWindow(doel);
  })());
});

async function eerstCache(verzoek) {
  const bewaard = await caches.match(verzoek);
  if (bewaard) return bewaard;
  const antwoord = await fetch(verzoek);
  if (antwoord.ok) (await caches.open(CACHE)).put(verzoek, antwoord.clone());
  return antwoord;
}

async function eerstNetwerk(verzoek) {
  try {
    const antwoord = await fetch(verzoek);
    if (antwoord.ok) (await caches.open(CACHE)).put(verzoek, antwoord.clone());
    return antwoord;
  } catch (fout) {
    const bewaard = await caches.match(verzoek);
    if (bewaard) return bewaard;
    // Geen verbinding en deze pagina nog nooit bezocht: toon de homepage
    if (verzoek.mode === 'navigate') {
      const thuis = await caches.match(BASIS);
      if (thuis) return thuis;
    }
    throw fout;
  }
}
