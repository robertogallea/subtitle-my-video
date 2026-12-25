<?php

namespace App\Enums;

/** The subtitle styles. The browser preview mirrors them in resources/css/app.css (.caption--*). */
enum CaptionStyle: string
{
    case Classic = 'classic';
    case Box = 'box';
    case Pop = 'pop';

    public function label(): string
    {
        return match ($this) {
            self::Classic => 'Classic',
            self::Box => 'Box',
            self::Pop => 'Pop',
        };
    }

    public function isUppercase(): bool
    {
        return $this === self::Pop;
    }

    /** Font size, as a fraction of the video's short side. */
    public function fontScale(): float
    {
        return $this === self::Pop ? 0.078 : 0.062;
    }

    /** Text colour in ASS notation (&HAABBGGRR). */
    public function assColour(): string
    {
        return match ($this) {
            self::Classic => '&H00FFFFFF',
            self::Box, self::Pop => '&H0000E6FF',
        };
    }

    /** 1 = outline, 3 = solid box. */
    public function assBorderStyle(): int
    {
        return $this === self::Box ? 3 : 1;
    }

    /** Outline width (or box padding), as a fraction of the font size. */
    public function outlineScale(): float
    {
        return match ($this) {
            self::Classic => 0.07,
            self::Box => 0.16,
            self::Pop => 0.12,
        };
    }
}
