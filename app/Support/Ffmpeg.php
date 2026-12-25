<?php

namespace App\Support;

use Illuminate\Support\Facades\Process;

class Ffmpeg
{
    /**
     * Files come from strangers: allow only real video containers and local files, so a playlist
     * disguised as a video cannot make ffmpeg read other files or network addresses.
     */
    private const SAFE_INPUT = ['-protocol_whitelist', 'file', '-format_whitelist', 'mov,matroska,webm'];

    private const BROWSER_CODECS = ['h264', 'vp8', 'vp9', 'av1'];

    public function probe(string $path): VideoInfo
    {
        $result = Process::timeout(30)->run([
            config('subtitles.ffprobe'), '-v', 'error', ...self::SAFE_INPUT,
            '-show_streams', '-show_format', '-of', 'json', $path,
        ]);

        $data = json_decode($result->output(), true) ?: [];
        $streams = collect($data['streams'] ?? []);
        $video = $streams->first(fn ($s) => ($s['codec_type'] ?? '') === 'video' && ! ($s['disposition']['attached_pic'] ?? 0));

        if ($result->failed() || ! $video || empty($video['width']) || empty($video['height'])) {
            throw new VideoException('We couldn’t read this file as a video. Try an MP4, MOV or WebM.');
        }

        if (! $streams->contains('codec_type', 'audio')) {
            throw new VideoException('This video has no audio track, so there is nothing to subtitle.');
        }

        // Phones store portrait videos as landscape plus a rotation.
        $rotation = (int) (collect($video['side_data_list'] ?? [])->pluck('rotation')->filter()->first() ?? $video['tags']['rotate'] ?? 0);
        $sideways = abs($rotation) % 180 === 90;
        $duration = $data['format']['duration'] ?? null;

        return new VideoInfo(
            width: (int) ($sideways ? $video['height'] : $video['width']),
            height: (int) ($sideways ? $video['width'] : $video['height']),
            codec: $video['codec_name'] ?? '',
            durationMs: is_numeric($duration) ? (int) round($duration * 1000) : null,
        );
    }

    /** Mono 16 kHz WAV, the format Whisper works on. Returns the duration in milliseconds. */
    public function extractAudio(string $source, string $wav, int $maxSeconds): int
    {
        $this->run([
            ...self::SAFE_INPUT, '-i', $source, '-map', '0:a:0', '-t', (string) $maxSeconds,
            '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', '-f', 'wav', $wav,
        ], 120);

        return intdiv(max(0, filesize($wav) - 44), 32); // 32 bytes per millisecond
    }

    public function makePreviewIfNeeded(string $source, string $preview, VideoInfo $info): void
    {
        if (in_array($info->codec, self::BROWSER_CODECS, true)) {
            return;
        }

        [$width, $height] = $info->outputSize();

        $this->run([
            ...self::SAFE_INPUT, '-i', $source, '-map', '0:v:0', '-map', '0:a:0',
            '-vf', "scale={$width}:{$height},setsar=1,format=yuv420p",
            '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '26', '-c:a', 'aac',
            '-map_metadata', '-1', '-movflags', '+faststart', $preview,
        ], 600);
    }

    /** Burns `subtitles.ass`, which sits in $directory next to the video, into the frames. */
    public function burn(string $directory, string $source, string $output, int $width, int $height): void
    {
        // Paths inside a filter need their own escaping rules. Working in the video's directory,
        // with a copy of the font, plain relative names are enough.
        if (! is_dir("{$directory}/fonts")) {
            mkdir("{$directory}/fonts", 0755, true);
        }
        copy(resource_path('fonts/Poppins-Bold.ttf'), "{$directory}/fonts/Poppins-Bold.ttf");

        $partial = "{$output}.part.mp4";

        $this->run([
            ...self::SAFE_INPUT, '-i', $source, '-map', '0:v:0', '-map', '0:a:0',
            '-vf', "scale={$width}:{$height},setsar=1,ass=subtitles.ass:fontsdir=fonts,format=yuv420p",
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-c:a', 'aac', '-b:a', '160k',
            '-map_metadata', '-1', '-movflags', '+faststart', $partial,
        ], 840, $directory);

        rename($partial, $output);
    }

    private function run(array $arguments, int $timeout, ?string $directory = null): void
    {
        Process::timeout($timeout)
            ->when($directory !== null, fn ($process) => $process->path($directory))
            ->run([config('subtitles.ffmpeg'), '-hide_banner', '-nostdin', '-v', 'error', '-y', ...$arguments])
            ->throw();
    }
}
