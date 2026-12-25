<?php

namespace Tests\Feature;

use App\Enums\CaptionStyle;
use App\Enums\VideoStatus;
use App\Jobs\RenderVideo;
use App\Jobs\TranscribeVideo;
use App\Models\Video;
use App\Support\VideoException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Sussurrante\Whisper\ErrorCategory;
use Sussurrante\Whisper\Exception\ModelException;
use Sussurrante\Whisper\Laravel\Facades\Whisper;
use Sussurrante\Whisper\Segment;
use Sussurrante\Whisper\Transcript;
use Tests\TestCase;

/** ffmpeg is real; Whisper is the package's fake, so neither the native core nor a model is needed. */
class VideoFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutVite();
    }

    /** @param list<string> $extra */
    private function clip(array $extra = [], bool $audio = true, string $size = '180x320', int $seconds = 2, string $ext = 'mp4'): string
    {
        $path = Storage::disk('local')->path("clip.{$ext}");
        Process::run(['ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', "color=gray:s={$size}:d={$seconds}:r=10",
            ...($audio ? ['-f', 'lavfi', '-i', "sine=d={$seconds}", '-shortest'] : []), ...$extra, $path])->throw();

        return $path;
    }

    private function upload(string $path): Video
    {
        $this->postJson('/videos', ['video' => new UploadedFile($path, 'My Holiday.mp4', test: true), 'language' => 'en'])->assertCreated();

        return Video::sole();
    }

    private function fakeSpeech(): void
    {
        Whisper::fake()->queue(new Transcript('Hello everyone.', 'en', null, 2000, [new Segment(200, 1800, ' Hello everyone.')]));
    }

    public function test_from_upload_to_burned_in_subtitles(): void
    {
        $this->fakeSpeech();
        $video = $this->upload($this->clip());

        $this->assertSame(VideoStatus::Ready, $video->status, (string) $video->error);
        $this->assertSame([['start_ms' => 200, 'end_ms' => 1800, 'text' => 'Hello everyone.']], $video->cues);
        Storage::disk('local')->assertMissing($video->file('audio.wav'));
        $this->get(route('videos.show', $video))->assertOk()->assertSee('Check and correct');

        $this->putJson(route('videos.update', $video), [
            'style' => 'box', 'cues' => [['start_ms' => 200, 'end_ms' => 1800, 'text' => 'Hello world']],
        ])->assertOk();
        $this->postJson(route('videos.render', $video))->assertAccepted();

        $video->refresh();
        $this->assertSame(VideoStatus::Done, $video->status, (string) $video->error);
        $this->get(route('videos.output', $video).'?download=1')->assertDownload('my-holiday-subtitled.mp4');

        // The background is plain grey: only the subtitles can produce near-black pixels.
        $this->assertLessThan(40, $this->darkestPixel($video, 1.0));
        $this->assertGreaterThan(90, $this->darkestPixel($video, 0.0));
    }

    private function darkestPixel(Video $video, float $second): int
    {
        $raw = Process::run(['ffmpeg', '-v', 'error', '-ss', (string) $second, '-i', $video->path('output.mp4'),
            '-frames:v', '1', '-f', 'rawvideo', '-pix_fmt', 'gray', '-'])->throw()->output();

        return min(array_keys(count_chars($raw, 1)));
    }

    public function test_every_style_renders(): void
    {
        foreach (CaptionStyle::cases() as $style) {
            $this->fakeSpeech();
            $this->upload($this->clip());
            $video = Video::sole();
            $video->update(['style' => $style]);
            RenderVideo::dispatchSync($video);
            $this->assertSame(VideoStatus::Done, $video->refresh()->status);
            $video->delete();
        }
    }

    public function test_a_phone_video_stored_sideways_is_treated_as_portrait(): void
    {
        $this->fakeSpeech();
        $flat = $this->clip(size: '320x180');
        $rotated = Storage::disk('local')->path('rotated.mp4');
        Process::run(['ffmpeg', '-v', 'error', '-y', '-display_rotation', '90', '-i', $flat, '-c', 'copy', $rotated])->throw();

        $video = $this->upload($rotated);

        $this->assertSame([180, 320], [$video->width, $video->height]);
    }

    public function test_a_codec_browsers_cannot_play_gets_a_preview_copy(): void
    {
        $this->fakeSpeech();
        $video = $this->upload($this->clip(['-c:v', 'mpeg4']));

        Storage::disk('local')->assertExists($video->file('preview.mp4'));
        $this->get(route('videos.source', $video))->assertOk()->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_problems_with_the_video_are_explained_and_the_file_is_removed(): void
    {
        config(['subtitles.max_seconds' => 1]);
        $cases = ['has no audio track' => $this->clip(audio: false, ext: 'mov'), 'too long' => $this->clip(seconds: 3)];

        foreach ($cases as $message => $path) {
            try {
                $this->withoutExceptionHandling()->upload($path);
            } catch (\Throwable) {
                // The sync queue rethrows the error after calling failed().
            }
            $video = Video::sole();
            $this->assertSame(VideoStatus::Failed, $video->status);
            $this->assertStringContainsString($message, $video->error);
            Storage::disk('local')->assertMissing($video->file('source'));
            $video->delete();
        }
    }

    public function test_a_playlist_cannot_make_ffmpeg_read_other_files(): void
    {
        $video = Video::create(['original_name' => 'x.mp4']);
        $playlist = "#EXTM3U\n#EXTINF:1,\nfile:///etc/passwd\n#EXT-X-ENDLIST\n";
        Storage::disk('local')->put($video->file('source'), $playlist);

        try {
            TranscribeVideo::dispatchSync($video);
            $this->fail('The file should have been refused.');
        } catch (VideoException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_a_missing_model_says_what_to_run(): void
    {
        $video = Video::create(['original_name' => 'x.mp4']);
        (new TranscribeVideo($video))->failed(new ModelException(ErrorCategory::ModelMissing, 'missing'));

        $this->assertStringContainsString('whisper:install', $video->refresh()->error);
    }

    public function test_other_file_types_are_refused(): void
    {
        $this->postJson('/videos', ['video' => UploadedFile::fake()->createWithContent('a.mp4', 'hello')])
            ->assertUnprocessable()->assertJsonValidationErrors('video');
    }

    public function test_cues_are_validated_and_two_clicks_render_once(): void
    {
        Queue::fake();
        $video = Video::create(['original_name' => 'x.mp4', 'status' => 'ready', 'duration_ms' => 1000, 'width' => 180, 'height' => 320, 'cues' => []]);

        $this->putJson(route('videos.update', $video), ['style' => 'box', 'cues' => [['start_ms' => 500, 'end_ms' => 100, 'text' => 'x']]])->assertUnprocessable();
        $this->putJson(route('videos.update', $video), ['style' => 'neon', 'cues' => [['start_ms' => 0, 'end_ms' => 100, 'text' => 'x']]])->assertUnprocessable();

        $this->postJson(route('videos.render', $video))->assertAccepted();
        $this->postJson(route('videos.render', $video))->assertAccepted();
        Queue::assertPushedTimes(RenderVideo::class, 1);
        $this->putJson(route('videos.update', $video), [])->assertConflict();
    }

    public function test_the_sample_goes_through_the_same_flow(): void
    {
        $this->fakeSpeech();
        $this->post('/sample')->assertRedirect(route('videos.show', Video::sole()));

        $this->assertSame(VideoStatus::Ready, Video::sole()->status);
    }

    public function test_new_videos_are_refused_when_the_queue_or_the_disk_is_full(): void
    {
        Queue::fake();
        config(['subtitles.max_waiting' => 1]);
        $this->post('/sample')->assertRedirect();
        $this->postJson('/sample')->assertServiceUnavailable()->assertJsonPath('message', 'Lots of people are here right now. Try again in a few minutes.');

        config(['subtitles.max_waiting' => 9, 'subtitles.min_free_gb' => 1e9]);
        $this->postJson('/sample')->assertServiceUnavailable();
        $this->assertSame(1, Video::count());
    }

    public function test_forwarded_headers_count_only_behind_a_trusted_proxy(): void
    {
        $headers = ['X-Forwarded-Host' => 'demo.example.com', 'X-Forwarded-Proto' => 'https'];
        $this->get('/', $headers)->assertDontSee('https://demo.example.com');

        config(['trustedproxy.proxies' => '*']);
        $this->get('/', $headers)->assertSee('https://demo.example.com/videos');
    }

    public function test_the_privacy_page_shows_the_contact(): void
    {
        config(['subtitles.contact' => 'hello@example.com']);
        $this->get('/privacy')->assertOk()->assertSee('hello@example.com');
    }

    public function test_videos_are_deleted_on_request_and_when_they_expire(): void
    {
        foreach (['request', 'expiry'] as $way) {
            $video = Video::create(['original_name' => 'x.mp4']);
            Storage::disk('local')->put($video->file('source'), 'x');

            if ($way === 'request') {
                $this->delete(route('videos.destroy', $video))->assertRedirect('/');
            } else {
                $this->travel(25)->hours();
                $this->artisan('model:prune', ['--model' => [Video::class]]);
            }

            $this->assertModelMissing($video);
            Storage::disk('local')->assertMissing($video->file('source'));
        }
    }
}
