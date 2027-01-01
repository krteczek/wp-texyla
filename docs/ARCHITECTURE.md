# Architektura WP Texyla

## Jednoduchý předpoklad

Texyla se v podstatě překlápí do wp-texyla, propojení použije veřejné API wp-texy a přibude jeden soubor, který celou WordPress integraci zařídí.

- **wp-texy** dělá motor a bezpečnostní politiku.
- **Texyla** dělá editor a náhled.
- **Glue soubor** `includes/WpTexyla.php` je jen propojuje.

Žádný REST předpoklad, žádné rozšiřování API wp-texy, žádné úpravy Texyly. Jednoduché automaty, které umí jednu věc a dělají ji dobře.

## Struktura

```text
wp-texyla/
├── wp-texyla.php          bootstrap pluginu
├── includes/
│   └── WpTexyla.php       jediný glue soubor
├── texyla/                překlopený runtime Texyly, ručně se neupravuje
│   ├── MANIFEST.json      zdrojový commit a hashe souborů
│   ├── LICENSE
│   ├── NOTICE
│   ├── PHP/
│   ├── Js/texyla.js
│   ├── config/
│   ├── themes/
│   └── texyla.png
├── tools/                 sync, kontrola syncu, sestavení a kontrola ZIPu
├── tests/
└── docs/
```

Ručně psaný kód, překlopená Texyla a nástroje se nikdy nemíchají.

## Jedna Texyla

Adresář `texyla/` vzniká jen přes `tools/sync-texyla.php` z konkrétního commitu Texyly. Manifest nese zdrojový commit a SHA-256 každého souboru; `tools/check-sync.php` v CI hlídá ruční zásahy, chybějící i přebytečné soubory.

Opravy a novinky vznikají upstream v Texyle a sem se synchronizují. Kopie nesmí být fork, aby se verze nerozjely a nemuselo se udržovat několik verzí Texyly.

Sync vybírá runtime: PHP bez `Publish/`, JS bundle bez source mapy, config, témata jen s používanými ikonami, logo, licenci a NOTICE. Třídu Texy dodává wp-texy, druhá kopie nevzniká.

## Glue soubor

Jedna finální třída `WpTexyla\WpTexyla`, hooky:

- `admin_enqueue_scripts` — načtení `texyla.js` na editační obrazovce,
- filtr `the_editor` — atributy pro textareu `#content`,
- `wp_ajax_wp_texyla_preview` — náhled příspěvku, jen přihlášení,
- `wp_enqueue_scripts` — načtení `texyla.js` na stránce s komentáři,
- filtr `comment_form_field_comment` — atributy pro textareu `#comment`,
- `wp_ajax_wp_texyla_comment_preview` a `wp_ajax_nopriv_wp_texyla_comment_preview` — veřejný náhled komentáře i pro hosty,
- `wp_ajax_wp_texyla_admin_comment_preview` — náhled odpovědi moderátora v administraci, jen přihlášení s `moderate_comments`.

Editor obsahu se zapne jen na `post.php` / `post-new.php`, jen pro post typ z `wp_texy_config()['post_types']` a jen když je příspěvek označený jako Texy, nebo je to `auto-draft` (i starší opuštěný, otevřený přes `post.php`). Jinak zůstane holá textarea a script se nenačte. Bez wp-texy nebo při jiné verzi jeho API editor nenastartuje. Editor odpovědi moderátora (`replycontent`) se navíc zapíná v admin boxu komentáře na editační obrazovce i v seznamu komentářů, nezávisle na tom, zda je příspěvek Texy a zda má otevřené komentáře; nástrojová lišta Classic Editoru se skrývá jen u textarey, kterou Texyla skutečně převzala.

Instance Texy pro editor se skládá jako ve wp-texy Rendereru: locale a render config z `wp_texy_config()`, vlastní syntaxe přes filtr `wp_texy_syntaxes`, efektivní politika ukládajícího z `wp_texy_effective_policy(post_id, aktuální uživatel)`, stejnou cestou jako při uložení. Atributy připraví `Texyla\Editor`.

