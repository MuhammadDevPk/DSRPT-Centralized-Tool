<?php

declare(strict_types=1);

use App\Support\Escaper;

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return Escaper::html($value);
    }
}
