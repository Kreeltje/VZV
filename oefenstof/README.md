# VZV Oefenstof

Webapplicatie voor trainers van VZV Voetbal om trainingsoefeningen op te slaan
en op te vragen per team (JO8, JO9, ...), met login voor trainers.

## Wat kan het?

- Inloggen voor trainers (accounts worden door een beheerder aangemaakt)
- Oefening toevoegen met: titel, beschrijving, materiaal, aantal spelers,
  categorie, team(s), vrije tags
- Video toevoegen op **twee manieren**:
  - Link plakken (TikTok, Instagram, YouTube, Facebook) — deze worden
    allemaal direct op de pagina getoond, je hoeft er niet voor weg te klikken
  - Zelf een video-bestand uploaden (mp4/mov/webm)
- **Bron-archivering bij een link**: titel, maker en een thumbnail-afbeelding
  worden automatisch opgehaald en lokaal bewaard (betrouwbaar voor YouTube en
  TikTok, via hun publieke oEmbed; voor Instagram/Facebook is dat sinds hun
  API-wijziging niet meer mogelijk zonder eigen Meta-app-toegang). Daarnaast
  kan een trainer optioneel zelf een back-up videobestand toevoegen, ook als
  de oefening als "link" staat — zo blijft de oefening bruikbaar, ook als de
  originele post ooit verwijderd wordt.
- Filteren op team, categorie en vrij zoeken (titel/beschrijving/tag) —
  **de laatst gebruikte team- en categoriefilter wordt per trainer onthouden**
  en staat er automatisch weer bij een volgend bezoek
- Duimpje-omhoog waardering, zodat de beste oefeningen opvallen
- Oefening bewerken en verwijderen (door de trainer die hem toevoegde, of een beheerder) — inclusief video vervangen
- **Trainingen samenstellen en delen**: verzamel een aantal oefeningen voor
  een trainingsavond in een "mandje", zet ze in de gewenste volgorde
  (omhoog/omlaag-knoppen), geef de training een naam + datum en deel 'm als
  geheel via een link. Per training kies je of de link ook zonder inloggen
  werkt (handig om te appen naar een assistent-trainer of ouder) of alleen
  voor ingelogde trainers. Overzicht van je eigen gedeelde trainingen op
  "Mijn trainingen" — gesorteerd op datum, dus ook bruikbaar als geschiedenis
  van wat er wanneer is getraind — met kopieerbare link, bewerken (naam,
  datum, volgorde, welke oefeningen), aan/uit zetten van extern delen, en
  verwijderen. Optioneel kun je per oefening binnen de training een vaste
  trainer toewijzen (handig bij een estafette-/circuitvorm waarbij spelers in
  groepen langs stations draaien en elk station door een eigen trainer wordt
  begeleid) — dit is zichtbaar op de gedeelde trainingspagina.
- Beheerpaneel om trainers-accounts aan te maken/deactiveren
- **Installeerbaar als app** op zowel iOS als Android (Progressive Web App):
  een icoon op het beginscherm, opent zonder browserbalken. Zie
  "Installeren als app" verderop voor hoe trainers dit zelf doen.

## Installeren als app (iOS en Android)

De site is een Progressive Web App (PWA): geen aparte App Store/Play
Store-installatie nodig, trainers voegen 'm vanuit de browser toe.

**Android (Chrome):**
1. Open `oefenstof.vzvvoetbal.nl` in Chrome.
2. Tik op het menu (de drie puntjes) → **"App installeren"** (of Chrome
   toont vanzelf een installatie-balkje onderin).

**iOS (Safari):**
1. Open de site in **Safari** (dit werkt niet vanuit Chrome op iOS).
2. Tik op het deel-icoon (vierkantje met pijl omhoog) onderin.
3. Kies **"Zet op beginscherm"**.

Eenmaal geïnstalleerd opent de site als een losse app (eigen icoon, geen
adresbalk), maar blijft gewoon via internet werken — er wordt bewust niets
lokaal gecachet (zie `sw.js`), zodat trainers nooit verouderde informatie
zien.

**Techniek erachter:** `manifest.json` (app-naam, kleur, iconen),
`assets/img/icon-*.png` (gegenereerd uit het logo) en een minimale
`sw.js` (service worker — puur om installeerbaar te zijn, cachet niets).
Deze bestanden horen in de hoofdmap van het subdomein, net als `index.php`.

## Huisstijl: logo en kleuren

