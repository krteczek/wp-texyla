<?php

declare(strict_types=1);

namespace Texyla;

/**
 * Sdílená pravidla přenosového kontraktu konfigurace (podporované klíče a meze hodnot).
 *
 * Interní třída.
 *
 * @internal
 */
final class TexyConfigRules
{
    /**
     * Meze `hyphenationWordLimit`: Texy z něj skládá kvantifikátor
     * regulárního výrazu (`{limit,}`). Záporná hodnota by vzor rozbila
     * a PCRE2 v kvantifikátoru dovoluje jen hodnoty menší než 65536,
     * takže větší limit by při renderu s dělením slov selhal.
     */
    public const MIN_HYPHENATION_WORD_LIMIT = 0;
    public const MAX_HYPHENATION_WORD_LIMIT = 65535;

    /**
     * Největší celé číslo, které přesně reprezentuje i JavaScript
     * (`Number.MAX_SAFE_INTEGER`). Celočíselná nastavení kontraktu
     * (např. `lineWrap`) musí být v tomto rozsahu, aby PHP a JS
     * přijímaly stejnou množinu čísel.
     */
    public const MAX_SAFE_INTEGER = 9007199254740991;

    /**
     * Nejdelší povolený vzor URL politiky (v bajtech). Vzor se spouští
     * na serveru na každou URL, proto má délkový limit; velikost
     * ostatních položek omezuje jen strop těla požadavku.
     */
    public const MAX_URL_PATTERN_LENGTH = 1024;

    /**
     * Meze `htmlOutput.baseIndent`: Texy odsazuje přes
     * `str_repeat("\t", baseIndent)`, takže záporná hodnota by spadla
     * a neomezená kladná hodnota od klienta by na endpointu znamenala
     * pokus o alokaci obřího řetězce (vyčerpání paměti). Horní mez
     * 100 je vlastní ochrana endpointu Texyly inspirovaná interním
     * MaxIndent Texy – není to horní mez Texy: MaxIndent omezuje jen
     * další vnořování, ne počáteční hodnotu, a u prázdných bloků se
     * str_repeat volá bez kontroly. Je to strukturální ochrana ve
     * stejné kategorii jako délka vzoru URL politiky, ne policy limit.
     */
    public const MIN_BASE_INDENT = 0;
    public const MAX_BASE_INDENT = 100;

    /**
     * Podporované položky bloku "config" v přenosovém kontraktu.
     *
     * @var list<string>
     */
    public const TEXY_CONFIG_KEYS = [
        'typography',
        'locale',
        'locales',
        'hyphenation',
        'hyphenationWordLimit',
        'headingTop',
        'headingIds',
        'headingIdPrefix',
        'headingBalancing',
        'headingMoreMeansHigher',
        'mergeLines',
    ];

    /**
     * Položky bloku "config", které smí vynutit serverový strop.
     *
     * Strop se novými položkami kontraktu nerozšiřuje: nové položky jsou
     * věrnost náhledu, ne bezpečnostní hranice.
     *
     * @var list<string>
     */
    public const SERVER_CONFIG_KEYS = [
        'typography',
        'hyphenation',
        'headingIds',
        'mergeLines',
        'locale',
        'headingTop',
        'headingIdPrefix',
        'hyphenationWordLimit',
    ];

    /**
     * Podporované položky bloku "htmlOutput" v přenosovém kontraktu.
     * `imageBasePath` tu záměrně chybí – je to cesta na serverovém disku.
     *
     * @var list<string>
     */
    public const HTML_OUTPUT_KEYS = [
        'indent',
        'preserveSpaces',
        'baseIndent',
        'lineWrap',
        'textAlignClasses',
        'verticalAlignClasses',
        'floatClasses',
        'obfuscateEmail',
        'imageParagraphTag',
        'shortenUrls',
        'emoticonClass',
        'figureTag',
        'figureClass',
        'horizontalRuleClasses',
        'passHtmlComments',
        'imageBaseUrl',
        'linkNoFollow',
        'linkBaseUrl',
        'phraseTags',
    ];

    /** Tvar názvu HTML značky (včetně vlastních prvků s pomlčkou). */
    public const TAG_NAME_PATTERN = '/^[a-zA-Z][a-zA-Z0-9-]*$/';
}
