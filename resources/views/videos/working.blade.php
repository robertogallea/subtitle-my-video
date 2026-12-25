@php($rendering = $video->status === App\Enums\VideoStatus::Rendering)
<x-layout :title="$rendering ? 'Creating your video' : 'Transcribing'">
    <section class="solo" data-poll="{{ route('videos.status', $video) }}" data-status="{{ $video->status->value }}">
        <div class="screen screen--busy">
            <span class="wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
            <span class="caption caption--box"><span class="caption__text" role="status">{{ match ($video->status) {
                App\Enums\VideoStatus::Queued => 'You’re in the queue, almost there',
                App\Enums\VideoStatus::Rendering => 'Writing the subtitles on your video',
                default => 'Shh… I’m listening',
            } }}</span></span>
        </div>
        <p class="note">This page updates by itself. You can also close it and come back to this address later.</p>
    </section>
</x-layout>
