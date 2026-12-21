# Livegang nieuwe vzvvoetbal.nl

Stappenplan om de nieuwe site van `/test/` naar de echte site te brengen.
Reken op ongeveer een uur. Kies een rustig moment, bijvoorbeeld een doordeweekse avond.

## Vooraf (op je computer)

- [ ] Alles op de testsite nog één keer nagelopen: homepage, een paar teampagina's, lid worden, contact, gedragsregels, beheer, agenda-link.
- [ ] Teksten zijn in het beheer op de testsite bijgewerkt. Die neem je straks mee.
- [ ] Bouw de echte versie:

  ```
  npm run build
  ```

  De site staat dan in de map `dist`. Gebruik **niet** `dist-test`: daarin wijst alles naar `/test/`.

## 1. Reservekopie maken

- [ ] Download via FileZilla de hele webmap van de server naar je computer, bijvoorbeeld naar `backup-2026-xx-xx`.
- [ ] Maak een export van de Textpattern-database via het controlepaneel van je hosting (phpMyAdmin → Exporteren).
- [ ] Bewaar de originele `.htaccess` van de server apart. Kijk of daar regels in staan die de hosting nodig heeft (bijv. PHP-versie of `AddHandler`). Zet die regels straks bovenaan de nieuwe `.htaccess`.

## 2. Oude site opzij zetten

Maak op de server een map `_oud` en verplaats daar de Textpattern-bestanden naartoe:

- [ ] `index.php` (belangrijk: anders blijft Textpattern de homepage tonen)
- [ ] `textpattern/`
- [ ] `css.php`, `rpc/` en andere Textpattern-bestanden
- [ ] de oude `.htaccess`

**Laat staan:**

- `voetbal.nl/` met de mappen `cache/`, `teamfoto/` en `logos/` (Sportlink-gegevens en teamfoto's)
- `images/` en `files/` (oude afbeeldingen en documenten waar nog naar gelinkt kan worden)
- `test/` (opruimen kan straks, zie stap 7)

## 3. Nieuwe site uploaden

- [ ] Upload de **inhoud** van `dist/` naar de webmap: de bestanden en mappen zelf, niet de map `dist` als geheel.
- [ ] Overschrijven mag. In `voetbal.nl/` worden de scripts vervangen door de nieuwe versies (`update_teams_cache.php`, `ververs.php`, `aanmelden.php`, `agenda.php`). De cache en teamfoto's blijven staan.
- [ ] Controleer dat `.htaccess` en `beheer/.htaccess` mee zijn gegaan. FileZilla verbergt bestanden die met een punt beginnen soms: zet dan **Server → Weergave van verborgen bestanden forceren** aan.

## 4. Teksten en beheerders overzetten

**Teksten:**

- [ ] Kopieer de bestanden uit `/test/inhoud/` naar `/inhoud/` (download naar je computer, upload in de nieuwe map).
  Sla je dit over, dan staan de standaardteksten op de site en moet je ze opnieuw invoeren.

**Beheerders**, kies één van twee:

- **Opnieuw instellen (eenvoudigst):** open `https://www.vzvvoetbal.nl/beheer/`. Er verschijnt een `eenmalige-code.php` in `/beheer/`. Open die in FileZilla, neem de code over en maak jezelf opnieuw beheerder. Voeg daarna de andere gebruikers toe.
- **Meenemen van test:** de gebruikers staan in de map `vzv-beheer-test` (naast je webmap, als de hosting dat toestaat) of anders in `/test/beheer-data/`. Kopieer `gebruikers.php` naar `vzv-beheer` (naast de webmap) of `/beheer-data/`, afhankelijk van welke van de twee bij test gebruikt werd.

**Mail-instellingen:** kopieer `mail.php` op dezelfde manier mee, of vul de SMTP-gegevens opnieuw in bij Beheer → Mail-instellingen. Stuur daarna een testmail.

## 5. Controleren

- [ ] `https://www.vzvvoetbal.nl/` laadt, met programma, teams en eventuele afgelastingen.
- [ ] `http://vzvvoetbal.nl` stuurt door naar `https://www.vzvvoetbal.nl`.
- [ ] Oude adressen werken nog: `/lid`, `/contact`, `/teams?team=vzv-2`, `/afgelastingen`, een oude gedragsregel-link.
- [ ] Een teampagina toont foto, programma, uitslagen en stand.
- [ ] Lid worden: het formulier laadt (nationaliteiten en controlevraag verschijnen). **Doe geen nepaanmelding**: die komt echt in Sportlink.
- [ ] Beheer: inloggen, een mededeling plaatsen, controleren op de homepage, en weer weghalen.
- [ ] Agenda: `https://www.vzvvoetbal.nl/voetbal.nl/agenda.php` downloadt een agenda met wedstrijden.
- [ ] Mobiel: de site op je telefoon bekijken, inclusief het menu.
- [ ] Controleer na een kwartier of de bestanden in `voetbal.nl/cache/` een nieuwe datum hebben (het verversen werkt).

## 6. Als het misgaat

Terug naar de oude site:

1. Verplaats de nieuwe bestanden naar een map `_nieuw` (laat `voetbal.nl/`, `images/`, `files/` staan).
2. Zet de inhoud van `_oud` terug in de webmap.
3. Zet het oude `voetbal.nl/update_teams_cache.php` terug uit je reservekopie.

## 7. Opruimen (na een week of twee als alles goed draait)

- [ ] Map `test/` op de server verwijderen, en ook `vzv-beheer-test` naast de webmap (als die bestaat).
- [ ] Iedereen die zich op de agenda-link met `/test/` heeft geabonneerd, moet zich opnieuw abonneren via de echte site.
- [ ] Map `_oud` verwijderen (je hebt de reservekopie nog).
- [ ] Textpattern-database verwijderen in het controlepaneel (de export bewaar je).
- [ ] Op je eigen computer de map `oud/` verwijderen: daarin staan wachtwoorden van de oude site.
- [ ] Eventueel het wachtwoord van de oude Textpattern-database en het Sportlink-account wijzigen, omdat die in oude bestanden stonden.
