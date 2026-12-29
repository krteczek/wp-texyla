/* Texyla – generated from Texyla/Js/*.ts, do not edit manually. */
"use strict";
(() => {
  // Texyla/Js/lifecycle.ts
  var ALLOWED_TRANSITIONS = {
    created: ["initializing", "failed", "destroying"],
    initializing: ["ready", "failed", "destroying"],
    // destroy while waiting for a language pack
    ready: ["destroying"],
    destroying: ["destroyed"],
    destroyed: [],
    failed: ["initializing", "destroying"]
    // destroy even after an initialization error
  };
  var Lifecycle = class {
    constructor() {
      this._state = "created";
    }
    get state() {
      return this._state;
    }
    is(state) {
      return this._state === state;
    }
    /** Performs the transition, or throws an error. */
    transitionTo(next) {
      const allowed = ALLOWED_TRANSITIONS[this._state];
      if (!allowed.includes(next)) {
        throw new Error(`Neplatn\xFD p\u0159echod stavu: ${this._state} \u2192 ${next}`);
      }
      this._state = next;
    }
  };

  // Texyla/config/endpoint-content-type.json
  var endpoint_content_type_default = {
    request: "application/json; charset=utf-8",
    response: "application/json; charset=utf-8"
  };

  // Texyla/Js/endpoint-content-type.ts
  function getEndpointRequestContentType() {
    return endpoint_content_type_default.request;
  }

  // Texyla/Js/endpoint-client.ts
  var SUPPORTED_CONTRACT_VERSION = 2;
  var ENDPOINT_TIMEOUT_MS = 15e3;
  var EndpointClientError = class extends Error {
    constructor(code, message) {
      super(message);
      this.code = code;
      this.name = "EndpointClientError";
    }
  };
  async function requestPreview(endpoint, request, signal) {
    const controller = new AbortController();
    let timedOut = false;
    const abortFromCaller = () => {
      controller.abort(signal.reason);
    };
    if (signal.aborted) {
      abortFromCaller();
    } else {
      signal.addEventListener("abort", abortFromCaller, { once: true });
    }
    const timer = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, ENDPOINT_TIMEOUT_MS);
    try {
      let response;
      try {
        response = await fetch(endpoint, {
          method: "POST",
          headers: { "Content-Type": getEndpointRequestContentType() },
          body: JSON.stringify({
            version: SUPPORTED_CONTRACT_VERSION,
            text: request.text,
            texyConfig: request.texyConfig
          }),
          signal: controller.signal
        });
      } catch (err) {
        if (timedOut) {
          throw new EndpointClientError(
            "ENDPOINT_TIMEOUT",
            "The endpoint did not respond in time."
          );
        }
        if (err instanceof DOMException && err.name === "AbortError") {
          throw err;
        }
        throw new EndpointClientError(
          "ENDPOINT_NETWORK_ERROR",
          "Could not connect to the endpoint."
        );
      }
      let data;
      let parsed = true;
      try {
        data = await response.json();
      } catch (err) {
        if (timedOut) {
          throw new EndpointClientError(
            "ENDPOINT_TIMEOUT",
            "The endpoint did not respond in time."
          );
        }
        if (err instanceof DOMException && err.name === "AbortError") {
          throw err;
        }
        parsed = false;
      }
      if (!parsed) {
        if (response.status === 200 || response.status === 422) {
          throw new EndpointClientError(
            "ENDPOINT_INVALID_JSON",
            "Invalid JSON in the endpoint response."
          );
        }
        throw new EndpointClientError(
          "ENDPOINT_HTTP_ERROR",
          `The endpoint returned HTTP ${response.status}.`
        );
      }
      if (hasUnsupportedVersion(data)) {
        if (response.status === 200 || response.status === 422) {
          throw new EndpointClientError(
            "ENDPOINT_INVALID_CONTRACT",
            `Unsupported contract version ${data.version}.`
          );
        }
        throw new EndpointClientError(
          "ENDPOINT_HTTP_ERROR",
          `The endpoint returned HTTP ${response.status}.`
        );
      }
      if (!isValidResponse(data)) {
        if (response.status === 200 || response.status === 422) {
          throw new EndpointClientError(
            "ENDPOINT_INVALID_CONTRACT",
            "The endpoint response does not follow the contract."
          );
        }
        throw new EndpointClientError(
          "ENDPOINT_HTTP_ERROR",
          `The endpoint returned HTTP ${response.status}.`
        );
      }
      if (!statusMatchesContent(response.status, data)) {
        throw new EndpointClientError(
          "ENDPOINT_INVALID_CONTRACT",
          "The endpoint response does not follow the contract."
        );
      }
      return data;
    } finally {
      clearTimeout(timer);
      signal.removeEventListener("abort", abortFromCaller);
    }
  }
  function statusMatchesContent(status, data) {
    if (status === 200) {
      return data.success && data.messages.error.length === 0;
    }
    if (status === 422) {
      return data.success && data.messages.error.length > 0;
    }
    return !data.success && data.messages.error.length > 0;
  }
  function hasUnsupportedVersion(value) {
    if (typeof value !== "object" || value === null) return false;
    const version = value.version;
    return typeof version === "number" && version !== SUPPORTED_CONTRACT_VERSION;
  }
  function isValidResponse(value) {
    if (typeof value !== "object" || value === null) return false;
    const v = value;
    if (v.version !== SUPPORTED_CONTRACT_VERSION) return false;
    if (typeof v.success !== "boolean") return false;
    if (v.success ? typeof v.html !== "string" : v.html !== null) return false;
    if (typeof v.messages !== "object" || v.messages === null) return false;
    const messages = v.messages;
    if (!Array.isArray(messages.error)) return false;
    if (!Array.isArray(messages.warning)) return false;
    for (const item of [...messages.error, ...messages.warning]) {
      if (typeof item !== "object" || item === null) return false;
      if (typeof item.code !== "string") return false;
      if (typeof item.message !== "string") return false;
      if (!isValidParams(item.params)) return false;
    }
    return true;
  }
  function isValidParams(params) {
    if (params === void 0) return true;
    if (typeof params !== "object" || params === null || Array.isArray(params)) {
      return false;
    }
    return Object.values(params).every(
      (value) => typeof value === "string" || typeof value === "number"
    );
  }

  // Texyla/config/toolbar.json
  var toolbar_default = {
    buttons: [
      {
        id: "h1",
        glyph: "H1",
        labelKey: "button.h1",
        titleKey: "button.h1.title",
        icon: "icons-svg/Text heading 1.svg",
        type: "dialog",
        syntax: [
          "heading/underlined"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{text}\n###"
        },
        dialog: {
          id: "heading-h1",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            }
          ]
        },
        headingSlot: 1
      },
      {
        id: "h2",
        glyph: "H2",
        labelKey: "button.h2",
        titleKey: "button.h2.title",
        icon: "icons-svg/Text heading 2.svg",
        type: "dialog",
        syntax: [
          "heading/underlined"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{text}\n***"
        },
        dialog: {
          id: "heading-h2",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            }
          ]
        },
        headingSlot: 2
      },
      {
        id: "h3",
        glyph: "H3",
        labelKey: "button.h3",
        titleKey: "button.h3.title",
        icon: "icons-svg/Text heading 3.svg",
        type: "dialog",
        syntax: [
          "heading/underlined"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{text}\n==="
        },
        dialog: {
          id: "heading-h3",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            }
          ]
        },
        headingSlot: 3
      },
      {
        id: "h4",
        glyph: "H4",
        labelKey: "button.h4",
        titleKey: "button.h4.title",
        icon: "icons-svg/Text heading 4.svg",
        type: "dialog",
        syntax: [
          "heading/underlined"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{text}\n---"
        },
        dialog: {
          id: "heading-h4",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            }
          ]
        },
        headingSlot: 4
      },
      {
        id: "bold",
        glyph: "B",
        labelKey: "button.bold",
        titleKey: "button.bold.title",
        icon: "icons-svg/Text bold.svg",
        type: "wrap",
        syntax: [
          "phrase/strong"
        ],
        enabled: true,
        insert: {
          before: "**",
          after: "**",
          placeholder: "text"
        }
      },
      {
        id: "italic",
        glyph: "I",
        labelKey: "button.italic",
        titleKey: "button.italic.title",
        icon: "icons-svg/Text italic.svg",
        type: "wrap",
        syntax: [
          "phrase/em"
        ],
        enabled: true,
        insert: {
          before: "//",
          after: "//",
          placeholder: "text"
        }
      },
      {
        id: "bold-italic",
        glyph: "BI",
        labelKey: "button.boldItalic",
        titleKey: "button.boldItalic.title",
        icon: null,
        type: "wrap",
        syntax: [
          "phrase/strong+em"
        ],
        enabled: true,
        insert: {
          before: "***",
          after: "***",
          placeholder: "text"
        }
      },
      {
        id: "inserted",
        glyph: "++",
        labelKey: "button.inserted",
        titleKey: "button.inserted.title",
        icon: "icons-svg/Text underline.svg",
        type: "wrap",
        syntax: [
          "phrase/ins"
        ],
        enabled: true,
        insert: {
          before: "++",
          after: "++",
          placeholder: "text"
        }
      },
      {
        id: "span",
        glyph: "\u25AD",
        labelKey: "button.span",
        titleKey: "button.span.title",
        icon: "icons-svg/Style.svg",
        type: "dialog",
        syntax: [
          "phrase/span"
        ],
        enabled: true,
        dialog: {
          id: "span",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "style",
              type: "text",
              required: true
            }
          ]
        }
      },
      {
        id: "inline-quote",
        glyph: "\u275D",
        labelKey: "button.inlineQuote",
        titleKey: "button.inlineQuote.title",
        icon: "icons-svg/Comments.svg",
        type: "wrap",
        syntax: [
          "phrase/quote"
        ],
        enabled: true,
        insert: {
          before: ">>",
          after: "<<",
          placeholder: "quotation"
        }
      },
      {
        id: "list-bullet",
        glyph: "\u2022",
        labelKey: "button.listBullet",
        titleKey: "button.listBullet.title",
        icon: "icons-svg/Text list bullets.svg",
        type: "wrap",
        syntax: [
          "list"
        ],
        enabled: true,
        insert: {
          before: "- ",
          after: "",
          placeholder: "item"
        }
      },
      {
        id: "list-decimal",
        glyph: "1.",
        labelKey: "button.listDecimal",
        titleKey: "button.listDecimal.title",
        icon: "icons-svg/Text list numbers.svg",
        type: "wrap",
        syntax: [
          "list",
          "list/decimal"
        ],
        enabled: true,
        insert: {
          before: "1. ",
          after: "",
          placeholder: "item"
        }
      },
      {
        id: "list-roman",
        glyph: "I.",
        labelKey: "button.listRoman",
        titleKey: "button.listRoman.title",
        icon: "icons-svg/Text list roman.svg",
        type: "wrap",
        syntax: [
          "list",
          "list/roman"
        ],
        enabled: true,
        insert: {
          before: "I. ",
          after: "",
          placeholder: "item"
        }
      },
      {
        id: "list-alpha",
        glyph: "a)",
        labelKey: "button.listAlpha",
        titleKey: "button.listAlpha.title",
        icon: "icons-svg/Text list alpha.svg",
        type: "wrap",
        syntax: [
          "list",
          "list/alpha"
        ],
        enabled: true,
        insert: {
          before: "a) ",
          after: "",
          placeholder: "item"
        }
      },
      {
        id: "list-definition",
        glyph: "\u2261",
        labelKey: "button.listDefinition",
        titleKey: "button.listDefinition.title",
        icon: "icons-svg/Text indent.svg",
        type: "wrap",
        syntax: [
          "list/definition"
        ],
        enabled: true,
        insert: {
          before: "term:\n  - ",
          after: "",
          placeholder: "definition"
        }
      },
      {
        id: "link",
        glyph: "\u2192",
        labelKey: "button.link",
        titleKey: "button.link.title",
        icon: "icons-svg/Link.svg",
        type: "dialog",
        syntax: [
          "phrase/span",
          "phrase/link"
        ],
        enabled: true,
        insert: {
          template: '"{text}":{url}'
        },
        dialog: {
          id: "link",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "url",
              type: "url",
              required: true
            }
          ]
        }
      },
      {
        id: "quicklink",
        glyph: "\xBB",
        labelKey: "button.quicklink",
        titleKey: "button.quicklink.title",
        icon: "icons-svg/Link add.svg",
        type: "dialog",
        syntax: [
          "phrase/quicklink"
        ],
        enabled: true,
        insert: {
          template: "{text}:[{url}]"
        },
        dialog: {
          id: "quicklink",
          fields: [
            {
              name: "text",
              type: "text",
              required: true,
              singleWord: true
            },
            {
              name: "url",
              type: "url",
              required: true
            }
          ]
        }
      },
      {
        id: "wikilink",
        glyph: "[[",
        labelKey: "button.wikilink",
        titleKey: "button.wikilink.title",
        icon: "icons-svg/World link.svg",
        type: "dialog",
        syntax: [
          "phrase/wikilink"
        ],
        enabled: true,
        insert: {
          template: "[{text} | {url}]"
        },
        dialog: {
          id: "wikilink",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "url",
              type: "url",
              required: true
            }
          ]
        }
      },
      {
        id: "markdown-link",
        glyph: "[]",
        labelKey: "button.markdownLink",
        titleKey: "button.markdownLink.title",
        icon: "icons-svg/Link go.svg",
        type: "dialog",
        syntax: [
          "phrase/markdown"
        ],
        enabled: true,
        insert: {
          template: "[{text}]({url})"
        },
        dialog: {
          id: "markdown-link",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "url",
              type: "url",
              required: true
            }
          ]
        }
      },
      {
        id: "reference-link",
        glyph: "[^]",
        labelKey: "button.referenceLink",
        titleKey: "button.referenceLink.title",
        icon: "icons-svg/Anchor.svg",
        type: "dialog",
        syntax: [
          "phrase/span",
          "phrase/link",
          "link/reference"
        ],
        enabled: true,
        insert: {
          template: '"{text}":[{reference}]'
        },
        dialog: {
          id: "reference-link",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "reference",
              type: "text",
              required: true
            }
          ]
        }
      },
      {
        id: "image",
        glyph: "\u25A3",
        labelKey: "button.image",
        titleKey: "button.image.title",
        icon: "icons-svg/Picture.svg",
        type: "dialog",
        syntax: [
          "image"
        ],
        enabled: true,
        insert: {
          template: "[* {url}{align} *]"
        },
        dialog: {
          id: "image",
          fields: [
            {
              name: "url",
              type: "url",
              required: true
            },
            {
              name: "alt",
              type: "text",
              required: false
            },
            {
              name: "align",
              type: "select",
              required: false,
              options: [
                {
                  value: "",
                  labelKey: "image.align.none"
                },
                {
                  value: " <",
                  labelKey: "image.align.left"
                },
                {
                  value: " >",
                  labelKey: "image.align.right"
                }
              ]
            }
          ]
        }
      },
      {
        id: "image-reference",
        glyph: "\u25A7",
        labelKey: "button.imageReference",
        titleKey: "button.imageReference.title",
        icon: "icons-svg/Picture link.svg",
        type: "dialog",
        syntax: [
          "image",
          "image/definition"
        ],
        enabled: true,
        insert: {
          template: "[* {reference} *]\n\n[* {reference} *]: {url}"
        },
        dialog: {
          id: "image-reference",
          fields: [
            {
              name: "reference",
              type: "text",
              required: true
            },
            {
              name: "url",
              type: "url",
              required: true
            }
          ]
        }
      },
      {
        id: "table",
        glyph: "\u25A6",
        labelKey: "button.table",
        titleKey: "button.table.title",
        icon: "icons-svg/Table.svg",
        type: "dialog",
        syntax: [
          "table"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{rows}"
        },
        dialog: {
          id: "table",
          fields: [
            {
              name: "rows",
              type: "number",
              required: true,
              min: 1
            },
            {
              name: "cols",
              type: "number",
              required: true,
              min: 1
            },
            {
              name: "header",
              type: "checkbox",
              required: false
            }
          ]
        }
      },
      {
        id: "block-div",
        glyph: "\u25A1",
        labelKey: "button.blockDiv",
        titleKey: "button.blockDiv.title",
        icon: "icons-svg/Layout.svg",
        type: "dialog",
        syntax: [
          "blocks",
          "block/div"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "/--div .[{modifier}]\n{content}\n\\--"
        },
        dialog: {
          id: "block-div",
          fields: [
            {
              name: "modifier",
              type: "text",
              required: false
            },
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "block-html",
        glyph: null,
        labelKey: "button.blockHtml",
        titleKey: "button.blockHtml.title",
        icon: "icons-svg/HTML.svg",
        type: "dialog",
        syntax: [
          "blocks",
          "block/html"
        ],
        enabled: false,
        block: true,
        insert: {
          template: "/--html\n{content}\n\\--"
        },
        dialog: {
          id: "block-html",
          fields: [
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "blockquote",
        glyph: "\u275E",
        labelKey: "button.blockquote",
        titleKey: "button.blockquote.title",
        icon: "icons-svg/Comment.svg",
        type: "wrap",
        syntax: [
          "blockquote"
        ],
        enabled: true,
        insert: {
          before: "> ",
          after: "",
          placeholder: "text"
        }
      },
      {
        id: "block-text",
        glyph: "\xB6",
        labelKey: "button.blockText",
        titleKey: "button.blockText.title",
        icon: "icons-svg/Page white text.svg",
        type: "dialog",
        syntax: [
          "blocks",
          "block/text"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "/--text\n{content}\n\\--"
        },
        dialog: {
          id: "block-text",
          fields: [
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "block-comment",
        glyph: "\u25A8",
        labelKey: "button.blockComment",
        titleKey: "button.blockComment.title",
        icon: "icons-svg/Lightbulb.svg",
        type: "dialog",
        syntax: [
          "blocks",
          "block/comment"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "/--comment\n{content}\n\\--"
        },
        dialog: {
          id: "block-comment",
          fields: [
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "block-code",
        glyph: "{}",
        labelKey: "button.blockCode",
        titleKey: "button.blockCode.title",
        icon: "icons-svg/Script.svg",
        type: "dialog",
        syntax: [
          "blocks",
          "block/code"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "/--code {lang}\n{content}\n\\--"
        },
        dialog: {
          id: "block-code",
          fields: [
            {
              name: "lang",
              type: "text",
              required: false
            },
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "fenced-code",
        glyph: "```",
        labelKey: "button.fencedCode",
        titleKey: "button.fencedCode.title",
        icon: "icons-svg/Script code.svg",
        type: "dialog",
        syntax: [
          "fenced-code"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "```{lang}\n{content}\n```"
        },
        dialog: {
          id: "fenced-code",
          fields: [
            {
              name: "lang",
              type: "text",
              required: false
            },
            {
              name: "content",
              type: "textarea",
              required: true
            }
          ]
        }
      },
      {
        id: "inline-code",
        glyph: "\u2039\u203A",
        labelKey: "button.inlineCode",
        titleKey: "button.inlineCode.title",
        icon: "icons-svg/Page white code.svg",
        type: "wrap",
        syntax: [
          "phrase/code"
        ],
        enabled: true,
        insert: {
          before: "`",
          after: "`",
          placeholder: "code"
        }
      },
      {
        id: "superscript",
        glyph: "x\xB2",
        labelKey: "button.superscript",
        titleKey: "button.superscript.title",
        icon: "icons-svg/Text superscript.svg",
        type: "wrap",
        syntax: [
          "phrase/sup"
        ],
        enabled: true,
        insert: {
          before: "^^",
          after: "^^",
          placeholder: "text"
        }
      },
      {
        id: "subscript",
        glyph: "x\u2082",
        labelKey: "button.subscript",
        titleKey: "button.subscript.title",
        icon: "icons-svg/Text subscript.svg",
        type: "wrap",
        syntax: [
          "phrase/sub"
        ],
        enabled: true,
        insert: {
          before: "__",
          after: "__",
          placeholder: "text"
        }
      },
      {
        id: "deleted",
        glyph: "S",
        labelKey: "button.deleted",
        titleKey: "button.deleted.title",
        icon: "icons-svg/Text strikethrough.svg",
        type: "wrap",
        syntax: [
          "phrase/del"
        ],
        enabled: true,
        insert: {
          before: "--",
          after: "--",
          placeholder: "text"
        }
      },
      {
        id: "acronym",
        glyph: "ABC",
        labelKey: "button.acronym",
        titleKey: "button.acronym.title",
        icon: "icons-svg/Text smallcaps.svg",
        type: "dialog",
        syntax: [
          "phrase/acronym"
        ],
        enabled: true,
        insert: {
          template: '"{text}"(({title}))'
        },
        dialog: {
          id: "acronym",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "title",
              type: "text",
              required: true
            }
          ]
        }
      },
      {
        id: "horizline",
        glyph: "\u2014",
        labelKey: "button.horizline",
        titleKey: "button.horizline.title",
        icon: "icons-svg/Text horizontalrule.svg",
        type: "insert",
        syntax: [
          "horizline"
        ],
        enabled: true,
        insert: {
          before: "\n---\n",
          after: ""
        }
      },
      {
        id: "notexy",
        glyph: "''",
        labelKey: "button.notexy",
        titleKey: "button.notexy.title",
        icon: "icons-svg/Pencil.svg",
        type: "wrap",
        syntax: [
          "phrase/notexy"
        ],
        enabled: true,
        insert: {
          before: "''",
          after: "''",
          placeholder: "text"
        }
      },
      {
        id: "heading-surrounded",
        glyph: "#H",
        labelKey: "button.headingSurrounded",
        titleKey: "button.headingSurrounded.title",
        icon: null,
        type: "dialog",
        syntax: [
          "heading/surrounded"
        ],
        enabled: true,
        block: true,
        insert: {
          template: "{level} {text}"
        },
        dialog: {
          id: "heading-surrounded",
          fields: [
            {
              name: "text",
              type: "text",
              required: true
            },
            {
              name: "level",
              type: "select",
              required: true,
              options: [
                {
                  value: "#######",
                  labelKey: "heading.hash.1"
                },
                {
                  value: "######",
                  labelKey: "heading.hash.2"
                },
                {
                  value: "#####",
                  labelKey: "heading.hash.3"
                },
                {
                  value: "####",
                  labelKey: "heading.hash.4"
                },
                {
                  value: "###",
                  labelKey: "heading.hash.5"
                },
                {
                  value: "##",
                  labelKey: "heading.hash.6"
                }
              ]
            }
          ]
        }
      }
    ],
    layout: [
      {
        type: "button",
        id: "h1"
      },
      {
        type: "button",
        id: "h2"
      },
      {
        type: "button",
        id: "h3"
      },
      {
        type: "button",
        id: "h4"
      },
      {
        type: "separator"
      },
      {
        type: "button",
        id: "bold"
      },
      {
        type: "button",
        id: "italic"
      },
      {
        type: "button",
        id: "bold-italic"
      },
      {
        type: "submenu",
        labelKey: "submenu.format",
        items: [
          "inserted",
          "span",
          "inline-quote"
        ]
      },
      {
        type: "separator"
      },
      {
        type: "button",
        id: "list-bullet"
      },
      {
        type: "button",
        id: "list-decimal"
      },
      {
        type: "submenu",
        labelKey: "submenu.lists",
        items: [
          "list-alpha",
          "list-roman",
          "list-definition"
        ]
      },
      {
        type: "separator"
      },
      {
        type: "label",
        labelKey: "toolbar.insert"
      },
      {
        type: "button",
        id: "link"
      },
      {
        type: "submenu",
        labelKey: "submenu.links",
        items: [
          "quicklink",
          "wikilink",
          "markdown-link",
          "reference-link"
        ]
      },
      {
        type: "button",
        id: "image"
      },
      {
        type: "button",
        id: "image-reference"
      },
      {
        type: "button",
        id: "table"
      },
      {
        type: "separator"
      },
      {
        type: "button",
        id: "block-div"
      },
      {
        type: "submenu",
        labelKey: "submenu.blocks",
        items: [
          "block-html",
          "blockquote",
          "block-text",
          "block-comment"
        ]
      },
      {
        type: "separator"
      },
      {
        type: "button",
        id: "block-code"
      },
      {
        type: "button",
        id: "fenced-code"
      },
      {
        type: "button",
        id: "inline-code"
      },
      {
        type: "separator"
      },
      {
        type: "label",
        labelKey: "toolbar.other"
      },
      {
        type: "submenu",
        labelKey: "submenu.other",
        items: [
          "superscript",
          "subscript",
          "deleted",
          "acronym",
          "horizline",
          "notexy",
          "heading-surrounded"
        ]
      }
    ]
  };

  // Texyla/config/translations.json
  var translations_default = {
    cs: {
      "button.bold": "Tu\u010Dn\u011B",
      "button.bold.title": "Tu\u010Dn\xE9 p\xEDsmo (**text**)",
      "button.italic": "Kurz\xEDva",
      "button.italic.title": "Kurz\xEDva (//text//)",
      "button.boldItalic": "Tu\u010Dn\xE1 kurz\xEDva",
      "button.boldItalic.title": "Tu\u010Dn\xE1 kurz\xEDva (***text***)",
      "button.inserted": "Vlo\u017Een\xFD text",
      "button.inserted.title": "Vlo\u017Een\xFD text (++text++)",
      "button.deleted": "Smazan\xFD text",
      "button.deleted.title": "Smazan\xFD text (--text--)",
      "button.superscript": "Horn\xED index",
      "button.superscript.title": "Horn\xED index (x^^2^^)",
      "button.subscript": "Doln\xED index",
      "button.subscript.title": "Doln\xED index (H__2__O)",
      "button.inlineCode": "Inline k\xF3d",
      "button.inlineCode.title": "Inline k\xF3d (`k\xF3d`)",
      "button.inlineQuote": "Citace v textu",
      "button.inlineQuote.title": "Citace v textu (>>text<<)",
      "button.acronym": "Zkratka",
      "button.acronym.title": 'Zkratka s vysv\u011Btlen\xEDm ("et al."((a dal\u0161\xED)))',
      "button.span": "Stylovan\xFD text",
      "button.span.title": "Text s vlastn\xEDm stylem",
      "button.notexy": "Vypnout form\xE1tov\xE1n\xED",
      "button.notexy.title": "Vypne Texy pro dan\xFD text (''text'')",
      "button.link": "Odkaz",
      "button.link.title": 'Odkaz ("text":URL)',
      "button.quicklink": "Jednoduch\xFD odkaz",
      "button.quicklink.title": "Jednoslovn\xFD odkaz",
      "button.wikilink": "Wiki odkaz",
      "button.wikilink.title": "Odkaz ve stylu MediaWiki ([text | URL])",
      "button.markdownLink": "Markdown odkaz",
      "button.markdownLink.title": "Odkaz ve stylu Markdownu ([text](URL))",
      "button.referenceLink": "Referen\u010Dn\xED odkaz",
      "button.referenceLink.title": "Odkaz na referenci",
      "button.headingLevel": "Nadpis H{level}",
      "button.headingLevel.title": "Nadpis H{level} (podtr\u017Een\xFD z\xE1pis)",
      "button.h1": "Nejv\u011Bt\u0161\xED nadpis",
      "button.h1.title": "Nejv\u011Bt\u0161\xED nadpis (text a podtr\u017Een\xED ###)",
      "button.h2": "Velk\xFD nadpis",
      "button.h2.title": "Velk\xFD nadpis (text a podtr\u017Een\xED ***)",
      "button.h3": "St\u0159edn\xED nadpis",
      "button.h3.title": "St\u0159edn\xED nadpis (text a podtr\u017Een\xED ===)",
      "button.h4": "Nejmen\u0161\xED nadpis",
      "button.h4.title": "Nejmen\u0161\xED nadpis (text a podtr\u017Een\xED ---)",
      "button.headingUnderlined": "Podtr\u017Een\xFD nadpis",
      "button.headingUnderlined.title": "Nadpis podtr\u017Een\xFD (H1 ===)",
      "button.headingSurrounded": "Ohrani\u010Den\xFD nadpis",
      "button.headingSurrounded.title": "Nadpis ohrani\u010Den\xFD (hash na za\u010D\xE1tku \u0159\xE1dku)",
      "button.listBullet": "Odr\xE1\u017Ekov\xFD seznam",
      "button.listBullet.title": "Odr\xE1\u017Ekov\xFD seznam (- polo\u017Eka)",
      "button.listDecimal": "\u010C\xEDslovan\xFD seznam",
      "button.listDecimal.title": "\u010C\xEDslovan\xFD seznam (1. polo\u017Eka)",
      "button.listRoman": "\u0158\xEDmsk\xFD seznam",
      "button.listRoman.title": "Seznam s \u0159\xEDmsk\xFDmi \u010D\xEDslicemi (I. polo\u017Eka)",
      "button.listAlpha": "Abecedn\xED seznam",
      "button.listAlpha.title": "Seznam s p\xEDsmeny (a) polo\u017Eka)",
      "button.listDefinition": "Defini\u010Dn\xED seznam",
      "button.listDefinition.title": "Seznam definic (term\xEDn: - definice)",
      "button.table": "Tabulka",
      "button.table.title": "Vlo\u017Eit tabulku",
      "button.blockquote": "Citace",
      "button.blockquote.title": "Blokov\xE1 citace (> text)",
      "button.horizline": "Horizont\xE1ln\xED \u010D\xE1ra",
      "button.horizline.title": "Vodorovn\xE1 \u010D\xE1ra (---)",
      "button.blockCode": "Blok k\xF3du",
      "button.blockCode.title": "Blok k\xF3du (/--code jazyk \u2026 \\--)",
      "button.fencedCode": "Markdown blok k\xF3du",
      "button.fencedCode.title": "Blok k\xF3du ve stylu Markdownu (```jazyk \u2026 ```)",
      "button.blockDiv": "Div blok",
      "button.blockDiv.title": "Obecn\xFD blok (/--div \u2026 \\--)",
      "button.blockHtml": "HTML blok",
      "button.blockHtml.title": "Blok s p\u0159\xEDm\xFDm HTML (/--html \u2026 \\--)",
      "button.blockText": "Textov\xFD blok",
      "button.blockText.title": "Blok s neform\xE1tovan\xFDm textem (/--text \u2026 \\--)",
      "button.blockComment": "Koment\xE1\u0159",
      "button.blockComment.title": "Blok, kter\xFD se ve v\xFDstupu neobjev\xED (/--comment \u2026 \\--)",
      "button.image": "Obr\xE1zek",
      "button.image.title": "Vlo\u017Eit obr\xE1zek ([* soubor.jpg *])",
      "button.imageReference": "Referen\u010Dn\xED obr\xE1zek",
      "button.imageReference.title": "Obr\xE1zek p\u0159es referenci",
      "group.format": "Form\xE1tov\xE1n\xED",
      "group.links": "Odkazy",
      "group.block": "Bloky",
      "group.media": "M\xE9dia",
      "menu.moreFormat": "Dal\u0161\xED form\xE1tov\xE1n\xED",
      "menu.moreLinks": "Dal\u0161\xED odkazy",
      "menu.headings": "Nadpisy",
      "menu.lists": "Seznamy",
      "heading.level.1": "\xDArove\u0148 1 (H1)",
      "heading.level.2": "\xDArove\u0148 2 (H2)",
      "heading.level.3": "\xDArove\u0148 3 (H3)",
      "heading.hash.1": "7 #",
      "heading.hash.2": "6 #",
      "heading.hash.3": "5 #",
      "heading.hash.4": "4 #",
      "heading.hash.5": "3 #",
      "heading.hash.6": "2 #",
      "toolbar.insert": "Vlo\u017Eit",
      "toolbar.other": "Ostatn\xED",
      "submenu.format": "Dal\u0161\xED form\xE1tov\xE1n\xED",
      "submenu.links": "Dal\u0161\xED odkazy",
      "submenu.lists": "Dal\u0161\xED seznamy",
      "submenu.blocks": "Dal\u0161\xED bloky",
      "submenu.other": "Ostatn\xED n\xE1stroje",
      "image.align.none": "Bez obt\xE9k\xE1n\xED",
      "image.align.left": "Obt\xE9kat vlevo",
      "image.align.right": "Obt\xE9kat vpravo",
      "preview.show": "N\xE1hled",
      "preview.hide": "Editovat",
      "preview.loading": "Na\u010D\xEDt\xE1m\u2026",
      "preview.empty": "\u017D\xE1dn\xFD obsah",
      "preview.error": "Chyba n\xE1hledu",
      "preview.missingEndpoint": "Chyb\xED atribut data-endpoint.",
      "preview.unknownError": "Nezn\xE1m\xE1 chyba.",
      "preview.source": "Zdrojov\xE9 HTML",
      "dialog.submit": "Vlo\u017Eit",
      "dialog.cancel": "Zru\u0161it",
      "dialog.required": "Vypl\u0148te pros\xEDm povinn\xE1 pole.",
      "dialog.singleWord": "Jednoduch\xFD odkaz um\xED jen jedno slovo; pro v\xEDceslovn\xFD text pou\u017Eij wiki nebo markdown odkaz.",
      "dialog.text": "Text",
      "dialog.title": "Vysv\u011Btlen\xED",
      "dialog.url": "URL",
      "dialog.alt": "Popis",
      "dialog.align": "Zarovn\xE1n\xED",
      "dialog.level": "\xDArove\u0148",
      "dialog.rows": "\u0158\xE1dky",
      "dialog.cols": "Sloupce",
      "dialog.header": "Prvn\xED \u0159\xE1dek je hlavi\u010Dka",
      "dialog.lang": "Jazyk",
      "dialog.content": "Obsah",
      "dialog.style": "Styl",
      "dialog.reference": "Odkaz na definici",
      "dialog.modifier": "T\u0159\xEDda",
      "dialog.acronym.title": "Akronym",
      "dialog.link.title": "Odkaz",
      "dialog.heading-surrounded.title": "Nadpis (obklopen\xFD)",
      "dialog.heading-underlined.title": "Nadpis (podtr\u017Een\xFD)",
      "dialog.table.title": "Tabulka",
      "dialog.block-code.title": "Blok k\xF3du",
      "dialog.image.title": "Obr\xE1zek",
      "dialog.span.title": "Text s vlastn\xEDm stylem",
      "errors.title": "Chyby a varov\xE1n\xED",
      "errors.serverCapDocs": "Jak funguje serverov\xFD strop",
      "errors.empty": "\u017D\xE1dn\xE9 chyby.",
      "errors.error": "Chyba",
      "errors.warning": "Varov\xE1n\xED",
      "about.title": "O Texyle",
      "about.close": "Zav\u0159\xEDt",
      "about.version": "Verze",
      "about.tagline": "Univerz\xE1ln\xED editor a n\xE1hled pro Texy! 4.",
      "about.docs": "Dokumentace",
      "about.website": "Domovsk\xE1 str\xE1nka",
      "doc.editor": "Editor a toolbar",
      "doc.api": "Ve\u0159ejn\xE9 API",
      "doc.configuration": "Konfigurace",
      "doc.jsonContract": "JSON kontrakt",
      "doc.security": "Bezpe\u010Dnost",
      "language.switch": "Zm\u011Bnit jazyk",
      "message.METHOD_NOT_ALLOWED": "Povolena je jen metoda POST.",
      "message.UNSUPPORTED_MEDIA_TYPE": "Po\u017Eadavek mus\xED m\xEDt Content-Type JSON.",
      "message.REQUEST_TOO_LARGE": "T\u011Blo po\u017Eadavku p\u0159ekra\u010Duje povolenou velikost.",
      "message.INTERNAL_ERROR": "Do\u0161lo k vnit\u0159n\xED chyb\u011B.",
      "message.TEXY_INVALID_INPUT": "Neplatn\xFD vstupn\xED text.",
      "message.TEXY_ERROR": "Zpracov\xE1n\xED textu selhalo.",
      "message.INVALID_JSON": "Neplatn\xFD JSON.",
      "message.UNSUPPORTED_VERSION": "Nepodporovan\xE1 verze kontraktu.",
      "message.MISSING_ENDPOINT": "Chyb\xED atribut data-endpoint. N\xE1hled nelze aktualizovat.",
      "message.UNKNOWN_ERROR": "Nezn\xE1m\xE1 chyba p\u0159i aktualizaci n\xE1hledu.",
      "message.ENDPOINT_NETWORK_ERROR": "Nepoda\u0159ilo se p\u0159ipojit k endpointu.",
      "message.ENDPOINT_TIMEOUT": "Endpoint neodpov\u011Bd\u011Bl v\u010Das.",
      "message.ENDPOINT_INVALID_JSON": "Neplatn\xFD JSON v odpov\u011Bdi endpointu.",
      "message.ENDPOINT_INVALID_CONTRACT": "Odpov\u011B\u010F endpointu nem\xE1 platn\xFD kontrakt.",
      "message.UNKNOWN_CONFIG_OPTION": "Nezn\xE1m\xE1 volba \u201E{option}\u201C byla ignorov\xE1na.",
      "message.INVALID_ALLOWED_SYNTAX": "allowedSyntax mus\xED b\xFDt seznam \u0159et\u011Bzc\u016F.",
      "message.INVALID_ALLOWED_SYNTAX_ITEM": "allowedSyntax sm\xED obsahovat jen \u0159et\u011Bzce.",
      "message.UNKNOWN_SYNTAX": "Nezn\xE1m\xE1 syntaxe \u201E{syntax}\u201C byla ignorov\xE1na.",
      "message.INVALID_TEXY_CONFIG": "config mus\xED b\xFDt objekt.",
      "message.UNKNOWN_TEXY_CONFIG_OPTION": "Nezn\xE1m\xE1 volba config \u201E{option}\u201C byla ignorov\xE1na.",
      "message.INVALID_TEXY_CONFIG_VALUE.boolean": "config.{option} mus\xED b\xFDt boolean.",
      "message.INVALID_TEXY_CONFIG_VALUE.string": "config.{option} mus\xED b\xFDt \u0159et\u011Bzec.",
      "message.INVALID_TEXY_CONFIG_VALUE.locale": "config.locale mus\xED b\xFDt jedna z hodnot: {locales}.",
      "message.INVALID_TEXY_CONFIG_VALUE.min": "config.{option} mus\xED b\xFDt cel\xE9 \u010D\xEDslo nejm\xE9n\u011B {min}.",
      "message.INVALID_TEXY_CONFIG_VALUE.range": "config.{option} mus\xED b\xFDt cel\xE9 \u010D\xEDslo od {min} do {max}.",
      "message.INVALID_HTML_POLICY": "htmlPolicy mus\xED b\xFDt objekt.",
      "message.UNKNOWN_HTML_POLICY_OPTION": "Nezn\xE1m\xE1 volba htmlPolicy \u201E{option}\u201C byla ignorov\xE1na.",
      "message.INVALID_HTML_POLICY_VALUE.allowed_tags": "htmlPolicy.allowedTags mus\xED b\xFDt boolean nebo objekt.",
      "message.INVALID_HTML_POLICY_VALUE.bool_or_array": "htmlPolicy.{option} mus\xED b\xFDt boolean nebo pole.",
      "message.INVALID_HTML_POLICY_TAG": "Kl\xED\u010De htmlPolicy.allowedTags mus\xED b\xFDt \u0159et\u011Bzce.",
      "message.INVALID_HTML_POLICY_TAG_VALUE": 'htmlPolicy.allowedTags["{tag}"] mus\xED b\xFDt boolean, \u0159et\u011Bzec nebo pole.',
      "message.INVALID_HTML_POLICY_ATTRIBUTE": 'htmlPolicy.allowedTags["{tag}"] sm\xED obsahovat jen \u0159et\u011Bzce.',
      "message.INVALID_HTML_POLICY_ITEM": "{path} sm\xED obsahovat jen \u0159et\u011Bzce.",
      "message.SERVER_RESTRICTED_SYNTAX": "Syntaxe \u201E{syntax}\u201C nen\xED povolena konfigurac\xED serveru.",
      "message.SERVER_FORCED_CONFIG": "config.{option} byla p\u0159eps\xE1na konfigurac\xED serveru.",
      "message.SERVER_RESTRICTED_HTML_POLICY": "Server omezil HTML v\xFDstup (htmlPolicy.{option}); povolen\xE9 syntaxe Texy to nem\u011Bn\xED.",
      "message.SERVER_RESTRICTED_URL_POLICY": "Server omezil povolen\xE1 sch\xE9mata URL (urlPolicy.{option}).",
      "message.SERVER_RESTRICTED_HTML_OUTPUT": "Server omezil v\xFDstup HTML (htmlOutput.{option}).",
      "message.unknown-syntax": "Syntaxe \u201E{syntax}\u201C je povolena v nastaven\xED Texy, ale Texyla ji nezn\xE1. Z bezpe\u010Dnostn\xEDch d\u016Fvod\u016F byla ignorov\xE1na.",
      "message.unsupported-url-policy": "Vzor urlPolicy.{option} v nastaven\xED Texy nelze p\u0159en\xE9st jako seznam sch\xE9mat. V n\xE1hledu nen\xED povoleno \u017E\xE1dn\xE9 sch\xE9ma.",
      "message.INVALID_REQUEST.empty_body": "T\u011Blo po\u017Eadavku je pr\xE1zdn\xE9.",
      "message.INVALID_REQUEST.not_object": "Po\u017Eadavek mus\xED b\xFDt objekt JSON.",
      "message.INVALID_REQUEST.text_not_string": "Pole \u201Etext\u201C mus\xED b\xFDt \u0159et\u011Bzec.",
      "message.INVALID_REQUEST.texy_config_not_object": "Pole \u201EtexyConfig\u201C mus\xED b\xFDt objekt.",
      "counter.remaining": "Zb\xFDv\xE1 {remaining} B z {max} B",
      "counter.over": "P\u0159ekro\u010Deno o {over} B (limit {max} B)",
      "message.INVALID_TEXY_CONFIG_VALUE.enum": "config.{option} mus\xED b\xFDt jedna z hodnot: {values}.",
      "message.INVALID_TEXY_CONFIG_VALUE.locales": "config.locales mus\xED mapovat n\xE1zvy locale na objekty se seznamem \u010Dty\u0159 uvozovek a voliteln\xFDmi oneLetterWords.",
      "message.INVALID_TEXY_CONFIG_VALUE.locales_locale": "config.locales mus\xED obsahovat efektivn\xED config.locale.",
      "message.INVALID_TEXY_CONFIG_VALUE.map": "config.{option} mus\xED b\xFDt objekt mapuj\xEDc\xED \u0159et\u011Bzce na \u0159et\u011Bzce.",
      "message.INVALID_URL_POLICY": "urlPolicy mus\xED b\xFDt objekt.",
      "message.UNKNOWN_URL_POLICY_OPTION": "Nezn\xE1m\xE1 volba urlPolicy \u201E{option}\u201C byla ignorov\xE1na.",
      "message.INVALID_URL_POLICY_VALUE.scheme_list": "urlPolicy.{option} mus\xED b\xFDt seznam sch\xE9mat z registru url-schemes.",
      "message.INVALID_HTML_OUTPUT": "htmlOutput mus\xED b\xFDt objekt.",
      "message.UNKNOWN_HTML_OUTPUT_OPTION": "Nezn\xE1m\xE1 volba htmlOutput \u201E{option}\u201C byla ignorov\xE1na.",
      "message.INVALID_HTML_OUTPUT_VALUE.boolean": "htmlOutput.{option} mus\xED b\xFDt boolean.",
      "message.INVALID_HTML_OUTPUT_VALUE.integer": "htmlOutput.{option} mus\xED b\xFDt cel\xE9 \u010D\xEDslo.",
      "message.INVALID_HTML_OUTPUT_VALUE.min": "htmlOutput.{option} mus\xED b\xFDt cel\xE9 \u010D\xEDslo nejm\xE9n\u011B {min}.",
      "message.INVALID_HTML_OUTPUT_VALUE.range": "htmlOutput.{option} mus\xED b\xFDt cel\xE9 \u010D\xEDslo od {min} do {max}.",
      "message.INVALID_HTML_OUTPUT_VALUE.tag": "htmlOutput.{option} mus\xED b\xFDt n\xE1zev HTML zna\u010Dky.",
      "message.INVALID_HTML_OUTPUT_VALUE.list": "htmlOutput.{option} mus\xED b\xFDt seznam n\xE1zv\u016F zna\u010Dek.",
      "message.INVALID_HTML_OUTPUT_VALUE.map": "htmlOutput.{option} mus\xED b\xFDt objekt mapuj\xEDc\xED \u0159et\u011Bzce na \u0159et\u011Bzce nebo null.",
      "message.INVALID_HTML_OUTPUT_VALUE.nullable_string": "htmlOutput.{option} mus\xED b\xFDt \u0159et\u011Bzec nebo null."
    },
    en: {
      "button.bold": "Bold",
      "button.bold.title": "Bold (**text**)",
      "button.italic": "Italic",
      "button.italic.title": "Italic (//text//)",
      "button.boldItalic": "Bold italic",
      "button.boldItalic.title": "Bold italic (***text***)",
      "button.inserted": "Inserted text",
      "button.inserted.title": "Inserted text (++text++)",
      "button.deleted": "Deleted text",
      "button.deleted.title": "Deleted text (--text--)",
      "button.superscript": "Superscript",
      "button.superscript.title": "Superscript (x^^2^^)",
      "button.subscript": "Subscript",
      "button.subscript.title": "Subscript (H__2__O)",
      "button.inlineCode": "Inline code",
      "button.inlineCode.title": "Inline code (`code`)",
      "button.inlineQuote": "Inline quote",
      "button.inlineQuote.title": "Inline quote (>>text<<)",
      "button.acronym": "Acronym",
      "button.acronym.title": 'Acronym with explanation ("et al."((and others)))',
      "button.span": "Styled text",
      "button.span.title": "Text with a custom style",
      "button.notexy": "Disable formatting",
      "button.notexy.title": "Disables Texy for the text (''text'')",
      "button.link": "Link",
      "button.link.title": 'Link ("text":URL)',
      "button.quicklink": "Quick link",
      "button.quicklink.title": "Single-word link",
      "button.wikilink": "Wiki link",
      "button.wikilink.title": "MediaWiki style link ([text | URL])",
      "button.markdownLink": "Markdown link",
      "button.markdownLink.title": "Markdown style link ([text](URL))",
      "button.referenceLink": "Reference link",
      "button.referenceLink.title": "Link to a reference",
      "button.headingLevel": "Heading H{level}",
      "button.headingLevel.title": "Heading H{level} (underlined)",
      "button.h1": "The biggest heading",
      "button.h1.title": "The biggest heading (text and ### underline)",
      "button.h2": "Big heading",
      "button.h2.title": "Big heading (text and *** underline)",
      "button.h3": "Medium heading",
      "button.h3.title": "Medium heading (text and === underline)",
      "button.h4": "The smallest heading",
      "button.h4.title": "The smallest heading (text and --- underline)",
      "button.headingUnderlined": "Underlined heading",
      "button.headingUnderlined.title": "Heading underlined (H1 ===)",
      "button.headingSurrounded": "Surrounded heading",
      "button.headingSurrounded.title": "Heading surrounded (hashes at line start)",
      "button.listBullet": "Bullet list",
      "button.listBullet.title": "Bullet list (- item)",
      "button.listDecimal": "Numbered list",
      "button.listDecimal.title": "Numbered list (1. item)",
      "button.listRoman": "Roman list",
      "button.listRoman.title": "List with Roman numerals (I. item)",
      "button.listAlpha": "Alphabetic list",
      "button.listAlpha.title": "List with letters (a) item)",
      "button.listDefinition": "Definition list",
      "button.listDefinition.title": "Definition list (term: - definition)",
      "button.table": "Table",
      "button.table.title": "Insert a table",
      "button.blockquote": "Block quote",
      "button.blockquote.title": "Block quote (> text)",
      "button.horizline": "Horizontal line",
      "button.horizline.title": "Horizontal line (---)",
      "button.blockCode": "Code block",
      "button.blockCode.title": "Code block (/--code language \u2026 \\--)",
      "button.fencedCode": "Markdown code block",
      "button.fencedCode.title": "Markdown style code block (```language \u2026 ```)",
      "button.blockDiv": "Div block",
      "button.blockDiv.title": "Generic block (/--div \u2026 \\--)",
      "button.blockHtml": "HTML block",
      "button.blockHtml.title": "Block with raw HTML (/--html \u2026 \\--)",
      "button.blockText": "Text block",
      "button.blockText.title": "Unformatted text block (/--text \u2026 \\--)",
      "button.blockComment": "Comment",
      "button.blockComment.title": "Block that is not rendered (/--comment \u2026 \\--)",
      "button.image": "Image",
      "button.image.title": "Insert an image ([* file.jpg *])",
      "button.imageReference": "Reference image",
      "button.imageReference.title": "Image via a reference",
      "group.format": "Formatting",
      "group.links": "Links",
      "group.block": "Blocks",
      "group.media": "Media",
      "menu.moreFormat": "More formatting",
      "menu.moreLinks": "More links",
      "menu.headings": "Headings",
      "menu.lists": "Lists",
      "heading.level.1": "Level 1 (H1)",
      "heading.level.2": "Level 2 (H2)",
      "heading.level.3": "Level 3 (H3)",
      "heading.hash.1": "7 #",
      "heading.hash.2": "6 #",
      "heading.hash.3": "5 #",
      "heading.hash.4": "4 #",
      "heading.hash.5": "3 #",
      "heading.hash.6": "2 #",
      "toolbar.insert": "Insert",
      "toolbar.other": "Other",
      "submenu.format": "More formatting",
      "submenu.links": "More links",
      "submenu.lists": "More lists",
      "submenu.blocks": "More blocks",
      "submenu.other": "Other tools",
      "image.align.none": "No float",
      "image.align.left": "Float left",
      "image.align.right": "Float right",
      "preview.show": "Preview",
      "preview.hide": "Edit",
      "preview.loading": "Loading\u2026",
      "preview.empty": "No content",
      "preview.error": "Preview error",
      "preview.missingEndpoint": "Missing data-endpoint attribute.",
      "preview.unknownError": "Unknown error.",
      "preview.source": "HTML source",
      "dialog.submit": "Insert",
      "dialog.cancel": "Cancel",
      "dialog.required": "Please fill in the required fields.",
      "dialog.singleWord": "The simple link takes a single word only; for multi-word text use the wiki or Markdown link.",
      "dialog.text": "Text",
      "dialog.title": "Explanation",
      "dialog.url": "URL",
      "dialog.alt": "Description",
      "dialog.align": "Alignment",
      "dialog.level": "Level",
      "dialog.rows": "Rows",
      "dialog.cols": "Columns",
      "dialog.header": "First row is a header",
      "dialog.lang": "Language",
      "dialog.content": "Content",
      "dialog.style": "Style",
      "dialog.reference": "Reference name",
      "dialog.modifier": "Class",
      "dialog.acronym.title": "Acronym",
      "dialog.link.title": "Link",
      "dialog.heading-surrounded.title": "Heading (surrounded)",
      "dialog.heading-underlined.title": "Heading (underlined)",
      "dialog.table.title": "Table",
      "dialog.block-code.title": "Code block",
      "dialog.image.title": "Image",
      "dialog.span.title": "Text with a custom style",
      "errors.title": "Errors and warnings",
      "errors.serverCapDocs": "How the server ceiling works",
      "errors.empty": "No errors.",
      "errors.error": "Error",
      "errors.warning": "Warning",
      "about.title": "About Texyla",
      "about.close": "Close",
      "about.version": "Version",
      "about.tagline": "Universal editor and preview for Texy! 4.",
      "about.docs": "Documentation",
      "about.website": "Website",
      "doc.editor": "Editor and toolbar",
      "doc.api": "Public API",
      "doc.configuration": "Configuration",
      "doc.jsonContract": "JSON contract",
      "doc.security": "Security",
      "language.switch": "Change language",
      "message.METHOD_NOT_ALLOWED": "Only POST is allowed.",
      "message.UNSUPPORTED_MEDIA_TYPE": "The request must have a JSON Content-Type.",
      "message.REQUEST_TOO_LARGE": "Request body exceeds the allowed size.",
      "message.INTERNAL_ERROR": "An internal error occurred.",
      "message.TEXY_INVALID_INPUT": "Invalid input text.",
      "message.TEXY_ERROR": "Text processing failed.",
      "message.INVALID_JSON": "Invalid JSON.",
      "message.UNSUPPORTED_VERSION": "Unsupported contract version.",
      "message.MISSING_ENDPOINT": "The data-endpoint attribute is missing. The preview cannot be updated.",
      "message.UNKNOWN_ERROR": "Unknown error while updating the preview.",
      "message.ENDPOINT_NETWORK_ERROR": "Could not connect to the endpoint.",
      "message.ENDPOINT_TIMEOUT": "The endpoint did not respond in time.",
      "message.ENDPOINT_INVALID_JSON": "Invalid JSON in the endpoint response.",
      "message.ENDPOINT_INVALID_CONTRACT": "The endpoint response does not follow the contract.",
      "message.UNKNOWN_CONFIG_OPTION": 'Unknown configuration option "{option}" was ignored.',
      "message.INVALID_ALLOWED_SYNTAX": "allowedSyntax must be a list of strings.",
      "message.INVALID_ALLOWED_SYNTAX_ITEM": "allowedSyntax must contain only strings.",
      "message.UNKNOWN_SYNTAX": 'Unknown syntax "{syntax}" was ignored.',
      "message.INVALID_TEXY_CONFIG": "config must be an object.",
      "message.UNKNOWN_TEXY_CONFIG_OPTION": 'Unknown config option "{option}" was ignored.',
      "message.INVALID_TEXY_CONFIG_VALUE.boolean": "config.{option} must be a boolean.",
      "message.INVALID_TEXY_CONFIG_VALUE.string": "config.{option} must be a string.",
      "message.INVALID_TEXY_CONFIG_VALUE.locale": "config.locale must be one of: {locales}.",
      "message.INVALID_TEXY_CONFIG_VALUE.min": "config.{option} must be an integer of at least {min}.",
      "message.INVALID_TEXY_CONFIG_VALUE.range": "config.{option} must be an integer between {min} and {max}.",
      "message.INVALID_HTML_POLICY": "htmlPolicy must be an object.",
      "message.UNKNOWN_HTML_POLICY_OPTION": 'Unknown htmlPolicy option "{option}" was ignored.',
      "message.INVALID_HTML_POLICY_VALUE.allowed_tags": "htmlPolicy.allowedTags must be a boolean or object.",
      "message.INVALID_HTML_POLICY_VALUE.bool_or_array": "htmlPolicy.{option} must be a boolean or array.",
      "message.INVALID_HTML_POLICY_TAG": "htmlPolicy.allowedTags keys must be strings.",
      "message.INVALID_HTML_POLICY_TAG_VALUE": 'htmlPolicy.allowedTags["{tag}"] must be a boolean, string, or array.',
      "message.INVALID_HTML_POLICY_ATTRIBUTE": 'htmlPolicy.allowedTags["{tag}"] must contain only strings.',
      "message.INVALID_HTML_POLICY_ITEM": "{path} must contain only strings.",
      "message.SERVER_RESTRICTED_SYNTAX": 'Syntax "{syntax}" is not allowed by the server configuration.',
      "message.SERVER_FORCED_CONFIG": "config.{option} was overridden by the server configuration.",
      "message.SERVER_RESTRICTED_HTML_POLICY": "The server restricted the HTML output (htmlPolicy.{option}); the allowed Texy syntaxes are unchanged.",
      "message.SERVER_RESTRICTED_URL_POLICY": "The server restricted the allowed URL schemes (urlPolicy.{option}).",
      "message.SERVER_RESTRICTED_HTML_OUTPUT": "The server restricted the HTML output (htmlOutput.{option}).",
      "message.unknown-syntax": 'Syntax "{syntax}" is enabled in your Texy configuration, but Texyla does not know it. It was ignored for security reasons.',
      "message.unsupported-url-policy": "The urlPolicy.{option} pattern in your Texy configuration cannot be transferred as a scheme list. No scheme is allowed in the preview.",
      "message.INVALID_REQUEST.empty_body": "The request body is empty.",
      "message.INVALID_REQUEST.not_object": "The request must be a JSON object.",
      "message.INVALID_REQUEST.text_not_string": 'The "text" field must be a string.',
      "message.INVALID_REQUEST.texy_config_not_object": 'The "texyConfig" field must be an object.',
      "counter.remaining": "{remaining} B left of {max} B",
      "counter.over": "{over} B over the {max} B limit",
      "message.INVALID_TEXY_CONFIG_VALUE.enum": "config.{option} must be one of: {values}.",
      "message.INVALID_TEXY_CONFIG_VALUE.locales": "config.locales must map locale names to objects with a list of four quotes and optional oneLetterWords.",
      "message.INVALID_TEXY_CONFIG_VALUE.locales_locale": "config.locales must contain the effective config.locale.",
      "message.INVALID_TEXY_CONFIG_VALUE.map": "config.{option} must be an object mapping strings to strings.",
      "message.INVALID_URL_POLICY": "urlPolicy must be an object.",
      "message.UNKNOWN_URL_POLICY_OPTION": 'Unknown urlPolicy option "{option}" was ignored.',
      "message.INVALID_URL_POLICY_VALUE.scheme_list": "urlPolicy.{option} must be a list of schemes from the url-schemes registry.",
      "message.INVALID_HTML_OUTPUT": "htmlOutput must be an object.",
      "message.UNKNOWN_HTML_OUTPUT_OPTION": 'Unknown htmlOutput option "{option}" was ignored.',
      "message.INVALID_HTML_OUTPUT_VALUE.boolean": "htmlOutput.{option} must be a boolean.",
      "message.INVALID_HTML_OUTPUT_VALUE.integer": "htmlOutput.{option} must be an integer.",
      "message.INVALID_HTML_OUTPUT_VALUE.min": "htmlOutput.{option} must be an integer of at least {min}.",
      "message.INVALID_HTML_OUTPUT_VALUE.range": "htmlOutput.{option} must be an integer between {min} and {max}.",
      "message.INVALID_HTML_OUTPUT_VALUE.tag": "htmlOutput.{option} must be an HTML tag name.",
      "message.INVALID_HTML_OUTPUT_VALUE.list": "htmlOutput.{option} must be a list of tag names.",
      "message.INVALID_HTML_OUTPUT_VALUE.map": "htmlOutput.{option} must be an object mapping strings to strings or null.",
      "message.INVALID_HTML_OUTPUT_VALUE.nullable_string": "htmlOutput.{option} must be a string or null."
    }
  };

  // Texyla/Js/theme.ts
  var DEFAULT_THEME = "classic";
  var DEFAULT_ASSETS_BASE = "texyla";
  var THEME_NAME_PATTERN = /^[a-z0-9][a-z0-9_-]*$/i;
  function normalizeThemeName(theme) {
    if (theme === null || !THEME_NAME_PATTERN.test(theme)) {
      return DEFAULT_THEME;
    }
    return theme;
  }
  function normalizeAssetsBase(base) {
    const value = (base ?? "").trim();
    if (value === "") {
      return DEFAULT_ASSETS_BASE;
    }
    return value.replace(/\/+$/, "");
  }
  function themeStylesheetHref(assetsBase, theme, version = null) {
    return withVersion(`${assetsBase}/themes/${theme}/theme.css`, version);
  }
  function iconUrl(assetsBase, theme, icon, version = null) {
    return withVersion(`${assetsBase}/themes/${theme}/${icon}`, version);
  }
  function assetUrl(assetsBase, path, version = null) {
    return withVersion(
      `${assetsBase}/${path.replace(/^\/+/, "")}`,
      version
    );
  }
  function withVersion(url, version) {
    if (version === null || version === "") {
      return url;
    }
    return `${url}?v=${encodeURIComponent(version)}`;
  }
  function wrapperClassName(theme) {
    return `texyla-wrap texyla-theme-${theme}`;
  }
  function ensureThemeStylesheet(assetsBase, theme, version = null) {
    const href = themeStylesheetHref(assetsBase, theme, version);
    const target = absoluteUrl(href);
    const links = Array.from(
      document.querySelectorAll('link[rel="stylesheet"]')
    );
    for (const link2 of links) {
      if (absoluteUrl(link2.getAttribute("href") ?? "") === target) {
        return;
      }
    }
    const link = document.createElement("link");
    link.rel = "stylesheet";
    link.href = href;
    link.dataset.texylaTheme = theme;
    const head = document.head ?? document.documentElement;
    head.appendChild(link);
  }
  function absoluteUrl(href) {
    try {
      return new URL(href, document.baseURI).href;
    } catch {
      return href;
    }
  }

  // Texyla/Js/language.ts
  var DEFAULT_LANGUAGE = "en";
  var BAKED_LANGUAGES = ["cs", "en"];
  var SUPPORTED_PACK_FORMAT = 1;
  var MAX_PACK_BYTES = 256 * 1024;
  var MAX_STRING_LENGTH = 2e3;
  var MAX_NAME_LENGTH = 100;
  var LANGUAGE_PACK_TIMEOUT_MS = 3e3;
  var LANGUAGE_CODE_PATTERN = /^[a-z]{2,3}$/;
  var baked = translations_default;
  var english = baked[DEFAULT_LANGUAGE] ?? {};
  var loadedPacks = /* @__PURE__ */ new Map();
  var packRequests = /* @__PURE__ */ new Map();
  var indexRequests = /* @__PURE__ */ new Map();
  function normalizeLanguageCode(requested) {
    if (typeof requested !== "string") {
      return null;
    }
    const normalized = requested.trim().toLowerCase();
    return LANGUAGE_CODE_PATTERN.test(normalized) ? normalized : null;
  }
  function isBakedLanguage(code) {
    return BAKED_LANGUAGES.includes(code);
  }
  function isLanguageReady(code) {
    return isBakedLanguage(code) || loadedPacks.has(code);
  }
  function resolveLanguage(requested) {
    return normalizeLanguageCode(requested) ?? DEFAULT_LANGUAGE;
  }
  function getTranslations(language) {
    const code = normalizeLanguageCode(language);
    if (code !== null) {
      const pack = loadedPacks.get(code);
      if (pack !== void 0) {
        return pack.translations;
      }
      const dictionary = baked[code];
      if (dictionary !== void 0) {
        return dictionary;
      }
    }
    return english;
  }
  function getLanguageName(language) {
    const code = normalizeLanguageCode(language);
    return code === null ? null : loadedPacks.get(code)?.name ?? null;
  }
  function parseLanguageList(raw) {
    if (raw === null || raw === void 0) {
      return null;
    }
    const languages = [];
    for (const part of raw.split(",")) {
      const code = normalizeLanguageCode(part);
      if (code !== null && !languages.includes(code)) {
        languages.push(code);
      }
    }
    for (const code of BAKED_LANGUAGES) {
      if (!languages.includes(code)) {
        languages.push(code);
      }
    }
    return languages;
  }
  function loadLanguagePack(code, assetsBase, assetsVersion = null) {
    const normalized = normalizeLanguageCode(code);
    if (normalized === null) {
      console.warn(
        `Texyla: invalid language code "${code}"; no language pack was loaded.`
      );
      return Promise.resolve(null);
    }
    if (isBakedLanguage(normalized)) {
      return Promise.resolve({
        language: normalized,
        name: null,
        translations: getTranslations(normalized)
      });
    }
    const key = `${assetsBase}
${assetsVersion ?? ""}
${normalized}`;
    const existing = packRequests.get(key);
    if (existing !== void 0) {
      return existing;
    }
    const request = fetchLanguagePack(normalized, assetsBase, assetsVersion);
    packRequests.set(key, request);
    void request.then((pack) => {
      if (pack === null && packRequests.get(key) === request) {
        packRequests.delete(key);
      }
    });
    return request;
  }
  async function fetchLanguagePack(code, assetsBase, assetsVersion) {
    const url = assetUrl(assetsBase, `lang/${code}.json`, assetsVersion);
    const data = await fetchJson(url, `language pack "${code}"`);
    if (data === null) {
      return null;
    }
    const pack = validateLanguagePack(data, code);
    if (pack === null) {
      console.warn(
        `Texyla: language pack "${code}" (${url}) is not a valid pack; ignoring it.`
      );
      return null;
    }
    loadedPacks.set(code, pack);
    return pack;
  }
  function loadLanguageIndex(assetsBase, assetsVersion = null) {
    const key = `${assetsBase}
${assetsVersion ?? ""}`;
    const existing = indexRequests.get(key);
    if (existing !== void 0) {
      return existing;
    }
    const request = fetchLanguageIndex(assetsBase, assetsVersion);
    indexRequests.set(key, request);
    void request.then((languages) => {
      if (languages === null && indexRequests.get(key) === request) {
        indexRequests.delete(key);
      }
    });
    return request;
  }
  async function fetchLanguageIndex(assetsBase, assetsVersion) {
    const url = assetUrl(assetsBase, "lang/index.json", assetsVersion);
    const data = await fetchJson(url, "language index");
    if (data === null) {
      return null;
    }
    const languages = validateLanguageIndex(data);
    if (languages === null) {
      console.warn(
        `Texyla: language index (${url}) is not valid; ignoring it.`
      );
      return null;
    }
    return languages;
  }
  async function readBodyWithCap(response, controller) {
    const declared = Number(response.headers.get("content-length"));
    if (Number.isFinite(declared) && declared > MAX_PACK_BYTES) {
      controller.abort();
      return null;
    }
    if (response.body === null) {
      const text2 = await response.text();
      return new TextEncoder().encode(text2).length > MAX_PACK_BYTES ? null : text2;
    }
    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let total = 0;
    let text = "";
    try {
      for (; ; ) {
        const { done, value } = await reader.read();
        if (done) {
          break;
        }
        total += value.byteLength;
        if (total > MAX_PACK_BYTES) {
          await reader.cancel();
          return null;
        }
        text += decoder.decode(value, { stream: true });
      }
    } finally {
      reader.releaseLock();
    }
    return text + decoder.decode();
  }
  async function fetchJson(url, what) {
    const controller = new AbortController();
    const timer = setTimeout(() => {
      controller.abort();
    }, LANGUAGE_PACK_TIMEOUT_MS);
    try {
      const response = await fetch(url, { signal: controller.signal });
      if (!response.ok) {
        console.warn(
          `Texyla: ${what} could not be loaded (${url}: HTTP ${response.status}).`
        );
        return null;
      }
      const text = await readBodyWithCap(response, controller);
      if (text === null) {
        console.warn(
          `Texyla: ${what} (${url}) is larger than ${MAX_PACK_BYTES} bytes; ignoring it.`
        );
        return null;
      }
      try {
        return JSON.parse(text);
      } catch {
        console.warn(`Texyla: ${what} (${url}) is not valid JSON; ignoring it.`);
        return null;
      }
    } catch {
      console.warn(`Texyla: ${what} could not be loaded (${url}).`);
      return null;
    } finally {
      clearTimeout(timer);
    }
  }
  function validateLanguagePack(value, code) {
    if (!isObject(value)) {
      return null;
    }
    if (!isSupportedFormat(value.format)) {
      return null;
    }
    if (value.language !== code) {
      return null;
    }
    if (!isObject(value.strings)) {
      return null;
    }
    const translations = { ...english };
    for (const [key, text] of Object.entries(value.strings)) {
      const original = english[key];
      if (original === void 0) {
        continue;
      }
      if (typeof text !== "string" || text.length > MAX_STRING_LENGTH) {
        continue;
      }
      if (!placeholdersAreSubset(text, original)) {
        continue;
      }
      translations[key] = text;
    }
    return {
      language: code,
      name: validatePackName(value.name),
      translations
    };
  }
  function validatePackName(value) {
    if (typeof value !== "string") {
      return null;
    }
    const name = value.trim();
    return name !== "" && name.length <= MAX_NAME_LENGTH ? name : null;
  }
  function validateLanguageIndex(value) {
    if (!isObject(value) || !isSupportedFormat(value.format)) {
      return null;
    }
    if (!Array.isArray(value.languages)) {
      return null;
    }
    const languages = [...BAKED_LANGUAGES];
    for (const entry of value.languages) {
      const code = typeof entry === "string" ? normalizeLanguageCode(entry) : null;
      if (code !== null && !languages.includes(code)) {
        languages.push(code);
      }
    }
    return languages;
  }
  function isSupportedFormat(value) {
    return typeof value === "number" && Number.isInteger(value) && value >= 1 && value <= SUPPORTED_PACK_FORMAT;
  }
  function placeholdersAreSubset(text, original) {
    const allowed = new Set(placeholdersOf(original));
    return placeholdersOf(text).every((name) => allowed.has(name));
  }
  function placeholdersOf(text) {
    return [...text.matchAll(/\{(\w+)\}/g)].map((match) => match[1] ?? "");
  }
  function localizeMessage(language, code, fallback, params = {}) {
    const dictionary = getTranslations(language);
    const reason = params.reason;
    const template = (typeof reason === "string" ? dictionary[`message.${code}.${reason}`] : void 0) ?? dictionary[`message.${code}`];
    if (template === void 0) {
      return fallback;
    }
    let unresolved = false;
    const text = template.replace(/\{(\w+)\}/g, (_match, name) => {
      const value = params[name];
      if (value === void 0) {
        unresolved = true;
        return "";
      }
      return String(value);
    });
    return unresolved ? fallback : text;
  }
  function isObject(value) {
    return typeof value === "object" && value !== null && !Array.isArray(value);
  }

  // Texyla/Js/button-registry.ts
  var cachedMap = null;
  function getToolbarMap(override) {
    if (override !== void 0 && override !== null) {
      return validateToolbarMap(override);
    }
    if (cachedMap === null) {
      cachedMap = validateToolbarMap(toolbar_default);
    }
    return cachedMap;
  }
  function getButtons(override) {
    return getToolbarMap(override).buttons;
  }
  function isButtonAvailable(button, allowedSyntax, enabledOnly = true) {
    if (enabledOnly && !button.enabled) return false;
    if (button.syntax !== void 0) {
      return button.syntax.every((s) => allowedSyntax.includes(s));
    }
    if (button.syntaxAny !== void 0) {
      return button.syntaxAny.some((s) => allowedSyntax.includes(s));
    }
    return true;
  }
  function getAvailableButtons(allowedSyntax, enabledOnly = true, override) {
    return getButtons(override).filter(
      (btn) => isButtonAvailable(btn, allowedSyntax, enabledOnly)
    );
  }
  function validateToolbarMap(value) {
    if (!isObject2(value)) {
      throw new Error("Texyla: toolbar.json mus\xED b\xFDt objekt.");
    }
    const buttons = validateButtons(value.buttons);
    const byId = new Map(buttons.map((button) => [button.id, button]));
    const layout = validateLayout(value.layout, byId);
    return { buttons, layout };
  }
  function validateButtons(value) {
    if (!Array.isArray(value)) {
      throw new Error("Texyla: toolbar.json: buttons mus\xED b\xFDt pole.");
    }
    const result = [];
    const seen = /* @__PURE__ */ new Set();
    for (let i = 0; i < value.length; i++) {
      const item = value[i];
      if (!isObject2(item)) {
        throw new Error(`Texyla: toolbar.json: buttons[${i}] mus\xED b\xFDt objekt.`);
      }
      if (typeof item.id !== "string" || item.id === "") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].id mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`);
      }
      if (seen.has(item.id)) {
        throw new Error(`Texyla: toolbar.json: tla\u010D\xEDtko "${item.id}" je v map\u011B dvakr\xE1t.`);
      }
      seen.add(item.id);
      if (typeof item.labelKey !== "string") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].labelKey mus\xED b\xFDt \u0159et\u011Bzec.`);
      }
      if (typeof item.titleKey !== "string") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].titleKey mus\xED b\xFDt \u0159et\u011Bzec.`);
      }
      if (item.icon !== null && (typeof item.icon !== "string" || item.icon === "")) {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].icon mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec nebo null.`);
      }
      if (typeof item.enabled !== "boolean") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].enabled mus\xED b\xFDt boolean.`);
      }
      if (item.block !== void 0 && typeof item.block !== "boolean") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].block mus\xED b\xFDt boolean.`);
      }
      if (item.headingSlot !== void 0 && (typeof item.headingSlot !== "number" || !Number.isInteger(item.headingSlot) || item.headingSlot < 1 || item.headingSlot > 4)) {
        throw new Error(
          `Texyla: toolbar.json: buttons[${i}].headingSlot mus\xED b\xFDt cel\xE9 \u010D\xEDslo 1\u20134.`
        );
      }
      if (item.type !== "wrap" && item.type !== "insert" && item.type !== "dialog") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].type m\xE1 neplatnou hodnotu.`);
      }
      if (item.glyph !== void 0 && item.glyph !== null && typeof item.glyph !== "string") {
        throw new Error(`Texyla: toolbar.json: buttons[${i}].glyph mus\xED b\xFDt \u0159et\u011Bzec nebo null.`);
      }
      validateSyntaxRule(item.syntax, `buttons[${i}].syntax`);
      validateSyntaxRule(item.syntaxAny, `buttons[${i}].syntaxAny`);
      if (item.type === "dialog") {
        validateDialog(item.dialog, i);
        validateDialogTemplate(item, i);
      }
      if (item.insert !== void 0) {
        validateInsert(item.insert, i);
      }
      validateButtonShape(item, i);
      result.push(item);
    }
    return result;
  }
  function validateButtonShape(item, index) {
    const insert = isObject2(item.insert) ? item.insert : void 0;
    if (item.type === "wrap") {
      if (insert === void 0 || typeof insert.before !== "string" || typeof insert.after !== "string") {
        throw new Error(
          `Texyla: toolbar.json: buttons[${index}] (${String(item.id)}) mus\xED m\xEDt insert.before a insert.after.`
        );
      }
    }
    if (item.type === "insert") {
      if (insert === void 0 || typeof insert.before !== "string") {
        throw new Error(
          `Texyla: toolbar.json: buttons[${index}] (${String(item.id)}) mus\xED m\xEDt insert.before.`
        );
      }
    }
    if (item.type === "dialog") {
      const builtInCode = ["table", "image", "span"].includes(
        item.id
      );
      if (!builtInCode && (insert === void 0 || typeof insert.template !== "string" || insert.template.trim() === "")) {
        throw new Error(
          `Texyla: toolbar.json: buttons[${index}] (${String(item.id)}) mus\xED m\xEDt nepr\xE1zdnou insert.template.`
        );
      }
    }
  }
  function validateDialogTemplate(item, index) {
    if (["table", "image", "span"].includes(item.id)) {
      return;
    }
    const insert = isObject2(item.insert) ? item.insert : void 0;
    const template = insert?.template;
    if (typeof template !== "string") {
      return;
    }
    const dialog = isObject2(item.dialog) ? item.dialog : void 0;
    const fields = Array.isArray(dialog?.fields) ? dialog.fields : [];
    const names = new Set(
      fields.filter(isObject2).map((field) => field.name).filter((name) => typeof name === "string")
    );
    for (const match of template.matchAll(/\{([a-zA-Z0-9_-]+)\}/g)) {
      if (!names.has(match[1])) {
        throw new Error(
          `Texyla: toolbar.json: buttons[${index}] (${String(item.id)}) m\xE1 v insert.template nezn\xE1m\xFD placeholder {${match[1]}}.`
        );
      }
    }
  }
  function validateSyntaxRule(value, path) {
    if (value === void 0) return;
    if (!Array.isArray(value) || value.length === 0) {
      throw new Error(`Texyla: toolbar.json: ${path} mus\xED b\xFDt nepr\xE1zdn\xE9 pole \u0159et\u011Bzc\u016F.`);
    }
    for (const item of value) {
      if (typeof item !== "string" || item === "") {
        throw new Error(`Texyla: toolbar.json: ${path} sm\xED obsahovat jen nepr\xE1zdn\xE9 \u0159et\u011Bzce.`);
      }
    }
  }
  function validateLayout(value, byId) {
    if (!Array.isArray(value) || value.length === 0) {
      throw new Error("Texyla: toolbar.json: layout mus\xED b\xFDt nepr\xE1zdn\xE9 pole.");
    }
    const result = [];
    for (let i = 0; i < value.length; i++) {
      const item = value[i];
      if (!isObject2(item)) {
        throw new Error(`Texyla: toolbar.json: layout[${i}] mus\xED b\xFDt objekt.`);
      }
      switch (item.type) {
        case "button":
          requireButtonReference(item.id, `layout[${i}].id`, byId);
          result.push({ type: "button", id: item.id });
          break;
        case "separator":
          result.push({ type: "separator" });
          break;
        case "label":
          requireNonEmptyString(item.labelKey, `layout[${i}].labelKey`);
          result.push({ type: "label", labelKey: item.labelKey });
          break;
        case "submenu": {
          requireNonEmptyString(item.labelKey, `layout[${i}].labelKey`);
          if (!Array.isArray(item.items) || item.items.length === 0) {
            throw new Error(`Texyla: toolbar.json: layout[${i}].items mus\xED b\xFDt nepr\xE1zdn\xE9 pole.`);
          }
          const ids = [];
          const seen = /* @__PURE__ */ new Set();
          for (let j = 0; j < item.items.length; j++) {
            const id = item.items[j];
            requireButtonReference(id, `layout[${i}].items[${j}]`, byId);
            if (seen.has(id)) {
              throw new Error(`Texyla: toolbar.json: layout[${i}] obsahuje tla\u010D\xEDtko "${id}" dvakr\xE1t.`);
            }
            seen.add(id);
            ids.push(id);
          }
          result.push({
            type: "submenu",
            labelKey: item.labelKey,
            items: ids
          });
          break;
        }
        default:
          throw new Error(`Texyla: toolbar.json: layout[${i}].type m\xE1 neplatnou hodnotu.`);
      }
    }
    return result;
  }
  function requireButtonReference(value, path, byId) {
    if (typeof value !== "string" || value === "") {
      throw new Error(`Texyla: toolbar.json: ${path} mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`);
    }
    if (!byId.has(value)) {
      throw new Error(`Texyla: toolbar.json: ${path} odkazuje na nezn\xE1m\xE9 tla\u010D\xEDtko "${value}".`);
    }
  }
  function requireNonEmptyString(value, path) {
    if (typeof value !== "string" || value === "") {
      throw new Error(`Texyla: toolbar.json: ${path} mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`);
    }
  }
  function validateDialog(value, index) {
    if (!isObject2(value)) {
      throw new Error(`Texyla: toolbar.json: buttons[${index}].dialog mus\xED b\xFDt objekt.`);
    }
    if (typeof value.id !== "string" || value.id === "") {
      throw new Error(`Texyla: toolbar.json: buttons[${index}].dialog.id mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`);
    }
    if (!Array.isArray(value.fields) || value.fields.length === 0) {
      throw new Error(`Texyla: toolbar.json: buttons[${index}].dialog.fields mus\xED b\xFDt nepr\xE1zdn\xE9 pole.`);
    }
    const types = ["text", "url", "textarea", "number", "select", "checkbox"];
    const seenNames = /* @__PURE__ */ new Set();
    for (const field of value.fields) {
      if (!isObject2(field) || typeof field.name !== "string" || field.name === "") {
        throw new Error(`Texyla: toolbar.json: buttons[${index}].dialog.fields obsahuje pole bez jm\xE9na.`);
      }
      if (seenNames.has(field.name)) {
        throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" je v dialogu dvakr\xE1t.`);
      }
      seenNames.add(field.name);
      if (typeof field.type !== "string" || !types.includes(field.type)) {
        throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" m\xE1 neplatn\xFD typ.`);
      }
      if (field.required !== void 0 && typeof field.required !== "boolean") {
        throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" m\xE1 neplatnou hodnotu required.`);
      }
      if (field.singleWord !== void 0 && typeof field.singleWord !== "boolean") {
        throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" m\xE1 neplatnou hodnotu singleWord.`);
      }
      for (const bound of ["min", "max"]) {
        if (field[bound] !== void 0 && (typeof field[bound] !== "number" || !Number.isFinite(field[bound]))) {
          throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" m\xE1 neplatnou hodnotu ${bound}.`);
        }
      }
      if (typeof field.min === "number" && typeof field.max === "number" && field.min > field.max) {
        throw new Error(`Texyla: toolbar.json: pole dialogu "${field.name}" m\xE1 min v\u011Bt\u0161\xED ne\u017E max.`);
      }
      if (field.type === "select" || field.options !== void 0) {
        validateDialogOptions(field.options, field.name);
      }
    }
  }
  function validateDialogOptions(value, fieldName) {
    if (!Array.isArray(value) || value.length === 0) {
      throw new Error(
        `Texyla: toolbar.json: pole dialogu "${fieldName}" mus\xED m\xEDt nepr\xE1zdn\xE9 options.`
      );
    }
    for (const option of value) {
      if (!isObject2(option) || typeof option.value !== "string" || typeof option.labelKey !== "string" || option.labelKey === "") {
        throw new Error(
          `Texyla: toolbar.json: pole dialogu "${fieldName}" m\xE1 neplatnou volbu v options (value a labelKey mus\xED b\xFDt \u0159et\u011Bzce).`
        );
      }
    }
  }
  function validateInsert(value, index) {
    if (!isObject2(value)) {
      throw new Error(`Texyla: toolbar.json: buttons[${index}].insert mus\xED b\xFDt objekt.`);
    }
    for (const key of ["before", "after", "placeholder", "template"]) {
      const part = value[key];
      if (part !== void 0 && typeof part !== "string") {
        throw new Error(`Texyla: toolbar.json: buttons[${index}].insert.${key} mus\xED b\xFDt \u0159et\u011Bzec.`);
      }
    }
  }
  function isObject2(value) {
    return typeof value === "object" && value !== null && !Array.isArray(value);
  }

  // Texyla/Js/selection.ts
  function isTextareaEditable(textarea) {
    return !textarea.readOnly && !textarea.matches(":disabled");
  }
  function getSelection(textarea) {
    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? 0;
    return {
      start,
      end,
      text: textarea.value.substring(start, end),
      isEmpty: start === end
    };
  }
  function replaceRange(textarea, start, end, text) {
    if (!isTextareaEditable(textarea)) {
      return 0;
    }
    const effectiveText = truncateToMaxLength(textarea, start, end, text);
    if (effectiveText === "" && text !== "" && start === end) {
      return 0;
    }
    const lengthBefore = textarea.value.length;
    textarea.focus();
    textarea.selectionStart = start;
    textarea.selectionEnd = end;
    let inputFired = false;
    const markInputFired = () => {
      inputFired = true;
    };
    textarea.addEventListener("input", markInputFired);
    let inserted = false;
    const doc = textarea.ownerDocument;
    if (effectiveText !== "" && typeof doc.execCommand === "function") {
      try {
        inserted = doc.execCommand("insertText", false, effectiveText);
      } catch {
        inserted = false;
      }
    }
    if (!inserted) {
      if (typeof textarea.setRangeText === "function") {
        textarea.setRangeText(effectiveText, start, end, "end");
      } else {
        textarea.value = textarea.value.substring(0, start) + effectiveText + textarea.value.substring(end);
      }
    }
    textarea.removeEventListener("input", markInputFired);
    if (!inputFired) {
      const view = doc.defaultView;
      const InputEventCtor = view?.InputEvent;
      textarea.dispatchEvent(
        InputEventCtor !== void 0 ? new InputEventCtor("input", {
          bubbles: true,
          inputType: "insertText",
          data: effectiveText
        }) : new Event("input", { bubbles: true })
      );
    }
    return textarea.value.length - (lengthBefore - (end - start));
  }
  function truncateToMaxLength(textarea, start, end, text) {
    const maxLength = textarea.maxLength;
    if (maxLength < 0) {
      return text;
    }
    const room = maxLength - (textarea.value.length - (end - start));
    if (room >= text.length) {
      return text;
    }
    if (room <= 0) {
      return "";
    }
    let truncated = text.slice(0, room);
    const lastUnit = truncated.charCodeAt(truncated.length - 1);
    if (lastUnit >= 55296 && lastUnit <= 56319) {
      truncated = truncated.slice(0, -1);
    }
    return truncated;
  }
  function splitEdgeWhitespace(text) {
    let start = 0;
    while (start < text.length && /\s/.test(text[start] ?? "")) {
      start++;
    }
    let end = text.length;
    while (end > start && /\s/.test(text[end - 1] ?? "")) {
      end--;
    }
    if (start === end) {
      return { leading: "", core: "", trailing: text };
    }
    return {
      leading: text.substring(0, start),
      core: text.substring(start, end),
      trailing: text.substring(end)
    };
  }
  function replaceSelectionPreservingEdgeWhitespace(textarea, text) {
    if (!isTextareaEditable(textarea)) {
      return;
    }
    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? 0;
    const { leading, trailing } = splitEdgeWhitespace(
      textarea.value.substring(start, end)
    );
    const inserted = leading + text + trailing;
    const insertedLength = replaceRange(textarea, start, end, inserted);
    const newPos = Math.min(
      start + leading.length + text.length,
      start + insertedLength
    );
    textarea.selectionStart = newPos;
    textarea.selectionEnd = newPos;
    textarea.focus();
  }
  function wrapSelection(textarea, before, after, placeholder) {
    if (!isTextareaEditable(textarea)) {
      return;
    }
    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? 0;
    const value = textarea.value;
    const { leading, core, trailing } = splitEdgeWhitespace(
      value.substring(start, end)
    );
    let rangeStart = start;
    let rangeEnd = end;
    let prefixBreak = "";
    let suffixBreak = "";
    if (after === "") {
      const coreStart = start + leading.length;
      const lineStart = value.lastIndexOf("\n", coreStart - 1) + 1;
      if (value.substring(lineStart, coreStart).trim() !== "") {
        prefixBreak = "\n";
        while (rangeStart > lineStart && (value[rangeStart - 1] === " " || value[rangeStart - 1] === "	")) {
          rangeStart--;
        }
        const coreEnd = coreStart + core.length;
        let next = coreEnd;
        while (value[next] === " " || value[next] === "	") {
          next++;
        }
        if (next < value.length && value[next] !== "\n") {
          suffixBreak = "\n";
          rangeEnd = Math.max(rangeEnd, next);
        }
      }
    }
    const head = prefixBreak === "" ? leading : prefixBreak;
    const tail = suffixBreak === "" ? trailing : suffixBreak;
    if (core.length === 0) {
      const inserted = head + before + placeholder + after + tail;
      const insertedLength2 = replaceRange(textarea, rangeStart, rangeEnd, inserted);
      const placeholderStart = Math.min(
        rangeStart + head.length + before.length,
        rangeStart + insertedLength2
      );
      const placeholderEnd = Math.min(
        placeholderStart + placeholder.length,
        rangeStart + insertedLength2
      );
      textarea.selectionStart = placeholderStart;
      textarea.selectionEnd = placeholderEnd;
      textarea.focus();
      return;
    }
    const wrapped = head + before + core + after + tail;
    const insertedLength = replaceRange(textarea, rangeStart, rangeEnd, wrapped);
    const selectionStart = Math.min(
      rangeStart + head.length + before.length,
      rangeStart + insertedLength
    );
    textarea.selectionStart = selectionStart;
    textarea.selectionEnd = Math.min(
      selectionStart + core.length,
      rangeStart + insertedLength
    );
    textarea.focus();
  }
  function insertAtCursor(textarea, text, cursorOffset) {
    if (!isTextareaEditable(textarea)) {
      return;
    }
    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? 0;
    const insertedLength = replaceRange(textarea, start, end, text);
    const offset = Math.min(cursorOffset ?? insertedLength, insertedLength);
    const newPos = start + offset;
    textarea.selectionStart = newPos;
    textarea.selectionEnd = newPos;
    textarea.focus();
  }

  // Texyla/Js/dialog-forms.ts
  function isBlockDialog(button) {
    return button.block === true;
  }
  var SELECTION_FIELD_NAMES = /* @__PURE__ */ new Set(["text", "content"]);
  function dialogWrapsSelection(button) {
    return button.dialog?.fields.some(
      (field) => SELECTION_FIELD_NAMES.has(field.name)
    ) ?? false;
  }
  function initialDialogValues(button, selection) {
    const values = {};
    for (const field of button.dialog?.fields ?? []) {
      values[field.name] = initialValue(field, selection);
    }
    return values;
  }
  function initialValue(field, selection) {
    switch (field.type) {
      case "select":
        return field.options?.[0]?.value ?? "";
      case "number":
        return "3";
      case "checkbox":
        return "1";
      default:
        if (SELECTION_FIELD_NAMES.has(field.name)) {
          return selection.text;
        }
        return "";
    }
  }
  function buildDialogInsertion(button, values) {
    switch (button.id) {
      case "table":
        return buildTable(values);
      case "image":
        return buildImage(values);
      case "span":
        return buildSpan(values);
      default:
        return renderTemplate(button.insert?.template, values);
    }
  }
  function buildTable(values) {
    const rows = clampInteger(values.rows, 1, 50, 3);
    const cols = clampInteger(values.cols, 1, 20, 3);
    const header = values.header === "1";
    const emptyCells = Array.from({ length: cols }, () => "  ");
    const line = (cells) => `| ${cells.join(" | ")} |`;
    const lines = [];
    let bodyRows = rows;
    if (header) {
      lines.push(line(emptyCells));
      lines.push(
        `|${Array.from({ length: cols }, () => "----").join("|")}|`
      );
      bodyRows = Math.max(0, rows - 1);
    }
    for (let i = 0; i < bodyRows; i++) {
      lines.push(line(emptyCells));
    }
    return lines.join("\n");
  }
  function buildImage(values) {
    const url = (values.url ?? "").trim();
    if (url === "") {
      return null;
    }
    const alt = (values.alt ?? "").trim();
    const align = values.align ?? "";
    const altPart = alt === "" ? "" : ` .(${alt})`;
    const closing = align === "" ? " *" : align;
    return `[* ${url}${altPart}${closing}]`;
  }
  function buildSpan(values) {
    const text = (values.text ?? "").trim();
    const style = (values.style ?? "").trim();
    if (text === "" || style === "") {
      return null;
    }
    return `"${text} .{${style}}"`;
  }
  function renderTemplate(template, values) {
    if (template === void 0 || template === "") {
      return null;
    }
    const rendered = template.replace(
      /\{([a-zA-Z0-9_-]+)\}/g,
      (_match, name) => values[name] ?? ""
    );
    return rendered.replace(/[ \t]+$/gm, "").trim();
  }
  function clampInteger(value, min, max, fallback) {
    const parsed = Number.parseInt(value ?? "", 10);
    if (Number.isNaN(parsed)) {
      return fallback;
    }
    return Math.min(max, Math.max(min, parsed));
  }

  // Texyla/Js/actions.ts
  function executeAction(context) {
    const { textarea, button } = context;
    if (!isTextareaEditable(textarea)) {
      return;
    }
    switch (button.type) {
      case "wrap":
        executeWrap(textarea, button);
        break;
      case "insert":
        executeInsert(textarea, button);
        break;
      case "dialog":
        void openDialog(context);
        break;
      default:
        throw new Error(
          `Texyla: nezn\xE1m\xFD typ akce "${button.type}".`
        );
    }
  }
  function executeWrap(textarea, button) {
    const insert = button.insert;
    if (typeof insert?.before !== "string" || typeof insert?.after !== "string") {
      throw new Error(
        `Texyla: tla\u010D\xEDtko "${button.id}" nem\xE1 definov\xE1no before/after.`
      );
    }
    wrapSelection(
      textarea,
      insert.before,
      insert.after,
      insert.placeholder ?? ""
    );
  }
  function executeInsert(textarea, button) {
    const insert = button.insert;
    if (typeof insert?.before !== "string") {
      throw new Error(
        `Texyla: tla\u010D\xEDtko "${button.id}" nem\xE1 definov\xE1no before.`
      );
    }
    insertAtCursor(textarea, insert.before);
  }
  async function openDialog(context) {
    const { textarea, button, dialogs, translations, onError } = context;
    const definition = button.dialog;
    if (definition === void 0) {
      onError(
        "DIALOG_INVALID",
        `Texyla: tla\u010D\xEDtko "${button.id}" nem\xE1 definici dialogu.`
      );
      return;
    }
    const selection = getSelection(textarea);
    const block = isBlockDialog(button);
    const wrapsSelection = dialogWrapsSelection(button);
    const initialSelection = wrapsSelection && !block ? { ...selection, text: splitEdgeWhitespace(selection.text).core } : selection;
    let values;
    try {
      values = await dialogs.open({
        title: translations[`dialog.${button.id}.title`] ?? translations[button.labelKey] ?? button.id,
        fields: definition.fields,
        labels: {
          submit: translations["dialog.submit"] ?? "Insert",
          cancel: translations["dialog.cancel"] ?? "Cancel",
          required: translations["dialog.required"] ?? "Fill in the required fields.",
          singleWord: translations["dialog.singleWord"] ?? "The simple link takes a single word only; for multi-word text use the wiki or Markdown link."
        },
        translate: (key) => translations[key] ?? null,
        initial: initialDialogValues(button, initialSelection)
      });
    } catch (err) {
      onError(
        "DIALOG_ERROR",
        err instanceof Error ? err.message : String(err)
      );
      return;
    }
    if (values === null) {
      return;
    }
    const insertion = buildDialogInsertion(button, values);
    if (insertion === null) {
      onError(
        "DIALOG_INVALID",
        `Texyla: z dialogu "${button.id}" ne\u0161lo sestavit text.`
      );
      return;
    }
    if (block) {
      insertBlock(textarea, insertion, wrapsSelection);
    } else if (wrapsSelection || button.id === "image") {
      replaceSelectionPreservingEdgeWhitespace(textarea, insertion);
    } else {
      insertAtCursor(textarea, insertion);
    }
  }
  function insertBlock(textarea, text, replace) {
    const start = textarea.selectionStart ?? 0;
    const end = replace ? textarea.selectionEnd ?? start : start;
    const value = textarea.value;
    const before = value.slice(0, start);
    const after = value.slice(end);
    const prefix = before === "" || before.endsWith("\n\n") ? "" : before.endsWith("\n") ? "\n" : "\n\n";
    const consumed = after.startsWith("\n\n") ? 2 : after.startsWith("\n") ? 1 : 0;
    const inserted = prefix + text + "\n\n";
    const insertedLength = replaceRange(textarea, start, end + consumed, inserted);
    const caret = start + insertedLength;
    textarea.selectionStart = caret;
    textarea.selectionEnd = caret;
    textarea.focus();
  }

  // Texyla/Js/toolbar.ts
  var toolbarCounter = 0;
  function buildToolbar(container, config, textarea, iconUrl2, dialogs, onError, language = DEFAULT_LANGUAGE) {
    const toolbar = document.createElement("div");
    toolbar.className = "texyla-toolbar";
    toolbar.setAttribute("role", "toolbar");
    const translations = getTranslations(language);
    const map = getToolbarMap(config.toolbar);
    const available = getAvailableButtons(config.allowedSyntax, true, config.toolbar);
    const headingTop = Math.min(6, Math.max(1, config.config.headingTop));
    const context = {
      textarea,
      translations,
      iconUrl: iconUrl2,
      dialogs,
      onError,
      headingTop
    };
    const openMenus = /* @__PURE__ */ new Set();
    const registry = {
      add: (closer) => {
        openMenus.add(closer);
      },
      remove: (closer) => {
        openMenus.delete(closer);
      },
      closeAll: (except) => {
        for (const closer of [...openMenus]) {
          if (closer !== except) {
            closer();
          }
        }
      }
    };
    let submenuCounter = 0;
    const toolbarId = ++toolbarCounter;
    const visible = buildVisibleItems(map, available, headingTop);
    for (const item of visible) {
      switch (item.type) {
        case "button":
          toolbar.appendChild(buildButton(item.button, context));
          break;
        case "submenu":
          toolbar.appendChild(
            buildSubmenu(
              item.labelKey,
              item.buttons,
              context,
              registry,
              `texyla-submenu-${toolbarId}-${++submenuCounter}`
            )
          );
          break;
        case "label":
          toolbar.appendChild(buildLabel(item.labelKey, context));
          break;
        case "separator":
          toolbar.appendChild(buildSeparator());
          break;
      }
    }
    const system = document.createElement("div");
    system.className = "texyla-toolbar__system";
    toolbar.appendChild(system);
    container.appendChild(toolbar);
    const actionButtons = Array.from(
      toolbar.querySelectorAll(
        "[data-button-id], [data-submenu]"
      )
    );
    const syncEditableState = () => {
      const editable = isTextareaEditable(textarea);
      for (const button of actionButtons) {
        button.disabled = !editable;
      }
      if (!editable) {
        registry.closeAll();
      }
    };
    syncEditableState();
    const observer = typeof MutationObserver === "function" ? new MutationObserver(syncEditableState) : null;
    if (observer !== null) {
      observer.observe(textarea, {
        attributes: true,
        attributeFilter: ["readonly", "disabled"]
      });
      for (let ancestor = textarea.parentElement; ancestor !== null; ancestor = ancestor.parentElement) {
        if (ancestor.tagName === "FIELDSET") {
          observer.observe(ancestor, {
            attributes: true,
            attributeFilter: ["disabled"]
          });
        }
      }
    }
    return {
      element: toolbar,
      system,
      closeMenus: () => {
        registry.closeAll();
        observer?.disconnect();
      }
    };
  }
  function buildVisibleItems(map, available, headingTop) {
    const availableIds = new Set(available.map((button) => button.id));
    const byId = new Map(map.buttons.map((button) => [button.id, button]));
    const raw = [];
    for (const item of map.layout) {
      switch (item.type) {
        case "button": {
          const button = byId.get(item.id);
          if (button !== void 0 && availableIds.has(button.id)) {
            if (button.headingSlot !== void 0 && headingTop + button.headingSlot - 1 > 6) {
              break;
            }
            raw.push({ type: "button", button });
          }
          break;
        }
        case "submenu": {
          const buttons = item.items.map((id) => byId.get(id)).filter((button) => button !== void 0).filter((button) => availableIds.has(button.id));
          if (buttons.length > 0) {
            raw.push({ type: "submenu", labelKey: item.labelKey, buttons });
          }
          break;
        }
        case "label":
          raw.push({ type: "label", labelKey: item.labelKey });
          break;
        case "separator":
          raw.push({ type: "separator" });
          break;
      }
    }
    const withLabels = raw.filter((item, index) => {
      if (item.type !== "label") return true;
      for (let i = index + 1; i < raw.length; i++) {
        const next = raw[i];
        if (next === void 0 || next.type === "label") return false;
        if (next.type === "button" || next.type === "submenu") return true;
      }
      return false;
    });
    const withoutSeparators = [];
    for (const item of withLabels) {
      if (item.type !== "separator") {
        withoutSeparators.push(item);
        continue;
      }
      const previous = withoutSeparators[withoutSeparators.length - 1];
      if (previous !== void 0 && previous.type !== "separator" && previous.type !== "label") {
        withoutSeparators.push(item);
      }
    }
    while (withoutSeparators.length > 0 && withoutSeparators[withoutSeparators.length - 1]?.type === "separator") {
      withoutSeparators.pop();
    }
    return withoutSeparators;
  }
  function buildSeparator() {
    const separator = document.createElement("span");
    separator.className = "texyla-toolbar__separator";
    separator.setAttribute("aria-hidden", "true");
    return separator;
  }
  function buildLabel(labelKey, context) {
    const label = document.createElement("span");
    label.className = "texyla-toolbar__label";
    label.textContent = context.translations[labelKey] ?? labelKey;
    return label;
  }
  function buildSubmenu(labelKey, items, context, registry, panelId) {
    const wrapper = document.createElement("div");
    wrapper.className = "texyla-toolbar__submenu";
    const title = context.translations[labelKey] ?? labelKey;
    const trigger = document.createElement("button");
    trigger.type = "button";
    trigger.className = "texyla-toolbar__btn texyla-toolbar__btn--submenu";
    trigger.dataset.submenu = labelKey;
    trigger.title = title;
    trigger.setAttribute("aria-label", title);
    trigger.setAttribute("aria-haspopup", "menu");
    trigger.setAttribute("aria-expanded", "false");
    trigger.setAttribute("aria-controls", panelId);
    const arrow = document.createElement("span");
    arrow.className = "texyla-toolbar__submenu-arrow";
    arrow.setAttribute("aria-hidden", "true");
    arrow.textContent = "\u25BE";
    trigger.appendChild(arrow);
    const panel = document.createElement("div");
    panel.className = "texyla-toolbar__menu-panel";
    panel.id = panelId;
    panel.setAttribute("role", "menu");
    panel.hidden = true;
    let documentClick = null;
    let closeTimer = null;
    const clearCloseTimer = () => {
      if (closeTimer !== null) {
        clearTimeout(closeTimer);
        closeTimer = null;
      }
    };
    const close = () => {
      clearCloseTimer();
      if (panel.hidden) {
        return;
      }
      panel.hidden = true;
      trigger.setAttribute("aria-expanded", "false");
      registry.remove(close);
      if (documentClick !== null) {
        document.removeEventListener("click", documentClick);
        documentClick = null;
      }
    };
    const open = (focusFirst) => {
      if (trigger.disabled) {
        return;
      }
      clearCloseTimer();
      registry.closeAll(close);
      if (!panel.hidden) {
        if (focusFirst) {
          panel.querySelector(".texyla-toolbar__menu-item")?.focus();
        }
        return;
      }
      panel.hidden = false;
      trigger.setAttribute("aria-expanded", "true");
      registry.add(close);
      documentClick = (event) => {
        if (!wrapper.contains(event.target)) {
          close();
        }
      };
      document.addEventListener("click", documentClick);
      if (focusFirst) {
        panel.querySelector(".texyla-toolbar__menu-item")?.focus();
      }
    };
    const scheduleClose = () => {
      clearCloseTimer();
      closeTimer = setTimeout(close, 250);
    };
    for (const item of items) {
      panel.appendChild(buildMenuItem(item, context, close));
    }
    trigger.addEventListener("click", (event) => {
      event.preventDefault();
      event.stopPropagation();
      if (panel.hidden) {
        open(false);
      } else {
        close();
      }
    });
    trigger.addEventListener("keydown", (event) => {
      if (event.key === "ArrowDown" || event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        open(true);
      } else if (event.key === "Escape") {
        event.preventDefault();
        close();
      }
    });
    wrapper.addEventListener("mouseenter", () => {
      if (panel.hidden) {
        open(false);
      } else {
        clearCloseTimer();
      }
    });
    wrapper.addEventListener("mouseleave", () => {
      scheduleClose();
    });
    wrapper.addEventListener("focusout", (event) => {
      const next = event.relatedTarget;
      if (next === null || !wrapper.contains(next)) {
        scheduleClose();
      }
    });
    panel.addEventListener("keydown", (event) => {
      const itemsInPanel = [
        ...panel.querySelectorAll(".texyla-toolbar__menu-item")
      ];
      const current = document.activeElement;
      const index = itemsInPanel.indexOf(current);
      switch (event.key) {
        case "Escape":
          event.preventDefault();
          close();
          trigger.focus();
          break;
        case "ArrowDown":
          event.preventDefault();
          itemsInPanel[(index + 1) % itemsInPanel.length]?.focus();
          break;
        case "ArrowUp":
          event.preventDefault();
          itemsInPanel[index < 0 ? itemsInPanel.length - 1 : (index - 1 + itemsInPanel.length) % itemsInPanel.length]?.focus();
          break;
        case "Home":
          event.preventDefault();
          itemsInPanel[0]?.focus();
          break;
        case "End":
          event.preventDefault();
          itemsInPanel[itemsInPanel.length - 1]?.focus();
          break;
        case "Tab":
          close();
          break;
      }
    });
    wrapper.appendChild(trigger);
    wrapper.appendChild(panel);
    return wrapper;
  }
  function buildMenuItem(button, context, close) {
    const item = document.createElement("button");
    item.type = "button";
    item.className = "texyla-toolbar__menu-item";
    item.dataset.buttonId = button.id;
    item.setAttribute("role", "menuitem");
    item.tabIndex = -1;
    const label = context.translations[button.labelKey] ?? button.id;
    const title = context.translations[button.titleKey] ?? label;
    item.title = title;
    item.setAttribute("aria-label", title);
    const hasIcon = typeof button.icon === "string" && button.icon !== "";
    const glyph = firstGlyph(button);
    if (hasIcon) {
      const img = document.createElement("img");
      img.src = context.iconUrl(button.icon);
      img.alt = "";
      img.className = "texyla-toolbar__icon texyla-toolbar__menu-icon";
      img.addEventListener("error", () => {
        item.dataset.noIcon = "1";
      });
      item.appendChild(img);
    }
    if (glyph !== null) {
      const span = document.createElement("span");
      span.className = "texyla-toolbar__glyph texyla-toolbar__menu-glyph";
      span.setAttribute("aria-hidden", "true");
      span.textContent = glyph;
      item.appendChild(span);
    }
    if (!hasIcon) {
      item.dataset.noIcon = "1";
    }
    const text = document.createElement("span");
    text.className = "texyla-toolbar__menu-label";
    text.textContent = label;
    item.appendChild(text);
    item.addEventListener("click", (event) => {
      event.preventDefault();
      event.stopPropagation();
      close();
      try {
        executeAction({ ...context, button });
      } catch (err) {
        context.onError(
          "ACTION_ERROR",
          err instanceof Error ? err.message : String(err)
        );
      }
    });
    return item;
  }
  function replaceLevel(template, level) {
    return template.replace(/\{level\}/g, String(level));
  }
  function firstGlyph(button) {
    return typeof button.glyph === "string" && button.glyph !== "" ? button.glyph : null;
  }
  function buildButton(button, context) {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "texyla-toolbar__btn";
    btn.dataset.buttonId = button.id;
    const headingLevel = button.headingSlot === void 0 ? null : context.headingTop + button.headingSlot - 1;
    const label = headingLevel === null ? context.translations[button.labelKey] ?? button.id : replaceLevel(
      context.translations["button.headingLevel"] ?? "Heading H{level}",
      headingLevel
    );
    const title = headingLevel === null ? context.translations[button.titleKey] ?? label : replaceLevel(
      context.translations["button.headingLevel.title"] ?? "Heading H{level} (underlined)",
      headingLevel
    );
    btn.title = title;
    btn.setAttribute("aria-label", title);
    const icon = headingLevel === null ? button.icon : `icons-svg/Text heading ${headingLevel}.svg`;
    const hasIcon = typeof icon === "string" && icon !== "";
    const glyph = headingLevel === null ? firstGlyph(button) : `H${headingLevel}`;
    if (hasIcon) {
      const img = document.createElement("img");
      img.src = context.iconUrl(icon);
      img.alt = "";
      img.className = "texyla-toolbar__icon";
      img.addEventListener("error", () => {
        btn.dataset.noIcon = "1";
      });
      btn.appendChild(img);
    } else if (glyph !== null) {
      btn.dataset.noIcon = "1";
    }
    if (glyph !== null) {
      const span = document.createElement("span");
      span.className = "texyla-toolbar__glyph";
      if ([...glyph].length > 1) {
        span.classList.add("texyla-toolbar__glyph--wide");
      }
      span.setAttribute("aria-hidden", "true");
      span.textContent = glyph;
      btn.appendChild(span);
    }
    if (!hasIcon && glyph === null) {
      btn.classList.add("texyla-toolbar__btn--text");
      btn.textContent = label;
    }
    btn.addEventListener("click", (event) => {
      event.preventDefault();
      try {
        executeAction({ ...context, button });
      } catch (err) {
        const message = err instanceof Error ? err.message : String(err);
        context.onError("ACTION_ERROR", message);
      }
    });
    return btn;
  }

  // Texyla/Js/dialog.ts
  var dialogCounter = 0;
  var DialogManager = class {
    constructor(container) {
      this.container = container;
      this.current = null;
    }
    isOpen() {
      return this.current !== null;
    }
    /**
     * Opens a dialog and returns the filled-in values, or null on cancellation.
     * An already open dialog is always closed first.
     */
    open(request) {
      this.close();
      return new Promise((resolve) => {
        const built = this.build(request, resolve);
        this.current = { element: built.overlay, finish: built.finish };
        this.container.appendChild(built.overlay);
        built.focus();
      });
    }
    /** Closes the open dialog without a result. */
    close() {
      this.current?.finish(null);
    }
    /**
     * Opens a dialog with prepared content and a single close button.
     */
    openContent(request) {
      this.close();
      return new Promise((resolve) => {
        const titleId = `texyla-dialog-title-${++dialogCounter}`;
        const previousFocus = document.activeElement;
        const restoreFocus = previousFocus !== null && "focus" in previousFocus ? previousFocus : null;
        const overlay = document.createElement("div");
        overlay.className = "texyla-dialog-overlay";
        const dialog = document.createElement("div");
        dialog.className = "texyla-dialog";
        dialog.setAttribute("role", "dialog");
        dialog.setAttribute("aria-modal", "true");
        dialog.setAttribute("aria-labelledby", titleId);
        const title = document.createElement("h2");
        title.className = "texyla-dialog__title";
        title.id = titleId;
        title.textContent = request.title;
        const body = document.createElement("div");
        body.className = "texyla-dialog__content";
        body.appendChild(request.content);
        const footer = document.createElement("div");
        footer.className = "texyla-dialog__footer";
        const closeButton = document.createElement("button");
        closeButton.type = "button";
        closeButton.className = "texyla-dialog__button texyla-dialog__button--submit";
        closeButton.textContent = request.closeLabel;
        footer.appendChild(closeButton);
        dialog.appendChild(title);
        dialog.appendChild(body);
        dialog.appendChild(footer);
        overlay.appendChild(dialog);
        let detachKeys = () => {
        };
        let finished = false;
        const finish = () => {
          if (finished) {
            return;
          }
          finished = true;
          detachKeys();
          overlay.remove();
          if (this.current?.element === overlay) {
            this.current = null;
          }
          if (restoreFocus !== null && restoreFocus.isConnected) {
            restoreFocus.focus();
          }
          resolve();
        };
        closeButton.addEventListener("click", () => finish());
        overlay.addEventListener("click", (event) => {
          if (event.target === overlay) {
            finish();
          }
        });
        detachKeys = this.attachDialogKeys(dialog, finish);
        this.current = { element: overlay, finish: () => finish() };
        this.container.appendChild(overlay);
        closeButton.focus();
      });
    }
    build(request, resolve) {
      const dialogCounterId = `texyla-dialog-title-${++dialogCounter}`;
      const previousFocus = document.activeElement;
      const restoreFocus = previousFocus !== null && "focus" in previousFocus ? previousFocus : null;
      const controls = /* @__PURE__ */ new Map();
      const overlay = document.createElement("div");
      overlay.className = "texyla-dialog-overlay";
      const dialog = document.createElement("div");
      dialog.className = "texyla-dialog";
      dialog.setAttribute("role", "dialog");
      dialog.setAttribute("aria-modal", "true");
      dialog.setAttribute("aria-labelledby", dialogCounterId);
      const title = document.createElement("h2");
      title.className = "texyla-dialog__title";
      title.id = dialogCounterId;
      title.textContent = request.title;
      dialog.appendChild(title);
      const form = document.createElement("form");
      form.className = "texyla-dialog__form";
      form.setAttribute("novalidate", "novalidate");
      for (const field of request.fields) {
        form.appendChild(this.buildField(field, request, controls));
      }
      const error = document.createElement("p");
      error.className = "texyla-dialog__error";
      error.setAttribute("role", "alert");
      error.hidden = true;
      form.appendChild(error);
      const footer = document.createElement("div");
      footer.className = "texyla-dialog__footer";
      const cancel = document.createElement("button");
      cancel.type = "button";
      cancel.className = "texyla-dialog__button texyla-dialog__button--cancel";
      cancel.textContent = request.labels.cancel;
      cancel.addEventListener("click", () => finish(null));
      const submit = document.createElement("button");
      submit.type = "submit";
      submit.className = "texyla-dialog__button texyla-dialog__button--submit";
      submit.textContent = request.labels.submit;
      footer.appendChild(cancel);
      footer.appendChild(submit);
      form.appendChild(footer);
      dialog.appendChild(form);
      overlay.appendChild(dialog);
      let detachKeys = () => {
      };
      let finished = false;
      const finish = (result) => {
        if (finished) {
          return;
        }
        finished = true;
        detachKeys();
        overlay.remove();
        if (this.current?.element === overlay) {
          this.current = null;
        }
        if (restoreFocus !== null && restoreFocus.isConnected) {
          restoreFocus.focus();
        }
        resolve(result);
      };
      form.addEventListener("submit", (event) => {
        event.preventDefault();
        const values = this.collect(request.fields, controls);
        const invalid = this.validate(request.fields, controls, request.labels);
        if (invalid) {
          error.textContent = invalid.message;
          error.hidden = false;
          invalid.control.focus();
          return;
        }
        finish(values);
      });
      overlay.addEventListener("click", (event) => {
        if (event.target === overlay) {
          finish(null);
        }
      });
      detachKeys = this.attachDialogKeys(dialog, () => finish(null));
      return {
        overlay,
        finish,
        focus: () => {
          const first = controls.values().next();
          if (!first.done) {
            first.value.focus();
          }
        }
      };
    }
    /**
     * Modal dialog keys: Escape closes and Tab cycles only inside the
     * dialog (focus trap), as aria-modal promises. The listener is on the
     * document so that it works even if focus escapes outside meanwhile.
     * Returns a function to detach the listener on close.
     */
    attachDialogKeys(dialog, escape) {
      const onKeydown = (event) => {
        if (event.key === "Escape") {
          event.preventDefault();
          escape();
          return;
        }
        if (event.key !== "Tab") {
          return;
        }
        const focusable = Array.from(
          dialog.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
          )
        ).filter((element) => element.tabIndex >= 0 && !element.hidden);
        if (focusable.length === 0) {
          event.preventDefault();
          return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;
        if (event.shiftKey && (active === first || !dialog.contains(active))) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && (active === last || !dialog.contains(active))) {
          event.preventDefault();
          first.focus();
        }
      };
      document.addEventListener("keydown", onKeydown, true);
      return () => document.removeEventListener("keydown", onKeydown, true);
    }
    buildField(field, request, controls) {
      const wrapper = document.createElement("div");
      wrapper.className = field.type === "checkbox" ? "texyla-dialog__field texyla-dialog__field--checkbox" : "texyla-dialog__field";
      const controlId = `texyla-dialog-field-${dialogCounter}-${field.name}`;
      const labelText = request.translate(`dialog.${field.name}`) ?? request.translate(`dialog.field.${field.name}`) ?? field.name;
      const label = document.createElement("label");
      label.className = "texyla-dialog__label";
      label.htmlFor = controlId;
      label.textContent = labelText;
      let control;
      switch (field.type) {
        case "textarea": {
          const textarea = document.createElement("textarea");
          textarea.rows = 4;
          control = textarea;
          break;
        }
        case "select": {
          const select = document.createElement("select");
          for (const option of field.options ?? []) {
            const element = document.createElement("option");
            element.value = option.value;
            element.textContent = request.translate(option.labelKey) ?? option.value;
            select.appendChild(element);
          }
          control = select;
          break;
        }
        case "checkbox": {
          const input = document.createElement("input");
          input.type = "checkbox";
          control = input;
          break;
        }
        case "number": {
          const input = document.createElement("input");
          input.type = "number";
          if (field.min !== void 0) {
            input.min = String(field.min);
          }
          if (field.max !== void 0) {
            input.max = String(field.max);
          }
          control = input;
          break;
        }
        case "url": {
          const input = document.createElement("input");
          input.type = "url";
          control = input;
          break;
        }
        default: {
          const input = document.createElement("input");
          input.type = "text";
          control = input;
          break;
        }
      }
      control.id = controlId;
      control.className = "texyla-dialog__input";
      if (field.required === true && field.type !== "checkbox") {
        control.setAttribute("aria-required", "true");
      }
      const initial = request.initial?.[field.name];
      const fallback = field.type === "select" ? field.options?.[0]?.value ?? "" : field.type === "number" ? "3" : field.type === "checkbox" ? "1" : "";
      const value = initial ?? fallback;
      if (field.type === "checkbox") {
        control.checked = value === "1";
        wrapper.appendChild(control);
        wrapper.appendChild(label);
      } else {
        control.value = value;
        wrapper.appendChild(label);
        wrapper.appendChild(control);
      }
      controls.set(field.name, control);
      return wrapper;
    }
    collect(fields, controls) {
      const values = {};
      for (const field of fields) {
        const control = controls.get(field.name);
        if (control === void 0) {
          continue;
        }
        if (field.type === "checkbox") {
          values[field.name] = control.checked ? "1" : "";
        } else if (field.singleWord === true) {
          values[field.name] = control.value.trim();
        } else {
          values[field.name] = control.value;
        }
      }
      return values;
    }
    /** Returns the first invalid control with its error message, or null. */
    validate(fields, controls, labels) {
      for (const field of fields) {
        const control = controls.get(field.name);
        if (control === void 0) {
          continue;
        }
        control.removeAttribute("aria-invalid");
        if (field.required === true && field.type !== "checkbox" && control.value.trim() === "") {
          control.setAttribute("aria-invalid", "true");
          return { control, message: labels.required };
        }
        if (field.singleWord === true && /\s/.test(control.value.trim())) {
          control.setAttribute("aria-invalid", "true");
          return { control, message: labels.singleWord };
        }
        if (field.type === "number" && control.value.trim() !== "") {
          const value = Number(control.value);
          if (Number.isNaN(value) || field.min !== void 0 && value < field.min || field.max !== void 0 && value > field.max) {
            control.setAttribute("aria-invalid", "true");
            return { control, message: labels.required };
          }
        }
      }
      return null;
    }
  };

  // Texyla/Js/about.ts
  function buildAboutContent(options) {
    const root = document.createElement("div");
    root.className = "texyla-about";
    const head = document.createElement("div");
    head.className = "texyla-about__head";
    const logo = document.createElement("img");
    logo.className = "texyla-about__logo";
    logo.src = options.logoUrl;
    logo.alt = "";
    head.appendChild(logo);
    const titles = document.createElement("div");
    const name = document.createElement("strong");
    name.className = "texyla-about__name";
    name.textContent = "Texyla";
    const version = document.createElement("span");
    version.className = "texyla-about__version";
    version.textContent = `${options.strings.version} ${options.version}`;
    titles.appendChild(name);
    titles.appendChild(version);
    head.appendChild(titles);
    root.appendChild(head);
    const tagline = document.createElement("p");
    tagline.className = "texyla-about__tagline";
    tagline.textContent = options.strings.tagline;
    root.appendChild(tagline);
    if (options.docs.length > 0) {
      const heading = document.createElement("h3");
      heading.className = "texyla-about__heading";
      heading.textContent = options.strings.docs;
      root.appendChild(heading);
      const list = document.createElement("ul");
      list.className = "texyla-about__links";
      for (const doc of options.docs) {
        const item = document.createElement("li");
        const link = document.createElement("a");
        link.href = doc.href;
        link.target = "_blank";
        link.rel = "noopener";
        link.textContent = doc.label;
        item.appendChild(link);
        list.appendChild(item);
      }
      root.appendChild(list);
    }
    const website = document.createElement("p");
    website.className = "texyla-about__website";
    const websiteLink = document.createElement("a");
    websiteLink.href = options.website;
    websiteLink.target = "_blank";
    websiteLink.rel = "noopener";
    websiteLink.textContent = options.website;
    website.textContent = `${options.strings.website}: `;
    website.appendChild(websiteLink);
    root.appendChild(website);
    return root;
  }

  // Texyla/Js/notices.ts
  function buildErrorsContent(errors, strings, help) {
    const root = document.createElement("div");
    root.className = "texyla-errors";
    if (errors.length === 0) {
      const empty = document.createElement("p");
      empty.className = "texyla-errors__empty";
      empty.textContent = strings.empty;
      root.appendChild(empty);
      return root;
    }
    const list = document.createElement("ul");
    list.className = "texyla-errors__list";
    for (const error of errors) {
      const item = document.createElement("li");
      item.className = `texyla-errors__item texyla-errors__item--${error.severity}`;
      const head = document.createElement("div");
      head.className = "texyla-errors__head";
      const severity = document.createElement("span");
      severity.className = "texyla-errors__severity";
      severity.textContent = error.severity === "error" ? strings.error : strings.warning;
      const code = document.createElement("code");
      code.className = "texyla-errors__code";
      code.textContent = error.code;
      head.appendChild(severity);
      head.appendChild(code);
      const message = document.createElement("p");
      message.className = "texyla-errors__message";
      message.textContent = error.message;
      item.appendChild(head);
      item.appendChild(message);
      list.appendChild(item);
    }
    root.appendChild(list);
    if (help !== void 0) {
      const paragraph = document.createElement("p");
      paragraph.className = "texyla-errors__help";
      const link = document.createElement("a");
      link.href = help.href;
      link.target = "_blank";
      link.rel = "noopener";
      link.textContent = help.label;
      paragraph.appendChild(link);
      root.appendChild(paragraph);
    }
    return root;
  }

  // Texyla/Js/version.ts
  var VERSION = "1.0.1";

  // Texyla/Js/preview.ts
  var PreviewView = class {
    constructor(strings) {
      this.visible = false;
      this.busy = false;
      this.strings = strings;
      this.button = document.createElement("button");
      this.button.type = "button";
      this.button.className = "texyla-preview-btn";
      this.button.textContent = strings.show;
      this.panel = document.createElement("div");
      this.panel.className = "texyla-preview";
      this.panel.hidden = true;
    }
    isVisible() {
      return this.visible;
    }
    setVisible(visible) {
      this.visible = visible;
      this.panel.hidden = !visible;
      this.updateButton();
    }
    /**
     * Shows the loading state. The button stays active so the user
     * can return to the editor at any time, even if the endpoint does not respond.
     */
    setLoading() {
      this.clear();
      this.panel.appendChild(this.paragraph(this.strings.loading, "texyla-empty"));
      this.busy = true;
      this.updateButton();
    }
    /**
     * Renders the preview HTML.
     *
     * The HTML was returned by the PHP endpoint according to the configuration the client sent;
     * the client can modify it, so the endpoint is not a security filter
     * and rendering via innerHTML is not a security boundary. This is a preview
     * of one's own text (self-XSS); the host application is responsible for
     * safe display to other users.
     */
    render(html) {
      this.clear();
      if (html.trim() === "") {
        this.panel.appendChild(this.paragraph(this.strings.empty, "texyla-empty"));
      } else {
        const rendered = document.createElement("div");
        rendered.className = "texyla-preview-rendered";
        rendered.innerHTML = html;
        this.panel.appendChild(rendered);
        this.panel.appendChild(this.sourceDetails(html));
      }
      this.busy = false;
      this.updateButton();
    }
    /** Expandable view of the preview source HTML. */
    sourceDetails(html) {
      const details = document.createElement("details");
      details.className = "texyla-preview-source-details";
      const summary = document.createElement("summary");
      summary.className = "texyla-preview-source-label";
      summary.textContent = this.strings.source;
      const pre = document.createElement("pre");
      pre.className = "texyla-preview-source";
      pre.textContent = html;
      details.appendChild(summary);
      details.appendChild(pre);
      return details;
    }
    /** Shows a preview error. The textarea content remains untouched. */
    setError(title, message) {
      this.clear();
      const error = document.createElement("div");
      error.className = "texyla-error";
      const heading = document.createElement("p");
      heading.textContent = title;
      const detail = document.createElement("small");
      detail.textContent = message;
      error.appendChild(heading);
      error.appendChild(detail);
      this.panel.appendChild(error);
      this.busy = false;
      this.updateButton();
    }
    /** Cancels the loading state without changing the panel content (return to the editor). */
    cancelLoading() {
      this.busy = false;
      this.updateButton();
    }
    /** Removes the panel content. */
    clear() {
      this.panel.replaceChildren();
    }
    paragraph(text, className) {
      const element = document.createElement("p");
      element.className = className;
      element.textContent = text;
      return element;
    }
    updateButton() {
      this.button.disabled = false;
      this.button.textContent = this.visible ? this.strings.hide : this.strings.show;
      this.button.setAttribute("aria-busy", this.busy ? "true" : "false");
    }
  };

  // Texyla/Js/instance.ts
  var DOCS_BASE = {
    cs: "https://texyla.krteczek.cz/dokumentace/",
    en: "https://texyla.krteczek.cz/en/docs/"
  };
  var SERVER_CAP_DOCS = {
    cs: `${DOCS_BASE.cs}security.html#serverovy-strop`,
    en: `${DOCS_BASE.en}security.html#server-ceiling`
  };
  function messageParams(message) {
    return message.syntax === void 0 ? { ...message.params } : { syntax: message.syntax, ...message.params };
  }
  var Instance = class {
    constructor(textarea, config, options, onDestroyed, onInitFailed) {
      this.errors = [];
      /**
       * Counter of language requests. Every new request (and destroy) bumps
       * it, so a pack that arrives late for a superseded request is dropped.
       */
      this.languageRequestCounter = 0;
      this.abortController = null;
      this.requestCounter = 0;
      /** The created wrapper (contains the toolbar, textarea and preview). */
      this.wrapper = null;
      /** The created toolbar. */
      this.toolbar = null;
      /** The created preview. */
      this.preview = null;
      /** This instance's dialog manager. */
      this.dialogs = null;
      /** Closing of the open toolbar menus (on destroy). */
      this.closeMenus = null;
      /** The errors button and its badge. */
      this.errorsButton = null;
      this.errorsBadge = null;
      /** Did Texyla add the data-texyla marker to the textarea? (for cleanup) */
      this.addedTexylaMarker = false;
      /** Is the preview shown? The textarea is hidden because of it. */
      this.previewVisible = false;
      /** Byte counter under the textarea (only when maxBytes is set). */
      this.byteCounter = null;
      this.onTextareaInput = () => {
        this.updateByteCounter();
      };
      this.textarea = textarea;
      this.config = config;
      this.options = options;
      this.lifecycle = new Lifecycle();
      this.onDestroyed = onDestroyed;
      this.onInitFailed = onInitFailed;
      this.endpoint = textarea.getAttribute("data-endpoint");
      this.theme = normalizeThemeName(textarea.getAttribute("data-theme"));
      this.assetsBase = normalizeAssetsBase(
        textarea.getAttribute("data-assets-base")
      );
      this.assetsVersion = textarea.getAttribute("data-assets-version");
      this.initialLanguage = resolveLanguage(textarea.getAttribute("data-lang"));
      this.language = isLanguageReady(this.initialLanguage) ? this.initialLanguage : DEFAULT_LANGUAGE;
      const languageList = parseLanguageList(
        textarea.getAttribute("data-lang-list")
      );
      this.hasLanguageListAttribute = languageList !== null;
      this.languageList = languageList ?? [...BAKED_LANGUAGES];
      this.includeInLanguageList(this.initialLanguage);
      this.languageSwitch = textarea.hasAttribute("data-lang-switch");
      this.maxBytes = parseMaxBytes(
        textarea.getAttribute("data-texyla-max-bytes")
      );
      this.originalHidden = textarea.hidden;
    }
    init() {
      this.lifecycle.transitionTo("initializing");
      try {
        for (const warning of this.config.warnings) {
          this.addError(
            warning.code,
            warning.message,
            "warning",
            "config",
            warning.syntax,
            warning.params
          );
        }
        getToolbarMap(this.config.toolbar);
        if (!this.hasEndpoint()) {
          this.addError(
            "MISSING_ENDPOINT",
            "The data-endpoint attribute is missing. The preview will not work.",
            "warning",
            "instance"
          );
        }
      } catch (err) {
        this.cleanupAfterFailedInit();
        this.lifecycle.transitionTo("failed");
        throw err;
      }
      this.loadLanguageIndexInBackground();
      if (isLanguageReady(this.initialLanguage)) {
        this.language = this.initialLanguage;
        this.finishInit();
        return;
      }
      const requestId = ++this.languageRequestCounter;
      const requested = this.initialLanguage;
      void loadLanguagePack(requested, this.assetsBase, this.assetsVersion).then(
        (pack) => {
          if (requestId !== this.languageRequestCounter || !this.lifecycle.is("initializing")) {
            return;
          }
          this.language = pack === null ? DEFAULT_LANGUAGE : requested;
          this.finishInitInBackground();
        }
      );
    }
    /** Builds the DOM and marks the instance ready (synchronous init). */
    finishInit() {
      try {
        this.buildDom();
        this.lifecycle.transitionTo("ready");
      } catch (err) {
        this.cleanupAfterFailedInit();
        this.lifecycle.transitionTo("failed");
        throw err;
      }
    }
    /**
     * The same after an asynchronous language load. There is no caller left
     * to throw to, so a build failure is logged and the instance fails.
     */
    finishInitInBackground() {
      try {
        this.finishInit();
      } catch (err) {
        console.error("Texyla: initialization failed:", err);
        this.onInitFailed?.(this, err);
      }
    }
    /**
     * Without `data-lang-list`, the switch button's list comes from
     * `lang/index.json`. It is fetched in the background and only updates
     * the list for the next switch — the DOM is not rebuilt for it.
     * The host's attribute always wins and no index is fetched then.
     */
    loadLanguageIndexInBackground() {
      if (!this.languageSwitch || this.hasLanguageListAttribute) {
        return;
      }
      void loadLanguageIndex(this.assetsBase, this.assetsVersion).then(
        (languages) => {
          if (languages === null || this.lifecycle.is("destroying") || this.lifecycle.is("destroyed")) {
            return;
          }
          this.languageList = languages;
          this.includeInLanguageList(this.language);
          this.includeInLanguageList(this.initialLanguage);
        }
      );
    }
    /** Appends a language to the switch list when it is not there yet. */
    includeInLanguageList(code) {
      if (!this.languageList.includes(code)) {
        this.languageList.push(code);
      }
    }
    destroy() {
      if (this.lifecycle.is("destroyed") || this.lifecycle.is("destroying")) {
        return;
      }
      this.languageRequestCounter++;
      this.lifecycle.transitionTo("destroying");
      let cleanupError = void 0;
      try {
        this.abortController?.abort();
        this.abortController = null;
        this.destroyDom();
      } catch (err) {
        cleanupError = err;
      }
      this.lifecycle.transitionTo("destroyed");
      this.onDestroyed?.(this);
      if (cleanupError !== void 0) {
        throw cleanupError;
      }
    }
    cleanupAfterFailedInit() {
      this.abortController?.abort();
      this.abortController = null;
      this.destroyDom();
    }
    // ── DOM ──────────────────────────────────────────────────────
    buildDom() {
      const wrapper = document.createElement("div");
      wrapper.className = wrapperClassName(this.theme);
      const parent = this.textarea.parentNode;
      if (parent === null) {
        throw new Error(
          "Texyla: textarea nem\xE1 rodi\u010Dovsk\xFD element, nelze vytvo\u0159it editor."
        );
      }
      parent.insertBefore(wrapper, this.textarea);
      this.wrapper = wrapper;
      wrapper.appendChild(this.textarea);
      this.ensureTexylaMarker();
      const dialogs = new DialogManager(wrapper);
      this.dialogs = dialogs;
      const built = buildToolbar(
        wrapper,
        this.config,
        this.textarea,
        (icon) => iconUrl(this.assetsBase, this.theme, icon, this.assetsVersion),
        dialogs,
        (code, message) => {
          this.addError(code, message, "error", "instance");
        },
        this.language
      );
      wrapper.insertBefore(built.element, this.textarea);
      this.toolbar = built.element;
      this.closeMenus = built.closeMenus;
      this.buildSystemButtons(built.system, dialogs);
      if (this.maxBytes !== null) {
        const counter = document.createElement("div");
        counter.className = "texyla-byte-counter";
        wrapper.appendChild(counter);
        this.byteCounter = counter;
        this.textarea.addEventListener("input", this.onTextareaInput);
        this.updateByteCounter();
      }
      const preview = new PreviewView(this.previewStrings());
      preview.button.addEventListener("click", () => {
        this.togglePreview();
      });
      wrapper.appendChild(preview.button);
      wrapper.appendChild(preview.panel);
      this.preview = preview;
      ensureThemeStylesheet(this.assetsBase, this.theme, this.assetsVersion);
    }
    destroyDom() {
      if (this.addedTexylaMarker) {
        this.textarea.removeAttribute("data-texyla");
        this.addedTexylaMarker = false;
      }
      if (this.previewVisible) {
        this.textarea.hidden = this.originalHidden;
        this.previewVisible = false;
      }
      this.preview = null;
      this.textarea.removeEventListener("input", this.onTextareaInput);
      this.byteCounter = null;
      this.closeMenus?.();
      this.closeMenus = null;
      this.errorsButton = null;
      this.errorsBadge = null;
      this.dialogs?.close();
      this.dialogs = null;
      if (this.toolbar !== null) {
        this.toolbar.remove();
        this.toolbar = null;
      }
      if (this.wrapper !== null) {
        const wrapper = this.wrapper;
        if (wrapper.contains(this.textarea)) {
          if (wrapper.parentNode !== null) {
            wrapper.parentNode.insertBefore(this.textarea, wrapper);
          } else {
            wrapper.removeChild(this.textarea);
          }
        }
        wrapper.remove();
        this.wrapper = null;
      }
    }
    /**
     * Theme CSS targets `textarea[data-texyla]`. PHP sends the attribute,
     * but the instance must have it even with manual initialization.
     */
    ensureTexylaMarker() {
      if (this.textarea.hasAttribute("data-texyla")) {
        return;
      }
      this.textarea.setAttribute("data-texyla", "1");
      this.addedTexylaMarker = true;
    }
    // ── Public instance API ───────────────────────────────────────
    getValue() {
      return this.textarea.value;
    }
    setValue(text) {
      this.textarea.value = text;
      this.updateByteCounter();
    }
    focus() {
      this.textarea.focus();
    }
    /**
     * Creates a new preview. It does not change whether the preview is shown –
     * that is what the preview button does. A programmatic content change thus
     * does not manifest as a mode switch.
     */
    refreshPreview() {
      this.loadPreview();
    }
    getElement() {
      return this.textarea;
    }
    getLanguage() {
      return this.language;
    }
    /**
     * Switches the interface language. An invalid code is ignored. A baked
     * or already loaded language rebuilds the toolbar, dialogs and preview
     * at once; an external one is fetched first and the rebuild happens
     * when its pack arrives — a superseded request's late answer is
     * dropped, and a failed load keeps the current language. The textarea
     * content remains unchanged. `getLanguage()` reports the language the
     * editor actually speaks, so it changes only with the rebuild.
     */
    setLanguage(language) {
      const requested = normalizeLanguageCode(language);
      if (requested === null) {
        return;
      }
      if (this.lifecycle.is("destroying") || this.lifecycle.is("destroyed") || this.lifecycle.is("failed")) {
        return;
      }
      const requestId = ++this.languageRequestCounter;
      if (this.lifecycle.is("created")) {
        this.initialLanguage = requested;
        this.language = isLanguageReady(requested) ? requested : DEFAULT_LANGUAGE;
        this.includeInLanguageList(requested);
        return;
      }
      if (isLanguageReady(requested)) {
        if (this.lifecycle.is("ready") && requested === this.language) {
          return;
        }
        this.language = requested;
        this.includeInLanguageList(requested);
        if (this.lifecycle.is("initializing")) {
          try {
            this.finishInit();
          } catch (err) {
            this.onInitFailed?.(this, err);
            throw err;
          }
        } else if (this.lifecycle.is("ready")) {
          this.rebuildDom();
        }
        return;
      }
      const initializing = this.lifecycle.is("initializing");
      void loadLanguagePack(requested, this.assetsBase, this.assetsVersion).then(
        (pack) => {
          if (requestId !== this.languageRequestCounter) {
            return;
          }
          if (initializing) {
            if (!this.lifecycle.is("initializing")) {
              return;
            }
            this.language = pack === null ? DEFAULT_LANGUAGE : requested;
            this.includeInLanguageList(this.language);
            this.finishInitInBackground();
            return;
          }
          if (pack === null || !this.lifecycle.is("ready")) {
            return;
          }
          this.language = requested;
          this.includeInLanguageList(requested);
          try {
            this.rebuildDom();
          } catch (err) {
            console.error("Texyla: switching the language failed:", err);
          }
        }
      );
    }
    /** Rebuilds the DOM in the current language, dropping the preview. */
    rebuildDom() {
      this.abortController?.abort();
      this.abortController = null;
      this.requestCounter++;
      try {
        this.destroyDom();
        this.buildDom();
      } catch (err) {
        this.cleanupAfterFailedInit();
        this.lifecycle.transitionTo("failed");
        throw err;
      }
    }
    /** The next language in this instance's list (for the switch button). */
    nextLanguage() {
      const languages = this.languageList;
      const index = languages.indexOf(this.language);
      return languages[(index + 1) % languages.length] ?? this.language;
    }
    // ── Preview ───────────────────────────────────────────────────
    togglePreview() {
      const preview = this.preview;
      if (preview === null) {
        return;
      }
      if (preview.isVisible()) {
        this.abortController?.abort();
        preview.cancelLoading();
        this.setPreviewVisible(false);
        return;
      }
      if (this.hasEndpoint()) {
        this.setPreviewVisible(true);
      } else {
        preview.setVisible(true);
      }
      this.loadPreview();
    }
    setPreviewVisible(visible) {
      const preview = this.preview;
      if (preview === null) {
        return;
      }
      this.previewVisible = visible;
      preview.setVisible(visible);
      this.textarea.hidden = visible ? true : this.originalHidden;
      if (this.byteCounter !== null) {
        this.byteCounter.hidden = visible;
      }
      if (this.toolbar !== null) {
        this.toolbar.hidden = visible;
      }
    }
    loadPreview() {
      const preview = this.preview;
      if (preview === null) {
        return;
      }
      const strings = this.previewStrings();
      const endpoint = this.endpoint;
      if (endpoint === null || endpoint === "") {
        preview.setError(strings.errorTitle, strings.missingEndpoint);
        this.addError(
          "MISSING_ENDPOINT",
          "The data-endpoint attribute is missing. The preview cannot be updated.",
          "error",
          "instance"
        );
        return;
      }
      this.abortController?.abort();
      this.abortController = new AbortController();
      const requestId = ++this.requestCounter;
      const signal = this.abortController.signal;
      preview.setLoading();
      requestPreview(
        endpoint,
        {
          text: this.textarea.value,
          texyConfig: {
            allowedSyntax: this.config.allowedSyntax,
            config: this.config.config,
            htmlPolicy: this.config.htmlPolicy,
            urlPolicy: this.config.urlPolicy,
            htmlOutput: this.config.htmlOutput
          }
        },
        signal
      ).then((data) => {
        if (!this.isCurrentRequest(requestId)) {
          return;
        }
        for (const err of data.messages.error) {
          this.addError(
            err.code,
            err.message,
            "error",
            "endpoint",
            err.syntax,
            err.params
          );
        }
        for (const w of data.messages.warning) {
          this.addError(
            w.code,
            w.message,
            "warning",
            "texy",
            w.syntax,
            w.params
          );
        }
        if (!data.success) {
          const first = data.messages.error[0];
          preview.setError(
            strings.errorTitle,
            first === void 0 ? strings.unknownError : localizeMessage(
              this.language,
              first.code,
              first.message,
              messageParams(first)
            )
          );
          return;
        }
        preview.render(data.html ?? "");
      }).catch((err) => {
        if (!this.isCurrentRequest(requestId)) {
          return;
        }
        if (err instanceof DOMException && err.name === "AbortError") {
          return;
        }
        if (err instanceof EndpointClientError) {
          const source = err.code === "ENDPOINT_HTTP_ERROR" || err.code === "ENDPOINT_INVALID_JSON" || err.code === "ENDPOINT_INVALID_CONTRACT" || err.code === "ENDPOINT_NETWORK_ERROR" || err.code === "ENDPOINT_TIMEOUT" ? "endpoint" : "instance";
          this.addError(err.code, err.message, "error", source);
          preview.setError(
            strings.errorTitle,
            localizeMessage(this.language, err.code, err.message)
          );
          return;
        }
        this.addError(
          "UNKNOWN_ERROR",
          "Unknown error while updating the preview.",
          "error",
          "instance"
        );
        preview.setError(strings.errorTitle, strings.unknownError);
      });
    }
    /** Does the request still match the current instance and state? */
    isCurrentRequest(requestId) {
      return requestId === this.requestCounter && !this.lifecycle.is("destroying") && !this.lifecycle.is("destroyed");
    }
    hasEndpoint() {
      return this.endpoint !== null && this.endpoint !== "";
    }
    /**
     * Recalculates the byte counter from the text's actual UTF-8 length
     * (a Czech letter 2 B, CJK 3 B, emoji 4 B) and shows the remaining space.
     * It only displays and warns – it blocks neither typing nor the preview.
     */
    updateByteCounter() {
      const counter = this.byteCounter;
      const maxBytes = this.maxBytes;
      if (counter === null || maxBytes === null) {
        return;
      }
      const used = new TextEncoder().encode(this.textarea.value).length;
      const remaining = maxBytes - used;
      const translations = getTranslations(this.language);
      const format = new Intl.NumberFormat(this.language);
      counter.dataset.used = String(used);
      counter.dataset.remaining = String(remaining);
      counter.classList.toggle("texyla-byte-counter--over", remaining < 0);
      counter.textContent = remaining >= 0 ? (translations["counter.remaining"] ?? "{remaining} B left of {max} B").replace("{remaining}", format.format(remaining)).replace("{max}", format.format(maxBytes)) : (translations["counter.over"] ?? "{over} B over the {max} B limit").replace("{over}", format.format(-remaining)).replace("{max}", format.format(maxBytes));
    }
    previewStrings() {
      const translations = getTranslations(this.language);
      return {
        show: translations["preview.show"] ?? "Preview",
        hide: translations["preview.hide"] ?? "Edit",
        loading: translations["preview.loading"] ?? "Loading\u2026",
        empty: translations["preview.empty"] ?? "No content",
        errorTitle: translations["preview.error"] ?? "Preview error",
        missingEndpoint: translations["preview.missingEndpoint"] ?? "The data-endpoint attribute is missing.",
        unknownError: translations["preview.unknownError"] ?? "Unknown error.",
        source: translations["preview.source"] ?? "Source HTML"
      };
    }
    // ── Toolbar status elements ───────────────────────────────────
    buildSystemButtons(system, dialogs) {
      const translations = getTranslations(this.language);
      const errors = document.createElement("button");
      errors.type = "button";
      errors.className = "texyla-toolbar__btn texyla-toolbar__btn--errors";
      errors.title = translations["errors.title"] ?? "Errors and warnings";
      errors.setAttribute("aria-label", errors.title);
      errors.dataset.action = "errors";
      errors.hidden = true;
      const warningIcon = document.createElement("img");
      warningIcon.src = iconUrl(
        this.assetsBase,
        this.theme,
        "icons-svg/Error.svg",
        this.assetsVersion
      );
      warningIcon.alt = "";
      warningIcon.className = "texyla-toolbar__icon";
      warningIcon.addEventListener("error", () => {
        errors.dataset.noIcon = "1";
      });
      errors.appendChild(warningIcon);
      const glyph = document.createElement("span");
      glyph.className = "texyla-toolbar__glyph";
      glyph.setAttribute("aria-hidden", "true");
      glyph.textContent = "\u26A0";
      errors.appendChild(glyph);
      const badge = document.createElement("span");
      badge.className = "texyla-toolbar__badge";
      badge.hidden = true;
      errors.appendChild(badge);
      errors.addEventListener("click", (event) => {
        event.preventDefault();
        this.showErrors(dialogs);
      });
      const about = document.createElement("button");
      about.type = "button";
      about.className = "texyla-toolbar__btn texyla-toolbar__btn--about";
      about.title = translations["about.title"] ?? "About Texyla";
      about.setAttribute("aria-label", about.title);
      about.dataset.action = "about";
      const logo = document.createElement("img");
      logo.className = "texyla-toolbar__logo";
      logo.src = assetUrl(this.assetsBase, "texyla.png", this.assetsVersion);
      logo.alt = "";
      about.appendChild(logo);
      about.addEventListener("click", (event) => {
        event.preventDefault();
        this.showAbout(dialogs);
      });
      if (this.languageSwitch) {
        const language = document.createElement("button");
        language.type = "button";
        language.className = "texyla-toolbar__btn texyla-toolbar__btn--language";
        language.title = getLanguageName(this.language) ?? translations["language.switch"] ?? "Change language";
        language.setAttribute("aria-label", language.title);
        language.dataset.action = "language";
        const flag = document.createElement("img");
        flag.src = iconUrl(
          this.assetsBase,
          this.theme,
          `flags/${this.language}.svg`,
          this.assetsVersion
        );
        flag.alt = "";
        flag.className = "texyla-toolbar__icon texyla-toolbar__flag";
        flag.addEventListener("error", () => {
          language.dataset.noIcon = "1";
        });
        language.appendChild(flag);
        const code = document.createElement("span");
        code.className = "texyla-toolbar__glyph";
        code.textContent = this.language.toUpperCase();
        language.appendChild(code);
        language.addEventListener("click", (event) => {
          event.preventDefault();
          this.setLanguage(this.nextLanguage());
        });
        system.appendChild(language);
      }
      system.appendChild(errors);
      system.appendChild(about);
      this.errorsButton = errors;
      this.errorsBadge = badge;
      this.refreshErrorsButton();
    }
    refreshErrorsButton() {
      const button = this.errorsButton;
      if (button === null) {
        return;
      }
      const count = this.errors.length;
      const translations = getTranslations(this.language);
      const title = translations["errors.title"] ?? "Errors and warnings";
      button.hidden = count === 0;
      button.title = title;
      button.setAttribute(
        "aria-label",
        count === 0 ? title : `${title} (${count})`
      );
      const badge = this.errorsBadge;
      if (badge !== null) {
        badge.textContent = String(count);
        badge.hidden = count === 0;
      }
    }
    showErrors(dialogs) {
      const translations = getTranslations(this.language);
      const hasServerWarning = this.errors.some(
        (error) => error.code.startsWith("SERVER_")
      );
      const docsLanguage = this.language === "cs" ? "cs" : "en";
      void dialogs.openContent({
        title: translations["errors.title"] ?? "Errors and warnings",
        content: buildErrorsContent(
          this.localizedErrors(),
          {
            empty: translations["errors.empty"] ?? "No errors.",
            error: translations["errors.error"] ?? "Error",
            warning: translations["errors.warning"] ?? "Warning"
          },
          hasServerWarning ? {
            label: translations["errors.serverCapDocs"] ?? "How the server ceiling works",
            href: SERVER_CAP_DOCS[docsLanguage]
          } : void 0
        ),
        closeLabel: translations["about.close"] ?? "Close"
      });
    }
    showAbout(dialogs) {
      const translations = getTranslations(this.language);
      const docsLanguage = this.language === "cs" ? "cs" : "en";
      const docPages = [
        ["doc.editor", "editor.html"],
        ["doc.api", "api.html"],
        ["doc.configuration", "configuration.html"],
        ["doc.jsonContract", "json-contract.html"],
        ["doc.security", "security.html"]
      ];
      const docs = docPages.map(([key, page]) => ({
        label: translations[key] ?? page,
        href: DOCS_BASE[docsLanguage] + page
      }));
      void dialogs.openContent({
        title: translations["about.title"] ?? "About Texyla",
        content: buildAboutContent({
          strings: {
            version: translations["about.version"] ?? "Version",
            tagline: translations["about.tagline"] ?? "Universal Texy! editor and preview library.",
            docs: translations["about.docs"] ?? "Documentation",
            website: translations["about.website"] ?? "Website"
          },
          version: VERSION,
          logoUrl: assetUrl(this.assetsBase, "texyla.png", this.assetsVersion),
          docs,
          website: "https://texyla.krteczek.cz"
        }),
        closeLabel: translations["about.close"] ?? "Close"
      });
    }
    // ── Errors and warnings ───────────────────────────────────────
    addError(code, message, severity = "error", source = "instance", syntax, params) {
      const error = {
        code,
        message,
        severity,
        source,
        timestamp: Date.now()
      };
      if (syntax !== void 0) {
        error.syntax = syntax;
      }
      if (params !== void 0) {
        error.params = params;
      }
      const duplicate = this.errors.some(
        (existing) => existing.code === error.code && existing.message === error.message && existing.severity === error.severity && existing.source === error.source && existing.syntax === error.syntax && JSON.stringify(existing.params ?? null) === JSON.stringify(error.params ?? null)
      );
      if (duplicate) {
        return;
      }
      this.errors.push(error);
      this.refreshErrorsButton();
    }
    /** Errors with text translated into the editor language (for display only). */
    localizedErrors() {
      return this.errors.map((error) => ({
        ...error,
        message: localizeMessage(
          this.language,
          error.code,
          error.message,
          messageParams(error)
        )
      }));
    }
    getErrors() {
      return Object.freeze([...this.errors]);
    }
    clearErrors() {
      this.errors.length = 0;
      this.refreshErrorsButton();
    }
  };
  function parseMaxBytes(raw) {
    if (raw === null || !/^[0-9]+$/.test(raw.trim())) {
      return null;
    }
    const value = Number(raw.trim());
    return Number.isSafeInteger(value) && value > 0 ? value : null;
  }

  // Texyla/config/valid-syntax-keys.json
  var valid_syntax_keys_default = [
    "blocks",
    "block/default",
    "block/pre",
    "block/code",
    "block/html",
    "block/text",
    "block/texysource",
    "block/comment",
    "block/div",
    "fenced-code",
    "blockquote",
    "figure",
    "heading/underlined",
    "heading/surrounded",
    "horizline",
    "list",
    "list/decimal",
    "list/roman",
    "list/alpha",
    "list/definition",
    "table",
    "image/definition",
    "link/definition",
    "link/reference",
    "phrase/strong",
    "phrase/strong+em",
    "phrase/em",
    "phrase/em-alt",
    "phrase/ins",
    "phrase/del",
    "phrase/sup",
    "phrase/sup-alt",
    "phrase/sub",
    "phrase/sub-alt",
    "phrase/span",
    "phrase/span-alt",
    "phrase/acronym",
    "phrase/acronym-alt",
    "phrase/code",
    "phrase/quote",
    "phrase/notexy",
    "phrase/escaped-asterix",
    "phrase/link",
    "phrase/quicklink",
    "phrase/wikilink",
    "phrase/markdown",
    "link/url",
    "link/email",
    "image",
    "emoticon",
    "html/tag",
    "html/comment",
    "html/entity",
    "script"
  ];

  // Texyla/Js/syntax-registry.ts
  var cached = null;
  function getValidSyntaxKeys() {
    if (cached !== null) {
      return cached;
    }
    if (!Array.isArray(valid_syntax_keys_default)) {
      throw new Error("Texyla: valid-syntax-keys.json mus\xED b\xFDt pole.");
    }
    const result = [];
    for (let i = 0; i < valid_syntax_keys_default.length; i++) {
      const key = valid_syntax_keys_default[i];
      if (typeof key !== "string") {
        throw new Error(`Texyla: valid-syntax-keys.json[${i}] mus\xED b\xFDt \u0159et\u011Bzec.`);
      }
      result.push(key);
    }
    cached = result;
    return result;
  }

  // Texyla/config/url-schemes.json
  var url_schemes_default = {
    link: [
      "http",
      "https",
      "ftp",
      "ftps",
      "mailto",
      "tel",
      "sms",
      "geo"
    ],
    image: [
      "http",
      "https"
    ]
  };

  // Texyla/Js/url-schemes.ts
  var cached2 = null;
  function getUrlSchemes() {
    if (cached2 !== null) {
      return cached2;
    }
    if (typeof url_schemes_default !== "object" || url_schemes_default === null || Array.isArray(url_schemes_default)) {
      throw new Error("Texyla: url-schemes.json mus\xED b\xFDt objekt.");
    }
    const result = {};
    for (const kind of ["link", "image"]) {
      const schemes = url_schemes_default[kind];
      if (!Array.isArray(schemes)) {
        throw new Error(
          `Texyla: url-schemes.json.${kind} mus\xED b\xFDt seznam \u0159et\u011Bzc\u016F.`
        );
      }
      const list = [];
      for (let i = 0; i < schemes.length; i++) {
        const scheme = schemes[i];
        if (typeof scheme !== "string" || scheme.length === 0) {
          throw new Error(
            `Texyla: url-schemes.json.${kind}[${i}] mus\xED b\xFDt \u0159et\u011Bzec.`
          );
        }
        list.push(scheme);
      }
      result[kind] = list;
    }
    cached2 = result;
    return result;
  }
  function validateUrlSchemeList(value, kind) {
    if (!Array.isArray(value)) {
      return null;
    }
    const registry = getUrlSchemes()[kind];
    const schemes = /* @__PURE__ */ new Set();
    for (const scheme of value) {
      if (typeof scheme !== "string" || !registry.includes(scheme)) {
        return null;
      }
      schemes.add(scheme);
    }
    return registry.filter((scheme) => schemes.has(scheme));
  }

  // Texyla/Js/config.ts
  function readConfigFromTextarea(textarea) {
    const raw = textarea.getAttribute("data-texyla-config");
    if (raw === null) {
      throw new Error("Texyla: chyb\xED atribut data-texyla-config.");
    }
    let parsed;
    try {
      parsed = JSON.parse(raw);
    } catch (err) {
      const message = err instanceof Error ? err.message : String(err);
      throw new Error(
        `Texyla: neplatn\xFD JSON v data-texyla-config: ${message}`
      );
    }
    if (!isObject3(parsed)) {
      throw new Error("Texyla: ko\u0159en data-texyla-config mus\xED b\xFDt objekt.");
    }
    assertRequiredKeys(
      parsed,
      [
        "allowedSyntax",
        "warnings",
        "config",
        "htmlPolicy",
        "urlPolicy",
        "htmlOutput"
      ],
      "data-texyla-config"
    );
    const allowedSyntax = parseAllowedSyntax(parsed.allowedSyntax);
    const warnings = parseWarnings(parsed.warnings);
    const config = parseConfig(parsed.config);
    const htmlPolicy = parseHtmlPolicy(parsed.htmlPolicy);
    const urlPolicy = parseUrlPolicy(parsed.urlPolicy);
    const htmlOutput = parseHtmlOutput(parsed.htmlOutput);
    const toolbar = parseToolbar(textarea);
    return {
      allowedSyntax,
      warnings,
      config,
      htmlPolicy,
      urlPolicy,
      htmlOutput,
      ...toolbar === void 0 ? {} : { toolbar }
    };
  }
  function parseToolbar(textarea) {
    const raw = textarea.getAttribute("data-texyla-toolbar");
    if (raw === null) {
      return void 0;
    }
    try {
      return JSON.parse(raw);
    } catch (err) {
      const message = err instanceof Error ? err.message : String(err);
      throw new Error(
        `Texyla: neplatn\xFD JSON v data-texyla-toolbar: ${message}`
      );
    }
  }
  function parseAllowedSyntax(value) {
    if (!Array.isArray(value)) {
      throw new Error("Texyla: allowedSyntax mus\xED b\xFDt pole \u0159et\u011Bzc\u016F.");
    }
    const validKeys = new Set(getValidSyntaxKeys());
    const seen = /* @__PURE__ */ new Set();
    const result = [];
    for (let i = 0; i < value.length; i++) {
      const item = value[i];
      if (typeof item !== "string" || item.length === 0) {
        throw new Error(
          `Texyla: allowedSyntax[${i}] mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`
        );
      }
      if (!validKeys.has(item)) {
        throw new Error(
          `Texyla: allowedSyntax[${i}] obsahuje nezn\xE1mou syntaxi "${item}".`
        );
      }
      if (seen.has(item)) {
        throw new Error(
          `Texyla: allowedSyntax obsahuje duplicitn\xED syntaxi "${item}".`
        );
      }
      seen.add(item);
      result.push(item);
    }
    return result;
  }
  function parseWarnings(value) {
    if (!Array.isArray(value)) {
      throw new Error("Texyla: warnings mus\xED b\xFDt pole objekt\u016F.");
    }
    const result = [];
    for (let i = 0; i < value.length; i++) {
      const item = value[i];
      if (!isObject3(item)) {
        throw new Error(`Texyla: warnings[${i}] mus\xED b\xFDt objekt.`);
      }
      if (item.code !== "unknown-syntax" && item.code !== "unsupported-url-policy") {
        throw new Error(
          `Texyla: warnings[${i}].code m\xE1 neplatnou hodnotu.`
        );
      }
      if (typeof item.message !== "string" || item.message.length === 0) {
        throw new Error(
          `Texyla: warnings[${i}].message mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`
        );
      }
      if (item.code === "unknown-syntax") {
        assertRequiredKeys(
          item,
          ["code", "message", "syntax"],
          `warnings[${i}]`
        );
        if (typeof item.syntax !== "string" || item.syntax.length === 0) {
          throw new Error(
            `Texyla: warnings[${i}].syntax mus\xED b\xFDt nepr\xE1zdn\xFD \u0159et\u011Bzec.`
          );
        }
        result.push({
          code: item.code,
          message: item.message,
          syntax: item.syntax
        });
      } else {
        assertRequiredKeys(
          item,
          ["code", "message", "option", "params"],
          `warnings[${i}]`
        );
        if (item.option !== "linkSchemes" && item.option !== "imageSchemes") {
          throw new Error(
            `Texyla: warnings[${i}].option m\xE1 neplatnou hodnotu.`
          );
        }
        result.push({
          code: item.code,
          message: item.message,
          option: item.option,
          params: { option: item.option }
        });
      }
    }
    return result;
  }
  function parseConfig(value) {
    if (!isObject3(value)) {
      throw new Error("Texyla: config mus\xED b\xFDt objekt.");
    }
    assertRequiredKeys(
      value,
      [
        "typography",
        "locale",
        "locales",
        "hyphenation",
        "hyphenationWordLimit",
        "headingTop",
        "headingIds",
        "headingIdPrefix",
        "headingBalancing",
        "headingMoreMeansHigher",
        "mergeLines"
      ],
      "config"
    );
    const typography = parseBoolean(value.typography, "config.typography");
    const locale = parseString(value.locale, "config.locale");
    const locales = parseLocales(value.locales);
    const hyphenation = parseBoolean(value.hyphenation, "config.hyphenation");
    const hyphenationWordLimit = parseIntegerInRange(
      value.hyphenationWordLimit,
      "config.hyphenationWordLimit",
      0,
      65535
    );
    const headingTop = parseInteger(value.headingTop, "config.headingTop");
    if (headingTop < 1 || headingTop > 6) {
      throw new Error(
        "Texyla: config.headingTop mus\xED b\xFDt cel\xE9 \u010D\xEDslo od 1 do 6."
      );
    }
    if (!Object.prototype.hasOwnProperty.call(locales, locale)) {
      throw new Error(
        "Texyla: config.locale mus\xED b\xFDt kl\xED\u010Dem mapy config.locales."
      );
    }
    const headingIds = parseBoolean(value.headingIds, "config.headingIds");
    const headingIdPrefix = parseString(
      value.headingIdPrefix,
      "config.headingIdPrefix"
    );
    if (value.headingBalancing !== "dynamic" && value.headingBalancing !== "fixed") {
      throw new Error(
        'Texyla: config.headingBalancing mus\xED b\xFDt "dynamic" nebo "fixed".'
      );
    }
    const headingMoreMeansHigher = parseBoolean(
      value.headingMoreMeansHigher,
      "config.headingMoreMeansHigher"
    );
    const mergeLines = parseBoolean(value.mergeLines, "config.mergeLines");
    return {
      typography,
      locale,
      locales,
      hyphenation,
      hyphenationWordLimit,
      headingTop,
      headingIds,
      headingIdPrefix,
      headingBalancing: value.headingBalancing,
      headingMoreMeansHigher,
      mergeLines
    };
  }
  function parseLocales(value) {
    const map = parseMapObject(value, "config.locales");
    const result = {};
    for (const [locale, definition] of Object.entries(map)) {
      if (locale.length === 0 || !isObject3(definition)) {
        throw new Error(
          "Texyla: config.locales mus\xED mapovat n\xE1zvy locale na objekty."
        );
      }
      assertRequiredKeys(definition, ["quotes"], `config.locales.${locale}`);
      const quotes = definition.quotes;
      if (!Array.isArray(quotes) || quotes.length !== 4 || quotes.some((quote) => typeof quote !== "string")) {
        throw new Error(
          `Texyla: config.locales.${locale}.quotes mus\xED b\xFDt seznam \u010Dty\u0159 \u0159et\u011Bzc\u016F.`
        );
      }
      const entry = {
        quotes
      };
      if (definition.oneLetterWords !== void 0) {
        entry.oneLetterWords = parseString(
          definition.oneLetterWords,
          `config.locales.${locale}.oneLetterWords`
        );
      }
      result[locale] = entry;
    }
    return result;
  }
  function parseUrlPolicy(value) {
    if (!isObject3(value)) {
      throw new Error("Texyla: urlPolicy mus\xED b\xFDt objekt.");
    }
    assertRequiredKeys(value, ["linkSchemes", "imageSchemes"], "urlPolicy");
    return {
      linkSchemes: parseUrlSchemeList(
        value.linkSchemes,
        "urlPolicy.linkSchemes",
        "link"
      ),
      imageSchemes: parseUrlSchemeList(
        value.imageSchemes,
        "urlPolicy.imageSchemes",
        "image"
      )
    };
  }
  function parseUrlSchemeList(value, path, kind) {
    const schemes = validateUrlSchemeList(value, kind);
    if (schemes === null) {
      throw new Error(
        `Texyla: ${path} mus\xED b\xFDt seznam sch\xE9mat z registru url-schemes.`
      );
    }
    return schemes;
  }
  var TAG_NAME_PATTERN = /^[a-zA-Z][a-zA-Z0-9-]*$/;
  function parseHtmlOutput(value) {
    if (!isObject3(value)) {
      throw new Error("Texyla: htmlOutput mus\xED b\xFDt objekt.");
    }
    assertRequiredKeys(
      value,
      [
        "indent",
        "preserveSpaces",
        "baseIndent",
        "lineWrap",
        "textAlignClasses",
        "verticalAlignClasses",
        "floatClasses",
        "obfuscateEmail",
        "imageParagraphTag",
        "shortenUrls",
        "emoticonClass",
        "figureTag",
        "figureClass",
        "horizontalRuleClasses",
        "passHtmlComments",
        "imageBaseUrl",
        "linkNoFollow",
        "linkBaseUrl",
        "phraseTags"
      ],
      "htmlOutput"
    );
    return {
      indent: parseBoolean(value.indent, "htmlOutput.indent"),
      preserveSpaces: parseTagList(
        value.preserveSpaces,
        "htmlOutput.preserveSpaces"
      ),
      // The upper bound is Texyla's own safeguard inspired by Texy's MaxIndent
      // (it is not Texy's upper bound): it protects the endpoint from allocating
      // a huge string of tabs from a client-supplied value.
      baseIndent: parseIntegerInRange(value.baseIndent, "htmlOutput.baseIndent", 0, 100),
      lineWrap: parseInteger(value.lineWrap, "htmlOutput.lineWrap"),
      textAlignClasses: parseStringMap(
        value.textAlignClasses,
        "htmlOutput.textAlignClasses",
        true
      ),
      verticalAlignClasses: parseStringMap(
        value.verticalAlignClasses,
        "htmlOutput.verticalAlignClasses",
        true
      ),
      floatClasses: parseStringMap(
        value.floatClasses,
        "htmlOutput.floatClasses",
        true
      ),
      obfuscateEmail: parseBoolean(
        value.obfuscateEmail,
        "htmlOutput.obfuscateEmail"
      ),
      imageParagraphTag: parseTagName(
        value.imageParagraphTag,
        "htmlOutput.imageParagraphTag"
      ),
      shortenUrls: parseBoolean(value.shortenUrls, "htmlOutput.shortenUrls"),
      emoticonClass: parseNullableString(
        value.emoticonClass,
        "htmlOutput.emoticonClass"
      ),
      figureTag: parseTagName(value.figureTag, "htmlOutput.figureTag"),
      figureClass: parseNullableString(
        value.figureClass,
        "htmlOutput.figureClass"
      ),
      horizontalRuleClasses: parseStringMap(
        value.horizontalRuleClasses,
        "htmlOutput.horizontalRuleClasses",
        true
      ),
      passHtmlComments: parseBoolean(
        value.passHtmlComments,
        "htmlOutput.passHtmlComments"
      ),
      imageBaseUrl: parseNullableString(
        value.imageBaseUrl,
        "htmlOutput.imageBaseUrl"
      ),
      linkNoFollow: parseBoolean(value.linkNoFollow, "htmlOutput.linkNoFollow"),
      linkBaseUrl: parseNullableString(
        value.linkBaseUrl,
        "htmlOutput.linkBaseUrl"
      ),
      phraseTags: parsePhraseTags(value.phraseTags)
    };
  }
  function parsePhraseTags(value) {
    const map = parseMapObject(value, "htmlOutput.phraseTags");
    const result = {};
    for (const [phrase, tag] of Object.entries(map)) {
      result[phrase] = parseTagName(tag, `htmlOutput.phraseTags.${phrase}`);
    }
    return result;
  }
  function parseTagList(value, path) {
    if (!Array.isArray(value)) {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt seznam n\xE1zv\u016F zna\u010Dek.`);
    }
    return value.map((item, index) => parseTagName(item, `${path}[${index}]`));
  }
  function parseTagName(value, path) {
    if (typeof value !== "string" || !TAG_NAME_PATTERN.test(value)) {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt n\xE1zev HTML zna\u010Dky.`);
    }
    return value;
  }
  function parseStringMap(value, path, nullable) {
    const map = parseMapObject(value, path);
    const result = {};
    for (const [key, item] of Object.entries(map)) {
      if (key.length === 0) {
        throw new Error(`Texyla: ${path} obsahuje neplatn\xFD kl\xED\u010D.`);
      }
      result[key] = nullable ? parseNullableString(item, `${path}.${key}`) : parseString(item, `${path}.${key}`);
    }
    return result;
  }
  function parseMapObject(value, path) {
    if (Array.isArray(value) && value.length === 0) {
      return {};
    }
    if (!isObject3(value)) {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt objekt.`);
    }
    return value;
  }
  function parseBoolean(value, path) {
    if (typeof value !== "boolean") {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt boolean.`);
    }
    return value;
  }
  function parseString(value, path) {
    if (typeof value !== "string") {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt \u0159et\u011Bzec.`);
    }
    return value;
  }
  function parseNullableString(value, path) {
    if (value !== null && typeof value !== "string") {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt \u0159et\u011Bzec nebo null.`);
    }
    return value;
  }
  function parseIntegerInRange(value, path, min, max) {
    const result = parseInteger(value, path);
    if (result < min || result > max) {
      throw new Error(
        `Texyla: ${path} mus\xED b\xFDt cel\xE9 \u010D\xEDslo od ${min} do ${max}.`
      );
    }
    return result;
  }
  function parseInteger(value, path) {
    if (!isSafeInteger(value)) {
      throw new Error(`Texyla: ${path} mus\xED b\xFDt bezpe\u010Dn\xE9 cel\xE9 \u010D\xEDslo.`);
    }
    return value;
  }
  function parseHtmlPolicy(value) {
    if (!isObject3(value)) {
      throw new Error("Texyla: htmlPolicy mus\xED b\xFDt objekt.");
    }
    assertRequiredKeys(
      value,
      ["allowedTags", "allowedClasses", "allowedStyles"],
      "htmlPolicy"
    );
    const allowedTags = parseAllowedTags(value.allowedTags);
    const allowedClasses = parseStringList(
      value.allowedClasses,
      "htmlPolicy.allowedClasses"
    );
    const allowedStyles = parseStringList(
      value.allowedStyles,
      "htmlPolicy.allowedStyles"
    );
    return {
      allowedTags,
      allowedClasses,
      allowedStyles
    };
  }
  function parseAllowedTags(value) {
    if (typeof value === "boolean") {
      return value;
    }
    if (Array.isArray(value) && value.length === 0) {
      return {};
    }
    if (!isObject3(value)) {
      throw new Error(
        "Texyla: htmlPolicy.allowedTags mus\xED b\xFDt boolean nebo objekt."
      );
    }
    const result = {};
    for (const [tag, attributes] of Object.entries(value)) {
      if (!TAG_NAME_PATTERN.test(tag)) {
        throw new Error(
          "Texyla: htmlPolicy.allowedTags obsahuje neplatn\xFD n\xE1zev zna\u010Dky."
        );
      }
      if (typeof attributes === "boolean" || typeof attributes === "string") {
        result[tag] = attributes;
        continue;
      }
      if (Array.isArray(attributes)) {
        result[tag] = parseStringList(
          attributes,
          `htmlPolicy.allowedTags.${tag}`
        );
        continue;
      }
      throw new Error(
        `Texyla: htmlPolicy.allowedTags.${tag} mus\xED b\xFDt boolean, \u0159et\u011Bzec nebo pole \u0159et\u011Bzc\u016F.`
      );
    }
    return result;
  }
  function parseStringList(value, path) {
    if (typeof value === "boolean") {
      return value;
    }
    if (!Array.isArray(value)) {
      throw new Error(`${path} mus\xED b\xFDt boolean nebo pole \u0159et\u011Bzc\u016F.`);
    }
    const result = [];
    for (let i = 0; i < value.length; i++) {
      if (typeof value[i] !== "string") {
        throw new Error(`${path}[${i}] mus\xED b\xFDt \u0159et\u011Bzec.`);
      }
      result.push(value[i]);
    }
    return result;
  }
  function assertRequiredKeys(value, expected, path) {
    for (const key of expected) {
      if (!Object.prototype.hasOwnProperty.call(value, key)) {
        throw new Error(`${path}: chyb\xED povinn\xE1 vlastnost "${key}".`);
      }
    }
  }
  function isSafeInteger(value) {
    return typeof value === "number" && Number.isSafeInteger(value);
  }
  function isObject3(value) {
    return typeof value === "object" && value !== null && !Array.isArray(value);
  }

  // Texyla/Js/library.ts
  var Library = class {
    constructor() {
      this.instancesByTextarea = /* @__PURE__ */ new WeakMap();
      this.instances = [];
      this.globalErrors = [];
    }
    init(textarea, options = {}) {
      if (!(textarea instanceof HTMLTextAreaElement)) {
        throw new TypeError("Texyla.init: prvn\xED parametr mus\xED b\xFDt HTMLTextAreaElement.");
      }
      const existing = this.instancesByTextarea.get(textarea);
      if (existing) {
        return existing;
      }
      const config = readConfigFromTextarea(textarea);
      const instance = new Instance(
        textarea,
        config,
        options,
        (inst) => {
          this.removeFromRegistry(textarea, inst);
        },
        (inst, err) => {
          this.removeFromRegistry(textarea, inst);
          const message = err instanceof Error ? err.message : String(err);
          this.globalErrors.push({
            code: "INIT_FAILED",
            message,
            severity: "error",
            source: "instance",
            timestamp: Date.now(),
            element: textarea
          });
        }
      );
      this.instancesByTextarea.set(textarea, instance);
      this.instances.push(instance);
      try {
        instance.init();
      } catch (err) {
        this.instancesByTextarea.delete(textarea);
        const idx = this.instances.indexOf(instance);
        if (idx !== -1) this.instances.splice(idx, 1);
        throw err;
      }
      return instance;
    }
    initAll(root = document, options = {}) {
      const textareas = root.querySelectorAll("textarea[data-texyla-config]");
      const created = [];
      for (const textarea of Array.from(textareas)) {
        try {
          const instance = this.init(textarea, options);
          created.push(instance);
        } catch (err) {
          const message = err instanceof Error ? err.message : String(err);
          this.globalErrors.push({
            code: "INIT_FAILED",
            message,
            severity: "error",
            source: "instance",
            timestamp: Date.now(),
            element: textarea
          });
          console.error("Texyla.initAll: inicializace textarea selhala:", textarea, err);
        }
      }
      return created;
    }
    getInstance(textarea) {
      return this.instancesByTextarea.get(textarea) ?? null;
    }
    getInstances() {
      return Object.freeze([...this.instances]);
    }
    destroy(textarea) {
      const instance = this.instancesByTextarea.get(textarea);
      if (!instance) return;
      instance.destroy();
    }
    destroyAll() {
      for (const instance of [...this.instances]) {
        try {
          instance.destroy();
        } catch (err) {
          console.error("Texyla.destroyAll: ukon\u010Den\xED instance selhalo:", instance, err);
        }
      }
      this.instances.length = 0;
    }
    /** Internal registry cleanup. Called from instance.destroy() via the callback. */
    removeFromRegistry(textarea, instance) {
      const current = this.instancesByTextarea.get(textarea);
      if (current === instance) {
        this.instancesByTextarea.delete(textarea);
      }
      const idx = this.instances.indexOf(instance);
      if (idx !== -1) {
        this.instances.splice(idx, 1);
      }
    }
    /** Returns the library's global errors (e.g. from initAll). */
    getGlobalErrors() {
      return Object.freeze([...this.globalErrors]);
    }
    /** Clears the library's global errors. */
    clearGlobalErrors() {
      this.globalErrors.length = 0;
    }
  };

  // Texyla/Js/index.ts
  function install() {
    if (typeof window === "undefined") {
      throw new Error("Texyla: vy\u017Eaduje prohl\xED\u017Ee\u010Dov\xE9 prost\u0159ed\xED (window).");
    }
    if (window.Texyla !== void 0) {
      throw new Error(
        "Texyla: window.Texyla ji\u017E existuje. Knihovna jej nesm\xED p\u0159epsat."
      );
    }
    const library = new Library();
    const api = {
      version: VERSION,
      init: (textarea, options) => library.init(textarea, options ?? {}),
      initAll: (root, options) => library.initAll(root ?? document, options ?? {}),
      getInstance: (textarea) => library.getInstance(textarea),
      getInstances: () => library.getInstances(),
      destroy: (textarea) => library.destroy(textarea),
      destroyAll: () => library.destroyAll(),
      getGlobalErrors: () => library.getGlobalErrors(),
      clearGlobalErrors: () => library.clearGlobalErrors()
    };
    window.Texyla = api;
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", () => {
        window.Texyla?.initAll();
      });
    } else {
      window.Texyla?.initAll();
    }
  }
  install();
})();
