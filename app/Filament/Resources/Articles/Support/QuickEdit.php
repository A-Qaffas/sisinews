<?php

namespace App\Filament\Resources\Articles\Support;

use App\Editorial\EditorialWorkflow;
use App\Editorial\Transition;
use App\Enums\Locale;
use App\Enums\Permission;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Schemas\ArticleForm;
use App\Filament\Support\StatusPresenter;
use App\Filament\Support\WorkflowOutcome;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\User;
use App\Support\Slugger;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Quick edit" in the story list, like WordPress: the row itself opens into a small form (headline, section, author,
 * published/draft), with no pop-up and no other page. Reviewers only (stories.publish), as the newsroom asked on
 * 2026-12-02: the people who review, not the people whose work is reviewed. Every check of the full form still applies: fields go through ArticleWriter (policy
 * per part), and status moves only through EditorialWorkflow, so each one is audited like a button on the edit page.
 */
final class QuickEdit
{
    public const PUBLISH = 'publish';

    public const DRAFT = 'draft';

    public const KEEP = 'keep';

    /** The row button: opens the editor in the row itself (ListArticles::openQuickEdit), like WordPress. */
    public static function make(): Action
    {
        return Action::make('quickEdit')
            ->label(__('Quick edit'))
            ->icon(Heroicon::Bolt)
            ->visible(fn (Article $record): bool => self::allowed(self::user(), $record))
            ->action(fn (Article $record, $livewire) => $livewire->openQuickEdit($record->getKey()));
    }

