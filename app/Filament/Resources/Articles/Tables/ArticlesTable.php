<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Enums\Locale;
use App\Enums\Permission;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Support\QuickEdit;
use App\Filament\Support\PhoneFriendly;
use App\Filament\Support\StatusPresenter;
use App\Filament\Support\TaxonomyLabels;
use App\Models\Article;
use App\Models\User;
use App\Support\Media\HeroImages;
use App\Support\ViewCount;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // WordPress-like (asked for on 2026-12-02): title, section, author, status, views, date. A phone (390 px)
            // fits one headline, a compact status and the row button; every other column starts at md.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->addSelect([
                'views_total' => self::viewsTotal(),
                'first_published_at' => self::firstPublishedAt(),
            ]))
            ->columns([
                // Empty, except in the row open for quick edit, where it holds the form (WordPress-like, no pop-up).
                ViewColumn::make('quick_edit')
                    ->label('')
                    ->view('filament.tables.quick-edit-cell')
                    ->disabledClick()
                    ->extraHeaderAttributes(['class' => 'sisi-qe-header'])
                    ->extraCellAttributes(['class' => 'sisi-qe-host']),
                ImageColumn::make('hero_image')
                    ->label('')
                    ->state(fn (Article $record): ?string => HeroImages::url($record->hero_image, 'thumb'))
                    ->imageSize(40)
                    ->square()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('md'),
                self::phoneHeadlineColumn(),
                self::titleColumn()->visibleFrom('md'),
                // A journalist's story in a section that is no longer theirs says so here.
                TextColumn::make('category')
                    ->label(__('Category'))
                    ->state(fn (Article $record): string => $record->category->nameIn(Locale::current()))
                    ->description(fn (Article $record): ?string => self::notYourSection($record))
                    ->toggleable()
                    ->visibleFrom('md'),
                TextColumn::make('author.name')
                    ->label(__('Author'))
                    ->toggleable()
                    ->visible(fn (): bool => auth()->user()->hasPermission(Permission::EditAllStories))
                    ->visibleFrom('md'),
                self::versionsColumn(),
                // Same compact figure readers see ("1.2K" / "1.2 ألف"); the exact one on hover.
                TextColumn::make('views_total')
                    ->label(__('Views'))
                    ->formatStateUsing(fn ($state): string => ViewCount::compact((int) $state, self::panelLocale()))
                    ->tooltip(fn (Article $record): string => ViewCount::full((int) $record->views_total, self::panelLocale()))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable()
                    ->visibleFrom('lg'),
                IconColumn::make('is_breaking')
                    ->label(__('Breaking'))
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('md'),
                // A published story shows when it went (or goes) live, any other when it was last edited.
                TextColumn::make('date')
                    ->label(__('Date'))
                    ->state(fn (Article $record): CarbonImmutable => self::date($record))
                    ->dateTime(fn (): string => StatusPresenter::dateFormat(), StatusPresenter::TIMEZONE)
                    ->description(fn (Article $record): string => $record->first_published_at !== null ? __('Published') : __('Last edited'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(self::dateSql().' '.($direction === 'asc' ? 'asc' : 'desc'), self::dateBindings()))
                    ->visibleFrom('md'),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw(self::dateSql().' desc', self::dateBindings()))
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status (any language)'))
                    ->options(collect(TranslationStatus::cases())->mapWithKeys(fn (TranslationStatus $s): array => [$s->value => $s->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('translations', fn (Builder $t) => $t->where('status', $data['value']))
                        : $query),
                SelectFilter::make('category_id')
                    ->label(__('Category'))
                    ->options(fn (): array => TaxonomyLabels::categoryOptions()),
                SelectFilter::make('author_id')
                    ->label(__('Author'))
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->visible(fn (): bool => auth()->user()->hasPermission(Permission::EditAllStories)),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => self::dateRange($query, $data['from'] ?? null, $data['until'] ?? null))
                    ->indicateUsing(fn (array $data): ?string => match (true) {
                        filled($data['from'] ?? null) && filled($data['until'] ?? null) => __('Date: :from to :until', ['from' => $data['from'], 'until' => $data['until']]),
                        filled($data['from'] ?? null) => __('Date: from :from', ['from' => $data['from']]),
                        filled($data['until'] ?? null) => __('Date: until :until', ['until' => $data['until']]),
                        default => null,
                    }),
                TrashedFilter::make()
                    ->visible(fn (): bool => auth()->user()->hasPermission(Permission::PurgeStories)),
            ])
            ->recordClasses(fn (Article $record): ?string => self::isQuickEditing($table, $record) ? 'sisi-qe-row' : null)
            ->recordUrl(fn (Article $record): ?string => $record->trashed() || self::isQuickEditing($table, $record)
                ? null
                : ArticleResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                // Icon only on phones: the whole row is a link too, this just keeps a visible button.
                PhoneFriendly::iconOnPhone(EditAction::make()
                    ->label(fn (Article $record): string => auth()->user()->can('update', $record) ? __('Edit') : __('Open'))
                    ->icon(fn (Article $record): Heroicon => auth()->user()->can('update', $record) ? Heroicon::PencilSquare : Heroicon::Eye)
                    // On a phone only the icon shows, so say what the eye means.
                    ->tooltip(fn (Article $record): string => match (true) {
                        auth()->user()->can('update', $record) => __('Edit this story'),
                        self::notYourSection($record) !== null => __("Read only: this story's section is not one of yours"),
                        default => __('Read only: it is with the Editor-in-chief, or published'),
                    })),
                // Reviewers only: headline, section, author and published/draft without opening the story.
                PhoneFriendly::iconOnPhone(QuickEdit::make()->link()),
                // Rare, destructive moves live behind one icon so the row never outgrows a laptop screen.
                ActionGroup::make([
                    RestoreAction::make(),
                    ArticleResource::deleteAction(),
                ]),
            ]);
    }

    private static function isQuickEditing(Table $table, Article $record): bool
    {
        $open = $table->getLivewire()->quickEditId ?? null;

        return $open !== null && (string) $open === (string) $record->getKey();
    }

    /**
     * Phones only: the Arabic headline, or the English one when the story has no Arabic version.
     * Searching still goes through the title column (hidden, not removed, on a phone).
     */
    private static function phoneHeadlineColumn(): TextColumn
    {
        return TextColumn::make('headline')
            ->label(__('Headline'))
            ->state(fn (Article $record): ?string => ($record->translation(Locale::Ar) ?? $record->translation(Locale::En))?->title)
            ->placeholder('-')
            ->description(fn (Article $record): ?string => self::notYourSection($record))
            ->weight('bold')
            ->wrap()
            ->lineClamp(3)
            // Takes every pixel the status badges and the row button leave over.
            ->grow()
            ->extraAttributes(['dir' => 'auto', 'class' => 'sisi-headline'])
            ->hiddenFrom('md');
    }

    /**
     * "Not your section" for a journalist's own story in a section an admin took away (they may open it, not change
     * it); null for everyone and everything else. Reviewers write everywhere, so they never pay for the lookup.
     */
    private static function notYourSection(Article $record): ?string
    {
        $user = auth()->user();

        return $user->hasPermission(Permission::EditAllStories) || $user->canWriteIn($record->category_id) ? null : __('Not your section');
    }

    /**
     * One headline, like WordPress: the Arabic one, or the English one when there is no Arabic version (the status
     * badges already say which languages exist; a second headline per row made the list twice as tall). Search
     * looks in both languages.
     */
    private static function titleColumn(): TextColumn
    {
        return TextColumn::make('title')
            ->label(__('Title'))
            ->state(fn (Article $record): ?string => ($record->translation(Locale::Ar) ?? $record->translation(Locale::En))?->title)
            ->placeholder('-')
            ->wrap()
            ->lineClamp(2)
            ->extraAttributes(['dir' => 'auto', 'class' => 'sisi-headline sisi-headline--wide'])
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                'translations',
                fn (Builder $t) => $t->where('title', 'like', '%'.addcslashes($search, '%_\\').'%'),
            ));
    }

    /** Reads summed over both languages: each version keeps its running total in view_count (App\Services\ViewCounter). */
    private static function viewsTotal(): QueryBuilder
    {
        return DB::table('article_translations')
            ->whereColumn('article_translations.article_id', 'articles.id')
            ->selectRaw('COALESCE(SUM(article_translations.view_count), 0)');
    }

    private static function panelLocale(): Locale
    {
        return Locale::tryFrom(app()->getLocale()) ?? Locale::Ar;
    }

    /** When the story first went (or goes) live in either language; null while nothing is published. */
    private static function firstPublishedAt(): QueryBuilder
    {
        return DB::table('article_translations')
            ->whereColumn('article_translations.article_id', 'articles.id')
            ->where('article_translations.status', TranslationStatus::Published->value)
            ->selectRaw('MIN(article_translations.published_at)');
    }

    /** The date column as SQL (sorting and the date filter); plain subquery + COALESCE, so MySQL, MariaDB and SQLite agree. */
    private static function dateSql(): string
    {
        return 'COALESCE(('.self::firstPublishedAt()->toSql().'), articles.updated_at)';
    }

    /** @return list<mixed> */
    private static function dateBindings(): array
    {
        return self::firstPublishedAt()->getBindings();
    }

    private static function date(Article $record): CarbonImmutable
    {
        return CarbonImmutable::parse($record->first_published_at ?? $record->updated_at, config('app.timezone'));
    }

    /** Whole Cairo days, from the start of $from to the end of $until. */
    private static function dateRange(Builder $query, ?string $from, ?string $until): Builder
    {
        if (filled($from)) {
            $start = CarbonImmutable::parse($from, StatusPresenter::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));
            $query->whereRaw(self::dateSql().' >= ?', [...self::dateBindings(), $start->format('Y-m-d H:i:s')]);
        }
        if (filled($until)) {
            $end = CarbonImmutable::parse($until, StatusPresenter::TIMEZONE)->endOfDay()->setTimezone(config('app.timezone'));
            $query->whereRaw(self::dateSql().' <= ?', [...self::dateBindings(), $end->format('Y-m-d H:i:s')]);
        }

        return $query;
    }

    /**
     * One badge per language, stacked: two separate status columns pushed the row actions off screen.
     * A published version whose date is still ahead reads "Scheduled for ..." in its own colour.
     * The state is "locale:status:scheduled-timestamp" because a badge formatter only receives the state.
     */
    private static function versionsColumn(): TextColumn
    {
        return TextColumn::make('versions')
            ->label(__('Status'))
            ->badge()
            // On a phone the widest badge ("AR · Scheduled for 15 Oct, 09:30") breaks onto two lines: see admin-styles.
            ->listWithLineBreaks()
            ->state(fn (Article $record): array => array_map(function (Locale $locale) use ($record): string {
                $translation = $record->translation($locale);

                return implode(':', [
                    $locale->value,
                    $translation?->status->value ?? '',
                    StatusPresenter::isScheduled($translation) ? $translation->published_at->getTimestamp() : '',
                ]);
            }, Locale::cases()))
            ->formatStateUsing(function (string $state): string {
                [$locale, $status, $scheduledAt] = explode(':', $state, 3);

                return strtoupper($locale).' · '.($scheduledAt !== ''
                    ? __('Scheduled for :date', ['date' => StatusPresenter::when(CarbonImmutable::createFromTimestamp((int) $scheduledAt))])
                    : StatusPresenter::label(TranslationStatus::tryFrom($status)));
            })
            ->color(function (string $state): string {
                [, $status, $scheduledAt] = explode(':', $state, 3);

                return $scheduledAt !== ''
                    ? StatusPresenter::SCHEDULED_COLOR
                    : StatusPresenter::color(TranslationStatus::tryFrom($status));
            });
    }
}
