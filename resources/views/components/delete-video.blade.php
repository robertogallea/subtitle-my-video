@props(['video'])
<form class="delete" method="post" action="{{ route('videos.destroy', $video) }}" data-confirm="Delete the video and subtitles from the server? This can’t be undone.">
    @csrf
    @method('delete')
    <button class="link" type="submit">Delete everything from the server</button>
</form>
