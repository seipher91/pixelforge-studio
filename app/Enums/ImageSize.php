<?php

namespace App\Enums;

/**
 * The sizes POST /v1/generations accepts.
 */
enum ImageSize: string
{
    case Square = '1024x1024';
    case Landscape = '1536x1024';
    case Portrait = '1024x1536';

    public function label(): string
    {
        return match ($this) {
            self::Square => __('Square (1024×1024)'),
            self::Landscape => __('Landscape (1536×1024)'),
            self::Portrait => __('Portrait (1024×1536)'),
        };
    }
}