Het VZV-logo staat al op `assets/img/logo.png` en de kleuren zijn ingesteld
op het exacte rood uit het logo (`#e3000f`). Je hoeft hier dus niets meer
voor te doen — dit gebeurt automatisch zodra je de bestanden uploadt.

Wil je de kleur later toch aanpassen (bijv. na een huisstijl-wijziging),
pas dan de variabele `--vzv-rood` bovenaan `assets/css/style.css` aan.

## 1. Subdomein instellen

Je koos `oefenstof.vzvvoetbal.nl` (zie ook de databasenaam `vzvvoe1q_oefenstof`
in `config.php`). Hosting loopt bij Neostrada, via cPanel:

1. Log in op cPanel (via het Neostrada klantenpaneel, of rechtstreeks op
   `https://<jouw-server>:2083`).
2. Ga naar **Domeinen** → **Subdomeinen** ("Subdomains").
3. Maak subdomein `oefenstof` aan bij hoofddomein `vzvvoetbal.nl`. cPanel
   stelt automatisch een documentmap voor (bijv. `oefenstof.vzvvoetbal.nl`
   onder je homedirectory) — die map is straks de plek voor stap 3.
4. Ga naar **Beveiliging** → **SSL/TLS Status**, vink het nieuwe subdomein
   aan en klik op **Run AutoSSL** (of wacht tot cPanel dit automatisch
   oppakt) om een gratis Let's Encrypt-certificaat te krijgen, zodat je
   `https://oefenstof.vzvvoetbal.nl` hebt.

## 2. Database aanmaken

1. Ga in cPanel naar **Databases** → **MySQL® Databases**.
2. Maak een nieuwe database aan (cPanel plakt automatisch je account-prefix
   ervoor, vandaar `vzvvoe1q_oefenstof`).
3. Maak onder **MySQL Users** een gebruiker aan (ook met dat prefix, bijv.
   `vzvvoe1q_oefenstof`), en koppel deze onder **Add User to Database** met
   **All Privileges** aan de zojuist gemaakte database.
4. Ga naar **phpMyAdmin** (icoon op het cPanel-dashboard), selecteer de
   database en importeer `schema.sql` via de **Import**-tab.
5. Noteer databasenaam, gebruikersnaam, wachtwoord — dit staat al goed in
   `config.php` (host is meestal gewoon `localhost` bij cPanel-hosting).

## 3. Bestanden uploaden

Upload de hele inhoud van deze map naar de documentmap van het subdomein
(de map die cPanel bij stap 1.3 aanmaakte, bijv. `oefenstof.vzvvoetbal.nl`
onder je homedirectory) — via **Bestanden** → **Bestandsbeheer** ("File
Manager") in cPanel, of via FTP (inloggegevens vind je bij **FTP-accounts**
in cPanel).

**Let op:** upload ook de verborgen bestanden `uploads/.htaccess` — zet
Bestandsbeheer op "verborgen bestanden tonen" (instelling rechtsboven), anders
zie je `.htaccess`-bestanden niet staan.

## 4. Configuratie

1. Kopieer `config.example.php` naar `config.php` op de server (niet in Git!).
2. Vul de databasegegevens in.
3. Zet `UPLOAD_DIR` en `SITE_URL` goed (staat al klaar voor dit subdomein).

## 5. Upload-limiet controleren (belangrijk voor eigen video's)

De standaard PHP-limiet voor uploads is vaak lager dan 100 MB. Bij cPanel
regel je dit het makkelijkst via **Software** → **MultiPHP INI Editor**:

1. Kies onder **Editor Mode** het subdomein `oefenstof.vzvvoetbal.nl`.
2. Zet daar: `upload_max_filesize = 100M`, `post_max_size = 105M`,
   `max_execution_time = 120`, en sla op — dit werkt direct, geen herstart nodig.

Werkt dat om wat voor reden niet (sommige cPanel-configuraties staan dit per
domein niet toe), zet dan als alternatief een `.user.ini` bestand in de
hoofdmap van het subdomein met dezelfde drie regels:

```ini
upload_max_filesize = 100M
post_max_size = 105M
max_execution_time = 120
```

Als video's van trainers vaak groter zijn dan ~100 MB, overweeg dan om
trainers te vragen die liever als link te delen (bijv. via een privé
YouTube-upload) in plaats van rechtstreeks te uploaden — dat scheelt
serverruimte en laadtijd voor iedereen.

## 6. Eerste trainer-account aanmaken

Er is geen open registratie — dat is expres, zodat alleen echte trainers
toegang hebben. Maak het eerste (beheerders-)account handmatig aan via
phpMyAdmin:

