<?php

namespace App\Services;

/** A current, server-built read context. Arrays contain no lazy model relationships. */
final readonly class StudentSchedulingContext
{
    public function __construct(
        public int $studentId,
        public int $facultyId,
        public int $itemId,
        public string $date,
        public array $binding,
        public array $policy,
        public array $windows,
        public array $classes,
        public array $appointments,
    ) {}
}
