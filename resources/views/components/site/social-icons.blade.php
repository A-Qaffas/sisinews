{{--
  The site's own social pages as small round icons (footer, header top bar). $profiles = App\Support\SocialProfiles::profiles().
  The accessible name says where the link goes; the label also shows as a tooltip.
--}}
@props(['profiles', 'size' => 'md'])
<ul {{ $attributes->class(['social-icons', 'social-icons--sm' => $size === 'sm']) }}>
    @foreach ($profiles as $profile)
        <li>
            <a class="social-icon social-icon--{{ $profile['network'] }}" href="{{ $profile['url'] }}" rel="noopener me" target="_blank" title="{{ $profile['label'] }}">
                <x-site.icon :name="$profile['network']" />
                <span class="sr-only">{{ __('layout.social_on', ['network' => $profile['label']]) }}</span>
            </a>
        </li>
    @endforeach
</ul>