```sql
-- Wachtwoord-hash genereer je met dit PHP-snippet (lokaal draaien):
-- <?php echo password_hash('kies-een-sterk-wachtwoord', PASSWORD_DEFAULT);

INSERT INTO trainers (naam, email, wachtwoord_hash, is_admin)
VALUES ('Krijn', 'krijn@vzvvoetbal.nl', '<geplakte-hash>', 1);
```

Daarna kun je via **Beheer** in de site zelf de overige trainers toevoegen —
dat hoeft dus maar één keer met de hand.

## Mapstructuur

```
vzv-oefeningen/
├── admin/beheer.php        Trainers-accounts beheren
├── assets/css/style.css    Eigen stijl bovenop Bootstrap
├── includes/
│   ├── auth.php            Login, sessies, CSRF-bescherming
│   ├── db.php               Database-connectie
│   ├── helpers.php          Hulp-functies (embed-detectie, archivering, escaping, etc.)
│   ├── header.php / footer.php  Gedeelde layout
│   ├── video_weergave.php  Herbruikbaar video-blok (embed/upload/back-up/archief)
├── uploads/                 Hier komen geüploade video's + thumbnails (met .htaccess-beveiliging)
├── config.example.php       Kopieer naar config.php
├── schema.sql                Database structuur + standaard teams/categorieën
├── index.php                 Overzicht met filters
├── login.php / logout.php
├── oefening_toevoegen.php / oefening_bekijken.php / oefening_bewerken.php
├── mandje.php                 Verwerkt toevoegen/verwijderen/herschikken in een training
├── training_samenstellen.php  Mandje afronden (naam, datum, volgorde) en delen — ook voor bewerken
├── mijn_trainingen.php        Overzicht van je gedeelde trainingen + link (= geschiedenis per datum)
├── training_bekijken.php      De gedeelde training-pagina zelf (evt. zonder login)
├── manifest.json               App-naam, kleur en iconen (PWA)
├── sw.js                        Service worker (alleen voor installeerbaarheid, cachet niets)
└── assets/img/icon-*.png, apple-touch-icon.png  App-iconen, gegenereerd uit logo.png
```

## Video-embeds: wat werkt en wat niet

Alle vier de platformen worden nu rechtstreeks op de pagina getoond:

- **YouTube**: altijd, via de gewone embed.
- **TikTok**: werkt voor normale video-links (met `/video/123...` erin).
  Verkorte links (`vm.tiktok.com/...`) probeert de server eerst zelf te
  herleiden naar de volledige link — dit vereist dat de PHP-extensie `curl`
  actief is op de hosting (bij cPanel-hosting zoals Neostrada standaard het geval). Lukt dat niet,
  dan valt de pagina terug op een "Bekijk op TikTok"-knop.
- **Facebook**: werkt voor publieke video's via het officiële embed-plugin.
- **Instagram**: werkt voor publieke reels/posts via Instagram's eigen
  embed-script. Bij afgeschermde accounts of verwijderde posts toont
  Instagram zelf een foutmelding in het ingebedde vlak.

**Let op:** deze embeds laden scripts/iframes van TikTok, Facebook en
Instagram zelf, die daarbij hun eigen cookies kunnen zetten. Omdat de site
alleen toegankelijk is voor ingelogde trainers (geen publieke bezoekers) is
dat voor dit gebruik geen probleem, maar goed om te weten mocht je de site
ooit breder openstellen.

## Database bijwerken op een al-lopende site

Draait de site al (zoals nu op `oefenstof.vzvvoetbal.nl`)? Voer dan eenmalig
de migratiebestanden uit via phpMyAdmin (Import- of SQL-tab) op je bestaande
database, **voordat** je de nieuwe PHP-bestanden uploadt, in deze volgorde:

1. `migratie_2026-09_filters_archief.sql` — filter-onthouden en bron-archivering
2. `migratie_2026-09_trainingen.sql` — trainingen samenstellen en delen
3. `migratie_2026-09_trainer_stations.sql` — vaste trainer per oefening binnen een training (estafettevorm)

Geen van deze verwijdert bestaande data. Upload daarna gewoon alle
gewijzigde/nieuwe PHP-bestanden (deze scripts zelf hoeven niet mee naar de
server).

## Mogelijke uitbreidingen later

- Eigen "favorieten"-lijst per trainer
- Exporteren van een training als PDF om mee te nemen naar het veld
- Trainingsgeschiedenis doorzoekbaar maken per team (bijv. "wat heeft JO10 in september gedaan?")
