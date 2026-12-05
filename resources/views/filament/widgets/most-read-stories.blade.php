@php
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-widgets::widget>
    <x-filament::section :icon="Heroicon::OutlinedEye" compact>
        <x-slot name="heading">{{ __('Most read') }}</x-slot>
        <x-slot name="description">{{ $note }}</x-slot>

        <x-filament::tabs class="sisi-tabs-gap">
            @foreach ($tabs as $key => $label)
                <x-filament::tabs.item :active="$range === $key" wire:click="setRange('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        @if ($stories === [])
            <p class="sisi-empty">{{ __('No reads counted yet.') }}</p>
        @else
            <div class="sisi-scroll">
                <table class="sisi-reads-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th class="sisi-story">{{ __('Story') }}</th>
                            <th>{{ __('Arabic') }}</th>
                            <th>{{ __('English') }}</th>
                            <th>{{ __('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stories as $story)
                            <tr>
                                <td class="sisi-place">{{ $loop->iteration }}</td>
                                <td class="sisi-title">
                                    <span lang="{{ $story['locale'] }}" dir="{{ $story['locale'] === 'ar' ? 'rtl' : 'ltr' }}">
                                        <a href="{{ $story['url'] }}" target="_blank" rel="noopener">{{ $story['title'] }}</a>
                                    </span>
                                </td>
                                @foreach (['ar', 'en'] as $lang)
                                    <td class="sisi-num">
                                        @if ($story[$lang] === null)
                                            <span class="sisi-muted">—</span>
                                        @else
                                            {{ number_format($story[$lang]) }}
                                            @if ($story[$lang.'_rank'] !== null)
                                                <span class="sisi-muted" title="{{ __('Place in the site\'s Most Read list') }}">#{{ $story[$lang.'_rank'] }}</span>
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                                <td class="sisi-num">
                                    <x-filament::badge color="gray" :icon="Heroicon::OutlinedEye" title="{{ number_format($story['total']) }}">{{ $story['short'] }}</x-filament::badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
