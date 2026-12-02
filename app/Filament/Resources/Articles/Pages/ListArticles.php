<?php

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Support\NoSectionsNotice;
use App\Filament\Resources\Articles\Support\QuickEdit;
use App\Models\Article;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;

/**
 * @property-read Schema $quickEditForm
 */
class ListArticles extends ListRecords
{
    protected static string $resource = ArticleResource::class;

    /** The story whose row is open for quick edit (QuickEdit), or null. One row at a time, like WordPress. */
    public int|string|null $quickEditId = null;

    /** @var array<string, mixed>|null */
    public ?array $quickEditData = [];

    private ?Article $quickEditRecord = null;

    protected function getHeaderActions(): array
    {
        return [
            // Hidden by the policy for a journalist who has no section yet; the notice below says why.
            CreateAction::make()->label(__('New article')),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(NoSectionsNotice::heading())
                ->description(NoSectionsNotice::body())
                ->warning()
                ->visible(fn (): bool => NoSectionsNotice::applies(auth()->user())),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /** The fields inside the open row (rendered by filament.tables.quick-edit-cell). */
    public function quickEditForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('quickEditData')
            ->components(fn (): array => ($record = $this->quickEditRecord()) ? QuickEdit::components($record) : []);
    }

    public function openQuickEdit(int|string $id): void
    {
        $record = Article::query()->find($id);
        abort_unless($record !== null && QuickEdit::allowed(auth()->user(), $record), 403);

        $this->quickEditId = $record->getKey();
        $this->quickEditRecord = $record;
        $this->cacheSchema('quickEditForm', null);
        $this->quickEditForm->fill(QuickEdit::state($record));
    }

    public function cancelQuickEdit(): void
    {
        $this->quickEditId = null;
        $this->quickEditRecord = null;
        $this->quickEditData = [];
        $this->cacheSchema('quickEditForm', null);
    }

    public function saveQuickEdit(): void
    {
        $record = $this->quickEditRecord();
        if ($record === null) {
            $this->cancelQuickEdit();

            return;
        }

        if (QuickEdit::save($record, $this->quickEditForm->getState())) {
            $this->cancelQuickEdit();
        }
    }

    public function quickEditRecord(): ?Article
    {
        if ($this->quickEditId === null) {
            return null;
        }
        if ($this->quickEditRecord?->getKey() !== $this->quickEditId) {
            $this->quickEditRecord = Article::query()->find($this->quickEditId);
        }

        // The id is a public property: a forged one opens nothing.
        return $this->quickEditRecord !== null && QuickEdit::allowed(auth()->user(), $this->quickEditRecord)
            ? $this->quickEditRecord
            : null;
    }
}
