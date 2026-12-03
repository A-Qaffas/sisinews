{{--
  One advertising slot: <x-site.ad-slot name="home_middle" /> (or this partial with ['name' => ...] where the HTML is
  needed as a string, as inside a story's text). What it shows is set by an admin in Site settings
  (App\Support\Ads::slot()): nothing (the default; then this renders NOTHING), a Google AdSense unit or a house banner.
  Always labelled "إعلان" / "Advertisement". The box reserves its height before the ad arrives (no layout shift):
  a house banner by its own width/height, an AdSense unit by a min-height per slot in ads.css. An AdSense unit that
  Google leaves unfilled is hidden by CSS. resources/js/ad-slots.js asks AdSense to fill each unit.
  Place it only on pages that opt in with @section('ads', 'on'): an AdSense unit needs the loader the layout prints there.
--}}
@php($ad = \App\Support\Ads::slot($name))
@if ($ad !== null)
    <aside class="ad-slot ad-slot--{{ $ad['kind'] }} ad-slot--{{ str_replace('_', '-', $name) }}" aria-label="{{ __('layout.advertisement') }}">
        <p class="ad-slot__label">{{ __('layout.advertisement') }}</p>
        @if ($ad['kind'] === 'adsense')
            <div class="ad-slot__box">
                <ins class="adsbygoogle" style="display:block" data-ad-client="{{ $ad['client'] }}" data-ad-slot="{{ $ad['unit'] }}" data-ad-format="{{ $name === 'sidebar' ? 'rectangle' : 'auto' }}" data-full-width-responsive="true"></ins>
            </div>
        @else
            <a class="ad-slot__house" href="{{ $ad['link'] }}" rel="sponsored noopener" target="_blank">
                <img src="{{ $ad['image'] }}" alt="{{ $ad['alt'] !== '' ? $ad['alt'] : __('layout.advertisement') }}" @if ($ad['width'] && $ad['height']) width="{{ $ad['width'] }}" height="{{ $ad['height'] }}" @endif loading="lazy" decoding="async">
            </a>
        @endif
    </aside>
@endif
