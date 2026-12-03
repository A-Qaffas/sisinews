{{--
  Cairo prayer times on the home page, at the top of the column beside the slider (owner, 2026-12-03). Computed on the
  server (App\Support\InfoBar\PrayerTimes); $card comes from App\Services\InfoBar::prayerCard(). After Isha it shows
  tomorrow's times with Fajr next.
--}}
<section class="prayer-card" aria-labelledby="prayer-card-title">
    <div class="prayer-card__head">
        <h2 id="prayer-card-title" class="prayer-card__title">{{ __('layout.info.prayers.title') }}</h2>
        @if ($card['tomorrow'])
            <span class="prayer-card__day">{{ __('layout.info.prayers.tomorrow') }}</span>
        @elseif ($card['hijri'])
            <span class="prayer-card__day">{{ $card['hijri'] }}</span>
        @endif
    </div>
    <ol class="prayer-card__list">
        @foreach ($card['list'] as $prayer)
            <li @class(['is-next' => $prayer['next']])>
                <span class="prayer-card__name">{{ $prayer['label'] }}</span>
                <time datetime="{{ $prayer['iso'] }}">{{ $prayer['time'] }}</time>
                @if ($prayer['next'])
                    <span class="sr-only">({{ __('layout.info.prayers.next') }})</span>
                @endif
            </li>
        @endforeach
    </ol>
    <p class="prayer-card__note">{{ __('layout.info.prayers.method') }}</p>
</section>
