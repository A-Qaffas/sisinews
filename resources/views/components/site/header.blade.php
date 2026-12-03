@php
    $home = route('home', ['locale' => $locale->value]);
    $other = $locale->other();
    $activeSlug = $currentCategorySlug();
@endphp
<header>
    <div class="topbar on-dark">
        {{-- relative: the prayer-times panel hangs from this row, outside the info strip that may scroll sideways on phones. --}}
        <div class="container-site relative flex items-center justify-between gap-4 py-1.5">
            @php
                $info = $info();
            @endphp
            <div @class(['infobar' => $info !== null, 'min-w-0'])>
                <span @class(['infobar-item' => $info !== null])>
                    {{-- Phones with the info items: day and month only, so the weather and the next prayer fit beside it. --}}
                    <time datetime="{{ now(config('site.timezone'))->toDateString() }}">@if ($info)<span class="sm:hidden">{{ $today('j F') }}</span><span class="hidden sm:inline">{{ $today() }}</span>@else{{ $today() }}@endif</time>
                    @if ($info['hijri'] ?? null)
                        <span class="infobar-sub hidden lg:inline">{{ $info['hijri'] }}</span>
                    @endif
                </span>
                @if ($info)
                    @if ($weather = $info['weather'])
                        <span class="infobar-item" title="{{ __('layout.info.weather.title', ['label' => $weather['label'], 'temp' => $weather['temp']]) }}">
                            <x-site.weather-icon :name="$weather['icon']" />
                            <span dir="ltr">{{ $weather['temp'] }}°</span>
                            <span class="sr-only">{{ __('layout.info.weather.title', ['label' => $weather['label'], 'temp' => $weather['temp']]) }}</span>
                        </span>
                    @endif

                    {{-- A <details> opens without JavaScript; nav-more.js only closes it on a click elsewhere or Escape. --}}
                    <details class="infobar-item prayers" data-popover>
                        <summary>
                            <span class="infobar-sub hidden sm:inline">{{ __('layout.info.prayers.next') }}</span>
                            <span class="sr-only sm:hidden">{{ __('layout.info.prayers.next') }}</span>
                            <span>{{ $info['prayers']['next'] }}</span>
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <div class="prayers-panel">
                            <p class="prayers-title">{{ __('layout.info.prayers.title') }}</p>
                            <ol>
                                @foreach ($info['prayers']['list'] as $prayer)
                                    <li @class(['is-next' => $prayer['next']])><span>{{ $prayer['label'] }}</span><time datetime="{{ $prayer['iso'] }}">{{ $prayer['time'] }}</time></li>
                                @endforeach
                            </ol>
                            <p class="prayers-note">{{ __('layout.info.prayers.method') }}</p>
                        </div>
                    </details>

                    @if ($usd = $info['usd'])
                        <span class="infobar-item" title="{{ $usd['manual'] ? __('layout.info.usd.manual', ['time' => $usd['updated']]) : __('layout.info.usd.auto', ['time' => $usd['updated']]) }}">
                            <span class="infobar-sub">{{ __('layout.info.usd.label') }}</span>
                            <span>{{ __('layout.info.usd.value', ['rate' => $usd['rate']]) }}</span>
                        </span>
                    @endif

                    @if ($gold = $info['gold'])
                        <span class="infobar-item" @if ($gold['others'] !== []) title="{{ collect($gold['others'])->map(fn ($price, $karat) => __('layout.info.gold.karat', ['karat' => $karat, 'price' => $price]))->implode(' · ') }}" @endif>
                            <span class="infobar-sub">{{ __('layout.info.gold.label') }}</span>
                            <span>{{ __('layout.info.gold.value', ['price' => $gold['k21']]) }}</span>
                            <span class="infobar-sub">({{ $gold['updated'] }})</span>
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
