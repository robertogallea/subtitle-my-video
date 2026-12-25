<?php

namespace App\Models;

use App\Enums\CaptionStyle;
use App\Enums\VideoStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/**
 * @property list<array{start_ms: int, end_ms: int, text: string}>|null $cues
 */
class Video extends Model
{
    use HasUuids, Prunable;

    protected $guarded = [];

    protected $attributes = [
        'status' => 'queued',
        'style' => 'classic',
    ];

    protected function casts(): array
    {
        return [
            'status' => VideoStatus::class,
            'style' => CaptionStyle::class,
            'cues' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Video $video) => Storage::disk('local')->deleteDirectory($video->directory()));
    }

    /** A random UUID: anyone with the link can see the video, so it must not be guessable. */
    public function newUniqueId(): string
    {
        return (string) str()->uuid();
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subHours(config('subtitles.keep_hours')));
    }

    public function directory(): string
    {
        return "videos/{$this->id}";
    }

    /** Path relative to the `local` disk. */
    public function file(string $name): string
    {
        return "{$this->directory()}/{$name}";
    }

    public function path(string $name = ''): string
    {
        return Storage::disk('local')->path($name === '' ? $this->directory() : $this->file($name));
    }

    public function isPortrait(): bool
    {
        return $this->height > $this->width;
    }

    /** The file the editor plays: an H.264 copy when browsers could not play the original. */
    public function previewPath(): string
    {
        return is_file($this->path('preview.mp4')) ? $this->path('preview.mp4') : $this->path('source');
    }

    public function downloadName(string $extension): string
    {
        $name = str(pathinfo($this->original_name, PATHINFO_FILENAME))->slug()->limit(60, '')->toString();

        return ($name ?: 'video')."-subtitled.{$extension}";
    }
}
