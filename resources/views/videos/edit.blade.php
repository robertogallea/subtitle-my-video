<x-layout title="Edit the subtitles">
    <section class="editor {{ $video->isPortrait() ? 'editor--portrait' : '' }}" id="editor"
        data-update="{{ route('videos.update', $video) }}" data-render="{{ route('videos.render', $video) }}" data-srt="{{ route('videos.srt', $video) }}">
        <div class="editor__preview">
            <div class="stage {{ $video->isPortrait() ? 'stage--portrait' : '' }}" style="--w: {{ $video->width }}; --h: {{ $video->height }}">
                <video src="{{ route('videos.source', $video) }}" controls playsinline preload="metadata"></video>
                <span class="caption" id="caption" aria-hidden="true"><span class="caption__text"></span></span>
            </div>
        </div>

        <div class="editor__panel">
            <h1>Check and correct</h1>
            <p class="note">
                {{ config('subtitles.languages')[$video->language] ?? strtoupper((string) $video->language) }},
                {{ gmdate('i:s', intdiv($video->duration_ms, 1000)) }} of video{{ $video->transcription_ms ? ', transcribed in '.number_format($video->transcription_ms / 1000, 1).' seconds' : '' }}
            </p>
            @if ($video->error)<p class="alert" role="alert">{{ $video->error }}</p>@endif

            <fieldset class="styles">
                <legend>Style</legend>
                @foreach (App\Enums\CaptionStyle::cases() as $style)
                    <label class="style">
                        <input class="visually-hidden" type="radio" name="style" value="{{ $style->value }}" @checked($video->style === $style)>
                        <span class="style__sample caption--{{ $style->value }}"><span class="caption__text">{{ $style->label() }}</span></span>
                    </label>
                @endforeach
            </fieldset>

            <ol class="cues" id="cues"></ol>

            <div class="editor__bar">
                <p class="alert" id="editor-error" role="alert" hidden></p>
                <button class="button" id="render" type="button">Create video</button>
                <button class="button button--quiet" id="srt" type="button">Download SRT</button>
            </div>
            <x-delete-video :video="$video" />
        </div>
        <script type="application/json" id="cue-data">@json($video->cues, JSON_HEX_TAG | JSON_HEX_AMP)</script>
    </section>
</x-layout>
