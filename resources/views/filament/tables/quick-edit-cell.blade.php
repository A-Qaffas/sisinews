{{--
    The story list's quick edit, WordPress-style: the row itself opens into a small form, with no pop-up and no other
    page (App\Filament\Resources\Articles\Support\QuickEdit, ListArticles::openQuickEdit). This cell is empty in every
    other row. In the open row the panel is laid over the whole row (position: absolute, full table width) and the
    spacer below gives the row the panel's height; the row's other cells are hidden (admin-styles, .sisi-qe-row).
--}}
@php
    $livewire = $getLivewire();
    $record = $getRecord();
    $open = $livewire->quickEditId ?? null;
@endphp

@if ($open !== null && (string) $open === (string) $record->getKey() && $livewire->quickEditRecord())
    <div
        class="sisi-qe"
        x-data="{ height: 0 }"
        x-init="
            const panel = $refs.panel;
            height = panel.offsetHeight;
            new ResizeObserver(() => (height = panel.offsetHeight)).observe(panel);
            $nextTick(() => panel.querySelector('input:not([disabled]), select')?.focus());
        "
        x-on:keydown.escape.stop="$wire.cancelQuickEdit()"
    >
        <form x-ref="panel" class="sisi-qe-panel" wire:submit="saveQuickEdit">
            <p class="sisi-qe-heading">{{ __('Quick edit') }}</p>

            {{ $livewire->quickEditForm }}

            <div class="sisi-qe-buttons">
                <x-filament::button type="submit" size="sm" wire:target="saveQuickEdit">
                    {{ __('Save') }}
                </x-filament::button>
                <x-filament::button type="button" color="gray" size="sm" wire:click="cancelQuickEdit">
                    {{ __('Cancel') }}
                </x-filament::button>
            </div>
        </form>

        <div aria-hidden="true" x-bind:style="{ height: height + 'px' }"></div>
    </div>
@endif
