<?php

namespace App\Support;

final readonly class VideoInfo
{
    public function __construct(
        public int $width,
        public int $height,
        public string $codec,
        public ?int $durationMs,
    ) {}

    /** Output size: even (H.264 requires it), with the short side capped at 1080. */
    public function outputSize(): array
    {
        $scale = min(1, 1080 / min($this->width, $this->height));
        $even = fn (int $side) => max(2, (int) round($side * $scale / 2) * 2);

        return [$even($this->width), $even($this->height)];
    }
}
