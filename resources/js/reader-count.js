// Tells the server that a person opened this page (App\Http\Controllers\Site\SeenController): the dashboard's page
// views, visitors and story reads count only these messages. Crawlers that copy a browser's name but never run the
// page's script are therefore not counted. The address is on <body> (layouts/site.blade.php); error pages have none.
const { seen, seenStory } = document.body.dataset;

function send() {
    const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];
    if (!token) return;

    fetch(seen, {
        method: 'POST',
        body: new URLSearchParams(seenStory ? { story: seenStory } : {}),
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(token), Accept: 'application/json' },
        credentials: 'same-origin',
        keepalive: true, // still delivered when the reader leaves at once
    }).catch(() => {});
}

if (seen && !navigator.webdriver) {
    if (document.visibilityState === 'visible') {
        send();
    } else {
        // Opened in a background tab, or loaded ahead of time by the browser: count it when it is really shown.
        document.addEventListener('visibilitychange', function shown() {
            if (document.visibilityState !== 'visible') return;
            document.removeEventListener('visibilitychange', shown);
            send();
        });
    }
}
