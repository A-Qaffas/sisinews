@php
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-widgets::widget>
    <div class="grid gap-6 md:grid-cols-2">
        @foreach ($periods as $heading => $stories)
            <x-filament::section :icon="Heroicon::OutlinedEye" compact>
                <x-slot name="heading">{{ $heading }}</x-slot>

                @if ($stories === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No reads counted yet.') }}</p>
                @else
                    <ol class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($stories as $story)
                            <li class="flex items-center gap-3 py-2">
                                <span class="w-5 shrink-0 text-center text-sm font-bold text-gray-400">{{ $loop->iteration }}</span>
                                <span class="min-w-0 flex-1 truncate text-sm" lang="{{ $story['locale'] }}" dir="{{ $story['locale'] === 'ar' ? 'rtl' : 'ltr' }}">
                                    @if ($story['url'])
                                        <a href="{{ $story['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $story['title'] }}</a>
                                    @else
                                        {{ $story['title'] }}
                                    @endif
                                </span>
                                <x-filament::badge color="gray" :icon="Heroicon::OutlinedEye" title="{{ number_format($story['views']) }}">{{ $story['short'] }}</x-filament::badge>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-widgets::widget>
