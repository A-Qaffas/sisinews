<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The picture library (newsroom meeting, 2026-12-02): one row per picture file already on the public disk, so a
 * journalist can find and reuse it instead of uploading it again. The row only describes the file (App\Models\Media);
 * the file itself stays where it was uploaded, and stories keep pointing at its path or URL as before.
 * `sisi:media-backfill` fills the table from the existing stories and folder after this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            // Relative path on the public disk (articles/abc.jpg). 191 chars keeps the unique index inside every
            // MariaDB/MySQL key-length limit with utf8mb4; stored paths are hashes far shorter than that.
            $table->string('path', 191)->unique();
            $table->string('alt_ar', 300)->nullable();
            $table->string('alt_en', 300)->nullable();
            $table->string('keywords', 500)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // "Remove from library" only hides: the file stays because stories may still show it.
            $table->timestamp('hidden_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
