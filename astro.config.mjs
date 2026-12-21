import { defineConfig } from 'astro/config';
import { readFile, rm, writeFile } from 'node:fs/promises';

let basis = '';

// Na het bouwen: voorbeeldgegevens weghalen en .htaccess laten kloppen voor een submap.
const naBouwen = {
  name: 'na-bouwen',
  hooks: {
    'astro:config:done': ({ config }) => {
      basis = config.base.replace(/\/$/, '');
    },
    'astro:build:done': async ({ dir }) => {
      // Voorbeeldgegevens zijn alleen voor lokaal testen; ze horen niet op de server.
      await rm(new URL('cache-voorbeeld/', dir), { recursive: true, force: true });

      if (basis) {
        const htaccess = new URL('.htaccess', dir);
        const regels = (await readFile(htaccess, 'utf8'))
          .replace(/(RewriteRule \S+ )\//g, `$1${basis}/`)
          .concat('\n# Testversie: niet in zoekmachines\n<IfModule mod_headers.c>\n    Header set X-Robots-Tag "noindex, nofollow"\n</IfModule>\n');
        await writeFile(htaccess, regels);
      }
    },
  },
};

export default defineConfig({
  site: 'https://www.vzvvoetbal.nl',
  // Elke pagina wordt een map met index.html, zodat Apache /contact en /contact/ allebei serveert.
  build: { format: 'directory' },
  integrations: [naBouwen],
});
