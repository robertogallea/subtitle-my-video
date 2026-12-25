<x-layout title="Failed">
    <section class="solo">
        <h1>That didn’t work</h1>
        <p class="lead" role="alert">{{ $video->error }}</p>
        <a class="button" href="{{ route('home') }}">Try another video</a>
    </section>
</x-layout>
