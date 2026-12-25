<?php

namespace App\Jobs;

use App\Enums\VideoStatus;
use App\Models\Video;
use App\Support\CueBuilder;
use App\Support\Ffmpeg;
use App\Support\VideoException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Transcription;
use Sussurrante\Whisper\ErrorCategory;
use Sussurrante\Whisper\Exception\WhisperException;

class TranscribeVideo implements ShouldQueue
{
    use Queueable;

    // WHISPER_TIMEOUT (840) < job timeout (900) < queue retry_after (960).
    public int $timeout = 900;

    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Video $video)
    {
        $this->onQueue('transcribe');
    }

    public function handle(Ffmpeg $ffmpeg, CueBuilder $cues): void
    {
        $video = $this->video;
        $video->update(['status' => VideoStatus::Transcribing]);

        $limit = config('subtitles.max_seconds');
        $info = $ffmpeg->probe($video->path('source'));
        $this->ensureShortEnough($info->durationMs, $limit);

        // Some browser-recorded WebM files don't declare a duration: the audio tells us.
        $audioMs = $ffmpeg->extractAudio($video->path('source'), $video->path('audio.wav'), $limit + 2);
        $this->ensureShortEnough($audioMs, $limit);

        // This is the whole package at work: laravel/ai runs Whisper locally, with no network or API key.
        $response = Transcription::fromStorage($video->file('audio.wav'), 'local')
            ->when($video->language, fn ($pending, $language) => $pending->language($language))
            ->generate(provider: 'whisper');

        $transcript = $response->transcript;
        [$width, $height] = $info->outputSize();
        $durationMs = $info->durationMs ?? $audioMs;
        $lines = $cues->build($transcript->segments, $height > $width ? 38 : 64, $durationMs);

        if ($lines === []) {
            throw new VideoException('We didn’t hear any words in this video. Check that the voice is clear and try again.');
        }

        $ffmpeg->makePreviewIfNeeded($video->path('source'), $video->path('preview.mp4'), $info);
        Storage::disk('local')->delete($video->file('audio.wav'));

        $video->update([
            'status' => VideoStatus::Ready,
            'language' => $transcript->language,
            'width' => $width,
            'height' => $height,
            'duration_ms' => $durationMs,
            'transcription_ms' => $transcript->diagnostics['inference_ms'] ?? null,
            'cues' => $lines,
        ]);
    }

    /** Also called when the worker kills the job on timeout. */
    public function failed(?\Throwable $e): void
    {
        $this->video->update(['status' => VideoStatus::Failed, 'error' => $this->explain($e)]);
        Storage::disk('local')->deleteDirectory($this->video->directory());
    }

    private function ensureShortEnough(?int $durationMs, int $limit): void
    {
        if ($durationMs !== null && $durationMs > $limit * 1000 + 500) {
            throw new VideoException("This video is too long: the limit is {$limit} seconds. Trim it and try again.");
        }
    }

    private function explain(?\Throwable $e): string
    {
        return match (true) {
            $e instanceof VideoException => $e->getMessage(),
            $e instanceof WhisperException => match ($e->category()) {
                ErrorCategory::ModelMissing, ErrorCategory::CoreNotInstalled => 'Whisper is not installed on this server yet. Its administrator needs to run: php artisan whisper:install --model='.config('whisper.model'),
                ErrorCategory::Timeout => 'The transcription took too long. Try a shorter video.',
                default => 'The transcription failed. Try again in a moment.',
            },
            default => 'Something went wrong while processing the video. Try again, perhaps in another format.',
        };
    }
}
