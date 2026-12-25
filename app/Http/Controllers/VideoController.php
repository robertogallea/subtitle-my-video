<?php

namespace App\Http\Controllers;

use App\Enums\CaptionStyle;
use App\Enums\VideoStatus;
use App\Jobs\RenderVideo;
use App\Jobs\TranscribeVideo;
use App\Models\Video;
use App\Support\SubtitleWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VideoController extends Controller
{
    public function create(): View
    {
        return view('home');
    }

    public function store(Request $request): JsonResponse
    {
        $megabytes = config('subtitles.max_upload_mb');

        $request->validate([
            'video' => ['required', 'file', 'max:'.$megabytes * 1024, 'mimetypes:video/mp4,video/quicktime,video/webm,video/x-matroska,video/x-m4v'],
            'language' => ['nullable', Rule::in(array_keys(config('subtitles.languages')))],
        ], [
            'video.required' => 'Choose a video to subtitle.',
            'video.uploaded' => 'The upload failed. The file may be over the server’s limit.',
            'video.max' => "This file is too large: the limit is {$megabytes} MB.",
            'video.mimetypes' => 'Unsupported format. Use an MP4, MOV, WebM or MKV.',
        ]);

        $this->ensureCapacity();

        $file = $request->file('video');
        $video = Video::create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'language' => $request->input('language'),
        ]);
        $file->storeAs($video->directory(), 'source', 'local');
        TranscribeVideo::dispatch($video);

        return response()->json(['url' => route('videos.show', $video)], 201);
    }

    /** The bundled clip goes through the same real transcription as an upload. */
    public function sample(): RedirectResponse
    {
        $this->ensureCapacity();

        $video = Video::create(['original_name' => 'sample.mp4', 'language' => 'en']);
        Storage::disk('local')->put($video->file('source'), fopen(resource_path('sample/sample.mp4'), 'r'));
        TranscribeVideo::dispatch($video);

        return redirect()->route('videos.show', $video);
    }

    public function show(Request $request, Video $video): View
    {
        return view(match (true) {
            $video->status->isWorking() => 'videos.working',
            $video->status === VideoStatus::Failed => 'videos.failed',
            $video->status === VideoStatus::Done && ! $request->boolean('edit') => 'videos.done',
            default => 'videos.edit',
        }, ['video' => $video]);
    }

    public function status(Video $video): JsonResponse
    {
        return response()->json(['status' => $video->status]);
    }

    public function update(Request $request, Video $video): JsonResponse
    {
        abort_unless($video->status->isEditable(), 409);

        $data = $request->validate([
            'style' => ['required', Rule::enum(CaptionStyle::class)],
            'cues' => ['required', 'array', 'list', 'max:2000'],
            'cues.*.start_ms' => ['required', 'integer', 'min:0'],
            'cues.*.end_ms' => ['required', 'integer', 'gt:cues.*.start_ms', 'max:'.$video->duration_ms],
            'cues.*.text' => ['required', 'string', 'max:300'],
        ], [
            'cues.required' => 'You need at least one subtitle.',
            'cues.*.text.max' => 'A subtitle can have at most 300 characters.',
        ]);

        $video->update([
            'style' => $data['style'],
            'cues' => array_map(fn (array $cue) => [
                'start_ms' => (int) $cue['start_ms'],
                'end_ms' => (int) $cue['end_ms'],
                'text' => $cue['text'],
            ], $data['cues']),
        ]);

        return response()->json(['saved' => true]);
    }

    public function render(Video $video): JsonResponse
    {
        // A single conditional UPDATE: two clicks don't start two renders.
        $claimed = Video::whereKey($video->id)
            ->whereIn('status', [VideoStatus::Ready, VideoStatus::Done])
            ->update(['status' => VideoStatus::Rendering, 'error' => null]);

        if ($claimed) {
            RenderVideo::dispatch($video->refresh());
        }

        return response()->json(['url' => route('videos.show', $video)], 202);
    }

    public function source(Video $video): BinaryFileResponse
    {
        abort_unless(is_file($video->previewPath()), 404);

        return response()->file($video->previewPath(), ['Content-Type' => $this->videoType($video->previewPath())]);
    }

    public function output(Request $request, Video $video): BinaryFileResponse
    {
        abort_unless($video->status === VideoStatus::Done && is_file($video->path('output.mp4')), 404);

        return $request->boolean('download')
            ? response()->download($video->path('output.mp4'), $video->downloadName('mp4'))
            : response()->file($video->path('output.mp4'));
    }

    public function srt(Video $video, SubtitleWriter $writer): Response
    {
        abort_if($video->cues === null, 404);

        return response($writer->srt($video->cues), 200, [
            'Content-Type' => 'application/x-subrip; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$video->downloadName('srt').'"',
        ]);
    }

    public function destroy(Video $video): RedirectResponse
    {
        $video->delete();

        return redirect()->route('home')->with('notice', 'Video and subtitles deleted from the server.');
    }

    /** Transcriptions run one at a time: past a point it is kinder to say no than to queue. */
    private function ensureCapacity(): void
    {
        $waiting = Video::whereIn('status', [VideoStatus::Queued, VideoStatus::Transcribing])->count();
        abort_if($waiting >= config('subtitles.max_waiting'), 503, 'Lots of people are here right now. Try again in a few minutes.');

        $free = disk_free_space(Storage::disk('local')->path('')) / 1024 ** 3;
        abort_if($free < config('subtitles.min_free_gb'), 503, 'The server is full right now. Try again later.');
    }

    /** Chrome refuses video/quicktime even when it holds ordinary H.264. */
    private function videoType(string $path): string
    {
        return in_array(mime_content_type($path), ['video/webm', 'video/x-matroska'], true) ? 'video/webm' : 'video/mp4';
    }
}
