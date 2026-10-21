<?php

namespace App\Support;

/** Presentation only: persisted priority values and their ordering stay unchanged. */
final class PriorityLabel
{
    public static function display(?string $priority): string
    {
        return $priority === 'Normal' ? 'Moderate' : ($priority ?? '');
    }
}
