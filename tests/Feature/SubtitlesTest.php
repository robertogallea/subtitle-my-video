<?php

namespace Tests\Feature;

use App\Enums\CaptionStyle;
use App\Support\CueBuilder;
use App\Support\SubtitleWriter;
use PHPUnit\Framework\TestCase;
use Sussurrante\Whisper\Segment;

class SubtitlesTest extends TestCase
{
    public function test_long_segments_become_short_consecutive_cues(): void
    {
        $text = 'Today I am taking you to the oldest market in the whole city, where the food is wonderful.';
        $cues = (new CueBuilder)->build([new Segment(1000, 7000, " {$text}")], 38, 60000);

        $this->assertSame($text, implode(' ', array_column($cues, 'text')));
        $this->assertSame(1000, $cues[0]['start_ms']);
        $this->assertSame(7000, end($cues)['end_ms']);
        foreach ($cues as $i => $cue) {
            $this->assertLessThanOrEqual(38, mb_strlen($cue['text']));
            $this->assertGreaterThan(10, mb_strlen($cue['text']));
            $this->assertSame($cues[$i - 1]['end_ms'] ?? 1000, $cue['start_ms']);
        }
    }

    public function test_empty_or_out_of_range_segments_are_dropped_and_text_without_spaces_is_cut(): void
    {
        $cues = (new CueBuilder)->build([
            new Segment(0, 1000, '  '), new Segment(0, 4000, str_repeat('字', 50)), new Segment(6000, 7000, 'outside'),
        ], 20, 3000);

        $this->assertCount(3, $cues);
        $this->assertSame(3000, end($cues)['end_ms']);
    }

    public function test_a_cue_never_runs_past_the_end_of_a_sentence(): void
    {
        $cues = (new CueBuilder)->build([new Segment(0, 4000, 'It is very cheap. My advice is to get there early.')], 38, 4000);

        $this->assertSame(['It is very cheap.', 'My advice is to get there early.'], array_column($cues, 'text'));
    }

    public function test_no_word_is_left_alone_at_the_end(): void
    {
        $text = 'These subtitles were written by Whisper, running right here on this server.';
        $cues = (new CueBuilder)->build([new Segment(0, 4000, $text)], 38, 4000);

        $this->assertSame($text, implode(' ', array_column($cues, 'text')));
        $this->assertGreaterThan(12, mb_strlen(end($cues)['text']));
    }

    public function test_srt(): void
    {
        $srt = (new SubtitleWriter)->srt([['start_ms' => 1234, 'end_ms' => 3661005, 'text' => "Hello\n\nworld"]]);

        $this->assertSame("1\n00:00:01,234 --> 01:01:01,005\nHello world\n", $srt);
    }

    public function test_user_text_cannot_inject_ass_commands(): void
    {
        $ass = (new SubtitleWriter)->ass(
            [['start_ms' => 0, 'end_ms' => 1500, 'text' => "a{\\fs200}\\Nb\nDialogue: x"]], CaptionStyle::Classic, 1080, 1920,
        );

        $this->assertStringContainsString("Dialogue: 0,0:00:00.00,0:00:01.50,Default,,0,0,0,,a\\{\\\u{2060}fs200\\}\\\u{2060}Nb Dialogue: x\n", $ass);
        $this->assertSame(1, preg_match_all('/^Dialogue:/m', $ass));
    }
}
