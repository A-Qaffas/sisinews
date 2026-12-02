{{--
  Breaking-news bar: the last child of <body>, sticky at the bottom of the window. Being in the page flow, it never
  hides the end of the page: at the bottom of the footer it simply sits under it. Logic in App\View\Components\Site\BreakingBar.
--}}
<aside class="breaking-bar" id="breaking-bar" data-breaking-bar data-breaking-key="{{ $dismissKey() }}" aria-label="{{ __('layout.breaking_label') }}">
    <div class="container-site breaking-bar__inner">
        <span class="breaking-bar__label">{{ __('layout.breaking') }}</span>
        <a class="breaking-bar__link" href="{{ $story->url() }}">{{ $story->title }}</a>
        <button type="button" class="breaking-bar__close" data-breaking-close aria-label="{{ __('layout.breaking_close') }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>
</aside>
{{-- Runs before the next paint, so a bar the reader closed earlier in this visit does not flash on every page. --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try{var b=document.getElementById('breaking-bar');if(sessionStorage.getItem('sn-breaking-closed')===b.dataset.breakingKey)b.hidden=true}catch(e){}</script>
