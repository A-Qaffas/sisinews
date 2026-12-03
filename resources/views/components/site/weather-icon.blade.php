{{--
  Simple line icons for the top bar's weather (App\Services\InfoBar::icon()), drawn for this site on a 24 x 24 grid
  in the text colour. Decorative: the temperature's label says the same in words.
--}}
@props(['name'])
@php
    $sun = '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>';
    $moon = '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>';
    $cloud = '<path d="M7 18h10.5a4 4 0 0 0 .4-8 6 6 0 0 0-11.6 1.6A3.2 3.2 0 0 0 7 18z"/>';
    $smallSun = '<path d="M8 3v1.2M3.3 5.3l.9.9M2 10h1.2M12.7 5.3l-.9.9"/><path d="M5.2 11.4A3 3 0 1 1 10.6 8"/>';
    $smallMoon = '<path d="M10.4 7.6A4 4 0 0 1 5 3.2a4 4 0 0 0 .2 8"/>';
    $cloudHigh = '<path d="M7 15h10.5a4 4 0 0 0 .4-8 6 6 0 0 0-11.6 1.6A3.2 3.2 0 0 0 7 15z"/>';
    $shapes = [
        'clear' => $sun,
        'clear-night' => $moon,
        'partly' => $smallSun.'<path d="M9 20h8.5a3.5 3.5 0 0 0 .3-7 5 5 0 0 0-9.6 1.3A2.9 2.9 0 0 0 9 20z"/>',
        'partly-night' => $smallMoon.'<path d="M9 20h8.5a3.5 3.5 0 0 0 .3-7 5 5 0 0 0-9.6 1.3A2.9 2.9 0 0 0 9 20z"/>',
        'cloudy' => $cloud,
        'fog' => '<path d="M4 8h16M3 12h18M5 16h14M8 20h8"/>',
        'rain' => $cloudHigh.'<path d="M8 18l-1 3M12 18l-1 3M16 18l-1 3"/>',
        'snow' => $cloudHigh.'<path d="M8 19h.01M12 21h.01M16 19h.01M10 22h.01M14 22.5h.01"/>',
        'thunder' => $cloudHigh.'<path d="M12.5 15l-2 3.5h3l-2 3.5"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'wx-icon']) }} viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $shapes[$name] ?? $sun !!}</svg>
