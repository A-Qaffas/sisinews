<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Readership analytics (owner's plan, 2026-12-05). Additive, no backfill: every table starts empty at deploy.
 *
 * - article_hourly_views: reads per language version per UTC hour, written by App\Services\ViewCounter next to the
 *   daily row. Powers the rolling-24-hour Most Read (App\Services\ReadRanking). Pruned after 8 days
 *   (sisi:prune-analytics).
 * - site_daily_traffic: page views and unique visitors per Cairo day and language (App\Http\Middleware\CountSiteTraffic).
 *   Small (two rows a day), kept for good.
 * - site_daily_visitors: one row per visitor per Cairo day, the key being a salted hash (no IP or user agent stored);
 *   only there to tell a new visitor from a returning one today. Pruned after 2 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_hourly_views', function (Blueprint $table): void {
            $table->foreignId('article_translation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('hour'); // UTC, truncated to the hour
            $table->unsignedInteger('views')->default(0);
            $table->primary(['article_translation_id', 'hour']);
            $table->index('hour');
        });

        Schema::create('site_daily_traffic', function (Blueprint $table): void {
            $table->date('day'); // Cairo date
            $table->char('locale', 2);
            $table->unsignedInteger('page_views')->default(0);
            $table->unsignedInteger('visitors')->default(0);
            $table->primary(['day', 'locale']);
        });

        Schema::create('site_daily_visitors', function (Blueprint $table): void {
            $table->date('day'); // Cairo date
            $table->char('hash', 64);
            $table->primary(['day', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_daily_visitors');
        Schema::dropIfExists('site_daily_traffic');
        Schema::dropIfExists('article_hourly_views');
    }
};
