<x-layout title="Ready">
    <section class="result">
        <video class="result__video" src="{{ route('videos.output', $video) }}?v={{ $video->updated_at->timestamp }}" controls playsinline style="aspect-ratio: {{ $video->width }} / {{ $video->height }}"></video>
        <div>
            <h1>Your video is <mark>ready</mark></h1>
            <p class="lead">The subtitles are part of the picture: they show up everywhere, even with the sound off.</p>
            <div class="actions">
                <a class="button" href="{{ route('videos.output', $video) }}?download=1">Download the video</a>
                <a class="button button--quiet" href="{{ route('videos.srt', $video) }}">Download the SRT file</a>
                <a class="button button--quiet" href="{{ route('videos.show', $video) }}?edit=1">Edit the subtitles</a>
            </div>
            <x-delete-video :video="$video" />
        </div>
    </section>
</x-layout>
