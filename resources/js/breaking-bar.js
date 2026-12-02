// The breaking-news bar's close button. The choice lasts for this visit (sessionStorage) and only for this story's
// current flag: the bar's data-breaking-key changes with a new story or a new end time, and the bar comes back.
const bar = document.querySelector('[data-breaking-bar]');
const close = bar && bar.querySelector('[data-breaking-close]');

if (close) {
    close.addEventListener('click', () => {
        bar.hidden = true;
        try {
            sessionStorage.setItem('sn-breaking-closed', bar.dataset.breakingKey);
        } catch {
            // Storage blocked (private mode, site data off): the bar stays closed on this page only.
        }
    });
}
