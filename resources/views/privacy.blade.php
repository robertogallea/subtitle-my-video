<x-layout title="Privacy">
    <article class="prose">
        <h1>Privacy</h1>
        <p class="lead">Your video is used to make your subtitles, and nothing else.</p>

        <h2>What happens to your video</h2>
        <p>It is stored on this server while you work on it. Whisper transcribes the audio on this same server, so neither the video nor the audio is sent to another service. They are not used to train anything.</p>

        <h2>How long we keep it</h2>
        <p>The video, its subtitles and the finished copy are deleted automatically about {{ config('subtitles.keep_hours') }} hours after you upload it. “Delete everything from the server” removes them immediately. If a transcription fails, the video is deleted straight away.</p>

        <h2>Who can see it</h2>
        <p>There are no accounts. Anyone who has your video’s link can watch, edit and delete it, so share the link only with people you trust. Whoever runs this server can also access the files on it.</p>

        <h2>Cookies and technical data</h2>
        <p>We use only the cookies needed for the site to work, with no analytics or advertising. Your IP address is used to limit abuse and may appear in the server’s logs.</p>

        <h2>People in your video</h2>
        <p>Upload only videos you have the right to use, and make sure the people in them are happy with that.</p>

        @if (config('subtitles.contact'))
            <h2>Contact</h2>
            <p>Questions or requests: {{ config('subtitles.contact') }}</p>
        @endif
    </article>
</x-layout>
