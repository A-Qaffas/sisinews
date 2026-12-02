{{--
  "الحدث الأبرز": the top-event banner under Most Read. $event = App\Services\TopEvent::forLocale() (title, url of the
  keyword's page). Text and brand colours only for now; an image may come later.
--}}
<a class="top-event" href="{{ $event['url'] }}">
    <span class="top-event__kicker">{{ __('layout.top_event') }}</span>
    <span class="top-event__title">{{ $event['title'] }}</span>
    <span class="top-event__more">{{ __('layout.top_event_more') }}
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="top-event__arrow"><path d="m9 6 6 6-6 6"/></svg>
    </span>
</a>
