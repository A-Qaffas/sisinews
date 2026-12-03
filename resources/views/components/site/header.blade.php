@php
    $home = route('home', ['locale' => $locale->value]);
    $other = $locale->other();
    $activeSlug = $currentCategorySlug();
@endphp
<header>
    <div class="topbar on-dark">
        <div class="container-site flex items-center justify-between gap-4 py-1.5">
            @php
                $info = $info();
            @endphp
            {{-- Date, weather (beside it, as Masrawy does), gold, gold pound, dollar (App\Services\InfoBar; the Hijri date and prayer times are on the home page). On a narrow screen the strip scrolls sideways inside itself. --}}
            <div @class(['infobar' => $info !== null, 'min-w-0'])>
                <span @class(['infobar-item' => $info !== null])>
                    {{-- Phones with the info items: day and month only, so gold and the dollar fit beside it. --}}
                    <time datetime="{{ now(config('site.timezone'))->toDateString() }}">@if ($info)<span class="sm:hidden">{{ $today('j F') }}</span><span class="hidden sm:inline">{{ $today() }}</span>@else{{ $today() }}@endif</time>
                </span>
                @if ($info && ($weather = $info['weather']))
                    <span class="infobar-item" title="{{ __('layout.info.weather.title', ['label' => $weather['label'], 'temp' => $weather['temp']]) }}">
                        <x-site.weather-icon :name="$weather['icon']" />
                        <span dir="ltr" aria-hidden="true">{{ $weather['temp'] }}°</span>
                        <span class="sr-only">{{ __('layout.info.weather.title', ['label' => $weather['label'], 'temp' => $weather['temp']]) }}</span>
                    </span>
                @endif
                @if ($info)
                    @if ($gold = $info['gold'])
                        @php
                            $goldTitle = __($gold['manual'] ? 'layout.info.gold.manual' : 'layout.info.gold.auto', [
                                'time' => $gold['updated'],
                                'prices' => collect($gold['prices'])->map(fn ($price, $karat) => __('layout.info.gold.karat', ['karat' => $karat, 'price' => $price]))
                                    ->when($gold['pound'], fn ($c, $pound) => $c->push(__('layout.info.gold.pound').': '.__('layout.info.gold.value', ['price' => $pound])))->implode(' · '),
                            ]);
                        @endphp
                        {{-- Gold in gold: 21 carat everywhere, the gold pound from lg, 24 carat from xl, 18 from 2xl (all in the tooltip). --}}
                        @foreach ($gold['prices'] as $karat => $price)
                            <span @class(['infobar-item infobar-gold', 'hidden xl:inline-flex' => (string) $karat === '24', 'hidden 2xl:inline-flex' => ! $loop->first && (string) $karat !== '24']) title="{{ $goldTitle }}">
                                <span class="infobar-gold__label">{{ __($loop->first ? 'layout.info.gold.label' : 'layout.info.gold.short', ['karat' => $karat]) }}</span>
                                <strong>{{ __('layout.info.gold.value', ['price' => $price]) }}</strong>
                                @if ($loop->first)
                                    <span class="infobar-sub hidden sm:inline">({{ $gold['updated'] }})</span>
                                @endif
                            </span>
                        @endforeach
                        @if ($gold['pound'])
                            <span class="infobar-item infobar-gold hidden lg:inline-flex" title="{{ $goldTitle }}">
                                <span class="infobar-gold__label">{{ __('layout.info.gold.pound') }}</span>
                                <strong>{{ __('layout.info.gold.value', ['price' => $gold['pound']]) }}</strong>
                            </span>
                        @endif
                    @endif

                    @if ($usd = $info['usd'])
                        <span class="infobar-item" title="{{ $usd['manual'] ? __('layout.info.usd.manual', ['time' => $usd['updated']]) : __('layout.info.usd.auto', ['time' => $usd['updated']]) }}">
                            <span class="infobar-sub">{{ __('layout.info.usd.label') }}</span>
                            <span>{{ __('layout.info.usd.value', ['rate' => $usd['rate']]) }}</span>
                        </span>
                    @endif
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-3 sm:gap-5">
                @if ($socialProfiles = $social())
                    {{-- The site's own pages, small enough not to crowd the date; phones get them in the footer only. --}}
                    <x-site.social-icons :profiles="$socialProfiles" size="sm" class="hidden sm:flex" />
                @endif
                <a class="lang-switch" href="{{ $switchUrl() }}" lang="{{ $other->value }}" hreflang="{{ $other->value }}">{{ $other->label() }}</a>
            </div>
        </div>
    </div>

    <div class="container-site flex items-center justify-between gap-4 py-4 lg:py-5">
        {{-- Masthead credits beside the logo, as Egyptian papers print them; the tagline keeps its place at the far end. --}}
        <div class="flex shrink-0 items-center gap-4 md:min-w-0 md:shrink lg:gap-5">
            <a href="{{ $home }}" class="shrink-0">
                <img src="{{ asset('brand/logo-380.webp') }}" width="380" height="106" alt="{{ config('site.name.'.$locale->value) }}" class="h-9 w-auto md:h-12 lg:h-14">
            </a>
            <x-site.masthead-credits :locale="$locale" :credits="$credits" variant="header" />
        </div>
        <p class="masthead-tagline hidden shrink-0 md:block">{{ config('site.tagline.'.$locale->value) }}</p>
        @unless ($minimal)
            {{-- Below md the Live link folds into the menu, so while something is on air a short one waits beside it. --}}
            <div class="flex items-center gap-1 md:hidden">
                @if ($liveNow() && ! $onLive())
                    <a class="live-quick" href="{{ route('live', ['locale' => $locale->value]) }}"><span class="live-dot live-dot--pulse" aria-hidden="true"></span>{{ __('layout.live') }}<span class="sr-only">({{ __('live.now_streaming') }})</span></a>
                @endif
                <button type="button" class="menu-toggle" data-nav-toggle aria-expanded="false" aria-controls="site-nav">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    <span>{{ __('layout.menu') }}</span>
                </button>
            </div>
        @endunless
    </div>

    @unless ($minimal)
        {{-- Phones: no room beside the logo (the Live link and Menu button sit there), so the credits get a line of their own. --}}
        <x-site.masthead-credits :locale="$locale" :credits="$credits" variant="strip" />

        <nav id="site-nav" class="nav-bar nav-panel on-dark" aria-label="{{ __('layout.primary_nav') }}">
            <div class="container-site flex flex-col lg:flex-row lg:items-center lg:justify-between lg:gap-6">
                @php
                    $sections = $categories();
                    $inBar = array_slice($sections, 0, (int) config('site.nav_sections_in_bar'));
                    $overflow = array_slice($sections, count($inBar));
                    $overflowIsCurrent = in_array($activeSlug, array_column($overflow, 'slug'), true);
                @endphp
                <ul class="nav-list md:flex md:flex-wrap">
                    <li><a class="nav-link" href="{{ $home }}" @if ($onHome()) aria-current="page" @endif>{{ __('layout.home') }}</a></li>
                    @foreach ($inBar as $category)
                        <li><a class="nav-link" href="{{ route('category', ['locale' => $locale->value, 'slug' => $category['slug']]) }}" @if ($activeSlug === $category['slug']) aria-current="page" @endif>{{ $category['name'] }}</a></li>
                    @endforeach
                    {{-- Phones list every section in the menu panel; from md up these wait under "More" at the end. --}}
                    @foreach ($overflow as $category)
                        <li class="md:hidden"><a class="nav-link" href="{{ route('category', ['locale' => $locale->value, 'slug' => $category['slug']]) }}" @if ($activeSlug === $category['slug']) aria-current="page" @endif>{{ $category['name'] }}</a></li>
                    @endforeach
                    <li>
                        <a class="nav-link nav-link--live" href="{{ route('live', ['locale' => $locale->value]) }}" @if ($onLive()) aria-current="page" @endif>
                            {{ __('layout.live') }}
                            @if ($liveNow())<span class="live-dot live-dot--pulse" aria-hidden="true"></span><span class="sr-only">({{ __('live.now_streaming') }})</span>@endif
                        </a>
                    </li>
                    @if ($overflow !== [])
                        <li class="nav-more hidden md:block">
                            <details data-nav-more>
                                <summary @class(['nav-link', 'nav-more__toggle', 'is-current' => $overflowIsCurrent])>
                                    {{ __('layout.more') }}
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                                </summary>
                                <ul class="nav-more__menu" aria-label="{{ __('layout.more_sections') }}">
                                    @foreach ($overflow as $category)
                                        <li><a class="nav-more__link" href="{{ route('category', ['locale' => $locale->value, 'slug' => $category['slug']]) }}" @if ($activeSlug === $category['slug']) aria-current="page" @endif>{{ $category['name'] }}</a></li>
                                    @endforeach
                                </ul>
                            </details>
                        </li>
                    @endif
                </ul>

                <form class="search-form order-first my-3 md:max-w-sm lg:order-last lg:my-0 lg:w-64" role="search" method="get" action="{{ route('search', ['locale' => $locale->value]) }}">
                    <label class="sr-only" for="site-search">{{ __('layout.search_label') }}</label>
                    <input id="site-search" type="search" name="q" required minlength="2" maxlength="100" autocomplete="off" placeholder="{{ __('layout.search_placeholder') }}">
                    <button type="submit" aria-label="{{ __('layout.search') }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    </button>
                </form>
            </div>
        </nav>
    @endunless
</header>
