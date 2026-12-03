// Videos inside a story body. Like the Live page's player, the page ships a poster and a play button only, so
// reading a story sends nothing to YouTube, Facebook, Instagram, TikTok or Vimeo; the provider's iframe is created
// here when a reader presses play. The address is the one the server built from a fixed template
// (VideoProvider::embedUrl()) and left in data-embed: it is never assembled from text here.

function embedUrl(box) {
    try {
        const url = new URL(box.dataset.embed ?? '', window.location.href);

        return url.protocol === 'https:' ? url.href : null;
    } catch {
        return null;
    }
}

function play(box) {
    const src = embedUrl(box);
    const stage = box.querySelector('[data-video-stage]');
    if (!src || !stage) return;

    const frame = document.createElement('iframe');
    frame.className = 'story-video__frame';
    frame.src = src;
    frame.title = box.dataset.title ?? '';
    frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen; clipboard-write';
    frame.allowFullscreen = true;
    frame.referrerPolicy = 'strict-origin-when-cross-origin';

    stage.replaceChildren(frame);
    box.classList.add('is-playing');
    // The button that had focus is gone; keep keyboard users in the player.
    frame.focus();
}

document.querySelectorAll('[data-story-video]').forEach((box) => {
    box.querySelector('[data-video-play]')?.addEventListener('click', () => play(box));
});
