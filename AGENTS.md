# WP Texyla — instrukce pro AI a vývojové agenty

Projekt: WP Texyla, WordPress editor Texyla nad veřejným API pluginu WP Texy!.
Hlavní větev: `main`.
Jazyk komunikace: čeština.

## Základní pravidla

1. Před prací ověř aktuální stav repozitáře, větev a necommitnuté změny.
2. Jednoduché řešení: jednoduché automaty, které umí jednu věc a dělají ji dobře.
3. wp-texy dělá motor a bezpečnostní politiku, Texyla editor a náhled, glue soubor je jen propojuje.
4. Nepředpokládej WordPress REST API. Náhled běží přes `admin-ajax.php` a nezměněný `Texyla\Endpoint`.
5. Nerozšiřuj API wp-texy ani neupravuj Texylu kvůli wp-texyla bez výslovného rozhodnutí vlastníka.
6. Adresář `texyla/` je překlopený runtime Texyly. Ručně se neupravuje; vzniká jen přes `tools/sync-texyla.php` z konkrétního commitu a hlídá ho manifest.
7. Jedna Texyla k údržbě: opravy vznikají upstream v Texyle a sem se synchronizují. Kopie nesmí být fork.
8. Bez výslovného požadavku vlastníka neprováděj commit, push ani jiné nevratné operace.
9. Workflow soubory pod `.github/workflows/` může GitHub integrace odmítnout; připrav přesný obsah pro ruční vložení a nezkoušej push opakovaně.

## Platforma

- WordPress 7.x, minimálně 7.0. Starší ani hlavní verze 8 se nepodporují, dokud projekt nerozhodne jinak.
- PHP >= 8.4.
- Závislost na pluginu wp-texy a jeho veřejném API verze 1. Třídu Texy dodává wp-texy; druhá kopie Texy v balíčku nesmí vzniknout.
- Composer je jen vývojový. Produkční ZIP neobsahuje `vendor/`, testy, nástroje ani dokumentaci.

## Bezpečnost náhledu

- Handler náhledu příspěvku je jen pro přihlášené uživatele. Náhled komentáře má i `nopriv` variantu pro hosty, protože editor v komentářích má být i pro ně; hlídá ho rate limit a guest strop délky textu z API wp-texy.
- Před čtením těla ověř nonce vázaný na příspěvek a způsobilost; u příspěvku navíc `current_user_can('edit_post', $post_id)`, u komentáře zapnuté komentáře ve wp-texy, povolené komentáře příspěvku a případnou registraci.
- Autora obsahu bere server z databáze přes API wp-texy, nikdy od klienta.
- Klientská `texyConfig` není autorita. Glue ji zahodí a endpointu předá serverovou konfiguraci z efektivní politiky, zúžené i podle ukládajícího.
- Zpracovávaný text se omezuje stejně jako v Texyle: strop 80 KiB na celé tělo náhledového požadavku, kvůli paměti Texy (zhruba 1 MB na 1 KB hustého značkování). Limit se nezvedá k 1 MiB zdroje ve wp-texy.
- Bez wp-texy nebo při nekompatibilním API editor nenastartuje a zůstane holá textarea.

## Testování

- Jednotkové testy a PHPStan běží na PHP 8.4, 8.5 a 8.6.
- Integrační testy běží proti WordPressu 7.0 a 7.2 s aktivním wp-texy i wp-texyla.
- Kontrola sync manifestu a deterministický ZIP jsou součástí CI.
- Nikdy netvrď, že testy prošly, pokud nebyly skutečně spuštěny nebo ověřeny v CI.
