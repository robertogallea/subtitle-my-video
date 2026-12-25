<?php

namespace App\Jobs;

use App\Enums\VideoStatus;
use App\Models\Video;
use App\Support\Ffmpeg;
use App\Support\SubtitleWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RenderVideo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Video $video)
    {
        $this->onQueue('render');
    }

    public function handle(Ffmpeg $ffmpeg, SubtitleWriter $writer): void
    {
        $video = $this->video;

        file_put_contents(
            $video->path('subtitles.ass'),
            $writer->ass($video->cues, $video->style, $video->width, $video->height),
        );

        $ffmpeg->burn($video->path(), $video->path('source'), $video->path('output.mp4'), $video->width, $video->height);

        $video->update(['status' => VideoStatus::Done, 'error' => null]);
    }

    /** Hand-made corrections are kept: back to the editor. */
    public function failed(?\Throwable $e): void
    {
        $this->video->update([
            'status' => VideoStatus::Ready,
            'error' => 'We couldn’t create the video. Your subtitles are saved: try again.',
        ]);
    }
}
