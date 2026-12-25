<?php

namespace App\Support;

use Sussurrante\Whisper\Segment;

/**
 * Whisper returns segments that are often too long to fit on screen, so each one is split into short
 * cues. Segments only carry a start and an end, so the times in between are estimated in proportion
 * to the number of characters.
 */
class CueBuilder
{
    /**
     * @param  iterable<Segment>  $segments
     * @return list<array{start_ms: int, end_ms: int, text: string}>
     */
    public function build(iterable $segments, int $maxCharacters, int $durationMs): array
    {
        $cues = [];

        foreach ($segments as $segment) {
            $text = trim(preg_replace('/\s+/u', ' ', $segment->text));
            $start = max(0, $segment->startMs);
            $end = min($durationMs, $segment->endMs);

            if ($text === '' || $end <= $start) {
                continue;
            }

            // Sentences first: a cue with a full stop in the middle reads badly.
            $sentences = preg_split('/(?<=[.!?…])\s+/u', $text);
            $pieces = array_merge(...array_map(fn (string $sentence) => $this->split($sentence, $maxCharacters), $sentences));
            $total = array_sum(array_map(mb_strlen(...), $pieces));
            $seen = 0;

            foreach ($pieces as $piece) {
                $from = $start + intdiv(($end - $start) * $seen, $total);
                $seen += mb_strlen($piece);
                $to = $start + intdiv(($end - $start) * $seen, $total);

                if ($to > $from) {
                    $cues[] = ['start_ms' => $from, 'end_ms' => $to, 'text' => $piece];
                }
            }
        }

        return $cues;
    }

    /** @return list<string> pieces of similar length, so no single word is left over at the end */
    private function split(string $text, int $max): array
    {
        $words = $this->words($text, $max);
        $count = (int) ceil(mb_strlen($text) / $max);

        // Words rarely fill every line exactly: when they need one more piece, balance over that many.
        while (count($pieces = $this->fill($words, $max, mb_strlen($text) / $count)) > $count) {
            $count++;
        }

        return $pieces;
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private function fill(array $words, int $max, float $target): array
    {
        $pieces = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";

            if ($current !== '' && (mb_strlen($candidate) > $max || mb_strlen($current) >= $target)) {
                $pieces[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        return [...$pieces, $current];
    }

    /** Languages without spaces arrive as one long "word": cut those by character. */
    private function words(string $text, int $max): array
    {
        return array_merge(...array_map(fn (string $word) => mb_str_split($word, $max), explode(' ', $text)));
    }
}
