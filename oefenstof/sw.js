// Minimale service worker, puur om "installeren als app" mogelijk te maken
// op Android/Chrome (dat vereist een geregistreerde service worker met een
// fetch-handler). Deze site is volledig dynamisch en login-afhankelijk, dus
// er wordt BEWUST niets gecachet — elke aanvraag gaat gewoon naar het
// netwerk. Zo kan er nooit verouderde of verkeerde (bijv. andermans
// ingelogde) inhoud getoond worden.

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
  event.respondWith(fetch(event.request));
});