Výchozí téma je `classic`, filtr `wp_texyla_theme` smí vybrat classic, light nebo modern. Jazyk rozhraní se bere z `get_user_locale()`. Toolbar se nepředává; počítadlo bajtů jen u komentáře, na guest strop z API wp-texy.

## Náhled

Endpoint URL míří na `admin-ajax.php` s `post_id` a nonce vázaným na příspěvek v query. Texyla JS vlastní hlavičky neumí, takže nonce v URL je cena za nezměněnou Texylu.

Handler před čtením těla ověří nonce, `current_user_can('edit_post', $post_id)` a způsobilost příspěvku. Autora nikdy nebere od klienta.

Klientská `texyConfig` se zahodí. Glue přečte tělo omezeně na limit, vezme z něj jen `text`, sestaví nové tělo kontraktu v2 se serverovou konfigurací z `Config::extract()` a předá ho nezměněnému `Texyla\Endpoint`. Jako druhá pojistka jde endpointu dynamický serverový strop z téže efektivní politiky. Klient tak konfiguraci náhledu ovlivnit nemůže.

Zpracovávaný text se omezuje stejně jako v Texyle: strop 80 KiB (81920 B) na celé tělo náhledového požadavku, text plus konfigurace. Důvodem je paměť Texy, která u hustého značkování roste zhruba 1 MB na 1 KB vstupu, takže větší limit by na běžném `memory_limit=128M` shodil worker. Limit se nezvedá k 1 MiB zdroje ve wp-texy a předdefinovaná konstanta `TEXYLA_MAX_REQUEST_SIZE` ho nad 80 KiB nezvedne. Delší příspěvek jde editovat a uložit, náhled textu nad zhruba 75 KB (po odečtení konfigurace) vrátí chybu 413.

## Vědomé meze první verze

- Editor obsahu příspěvku v administraci, editor komentáře na frontendu i pro hosty a editor odpovědi moderátora v administraci. Excerpt ne.
- Vlastní syntaxe z `wp_texy_syntaxes` náhled nevykreslí, protože Endpoint vytváří holou Texy. Toolbar je stejně nezná.
- Náhled se vkládá přes `innerHTML`, ale politika je zúžená podle ukládajícího, takže nikdo neuvidí HTML širší, než jaké by sám směl uložit.
- Žádné nastavení ani `uninstall.php`; plugin si nic neukládá.

## Balíček

Composer je jen vývojový. Produkční ZIP obsahuje bootstrap, glue, překlopenou Texylu, jazyky, readme, licenci a changelog. Neobsahuje `vendor/`, testy, nástroje ani dokumentaci. Sestavení je deterministické.

## Komentáře

Editor v komentářích se zapne jen když majitel komentáře ve wp-texy vědomě zapnul (`wp_texy_config()['comments']`), příspěvek má komentáře povolené a host smí komentovat. Komentáře finálně renderuje wp-texy guest profilem, takže náhled používá tutéž cestu `wp_texy_policy()` bez kontextu a nikdy není širší než finální render.

Náhled komentáře má dvě cesty se společnou guest politikou a společným guest stropem délky:

- **Veřejný náhled** (`wp_ajax_wp_texyla_comment_preview` i `nopriv`) pro frontend formulář komentáře, vázaný na konkrétní příspěvek nonce a způsobilostí komentovat.
- **Admin náhled odpovědi moderátora** (`wp_ajax_wp_texyla_admin_comment_preview`) pro `replycontent` v admin boxu komentáře a v seznamu komentářů. Příspěvek se tam určí až kliknutím, takže náhled nemá `post_id`; místo něj hlídá přihlášení, capability `moderate_comments` a vlastní nonce. Moderátor nedostává privilegovanou politiku: odpověď se náhledově interpretuje stejně jako běžný komentář, guest profilem.

Obě cesty hlídá rate limit přes transient, výchozí 30 požadavků za minutu, přihlášený podle uživatele, host podle hashe IP; filtr `wp_texyla_comment_preview_rate_limit` ho umí změnit, vědomá nula nebo záporné číslo vypnout, neplatná hodnota se vrací na výchozích 30. Text nad guest strop `guest_source_limit` z API wp-texy náhled odmítne s 413, protože finální render by ho stejně vypsal escapovaný. Počítadlo bajtů editoru ukazuje tentýž strop.
