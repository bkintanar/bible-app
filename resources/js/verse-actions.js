const verseSelector = '.page-current [id^="verse-"]';
const colours = ['yellow', 'green', 'blue', 'pink'];

export function initVerseActions() {
    const panel = document.getElementById('verse-actions');
    const reader = document.getElementById('main');
    if (!panel || !reader) return;

    const toolbar = panel.querySelector('[data-verse-toolbar]');
    const count = panel.querySelector('[data-verse-count]');
    const feedback = panel.querySelector('[data-verse-feedback]');
    const status = panel.querySelector('[data-verse-status]');
    const toolbarObserver = new ResizeObserver(() => {
        const height = toolbar.getBoundingClientRect().height;
        const bottom = Number.parseFloat(getComputedStyle(toolbar).bottom) || 0;
        // Leave enough room to scroll the last verse above the floating toolbar.
        document.documentElement.style.setProperty('--verse-toolbar-clearance', height ? `${height + bottom}px` : '0px');
    });
    toolbarObserver.observe(toolbar);
    const selected = new Set();
    let focusedId = 'verse-1';
    let storageKey;
    let highlights = {};

    const verses = () => Array.from(reader.querySelectorAll(verseSelector));
    const verseNumber = verse => verse.id.slice('verse-'.length);

    function render() {
        const chapterVerses = verses();
        const key = `bible:highlights:${reader.dataset.verseTranslation}:${reader.dataset.verseChapter}`;
        if (key !== storageKey) {
            storageKey = key;
            selected.clear();
            highlights = {};
            try {
                highlights = JSON.parse(localStorage.getItem(key)) || {};
            } catch {
                // The reader can still select verses when storage is unavailable.
            }
        }

        if (!chapterVerses.some(verse => verse.id === focusedId)) {
            focusedId = chapterVerses[0]?.id;
        }
        const ids = new Set(chapterVerses.map(verse => verse.id));
        for (const id of selected) {
            if (!ids.has(id)) selected.delete(id);
        }
        for (const verse of chapterVerses) {
            verse.setAttribute('role', 'button');
            verse.setAttribute('aria-pressed', String(selected.has(verse.id)));
            verse.tabIndex = verse.id === focusedId ? 0 : -1;
            const colour = highlights[verseNumber(verse)];
            if (colours.includes(colour)) {
                verse.dataset.verseColour = colour;
            } else {
                delete verse.dataset.verseColour;
            }
        }
        toolbar.hidden = selected.size === 0;
        count.textContent = `${selected.size} ${selected.size === 1 ? 'verse' : 'verses'} selected`;
        toolbar.querySelector('[data-verse-action="remove"]').hidden =
            !chapterVerses.some(verse => selected.has(verse.id) && colours.includes(highlights[verseNumber(verse)]));
    }

    function announce(message, showFeedback = true) {
        status.textContent = message;
        feedback.textContent = showFeedback ? message : '';
    }

    function toggle(verse) {
        focusedId = verse.id;
        if (selected.has(verse.id)) {
            selected.delete(verse.id);
        } else {
            selected.add(verse.id);
        }
        announce('');
        render();
    }

    function clearSelection() {
        const returnFocus = toolbar.contains(document.activeElement);
        selected.clear();
        render();
        if (returnFocus) document.getElementById(focusedId)?.focus({ preventScroll: true });
    }

    reader.addEventListener('click', event => {
        const verse = event.target.closest(verseSelector);
        if (!verse || event.target.closest('a, button, .strong-word[data-strongs]')) return;
        if (window.getSelection()?.isCollapsed === false) return;
        toggle(verse);
    });

    reader.addEventListener('keydown', event => {
        const verse = event.target.closest(verseSelector);
        if (!verse) return;
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggle(verse);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const chapterVerses = verses();
            const index = chapterVerses.indexOf(verse) + (event.key === 'ArrowDown' ? 1 : -1);
            const next = chapterVerses[index];
            if (!next) return;
            focusedId = next.id;
            render();
            next.focus();
        }
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && selected.size) {
            announce('');
            clearSelection();
        }
    });

    function updateHighlights(chosen, colour) {
        for (const verse of chosen) {
            if (colour) highlights[verseNumber(verse)] = colour;
            else delete highlights[verseNumber(verse)];
        }
        try {
            if (Object.keys(highlights).length) {
                localStorage.setItem(storageKey, JSON.stringify(highlights));
            } else {
                localStorage.removeItem(storageKey);
            }
            if (colour) {
                announce('Highlight saved on this device.');
            } else {
                announce('Highlight removed.', false);
            }
        } catch {
            announce('Highlight changes could not be saved on this device.');
        }
        render();
    }

    async function exportVerses(chosen, action) {
        const reference = `${reader.dataset.verseReference}:${chosen.map(verseNumber).join(',')} (${reader.dataset.verseTranslation})`;
        const lines = chosen.map(verse => {
            const content = verse.cloneNode(true);
            content.querySelector('.verse-number')?.remove();
            const text = content.textContent.replace(/\s+/g, ' ').trim();
            return chosen.length === 1 ? text : `${verseNumber(verse)} ${text}`;
        });
        const text = `${lines.join('\n')}\n\n${reference}`;
        const url = new URL(location.pathname, location.origin);
        url.hash = chosen[0].id;

        try {
            if (action === 'share' && navigator.share) {
                await navigator.share({ title: reference, text, url: url.href });
                return;
            }

            await navigator.clipboard.writeText(action === 'share' ? `${text}\n${url.href}` : text);
            announce(action === 'share' ? 'Verses and link copied for sharing.' : 'Copied to clipboard.');
        } catch (error) {
            if (error.name !== 'AbortError') announce(`Could not ${action} the selected verses.`);
        }
    }

    toolbar.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const action = button.dataset.verseAction;
        if (action === 'clear') {
            announce('');
            clearSelection();
            return;
        }

        const chosen = verses().filter(verse => selected.has(verse.id));
        if (!chosen.length) return;
        if (button.dataset.highlight || action === 'remove') {
            updateHighlights(chosen, button.dataset.highlight);
            if (action === 'remove') toolbar.querySelector('[data-verse-action="clear"]').focus({ preventScroll: true });
        } else {
            exportVerses(chosen, action);
        }
    });

    render();
    window.Livewire?.hook('morphed', render);
}
