// The header's "More" sections menu and the top bar's prayer times ([data-popover]) are <details>, so they open without JavaScript; this only closes one again on a
// click elsewhere or on Escape, as a dropdown is expected to.
document.querySelectorAll('[data-nav-more], [data-popover]').forEach((details) => {
    document.addEventListener('click', (event) => {
        if (details.open && !details.contains(event.target)) details.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && details.open) {
            details.open = false;
            details.querySelector('summary')?.focus();
        }
    });
});
