<?php

namespace App\Filament\Resources\Articles\Support;

use App\Models\Article;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * How long a story stays in the breaking-news bar. The editor picks a duration on the story form (owner, 2026-12-02:
 * "we decide how long it runs and when it disappears"); this turns the choice into Article::breaking_until. A flag
 * always gets an end time, so nothing stays in the bar because someone forgot to clear it.
 */
final class BreakingDuration
{
    /** Ready-made choices, in minutes. The newsroom's habit was two to three hours. */
    public const MINUTES = [30, 60, 120, 180];

    public const DEFAULT_MINUTES = 120;

    /** The story stays until the end time it already has (editing a story that is in the bar now). */
    public const KEEP = 'keep';

    /** The editor types the end time. */
    public const CUSTOM = 'custom';

    public static function label(int $minutes): string
    {
        return match ($minutes) {
            30 => __('30 minutes'),
            60 => __('1 hour'),
            120 => __('2 hours'),
            180 => __('3 hours'),
            default => trans_choice(':count minutes', $minutes),
        };
    }

    /**
     * The end time to store for the submitted choice, or $current when the editor keeps it. A request that names no
     * choice (an older client, a test) keeps a typed future end time and otherwise gets the default.
     *
     * @throws ValidationException
     */
    public static function resolve(?string $choice, mixed $typedUntil, ?Article $article): Carbon
    {
        $choice = $choice === '' ? null : $choice;

        if ($choice === self::KEEP && $article?->isBreakingNow()) {
            return $article->breaking_until;
        }

        if ($choice === self::CUSTOM || ($choice === null && filled($typedUntil))) {
            $until = filled($typedUntil) ? Carbon::parse($typedUntil) : null;

            if ($until === null || ! $until->isFuture()) {
                throw ValidationException::withMessages(['data.breaking_until' => __('Choose an end time in the future.')]);
            }

            return $until;
        }

        $minutes = $choice === null ? self::DEFAULT_MINUTES : filter_var($choice, FILTER_VALIDATE_INT);

        if (! in_array($minutes, self::MINUTES, true)) {
            throw ValidationException::withMessages(['data.breaking_for' => __('Choose how long the story stays in the breaking bar.')]);
        }

        return now()->addMinutes($minutes);
    }
}
