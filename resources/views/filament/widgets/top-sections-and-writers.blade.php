@php
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-widgets::widget>
    <x-filament::section :icon="Heroicon::OutlinedTrophy" compact>
        <x-slot name="heading">{{ __('Reads by section and writer') }}</x-slot>

        <x-filament::tabs class="sisi-tabs-gap">
            @foreach ($periods as $value => $label)
                <x-filament::tabs.item :active="$days === $value" wire:click="setDays({{ $value }})">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        <div class="sisi-two-cols">
            @foreach ($lists as $heading => $rows)
                <div>
                    <h3 class="sisi-list-heading">{{ $heading }}</h3>
                    @if ($rows === [])
                        <p class="sisi-empty">{{ __('No reads counted yet.') }}</p>
                    @else
                        @php($max = max(array_column($rows, 'reads')) ?: 1)
                        <ol class="sisi-bar-list">
                            @foreach ($rows as $row)
                                <li>
                                    <div class="sisi-bar-row">
                                        <span>{{ $loop->iteration }}. {{ $row['name'] }}</span>
                                        <span class="sisi-num">{{ number_format($row['reads']) }}</span>
                                    </div>
                                    <div class="sisi-bar"><div style="width: {{ round($row['reads'] / $max * 100) }}%"></div></div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
