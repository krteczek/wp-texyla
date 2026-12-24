<?php

declare(strict_types=1);

namespace Texyla;

/**
 * Shared rules of the configuration transfer contract (supported keys and
 * value limits).
 *
 * Internal class.
 *
 * @internal
 */
final class TexyConfigRules
{
    /**
     * Limits of `hyphenationWordLimit`: Texy builds a regular expression
     * quantifier from it (`{limit,}`). A negative value would break the
     * pattern, and PCRE2 only allows values smaller than 65536 in a
     * quantifier, so a larger limit would fail when rendering with
     * hyphenation.
     */
    public const MIN_HYPHENATION_WORD_LIMIT = 0;
    public const MAX_HYPHENATION_WORD_LIMIT = 65535;

    /**
     * The largest integer that JavaScript also represents exactly
     * (`Number.MAX_SAFE_INTEGER`). Integer settings in the contract
     * (e.g. `lineWrap`) must be within this range so that PHP and JS
     * accept the same set of numbers.
     */
    public const MAX_SAFE_INTEGER = 9007199254740991;

    /**
     * Limits of `htmlOutput.baseIndent`: Texy indents via
     * `str_repeat("\t", baseIndent)`, so a negative value would crash and
     * an unbounded positive value from the client would mean an attempt to
     * allocate a huge string at the endpoint (memory exhaustion). The
     * upper limit of 100 is Texyla endpoint's own protection, inspired by
     * Texy's internal MaxIndent — it is not Texy's upper limit: MaxIndent
     * only limits further nesting, not the initial value, and for empty
     * blocks str_repeat is called without a check. It is a structural
     * protection, not a policy limit.
     */
    public const MIN_BASE_INDENT = 0;
    public const MAX_BASE_INDENT = 100;

    /**
     * Supported items of the "config" block in the transfer contract.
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
     * Items of the "config" block that the server cap may enforce.
     *
     * The cap does not grow with new contract items: new items are about
     * preview fidelity, not a security boundary.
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
     * Supported items of the "htmlOutput" block in the transfer contract.
     * `imageBasePath` is deliberately absent here — it is a path on the
     * server disk.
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

    /** Shape of an HTML tag name (including custom elements with a hyphen). */
    public const TAG_NAME_PATTERN = '/^[a-zA-Z][a-zA-Z0-9-]*$/';

    /**
     * Generated tags the endpoint accepts in htmlOutput, per field. An
     * absolute structural ceiling like the url-schemes registry: a
     * forged client configuration must not turn a phrase into a script,
     * form or custom element, whatever the policies say. Benign
     * presentation tags a host plausibly configures are listed; the
     * rest falls back to the Texy default with a warning.
     *
     * @var list<string>
     */
    public const PHRASE_TAGS = [
        'strong', 'em', 'b', 'i', 'ins', 'del', 'sup', 'sub', 'span',
        'abbr', 'q', 'code', 'kbd', 'samp', 'mark', 'small', 'cite',
        'dfn', 'var', 's', 'u',
    ];

    /** @var list<string> */
    public const FIGURE_TAGS = ['figure', 'div', 'section', 'aside', 'article'];

    /** @var list<string> */
    public const IMAGE_PARAGRAPH_TAGS = [
        'div', 'section', 'aside', 'article', 'figure', 'p',
    ];
}
