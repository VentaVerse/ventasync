<?php

namespace Database\Factories;

use App\Models\MediaFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaFile>
 */
class MediaFileFactory extends Factory
{
    protected $model = MediaFile::class;

    // A counter shared by every instance, so two factories in one test never collide on the unique path.
    private static int $sequence = 0;

    public function definition(): array
    {
        return [
            'path' => config('media.root').'/demo/demo-'.sprintf('%03d', ++self::$sequence).'.jpg',
            'width' => 800,
            'height' => 800,
            'bytes' => 40000,
            'mime' => 'image/jpeg',
            'created_by' => null,
            'created_by_name' => null,
        ];
    }
}
