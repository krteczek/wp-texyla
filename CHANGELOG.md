# Changelog

Všechny podstatné změny projektu WP Texyla.

## [Unreleased]

### Fixed

- Editor odpovědi moderátora v admin boxu komentáře na editační obrazovce příspěvku funguje i při uzavřených komentářích příspěvku, stejně jako v seznamu komentářů; guest náhled a strop zůstávají.
- Neplatná hodnota filtru `wp_texyla_comment_preview_rate_limit` už rate limit nevypne, platí výchozí 30 požadavků za minutu. Vypnutí je jen vědomá nula nebo záporné číslo.

## [0.1.2] - 2026-12-28

### Fixed

- Odkazy na dokumentaci v O Texyle míří na živou dokumentaci texyla.krteczek.cz podle jazyka editoru, ne do neexistujícího `texyla/doc/cs/*.md` (404). Runtime přesynchronizovaný z Texyla develop `9b1a983`. (#2)

## [0.1.1] - 2026-12-28

### Fixed

- Editor Texyla i v admin boxu komentáře na editační obrazovce příspěvku a v odpovědi moderátora v seznamu komentářů (`replycontent`, náhled přes admin variantu bez post_id), se stejným guest náhledem a stropem jako frontend komentář. HTML quicktags v tom boxu vypíná wp-texy. V administraci se editor roztáhne na celou šířku boxu, strop 48rem z tématu zůstává frontendu komentářů.

## [0.1.0] - 2026-12-25

### Added

- Skelet pluginu: bootstrap, jeden glue soubor, překlopený runtime Texyly se sync manifestem, nástroje pro sync, kontrolu a deterministický ZIP, testy a CI.
- Editor obsahu příspěvku v administraci pro Texy post typy a náhled přes `admin-ajax.php` s limitem 160 KiB na celé tělo požadavku.
- Překlopený runtime Texyly synchronizovaný z vydané verze 2.0.0; efektivní politika náhledu z `wp_texy_effective_policy()`, serverový strop kryje i schémata URL.
- Editor v komentářích i pro hosty, když jsou komentáře ve wp-texy zapnuté: guest politika, rate limit veřejného náhledu a guest strop délky textu s počítadlem bajtů.

### Fixed

- Atributy editoru včetně nonce se vkládají jen na editační obrazovce příspěvku v administraci a jen uživateli s oprávněním příspěvek upravovat; skript editoru se načítá za stejných podmínek.
- Předdefinovaná konstanta `TEXYLA_MAX_REQUEST_SIZE` už limit náhledu nad 160 KiB nezvedne.
- Náhled používá emotikonovou mapu z instance Texy finálního renderu, ne externí konfiguraci samostatné Texyly.
- Autoloader odmítá názvy tříd, které nejsou platné segmenty názvu třídy.
- Vkládání atributů do textarey zvládá znak `>` v hodnotě atributu.
