<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional English hero override (newsroom request, 2026-12-03): a different main picture, with its own caption, for
 * the English edition of a story. NULL = English shows the shared hero_image, as before. Read only through
 * Article::heroImageFor() / ArticleTranslation::heroImage(). On the shell (not on article_translations) because the
 * journalist sets it while writing the Arabic, before the automatic translation creates the English row, and because
 * the translator never writes the shell. Additive, no backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('hero_image_en')->nullable()->after('hero_image');
            $table->string('hero_caption_en')->nullable()->after('hero_image_en');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['hero_image_en', 'hero_caption_en']);
        });
    }
};
