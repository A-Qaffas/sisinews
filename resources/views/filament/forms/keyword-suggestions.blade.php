{{--
    Keyword chips under the keyword box (App\Filament\Support\Taxonomy\TagKeywords). Runs entirely in the browser, so
    typing the story costs the server nothing:
    - "In this story": existing keywords whose words appear in a headline, summary or story text (either language).
      Matching ignores diacritics, tatweel and the alef/yaa/taa-marbuta spellings. Never added on its own: one click adds.
    - "Add the selected words": select a word or phrase in the story or a headline, then one click makes it a keyword.
    Both add to the box's own state ($statePath); the box shows the new keyword at once and the form saves it.
--}}
<div
    x-data="{
        names: @js($names),
        statePath: @js($statePath),
        found: [],
        selected: '',
        timer: null,
        norm(text) {
            return (text || '').toLowerCase().normalize('NFKC')
                .replace(/[ً-ٰٟـ]/g, '')
                .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
                .replace(/\s+/g, ' ');
        },
        chosen() {
            return ($wire.$get(this.statePath) || []).map((name) => this.norm(name).trim());
        },
        storyText() {
            const form = this.$root.closest('form') || document;
            const parts = [...form.querySelectorAll('.fi-fo-rich-editor .ProseMirror')].map((editor) => editor.textContent);
            form.querySelectorAll('input[type=text], textarea').forEach((field) => {
                if (! this.$root.parentElement.contains(field) && ! field.closest('.fi-fo-tags-input')) parts.push(field.value);
            });

            return ' ' + this.norm(parts.join(' \n ')) + ' ';
        },
        scan() {
            const text = this.storyText();
            const chosen = this.chosen();
            const hits = [];
            for (const name of this.names) {
                const key = this.norm(name).trim();
                if (key.length < 3 || chosen.includes(key) || hits.some((hit) => hit.key === key)) continue;
                const latin = /^[a-z0-9 .\-]+$/.test(key);
                const count = latin
                    ? (text.match(new RegExp('(^|[^a-z0-9])' + key.replace(/[.\-]/g, '\\$&') + '(?=$|[^a-z0-9])', 'g')) || []).length
                    : text.split(key).length - 1;
                if (count > 0) hits.push({ name, key, count });
            }
            this.found = hits.sort((a, b) => b.count - a.count).slice(0, 10);
        },
        later() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.scan(), 400);
        },
        add(name) {
            name = (name || '').replace(/\s+/g, ' ').trim().slice(0, 120);
            if (name === '') return;
            const state = $wire.$get(this.statePath) || [];
            if (! state.map((item) => this.norm(item).trim()).includes(this.norm(name).trim())) {
                $wire.$set(this.statePath, [...state, name], false);
            }
            this.selected = '';
            this.$nextTick(() => this.scan());
        },
        watchSelection() {
            const selection = window.getSelection();
            const text = (selection?.toString() || '').replace(/\s+/g, ' ').trim();
            const node = selection?.anchorNode;
            const inStory = node && (node.nodeType === 1 ? node : node.parentElement)?.closest?.('.fi-fo-rich-editor .ProseMirror');
            this.selected = inStory && text.length >= 2 && text.length <= 60 ? text : '';
        },
    }"
    x-init="scan(); setTimeout(() => scan(), 1000); setTimeout(() => scan(), 3000); $root.closest('form')?.addEventListener('input', () => later())"
    x-on:selectionchange.document="watchSelection()"
    class="sisi-keyword-chips"
>
    <template x-if="selected">
        <div class="sisi-keyword-row">
            <button type="button" class="sisi-keyword-chip sisi-keyword-chip--selection" x-on:mousedown.prevent x-on:click="add(selected)">
                <span aria-hidden="true">+</span>
                <span>{{ __('Add the selected words as a keyword:') }}</span>
                <bdi class="font-semibold" x-text="selected"></bdi>
            </button>
        </div>
    </template>

    <template x-if="found.length">
        <div class="sisi-keyword-row">
            <span class="sisi-keyword-label">{{ __('In this story:') }}</span>
            <template x-for="hit in found" x-bind:key="hit.key">
                <button type="button" class="sisi-keyword-chip" x-on:click="add(hit.name)" x-bind:title="@js(__('Add as a keyword'))">
                    <span aria-hidden="true">+</span>
                    <bdi x-text="hit.name"></bdi>
                </button>
            </template>
        </div>
    </template>
</div>
