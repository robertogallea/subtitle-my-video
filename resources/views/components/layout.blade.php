@props(['title' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Upload a video, fix the text and download it with burned-in subtitles. The audio never leaves the server.">
    <title>{{ $title ? $title.' · ' : '' }}Subtitle My Video</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%231a1fc4'/%3E%3Crect x='5' y='18' width='22' height='7' fill='%23ffe600'/%3E%3C/svg%3E">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="top">
        <a class="logo" href="{{ route('home') }}">Subtitle My Video</a>
        <a class="top__link" href="https://github.com/sussurrante/whisper-laravel">The package on GitHub</a>
    </header>
    <main>{{ $slot }}</main>
    <footer class="foot"><a href="{{ route('privacy') }}">Privacy</a></footer>
</body>
</html>
