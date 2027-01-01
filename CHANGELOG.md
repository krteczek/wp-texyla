# Changelog

Všechny podstatné změny projektu WP Texyla.

## [0.1.3] - 2027-01-01

### Added

- Značkové assety v `assets/` (ikona a banner, SVG a PNG) zahrnuté do plugin ZIPu; tytéž soubory jsou v `.wordpress-org/` pro adresář WordPress.org.

### Changed

- Limit náhledového požadavku snížen ze 160 KiB na 80 KiB (81920 B), stejně jako v samostatné Texyle. Texy u hustého značkování spotřebuje zhruba 1 MB paměti na 1 KB vstupu, takže 160 KiB mohlo na běžném `memory_limit=128M` shodit worker. Delší příspěvek jde dál editovat a uložit, náhled textu nad zhruba 75 KB vrátí chybu 413. Guest strop komentářů 16384 B se nemění.

- Runtime Texyly přesynchronizovaný z Texyla develop `f295104`: jazykové balíčky se stahují po částech a limit 256 KiB se kontroluje už během přenosu, ne až po stažení celého obsahu.
- CI integrační testy berou wp-texy podle větve: develop proti developu wp-texy, main a vydání proti mainu wp-texy, bez ručního přepínání při překlopení do main. Release ověření čisté instalace stahuje konkrétní vydanou verzi wp-texy 0.2.2 místo `releases/latest`.

### Added

- Integrační testy AJAX handlerů náhledu přes skutečné HTTP dispatchování `admin-ajax.php`: anonymní náhled komentáře s guest politikou, odmítnutí nad guest strop 16384 B, rate limit, neplatný nonce, náhled příspěvku bez oprávnění a admin náhled odpovědi moderátora včetně odmítnutí bez `moderate_comments`, GET bez spotřebování rate limitu a padající cizí filtry syntaxí i rate limitu.

### Fixed

- Editor odpovědi moderátora v admin boxu komentáře na editační obrazovce příspěvku funguje i při uzavřených komentářích příspěvku, stejně jako v seznamu komentářů; guest náhled a strop zůstávají.
- Neplatná hodnota filtru `wp_texyla_comment_preview_rate_limit` už rate limit nevypne, platí výchozí 30 požadavků za minutu. Vypnutí je jen vědomá nula nebo záporné číslo.
- Výjimka v cizím filtru `wp_texy_syntaxes` ani ve filtru rate limitu už náhled neshodí; u syntaxí se pokračuje bez vlastních registrátorů, u rate limitu platí výchozí 30 požadavků za minutu.
- Náhled přijímá jen POST; jiná metoda dostane 405 hned na dveřích a nespotřebuje rate limit určený renderování, takže cizí GET požadavky nevyčerpají limit návštěvníka. Registrátor vlastních syntaxí, který vyhodí výjimku, už náhled neshodí, politika se aplikuje dál bez něj.
- Rate limit náhledu komentáře skutečně zabírá i s transientem z databáze, který WordPress vrací jako řetězec; dřív se čítač při každém požadavku resetoval na nulu.
- Nástrojová lišta Classic Editoru se v administraci skrývá jen u textarey, kterou Texyla skutečně převzala. U ne-Texy příspěvku se zapnutými komentáři zůstává lišta klasického editoru obsahu a u Texy příspěvku s vypnutými komentáři lišta klasické odpovědi moderátora.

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