    /**
     * The fields shown in the row. Native selects: a searchable dropdown would be cut off by the table's
     * scroll box, and a newsroom has few sections and writers.
     *
     * @return array<int, Grid>
     */
    public static function components(Article $record): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->schema([
                ...array_map(fn (Locale $locale) => self::titleInput($record, $locale), Locale::cases()),
                Select::make('category_id')
                    ->label(__('Category'))
                    ->options(fn (): array => ArticleAccess::categoryOptions(self::user(), $record))
                    ->required()
                    ->native(),
                Select::make('author_id')
                    ->label(__('Author'))
                    ->options(fn (): array => ArticleForm::authorOptions($record))
                    ->required()
                    ->native()
                    ->visible(fn (): bool => self::user()->hasPermission(Permission::EditAllStories)),
                ...array_map(fn (Locale $locale) => self::statusSelect($record, $locale), Locale::cases()),
            ]),
        ];
    }

    public static function allowed(User $user, Article $article): bool
    {
        return ! $article->trashed() && $user->hasPermission(Permission::PublishStories) && $user->can('update', $article);
    }

    /** @return array<string, mixed> */
    public static function state(Article $record): array
    {
        $state = ['category_id' => $record->category_id, 'author_id' => $record->author_id];
        foreach (Locale::cases() as $locale) {
            $state["{$locale->value}_title"] = $record->translation($locale)?->title;
            $state["{$locale->value}_status"] = self::KEEP;
        }

        return $state;
    }

    private static function titleInput(Article $record, Locale $locale): TextInput
    {
        return TextInput::make("{$locale->value}_title")
            ->label(__(':language title', ['language' => StatusPresenter::language($locale)]))
            ->required()
            ->maxLength(255)
            ->columnSpan(['xl' => 2])
            ->extraInputAttributes(['dir' => $locale->dir(), 'lang' => $locale->value])
            ->visible(fn (): bool => $record->translation($locale) !== null)
            ->disabled(fn (): bool => ! ArticleAccess::canEditTranslation(self::user(), $record, $locale));
    }

    private static function statusSelect(Article $record, Locale $locale): Select
    {
        $translation = $record->translation($locale);
        $language = StatusPresenter::language($locale);

        return Select::make("{$locale->value}_status")
            ->label(__(':language status', ['language' => $language]))
            ->options(fn (): array => self::statusOptions($translation))
            ->selectablePlaceholder(false)
            ->native()
            ->visible($translation !== null);
    }

    /**
     * "Keep" (the current state, by name) plus the moves that make sense from there: publish anything that is not
     * live, and send a live or unpublished version back to draft. A version waiting for review cannot be "draft"
     * without a note to its author: that is "Request changes", on the edit page.
     *
     * @return array<string, string>
     */
    private static function statusOptions(?ArticleTranslation $translation): array
    {
        if ($translation === null) {
            return [];
        }

        $options = [self::KEEP => __('Keep: :status', ['status' => StatusPresenter::stateLabel($translation)])];
        if ($translation->status !== TranslationStatus::Published) {
            $options[self::PUBLISH] = __('Publish now');
        }
        if (in_array($translation->status, [TranslationStatus::Published, TranslationStatus::Archived], true)) {
            $options[self::DRAFT] = __('Back to draft (off the site)');
        }

        return $options;
    }

    /**
     * Saves the row. False when nothing could be saved (the reason is already on screen), so the row stays open.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(Article $record, array $data): bool
    {
        $user = self::user();
        abort_unless(self::allowed($user, $record), 403);
        $record->load('translations');

        try {
            app(ArticleWriter::class)->update($record, self::writerData($record, $data), $user);
        } catch (ValidationException $exception) {
            WorkflowOutcome::refuse(collect($exception->errors())->flatten()->implode(' '));

            return false;
        }

        $record->load('translations');
        $moved = [];
        foreach (Locale::cases() as $locale) {
            $target = $data["{$locale->value}_status"] ?? self::KEEP;
            $translation = ArticleAccess::translation($record, $locale);
            if ($translation === null || $target === self::KEEP) {
                continue;
            }

            $language = StatusPresenter::language($locale);
            $ok = WorkflowOutcome::run(
                fn () => DB::transaction(fn () => self::move($translation, $target, $user)),
                $target === self::PUBLISH
                    ? __(':language version published', ['language' => $language])
                    : __(':language version moved back to draft', ['language' => $language]),
            );
            $moved[] = $ok;
        }

        if ($moved === []) {
            Notification::make()->success()->title(__('Saved'))->send();
        }

        // A refused move (its reason is on screen) keeps the row open, so it can be fixed or cancelled.
        return ! in_array(false, $moved, true);
    }

    /** The audited moves behind "Publish now" and "Back to draft". */
    private static function move(ArticleTranslation $translation, string $target, User $user): void
    {
        $workflow = app(EditorialWorkflow::class);

        if ($target === self::PUBLISH) {
            if ($translation->status === TranslationStatus::Archived) {
                $workflow->reopen($translation, $user);
            }
            in_array($translation->status, Transition::Submit->allowedFrom(), true)
                ? $workflow->publishNow($translation, $user)
                : $workflow->approve($translation, $user);

            return;
        }

        if ($translation->status === TranslationStatus::Published) {
            $workflow->archive($translation, $user);
        }
        if ($translation->status === TranslationStatus::Archived) {
            $workflow->reopen($translation, $user);
        }
    }

    /**
     * What ArticleWriter::update() expects from the full form: each existing version's fields as they are, with the
     * new headline, and the shell's breaking flags as they are (the writer clears "breaking until" without them).
     * Tags, picture and the other fields are left out, so they are left alone.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function writerData(Article $record, array $data): array
    {
        $out = [
            'category_id' => $data['category_id'] ?? $record->category_id,
            'is_breaking' => $record->is_breaking,
            'breaking_until' => $record->breaking_until,
        ];
        if (filled($data['author_id'] ?? null)) {
            $out['author_id'] = $data['author_id'];
        }

        foreach (Locale::cases() as $locale) {
            $translation = $record->translation($locale);
            $title = $data["{$locale->value}_title"] ?? null;
            if ($translation === null || blank($title)) {
                continue;
            }

            $fields = $translation->only(['title', 'slug', 'excerpt', 'body', 'hero_caption', 'meta_description']);
            // The slug follows the headline only while it was the headline's own (the edit form's rule).
            if ($fields['slug'] === Slugger::make((string) $fields['title'])) {
                $fields['slug'] = '';
            }
            $out[$locale->value] = [...$fields, 'title' => $title];
        }

        return $out;
    }

    private static function user(): User
    {
        return auth()->user();
    }
}
