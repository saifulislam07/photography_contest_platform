<?php

namespace App\Data;

/**
 * Result of generating a round's assignments.
 */
final readonly class AssignmentSummary
{
    /**
     * @param  array<int, int>  $loads  judge id => entries assigned
     * @param  list<string>  $shortfalls  entry codes that got fewer judges than required
     */
    public function __construct(
        public int $entries,
        public int $assignments,
        public array $loads,
        public array $shortfalls,
    ) {
        //
    }

    public function isBalanced(): bool
    {
        return $this->loads === [] || max($this->loads) - min($this->loads) <= 1;
    }
}
