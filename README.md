# WP Texyla

WordPress editor Texyla nad veřejným API pluginu [WP Texy!](https://github.com/krteczek/wp-texy).

WP Texy! dělá motor a bezpečnostní politiku. Texyla dělá editor a náhled. WP Texyla je jen propojuje jedním glue souborem.

## Požadavky

- WordPress 7.x, minimálně 7.0
- PHP 8.4 nebo novější
- aktivní plugin WP Texy! s veřejným API verze 1

## Jak to funguje

- Editor se zapne v administraci u příspěvku Texy post typu, který je označený jako Texy, nebo u nového příspěvku.
- Když jsou ve WP Texy! zapnuté komentáře, editor se zapne i v komentářovém formuláři, včetně hostů; náhled drží guest politiku, rate limit a guest strop délky textu.
- Konfigurace editoru vzniká na serveru z politiky příspěvku zúžené podle aktuálního uživatele.
- Náhled běží přes `admin-ajax.php` a nezměněný endpoint Texyly. Klientskou konfiguraci náhledu server zahazuje a nahrazuje vlastní.
- Limit náhledového požadavku je 80 KiB na celé tělo, stejně jako v samostatné Texyle; drží paměť Texy pod běžným limitem 128M. Delší příspěvek jde uložit, náhled nad zhruba 75 KB textu vrátí chybu 413.

## Vývoj

Adresář `texyla/` je překlopený runtime Texyly a ručně se neupravuje. Aktualizace znamená nový sync z konkrétního commitu Texyly:

```bash
php tools/sync-texyla.php ../Texyla
php tools/check-sync.php
```

Produkční ZIP:

```bash
php tools/build-zip.php
php tools/check-package.php build/wp-texyla.zip
```

Podrobnosti návrhu jsou v [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).
