<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The all-time read count shown beside every story (owner, 2026-12-02). article_daily_views stays the source for
 * "most read" rankings; this running total spares every list a SUM over it. App\Services\ViewCounter adds to both in
 * the same request. The backfill copies the history counted so far.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_translations', function (Blueprint $table): void {
            $table->unsignedInteger('view_count')->default(0)->after('published_at');
        });

        DB::table('article_translations')->update([
            'view_count' => DB::raw('(SELECT COALESCE(SUM(v.views), 0) FROM article_daily_views v WHERE v.article_translation_id = article_translations.id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('article_translations', function (Blueprint $table): void {
            $table->dropColumn('view_count');
        });
    }
};
