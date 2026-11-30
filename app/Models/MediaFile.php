<?php

namespace App\Models;

use Database\Factories\MediaFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One file in the media library, keyed by its path on the media disk: its size in pixels
 * (null for a video), its size in bytes, its type, a video's length and who added it. Written
 * by the library on upload and by media:index for files that arrived another way.
 */
class MediaFile extends Model
{
    use HasFactory;

    protected $table = 'media_files';

    protected $fillable = ['path', 'width', 'height', 'bytes', 'mime', 'duration_ms', 'created_by', 'created_by_name'];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'duration_ms' => 'integer',
            'created_by' => 'integer',
        ];
    }

    protected static function newFactory(): MediaFileFactory
    {
        return MediaFileFactory::new();
    }
}
