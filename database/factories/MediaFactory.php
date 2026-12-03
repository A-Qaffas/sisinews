<?php

namespace Database\Factories;

use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A library row only; tests that need the file put one on the faked public disk at the same path.
 *
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    protected $model = Media::class;

    public function definition(): array
    {
        return [
            'path' => 'articles/'.fake()->unique()->lexify('????????????').'.jpg',
            'alt_ar' => 'صورة '.fake()->word(),
            'alt_en' => 'Picture of '.fake()->word(),
            'keywords' => null,
            'width' => 1200,
            'height' => 800,
            'size' => 120000,
        ];
    }

    public function hidden(): static
    {
        return $this->afterMaking(fn (Media $media) => $media->hidden_at = now());
    }
}
