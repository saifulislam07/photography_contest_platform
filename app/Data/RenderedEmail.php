<?php

namespace App\Data;

/**
 * A template with its variables filled in, ready for the mail layout.
 *
 * Blocks: {type: 'markdown'|'panel', text: string} or {type: 'button', url: string, label: string}.
 */
final readonly class RenderedEmail
{
    /**
     * @param  list<array{type: string, text?: string, url?: string, label?: string}>  $blocks
     */
    public function __construct(
        public string $subject,
        public array $blocks,
    ) {
        //
    }
}
