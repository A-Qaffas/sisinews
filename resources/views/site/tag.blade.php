@extends('layouts.site')

@section('title', $stories->currentPage() > 1 ? $name.' - '.__('layout.pagination.page', ['page' => $stories->currentPage()]) : $name)

@push('head')
    <meta name="description" content="{{ __('article.tag_page.description', ['name' => $name, 'site' => config('site.name.'.$locale->value, config('app.name'))]) }}">
    <link rel="canonical" href="{{ $canonical }}">
    @unless ($indexable)
        <meta name="robots" content="noindex, follow">
    @endunless
@endpush

@if ($alternateUrl)
    @section('alternate_url', $alternateUrl)
@endif

@section('content')
    <div class="sn-page">
        <p class="sn-page-kicker">{{ __('article.tag_page.kicker') }}</p>
        <h1 class="section-title sn-page-title">{{ $name }}</h1>

        @if ($stories->isEmpty())
            <div class="sn-empty">
                <h2>{{ __('article.tag_page.empty_title') }}</h2>
                <p>{{ __('article.tag_page.empty_text') }}</p>
                <a href="{{ route('home', ['locale' => $locale->value]) }}">{{ __('article.home') }}</a>
            </div>
        @else
            @php($lead = $stories->currentPage() === 1 ? $stories->first() : null)

            @if ($lead)
                <div class="sn-lead">
                    <x-site.article-card :translation="$lead" variant="lead" :show-excerpt="true" class="lg:flex-row lg:items-center lg:gap-8 lg:[&>.media]:w-3/5 lg:[&>.media]:shrink-0" />
                </div>
            @endif

            @if ($stories->count() > ($lead ? 1 : 0))
                <div class="sn-grid sn-grid--3">
                    @foreach ($stories->slice($lead ? 1 : 0) as $story)
                        <x-site.article-card :translation="$story" variant="card" :show-excerpt="true" />
                    @endforeach
                </div>
            @endif

            {{ $stories->links('vendor.pagination.site') }}
        @endif
    </div>
@endsection
