// Asks Google AdSense to fill every ad unit on the page (components/site/ad-slot.blade.php). Pushing onto the
// adsbygoogle queue works before the loader has arrived; it picks the requests up when it runs. Done here rather
// than in one inline script per unit, so the page needs no extra inline code under the Content-Security-Policy.
const units = document.querySelectorAll('ins.adsbygoogle:not([data-adsbygoogle-status])');
if (units.length > 0) {
    window.adsbygoogle = window.adsbygoogle || [];
    units.forEach(() => {
        try {
            window.adsbygoogle.push({});
        } catch {
            // A blocked or failed loader must not break the page's other scripts.
        }
    });
}
