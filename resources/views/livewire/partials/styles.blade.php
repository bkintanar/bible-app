{{-- Theme and text size are applied in <head> (partials/dark-mode-head). --}}

<!-- Page Peel Effect Styles -->
<style>
    [x-cloak] { display: none !important; }

    /* Strong's popover (resources/js/reader.js): shown on tap/click of a tagged word. */
    .strongs-popover { position: fixed; z-index: 45; max-width: min(22rem, calc(100vw - 16px)); padding: 0.4rem 0.65rem;
        border-radius: 0.5rem; background: #111827; color: #f9fafb; font: 500 0.8125rem/1.35 system-ui, sans-serif;
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25); pointer-events: none; }
    .dark .strongs-popover { background: #f9fafb; color: #111827; }
    .strong-word[data-strongs] { cursor: pointer; }

    /* Reader text size, set by pinching (html[data-font-size], localStorage) - no server round-trip.
       Sizes match the old server-side classes: sm=text-lg, base=text-xl ... 2xl=text-4xl. */
    .reader-text { font-size: 1.25rem; }
    html[data-font-size="sm"] .reader-text { font-size: 1.125rem; }
    html[data-font-size="lg"] .reader-text { font-size: 1.5rem; }
    html[data-font-size="xl"] .reader-text { font-size: 1.875rem; }
    html[data-font-size="2xl"] .reader-text { font-size: 2.25rem; }

    @font-face {
        font-family: 'Chapter Numerals';
        src: url('/fonts/source-serif-4-chapter-numerals.woff2') format('woff2');
        font-weight: 600;
        font-display: swap;
        unicode-range: U+0030-0039;
    }

    .chapter-number {
        float: left;
        margin-right: .5rem;
        font-family: 'Chapter Numerals', Georgia, serif;
        font-size: 4rem;
        font-variant-numeric: oldstyle-nums;
        font-weight: 600;
        line-height: 3.2rem;
    }

    .book-container {
        perspective: 1000px;
        transform-style: preserve-3d;
    }

    /* The chapter handles pinching while the browser still handles vertical scrolling. */
    .chapter-touch-area { touch-action: pan-y; }

    .page-current [id^="verse-"][role="button"] { cursor: pointer; }
    .page-current [id^="verse-"][aria-pressed="true"] {
        text-decoration: underline dotted;
        text-underline-offset: .22em;
    }
    .page-current [id^="verse-"]:focus-visible {
        outline: 2px solid #2563eb;
        outline-offset: 2px;
    }

    [data-verse-colour="yellow"] { --verse-highlight: #fef08a; }
    [data-verse-colour="green"] { --verse-highlight: #bbf7d0; }
    [data-verse-colour="blue"] { --verse-highlight: #bfdbfe; }
    [data-verse-colour="pink"] { --verse-highlight: #fbcfe8; }
    .dark .page-current [data-verse-colour="yellow"] { --verse-highlight: #5b4618; }
    .dark .page-current [data-verse-colour="green"] { --verse-highlight: #174631; }
    .dark .page-current [data-verse-colour="blue"] { --verse-highlight: #203a61; }
    .dark .page-current [data-verse-colour="pink"] { --verse-highlight: #512c49; }
    .verse-swatch, .page-current [data-verse-colour] { background-color: var(--verse-highlight); }
    [data-verse-toolbar] { bottom: max(.5rem, env(safe-area-inset-bottom)); }
    .chapter-touch-area { padding-bottom: var(--verse-toolbar-clearance, 0px); }

    .page {
        transform-style: preserve-3d;
    }

    /* Book spine shadow for visual depth */
    .book-spine-shadow {
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 3px;
        background: linear-gradient(to right,
            rgba(0,0,0,0.15) 0%,
            rgba(0,0,0,0.05) 50%,
            transparent 100%);
        pointer-events: none;
    }

    /* Strong's Number and Morphology Styling */
    .strong-word {
        cursor: help;
        position: relative;
        transition: all 0.2s ease;
    }

    .strong-word.has-strongs {
        border-bottom: 1px dotted rgba(59, 130, 246, 0.5);
    }

    .strong-word.has-strongs:hover {
        background-color: rgba(59, 130, 246, 0.1);
        border-bottom: 1px solid rgba(59, 130, 246, 0.8);
    }

    .dark .strong-word.has-strongs:hover {
        background-color: rgba(59, 130, 246, 0.15);
    }

    .strong-word.hebrew-word.has-strongs {
        border-bottom-color: rgba(34, 197, 94, 0.5);
    }

    .strong-word.hebrew-word.has-strongs:hover {
        background-color: rgba(34, 197, 94, 0.1);
        border-bottom-color: rgba(34, 197, 94, 0.8);
    }

    .dark .strong-word.hebrew-word.has-strongs:hover {
        background-color: rgba(34, 197, 94, 0.15);
    }

    .strong-word.greek-word.has-strongs {
        border-bottom-color: rgba(168, 85, 247, 0.5);
    }

    .strong-word.greek-word.has-strongs:hover {
        background-color: rgba(168, 85, 247, 0.1);
        border-bottom-color: rgba(168, 85, 247, 0.8);
    }

    .dark .strong-word.greek-word.has-strongs:hover {
        background-color: rgba(168, 85, 247, 0.15);
    }

    /* No styling for .has-morph: in the KJV, italics mean words SUPPLIED by the translators
       (<transChange type="added">). Italicising every morphology-tagged word made the default
       view claim translators added words like "created" in Gen 1:1. */

    /* Supplied (italic) words inside Christ's words stay red, as in red-letter KJV editions;
       the generic translator-change colour otherwise turned them grey mid-sentence (Matt 5:3 "are"). */
    .text-red-600 em,
    .text-red-600 .italic {
        color: inherit;
    }

    /* Tooltip styling for Strong's numbers */
    .strong-word[title]:hover::after {
        content: attr(title);
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        background-color: rgba(0, 0, 0, 0.9);
        color: white;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 11px;
        white-space: nowrap;
        z-index: 1000;
        pointer-events: none;
    }

    .dark .strong-word[title]:hover::after {
        background-color: rgba(255, 255, 255, 0.9);
        color: black;
    }
</style>
