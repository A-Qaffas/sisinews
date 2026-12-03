{{--
    Picture library grid (App\Filament\Support\MediaPicker). The thumbnails come from MediaSearchController one page at
    a time; clicking one sets the field's state to that picture's id.
--}}
@php
    $statePath = $getStatePath();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            url: @js($getSearchUrl()),
            q: '',
            items: [],
            page: 0,
            more: false,
            loading: false,
            failed: false,
            timer: null,
            async load(reset) {
                if (this.loading) return;
                this.loading = true;
                this.failed = false;
                const page = reset ? 1 : this.page + 1;
                try {
                    const response = await fetch(this.url + '?' + new URLSearchParams({ q: this.q, page }), {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (! response.ok) throw new Error(response.status);
                    const data = await response.json();
                    this.items = reset ? data.items : [...this.items, ...data.items];
                    this.more = data.more;
                    this.page = page;
                } catch (error) {
                    this.failed = true;
                } finally {
                    this.loading = false;
                }
            },
            search() {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.load(true), 350);
            },
        }"
        x-init="load(true)"
        class="sisi-media-picker"
    >
        <input
            type="search"
            x-model="q"
            x-on:input="search()"
            x-on:keydown.enter.prevent="load(true)"
            placeholder="{{ __('Search captions and keywords') }}"
            aria-label="{{ __('Search captions and keywords') }}"
            dir="auto"
            class="sisi-media-search"
        />

        <div class="sisi-media-grid" role="listbox" aria-label="{{ __('Picture library') }}">
            <template x-for="item in items" x-bind:key="item.id">
                <button
                    type="button"
                    role="option"
                    class="sisi-media-tile"
                    x-bind:class="{ 'is-chosen': Number(state) === item.id }"
                    x-bind:aria-selected="Number(state) === item.id"
                    x-bind:title="item.caption || ''"
                    x-on:click="state = item.id"
                >
                    <img x-bind:src="item.thumb" x-bind:alt="item.caption || ''" loading="lazy" decoding="async" />
                    <span class="sisi-media-caption" dir="auto" x-text="item.caption || ''"></span>
                </button>
            </template>
        </div>

        <p class="sisi-media-note" x-show="! loading && ! failed && items.length === 0">{{ __('No picture matches. Try another word, or upload the picture.') }}</p>
        <p class="sisi-media-note" x-show="failed" x-cloak>{{ __('The library could not be loaded. Try again.') }}</p>
        <p class="sisi-media-note" x-show="loading" x-cloak>{{ __('Loading…') }}</p>

        <button type="button" class="sisi-media-more" x-show="more && ! loading" x-cloak x-on:click="load(false)">
            {{ __('Show more pictures') }}
        </button>
    </div>

    <style>
        .sisi-media-search {
            width: 100%;
            border: 1px solid rgb(0 0 0 / 0.15);
            border-radius: 0.5rem;
            padding: 0.5rem 0.75rem;
            margin-bottom: 0.75rem;
            font-size: 0.875rem;
        }
        .sisi-media-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(7.5rem, 1fr));
            gap: 0.5rem;
            max-height: 26rem;
            overflow-y: auto;
        }
        .sisi-media-tile {
            position: relative;
            display: block;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            border-radius: 0.375rem;
            background: #EFEBE2;
            outline: 3px solid transparent;
            outline-offset: -3px;
        }
        .sisi-media-tile img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .sisi-media-tile.is-chosen {
            outline-color: #172A3A;
        }
        .sisi-media-tile.is-chosen::after {
            content: '✓';
            position: absolute;
            top: 0.25rem;
            inset-inline-end: 0.25rem;
            width: 1.5rem;
            height: 1.5rem;
            border-radius: 9999px;
            background: #172A3A;
            color: #fff;
            font-size: 0.875rem;
            line-height: 1.5rem;
            text-align: center;
        }
        .sisi-media-caption {
            position: absolute;
            inset-inline: 0;
            bottom: 0;
            padding: 0.125rem 0.25rem;
            background: rgb(23 42 58 / 0.75);
            color: #fff;
            font-size: 0.6875rem;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sisi-media-caption:empty {
            display: none;
        }
        .sisi-media-note {
            margin-top: 0.5rem;
            font-size: 0.875rem;
            color: #4B5B6B;
        }
        .sisi-media-more {
            margin-top: 0.75rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #172A3A;
            text-decoration: underline;
        }
    </style>
</x-dynamic-component>
