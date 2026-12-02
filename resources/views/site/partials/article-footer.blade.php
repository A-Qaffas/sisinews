@php
    // Each tag links to its page in this language (App\Http\Controllers\Site\TagController); one without a name here is skipped.
    $tagLinks = $article->tags
        ->map(fn ($tag) => ['name' => $tag->nameIn($locale), 'url' => $tag->urlIn($locale)])
        ->filter(fn (array $tag) => filled($tag['name']) && $tag['url'] !== null)
        ->unique('name')
        ->values();
@endphp

@if ($tagLinks->isNotEmpty())
    <ul class="sn-tags" aria-label="{{ __('article.tags') }}">
        @foreach ($tagLinks as $tag)
            <li><a href="{{ $tag['url'] }}" rel="tag">{{ $tag['name'] }}</a></li>
        @endforeach
    </ul>
@endif

@if ($alternate)
    <aside class="sn-alt">
        <p>{{ __('article.also_available.'.$alternate->locale->value) }}</p>
        <a href="{{ $alternate->url() }}" hreflang="{{ $alternate->locale->value }}" lang="{{ $alternate->locale->value }}"
           dir="{{ $alternate->locale->dir() }}">{{ $alternate->title }}</a>
    </aside>
@endif
