<?php

namespace App\Support;

use App\Enums\CaptionStyle;

class SubtitleWriter
{
    /** An ASS font size is the line height, not the em: for Poppins the ratio is 1.762. */
    private const LINE_HEIGHT = 1.762;

    /** @param  list<array{start_ms: int, end_ms: int, text: string}>  $cues */
    public function srt(array $cues): string
    {
        return collect($cues)->values()->map(fn (array $cue, int $i) => sprintf(
            "%d\n%s --> %s\n%s\n", $i + 1, $this->srtTime($cue['start_ms']), $this->srtTime($cue['end_ms']), $this->oneLine($cue['text']),
        ))->implode("\n");
    }

    /** @param  list<array{start_ms: int, end_ms: int, text: string}>  $cues */
    public function ass(array $cues, CaptionStyle $style, int $width, int $height): string
    {
        $em = min($width, $height) * $style->fontScale();
        $size = round($em * self::LINE_HEIGHT, 1);
        $outline = round($em * $style->outlineScale(), 1);
        $side = (int) round($width * 0.07);
        // Higher up in portrait videos: Reels and TikTok put their buttons at the bottom.
        $bottom = (int) round($height * ($height > $width ? 0.22 : 0.07));

        $header = <<<ASS
            [Script Info]
            ScriptType: v4.00+
            PlayResX: {$width}
            PlayResY: {$height}
            WrapStyle: 0
            ScaledBorderAndShadow: yes

            [V4+ Styles]
            Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
            Style: Default,Poppins,{$size},{$style->assColour()},{$style->assColour()},&H00000000,&H00000000,-1,0,0,0,100,100,0,0,{$style->assBorderStyle()},{$outline},0,2,{$side},{$side},{$bottom},1

            [Events]
            Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text

            ASS;

        return $header.collect($cues)->map(fn (array $cue) => sprintf(
            "Dialogue: 0,%s,%s,Default,,0,0,0,,%s\n",
            $this->assTime($cue['start_ms']),
            $this->assTime($cue['end_ms']),
            $this->assText($style->isUppercase() ? mb_strtoupper($cue['text']) : $cue['text']),
        ))->implode('');
    }

    /** The text is user input: no ASS commands ({\...}, \N) hidden in the subtitles. */
    private function assText(string $text): string
    {
        return strtr($this->oneLine($text), ['\\' => "\\\u{2060}", '{' => '\\{', '}' => '\\}']);
    }

    private function oneLine(string $text): string
    {
        return trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $text));
    }

    private function srtTime(int $ms): string
    {
        return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }

    private function assTime(int $ms): string
    {
        $cs = intdiv($ms, 10);

        return sprintf('%d:%02d:%02d.%02d', intdiv($cs, 360000), intdiv($cs, 6000) % 60, intdiv($cs, 100) % 60, $cs % 100);
    }
}
