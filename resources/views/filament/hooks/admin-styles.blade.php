<style>
    /*
     * Mixed Arabic/English text. Each language tab puts dir/lang on the editor, and every block
     * must simply inherit it: an Arabic sentence that opens with a Latin brand ("Samsung تتوقع ...")
     * has to stay right-to-left. unicode-bidi: plaintext would resolve the block from its first
     * strong letter and flip exactly that sentence to left-to-right, scrambling the word order.
     * text-align: start follows the inherited direction.
     */
    .fi-fo-rich-editor .ProseMirror :is(p, h1, h2, h3, h4, h5, h6, blockquote) {
        unicode-bidi: normal;
        text-align: start;
    }

    /* Slanted Arabic is not a thing in print; the editor's default italic quote would look broken. */
    .fi-fo-rich-editor .ProseMirror:lang(ar) blockquote {
        font-style: normal;
    }

    /*
     * Headline cells of the story and review tables. On a phone they take whatever width is left
     * after the status and the row button; from md up they keep a readable column width.
     */
    .sisi-headline {
        min-width: 7rem;
        max-width: 100%;
    }

    @media (min-width: 48rem) {
        .sisi-headline {
            min-width: 11rem;
            max-width: 15rem;
        }

        .sisi-headline--wide {
            min-width: 12rem;
            max-width: 18rem;
        }
    }

    /*
     * Row buttons (App\Filament\Support\PhoneFriendly): below md only the icon stays, in a 40 px tap target.
     * The label is clipped, not removed, so a screen reader still announces "Approve & publish".
     */
    @media (max-width: 47.99rem) {
        .fi-link.sisi-icon-below-md {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.5rem;
            min-height: 2.5rem;
        }

        .fi-link.sisi-icon-below-md .fi-link-label {
            position: absolute;
            width: 1px;
            height: 1px;
            margin: -1px;
            overflow: hidden;
            clip-path: inset(50%);
            white-space: nowrap;
        }
    }

    /*
     * Story list status badges: "AR · Scheduled for 15 Oct, 09:30" is wider than a phone can spare next
     * to the headline and the row buttons, so below md that one badge (the custom "scheduled" colour)
     * may break onto several lines. Every other badge stays on one line.
     */
    @media (max-width: 47.99rem) {
        .fi-ta-cell-versions .fi-badge.fi-color-scheduled {
            max-width: 6.5rem;
            overflow: visible;
            text-overflow: clip;
            white-space: normal;
        }
    }

    /*
     * Team list on a phone: no bulk-select column (the row menu does one account at a time), the e-mail
     * under a name is cut short, and the Edit link gives way to tapping the row.
     */
    @media (max-width: 47.99rem) {
        .fi-ta-cell.fi-ta-selection-cell,
        .fi-ta-header-cell.fi-ta-selection-cell {
            display: none;
        }

        .sisi-person .fi-ta-text-description {
            max-width: 7.5rem;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sisi-hide-below-md {
            display: none;
        }
    }

    /*
     * A disabled select (a story the person may read but not change) keeps Filament's clear and remove "x" buttons,
     * greyed but still there, which makes a locked field look editable. They do nothing while disabled, so hide them.
     */
    .fi-select-input-value-remove-btn.fi-disabled,
    .fi-badge-delete-btn.fi-disabled {
        display: none;
    }

    /* Per-language workflow panel on the article form. */
    .sisi-status {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        border: 1px solid var(--gray-200);
        border-radius: 0.5rem;
        background: #fff;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .sisi-status-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 0.75rem;
    }

    .sisi-status-hint {
        margin: 0;
        color: var(--gray-600);
    }

    .sisi-status-history summary {
        cursor: pointer;
        font-weight: 600;
        color: var(--gray-950);
    }

    .sisi-status-history table {
        width: 100%;
        margin-top: 0.5rem;
        border-collapse: collapse;
        font-size: 0.8125rem;
    }

    .sisi-status-history th,
    .sisi-status-history td {
        padding: 0.375rem 0.5rem;
        border-top: 1px solid var(--gray-200);
        text-align: start;
        vertical-align: top;
    }

    .sisi-status-history th {
        font-weight: 600;
        color: var(--gray-600);
    }

    .sisi-status-note {
        white-space: pre-line;
        unicode-bidi: plaintext;
    }

    /* Live broadcasts list: "Live now" is the one status that must not be missed, so it is a solid crimson badge. */
    .sisi-live-status .fi-badge.fi-color-danger {
        background-color: var(--color-600);
        color: #fff;
        font-weight: 700;
    }

    .sisi-live-status .fi-badge.fi-color-danger .fi-icon {
        color: inherit;
    }

    /* The other language under the sign-in form (filament.hooks.login-language). */
    .sn-login-language {
        margin-block-start: 1rem;
        text-align: center;
        font-weight: 600;
    }

    .sn-login-language a {
        display: inline-block;
        padding: 0.6rem 0.75rem;
        color: var(--primary-600);
        text-decoration: underline;
        text-underline-offset: 0.2em;
    }

    /* Keyword chips under the keyword box (filament.forms.keyword-suggestions). */
    .sisi-keyword-chips:empty {
        display: none;
    }

    .sisi-keyword-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.375rem;
        margin-block-end: 0.375rem;
    }

    .sisi-keyword-label {
        color: var(--gray-500);
        font-size: 0.8125rem;
    }

    .sisi-keyword-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        min-height: 2rem;
        padding: 0.125rem 0.625rem;
        border: 1px dashed var(--primary-400);
        border-radius: 999px;
        color: var(--primary-700);
        font-size: 0.8125rem;
    }

    .sisi-keyword-chip:hover,
    .sisi-keyword-chip:focus-visible {
        border-style: solid;
        background: var(--primary-50);
    }

    .sisi-keyword-chip--selection {
        border-style: solid;
        background: var(--primary-50);
    }

    /*
     * Quick edit inside the story list's row (filament.tables.quick-edit-cell). The host column is empty and takes no
     * room; in the open row the other cells are hidden and the panel is laid over the full width of the table.
     */
    .sisi-qe-header,
    .sisi-qe-host {
        width: 0;
        padding: 0 !important;
    }

    .fi-ta-content:has(.sisi-qe) {
        position: relative;
    }

    tr.sisi-qe-row > td {
        vertical-align: top;
    }

    tr.sisi-qe-row > td:not(.sisi-qe-host) > * {
        visibility: hidden;
    }

    tr.sisi-qe-row,
    tr.sisi-qe-row:hover {
        background: var(--primary-50);
    }

    .sisi-qe-panel {
        position: absolute;
        z-index: 2;
        inset-inline: 0;
        display: grid;
        gap: 0.75rem;
        padding: 1rem 1.25rem;
        border-block: 2px solid var(--primary-500);
        background: var(--primary-50);
    }

    .sisi-qe-heading {
        color: var(--gray-950);
        font-size: 0.875rem;
        font-weight: 600;
    }

    .sisi-qe-buttons {
        display: flex;
        gap: 0.5rem;
    }

    /*
     * Dashboard readership widgets (MostReadStories, TopSectionsAndWriters). The panel ships Filament's own CSS only,
     * without Tailwind utilities, so these widgets are styled here.
     */
    .sisi-tabs-gap { margin-bottom: 0.75rem; }
    .sisi-scroll { overflow-x: auto; }
    .sisi-empty { font-size: 0.875rem; color: var(--gray-500); }
    .sisi-reads-table { width: 100%; font-size: 0.875rem; border-collapse: collapse; }
    .sisi-reads-table th { padding: 0.25rem 0.5rem; font-size: 0.75rem; font-weight: 500; color: var(--gray-500); text-align: end; }
    .sisi-reads-table th.sisi-story { text-align: start; }
    .sisi-reads-table td { padding: 0.5rem; border-top: 1px solid rgb(0 0 0 / 0.06); vertical-align: middle; }
    .dark .sisi-reads-table td { border-top-color: rgb(255 255 255 / 0.06); }
    .sisi-reads-table .sisi-place { width: 1.5rem; text-align: center; font-weight: 700; color: var(--gray-400); }
    .sisi-reads-table .sisi-title { width: 100%; max-width: 0; }
    .sisi-reads-table .sisi-title > span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sisi-reads-table a:hover { text-decoration: underline; }
    .sisi-num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sisi-muted { font-size: 0.75rem; color: var(--gray-400); }
    .sisi-two-cols { display: grid; gap: 1.5rem; }
    @media (min-width: 48rem) { .sisi-two-cols { grid-template-columns: 1fr 1fr; } }
    .sisi-list-heading { margin-bottom: 0.5rem; font-size: 0.875rem; font-weight: 600; }
    .sisi-bar-list > li { margin-bottom: 0.5rem; font-size: 0.875rem; }
    .sisi-bar-row { display: flex; justify-content: space-between; gap: 0.75rem; }
    .sisi-bar-row > span:first-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sisi-bar { height: 0.375rem; margin-top: 0.25rem; border-radius: 0.25rem; background: rgb(0 0 0 / 0.06); }
    .dark .sisi-bar { background: rgb(255 255 255 / 0.06); }
    .sisi-bar > div { height: 100%; border-radius: inherit; background: var(--primary-500); }

</style>
