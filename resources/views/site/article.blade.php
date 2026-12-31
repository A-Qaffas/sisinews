@extends('layouts.site')

@section('title', $translation->title)

@push('head')
    @include('site.partials.article-head')
@endpush

@if ($alternate)
    @section('alternate_url', $alternate->url())
@endif

{{-- A staff preview carries no ads and is not a read. --}}
@unless ($preview)
    @section('ads', 'on')
    @section('seen_story', (string) $translation->getKey())
@endunless

@section('content')
    {{-- Same rule as the home page: the sidebar appears once there is reading data to rank. --}}
    @php($hasSidebar = $mostRead->isNotEmpty())
    <div class="sn-page">
        @if ($preview)
            @include('site.partials.article-preview-banner')
        @endif

        <div @class(['sn-layout', 'sn-layout--aside' => $hasSidebar])>
            <article class="sn-article">
                @include('site.partials.article-header')
                @include('site.partials.article-hero')
                @include('site.partials.article-tools')

                {{-- Staff-written HTML, sanitized by App\Support\HtmlSanitizer when it is saved; the only unescaped output on the page.
                     ReaderCaptions prints each picture's caption (its alt text) under it; ReaderVideos turns video placeholders into players
                     (both applied in ArticleController). --}}
                @unless ($preview)
                    {{-- The in-story ad slot (off unless set in Site settings) goes between two paragraphs, never at the end. --}}
                    @php($body = \App\Support\Html\InlineSlot::afterParagraph($body, \App\Support\Ads::paragraph(), view('site.partials.ad-slot', ['name' => 'article_inline'])->render()))
                @endunless
                <div class="sn-prose">{!! $body !!}</div>

                @unless ($preview)
                    <x-site.ad-slot name="article_end" />
                @endunless

                @include('site.partials.article-footer')
            </article>

            @if ($hasSidebar)
                <aside class="sn-aside" aria-label="{{ __('layout.tabs_label') }}">
                    @include('site.partials.home-sidebar', ['mostRead' => $mostRead, 'latest' => $latest])
                </aside>
            @endif

            @include('site.partials.article-related')
        </div>
    </div>
@endsection
