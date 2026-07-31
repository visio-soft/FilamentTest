<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

final class Duration
{
    public static function format(float $seconds): string
    {
        if ($seconds < 1) {
            return round($seconds * 1000).'ms';
        }

        return number_format($seconds, 2).'s';
    }
}
