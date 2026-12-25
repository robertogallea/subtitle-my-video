# Subtitle My Video

A demo for [`sussurrante/whisper-laravel`](https://github.com/sussurrante/whisper-laravel): upload a short video, fix the text, and download it with burned-in subtitles. Whisper runs on your own server, so there is no API key and the audio is not sent to an external service.

![Choosing the sample video, checking its transcription, trying the subtitle styles and getting the finished video](docs/demo.gif)

## Try it in your browser

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/robertogallea/subtitle-my-video)

This starts your own private copy on GitHub's servers, using your account's included Codespaces hours. The first start takes several minutes, because it downloads the Whisper models. The app then opens on port 8000; if your browser blocks the new tab, open it from the **Ports** panel. Stop the codespace when you are done.

## Run it on your machine

You need PHP 8.3+, Composer, Node 22+, `ffmpeg` with libass, and Linux (x86-64 or arm64) or macOS (arm64).

```bash
git clone https://github.com/robertogallea/subtitle-my-video.git
cd subtitle-my-video
composer setup   # dependencies, database, frontend, Whisper core and model
bin/demo         # http://localhost:8000
```

`bin/demo` runs the site, a transcription worker, a rendering worker and the hourly cleanup. If something is wrong, try `php artisan whisper:doctor`.

No video at hand? The home page has a sample that goes through the same real transcription.

## Where to look

| File | What it shows |
|---|---|
| `app/Jobs/TranscribeVideo.php` | Calling the package from a queue, and handling its errors |
| `app/Support/CueBuilder.php` | Turning Whisper's segments into subtitles that fit on screen |
| `app/Support/SubtitleWriter.php` | SRT and ASS output |
| `app/Support/Ffmpeg.php` | Audio extraction and rendering |
| `tests/Feature/VideoFlowTest.php` | `Whisper::fake()`: the whole flow with no native core or model |

The call itself:

```php
$response = Transcription::fromStorage($path, 'local')->generate(provider: 'whisper');
$response->transcript->segments; // start, end and text, in milliseconds
```

## Settings (`.env`)

| Variable | Default | |
|---|---|---|
| `WHISPER_MODEL` | `small` | `base` is lighter but less accurate. After changing it: `php artisan whisper:install --model=NAME` |
| `WHISPER_THREADS` | up to 4 | By default, the available cores up to 4 |
| `SUBTITLES_MAX_SECONDS` | `60` | Longest video accepted |
| `SUBTITLES_MAX_UPLOAD_MB` | `100` | Raise `php/uploads.ini` and `deploy/nginx.conf` too |
| `SUBTITLES_KEEP_HOURS` | `24` | Videos are deleted after this |
| `SUBTITLES_MAX_WAITING` | `20` | New videos are refused when this many are waiting |
| `SUBTITLES_MIN_FREE_GB` | `5` | New videos are refused below this much free disk |
| `SUBTITLES_CONTACT` | | Shown on the privacy page |

Keep the timeouts in this order: `WHISPER_TIMEOUT` (840) < job timeout (900) < `DB_QUEUE_RETRY_AFTER` (960).

## Put it online

On an Ubuntu 24.04 server (4 vCPUs and 8 GB of RAM is a comfortable start), with your domain pointing at it:

```bash
sudo git clone https://github.com/robertogallea/subtitle-my-video.git /var/www/subtitles
sudo /var/www/subtitles/deploy/install.sh subtitles.example.com
```

The script sets up nginx, PHP-FPM, the workers and the cleanup, then tells you how to turn on HTTPS. Run it again after a `git pull` to update. Review the text at `/privacy` before you open the site to the public: it describes what the app does, but you are responsible for it.

## Limits

- Whisper times whole segments. When one is split into several subtitles, the times in between are estimated.
- The editor changes text and style, not timing.
- HDR videos get no dedicated colour conversion and may look washed out.
- There are no accounts: anyone with a video's link can watch, edit and delete it.

## Credits

Font: [Poppins](https://github.com/google/fonts/tree/main/ofl/poppins), OFL licence (`resources/fonts/OFL.txt`). The voice in the sample is synthetic: [Piper](https://github.com/OHF-Voice/piper1-gpl) with a voice trained on the public-domain LJ Speech dataset.

## Licence

[MIT](LICENSE)
