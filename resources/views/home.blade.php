<x-layout>
    <form class="home" id="upload" action="{{ route('videos.store') }}" data-max-mb="{{ config('subtitles.max_upload_mb') }}" data-max-seconds="{{ config('subtitles.max_seconds') }}">
        <div class="home__text">
            <h1>Your video, <mark>with subtitles</mark></h1>
            <p class="lead">Upload it, fix the text if you need to, and download it ready for Reels, TikTok and Shorts.</p>

            <label class="field" for="language">Spoken language
                <select id="language" name="language">
                    <option value="">Detect automatically</option>
                    @foreach (config('subtitles.languages') as $code => $name)
                        <option value="{{ $code }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>

            <div class="home__buttons">
                <button class="button" id="submit" type="submit" disabled>Create subtitles</button>
                <button class="link" type="submit" form="sample">No video handy? Try our sample</button>
            </div>

            <p class="note">
                Whisper transcribes on this server: your audio is not sent to any other service.
                Your video is deleted after {{ config('subtitles.keep_hours') }} hours, or whenever you choose.
            </p>
        </div>

        <label class="screen screen--drop" id="drop">
            <input class="visually-hidden" type="file" name="video" accept="video/mp4,video/quicktime,video/webm,.mkv,.m4v">
            <video muted loop playsinline hidden></video>
            <span class="screen__hint">MP4, MOV or WebM<br>up to {{ config('subtitles.max_seconds') }} seconds and {{ config('subtitles.max_upload_mb') }} MB</span>
            <span class="caption caption--box"><span class="caption__text" id="message" role="status">{{ session('notice', 'Tap here to choose a video') }}</span></span>
        </label>
    </form>
    <form id="sample" method="post" action="{{ route('videos.sample') }}">@csrf</form>
</x-layout>
