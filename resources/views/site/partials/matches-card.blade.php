{{--
  Football matches beside the slider, under the prayer times (owner, 2026-12-30, in the place of "top stories").
  $card comes from App\Services\MatchCard; the home side is first in both reading directions.
--}}
<section class="matches-card" aria-labelledby="matches-card-title">
    <div class="prayer-card__head">
        <h2 id="matches-card-title" class="prayer-card__title">{{ __('layout.matches.title.'.$card['when']) }}</h2>
        <span class="prayer-card__day">{{ $card['date'] }}</span>
    </div>
    <ol class="matches-card__list">
        @foreach ($card['list'] as $match)
            <li @class(['is-live' => $match['state'] === 'in'])>
                <span class="matches-card__league">{{ $match['league'] }}@if ($match['state'] === 'in') <strong class="matches-card__live">{{ __('layout.matches.live') }}</strong>@elseif ($match['state'] === 'post') · {{ __('layout.matches.finished') }}@endif</span>
                <span class="matches-card__team"><bdi>{{ $match['home'] }}</bdi></span>
                <span class="matches-card__mid">
                    @if ($match['state'] === 'off')
                        {{ __('layout.matches.off') }}
                    @elseif ($match['score'])
                        <strong class="matches-card__score"><span>{{ $match['score'][0] }}</span><span aria-hidden="true">-</span><span>{{ $match['score'][1] }}</span></strong>
                    @else
                        <time datetime="{{ $match['iso'] }}">{{ $match['time'] }}</time>
                    @endif
                </span>
                <span class="matches-card__team matches-card__team--away"><bdi>{{ $match['away'] }}</bdi></span>
            </li>
        @endforeach
    </ol>
    <p class="prayer-card__note">{{ __('layout.matches.note') }}</p>
</section>
