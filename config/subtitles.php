<?php

return [
    // Limits for a public demo: raise them if you run it just for yourself.
    'max_upload_mb' => (int) env('SUBTITLES_MAX_UPLOAD_MB', 100),
    'max_seconds' => (int) env('SUBTITLES_MAX_SECONDS', 60),

    // New videos are refused past this many waiting transcriptions, or below this much free disk.
    'max_waiting' => (int) env('SUBTITLES_MAX_WAITING', 20),
    'min_free_gb' => (float) env('SUBTITLES_MIN_FREE_GB', 5),

    // Hours after which videos are deleted from the server (php artisan model:prune).
    'keep_hours' => (int) env('SUBTITLES_KEEP_HOURS', 24),

    // Shown on the privacy page: whoever runs this server should be reachable.
    'contact' => env('SUBTITLES_CONTACT'),

    'ffmpeg' => env('SUBTITLES_FFMPEG', 'ffmpeg'),
    'ffprobe' => env('SUBTITLES_FFPROBE', 'ffprobe'),

    'languages' => [
        'it' => 'Italian',
        'en' => 'English',
        'es' => 'Spanish',
        'fr' => 'French',
        'de' => 'German',
        'pt' => 'Portuguese',
    ],
];
