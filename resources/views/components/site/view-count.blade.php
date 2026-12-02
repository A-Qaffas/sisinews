{{--
  Eye + compact read count beside a story ("1.2K" / "1.2 ألف"), the full number for screen readers and the tooltip.
  <x-site.view-count :count="$translation->view_count" :locale="$locale" />. Renders nothing before the first read,
  so a fresh story does not say "0".
--}}
@props(['count', 'locale'])
@php($count = (int) $count)
@if ($count > 0)
    @php($full = \App\Support\ViewCount::full($count, $locale))
    <span {{ $attributes->class('view-count') }} title="{{ $full }}"><x-site.icon name="eye" /><span aria-hidden="true">{{ \App\Support\ViewCount::compact($count, $locale) }}</span><span class="sr-only">{{ $full }}</span></span>
@endif
