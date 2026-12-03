{{--
  One video inside a story body (App\Support\Html\ReaderVideos). Click-to-load, like the Live page's player: the page
  ships a poster and a play button only, and resources/js/story-video.js creates the provider's iframe from
  data-embed (a fixed template over a validated id, VideoProvider::embedUrl()) when a reader presses play. Without
  JavaScript the "Watch on" link is the way in. An X post has no script-free player and is a link card.
--}}
@props(['provider', 'ref', 'title'])
@php
    /** @var \App\Enums\VideoProvider $provider */
    $watchUrl = $provider->watchUrl($ref);
    $embedUrl = $provider->embedUrl($ref);
    $poster = $provider->posterUrl($ref);
@endphp
@if ($embedUrl === null)
    <figure class="story-video story-video--card">
        <a class="story-video__card" href="{{ $watchUrl }}" target="_blank" rel="noopener noreferrer nofollow">
            <span class="story-video__card-mark" aria-hidden="true">{{ $provider->label() }}</span>
            <span class="story-video__card-text">
                <strong>{{ __('story_video.card_title', ['provider' => $provider->label()]) }}</strong>
                <span dir="ltr">{{ preg_replace('~^https://~', '', $watchUrl) }}</span>
            </span>
        </a>
    </figure>
@else
    <figure class="story-video story-video--{{ $provider->shape() }}" data-story-video data-embed="{{ $embedUrl }}" data-title="{{ $title }}">
        <div class="story-video__stage" data-video-stage>
            @if ($poster)
                <img class="story-video__poster" src="{{ $poster }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
            @else
                <img class="story-video__mark" src="{{ asset('brand/icon-160.webp') }}" width="160" height="160" alt="" loading="lazy" decoding="async">
            @endif
            <span class="story-video__provider">{{ $provider->label() }}</span>
            {{-- Only useful with JavaScript, so CSS shows it under html.js; without JS the link below is the way in. --}}
            <button type="button" class="story-video__play" data-video-play aria-label="{{ __('story_video.play', ['provider' => $provider->label()]) }}">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l11.1-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z"/></svg>
            </button>
        </div>
        <figcaption class="story-video__caption">
            <a href="{{ $watchUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('story_video.watch_on', ['provider' => $provider->label()]) }}</a>
            <span class="story-video__note">{{ __('story_video.note', ['provider' => $provider->label()]) }}</span>
        </figcaption>
    </figure>
@endif
