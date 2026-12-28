# Test van de SZVV-koppeling

Hier staan opgeslagen pagina's van szvv.nl (december 2026) en een test voor
`public/voetbal.nl/zaal.php` (jeugdwintercompetitie) en `zaalvoetbal.php` (zaalvoetbal ZVV VZV).

```
php tests/szvv/test.php
```

De test leest de opgeslagen pagina's, en ook varianten met een andere opmaak (extra kolommen,
verborgen regels weg, kolommen in een andere volgorde, andere namen in de kopregel). Daar moet
hetzelfde uitkomen. Kapotte varianten moeten worden afgekeurd.

## Als SZVV iets verandert

Op de site blijven dan de laatste goede gegevens staan (de jeugdstand wordt zo nodig zelf uitgerekend
uit de uitslagen) en er komt na 3 uur een mail naar het adres in `voetbal.nl/google/meldadres.txt`.
Wat er misgaat staat ook in https://www.vzvvoetbal.nl/voetbal.nl/cache/szvv-status.json.

1. Sla de nieuwe pagina op in deze map (zelfde naam), bijvoorbeeld:
   `curl -A "VZV website (vzvvoetbal.nl)" -o tests/szvv/jwc_standen.htm https://szvv.nl/jeugd/jwc_standen.htm`
   Zaalvoetbal-standen: `curl -d "comp=11&submit=OK" -o tests/szvv/stand-11.htm https://szvv.nl/standen/standen.php`
2. `php tests/szvv/test.php` laat zien wat er niet meer lukt.
3. Pas `zaal.php` / `zaalvoetbal.php` (of de gedeelde hulpjes in `szvv.php`) aan tot alles weer slaagt,
   controleer de uitkomst, en maak dan `verwacht.json` opnieuw: `php tests/szvv/test.php --bijwerken`.
