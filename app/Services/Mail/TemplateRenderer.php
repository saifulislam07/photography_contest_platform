<?php

namespace App\Services\Mail;

use App\Data\RenderedEmail;

/**
 * Fills {{variables}} into admin-written templates. Plain string substitution in
 * a single pass: no Blade, no PHP, and a value can never inject another
 * placeholder, Markdown or HTML.
 *
 * - Subject: values inserted as plain text, line breaks removed.
 * - Body: values HTML-escaped and Markdown-escaped; newlines become line breaks.
 *   Variables named *_url accept only http(s) URLs. A list value becomes a
 *   bulleted list. Unknown variables render as nothing.
 * - Shortcodes: [button url="…"]Label[/button] and [panel]…[/panel].
 */
class TemplateRenderer
{
    private const PLACEHOLDER = '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/i';

    /** [button url="…"]Label[/button] (groups 1, 2) or [panel]…[/panel] (group 3); a backslash escapes the bracket. */
    private const SHORTCODES = '/(?<!\\\\)\[button\s+url="([^"]*)"\](.*?)(?<!\\\\)\[\/button\]|(?<!\\\\)\[panel\](.*?)(?<!\\\\)\[\/panel\]/s';

    /**
     * @param  array<string, mixed>  $variables
     */
    public function render(string $subject, string $body, array $variables): RenderedEmail
    {
        return new RenderedEmail($this->subject($subject, $variables), $this->blocks($this->body($body, $variables)));
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    public function subject(string $template, array $variables): string
    {
        $subject = (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => $this->plain($variables[$m[1]] ?? null), $template);

        return trim((string) preg_replace('/\s+/u', ' ', $subject));
    }

    /**
     * The body as Markdown with every value escaped (shortcodes still in place).
     *
     * @param  array<string, mixed>  $variables
     */
    public function body(string $template, array $variables): string
    {
        $template = str_replace("\r\n", "\n", $template);

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => $this->markdownValue($m[1], $variables[$m[1]] ?? null), $template);
    }

    /**
     * Placeholders used in a template that are not in the given list.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    public function unknownVariables(string $template, array $known): array
    {
        preg_match_all(self::PLACEHOLDER, $template, $matches);

        return array_values(array_diff(array_unique($matches[1]), $known));
    }

    /**
     * Split the Markdown into text, button and panel blocks for the mail layout.
     *
     * @return list<array{type: string, text?: string, url?: string, label?: string}>
     */
    public function blocks(string $markdown): array
    {
        $blocks = [];
        $offset = 0;
        preg_match_all(self::SHORTCODES, $markdown, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            [$whole, $start] = $match[0];
            $this->pushText($blocks, substr($markdown, $offset, $start - $offset));

            if (isset($match[3]) && $match[3][1] !== -1) {
                $blocks[] = ['type' => 'panel', 'text' => trim($match[3][0])];
            } else {
                $url = $this->safeUrl(html_entity_decode($match[1][0], ENT_QUOTES | ENT_HTML5));
                $label = trim($this->unescape($match[2][0]));

                if ($url !== '') {
                    $blocks[] = ['type' => 'button', 'url' => $url, 'label' => $label];
                } else {
                    // No usable link: keep the label as text rather than a dead button.
                    $this->pushText($blocks, $match[2][0]);
                }
            }

            $offset = $start + strlen($whole);
        }

        $this->pushText($blocks, substr($markdown, $offset));

        return $blocks;
    }

    private function plain(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => $this->plain($item), $value));
        }

        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    private function markdownValue(string $name, mixed $value): string
    {
        if (str_ends_with($name, '_url')) {
            return $this->encodeUrl($this->safeUrl($this->plain($value)));
        }

        if (is_array($value)) {
            $items = array_map(fn ($item) => '- '.$this->escape($this->plain($item)), array_values($value));

            return $items === [] ? '' : "\n".implode("\n", $items)."\n";
        }

        return $this->escape($this->plain($value));
    }

    /**
     * Neutralise HTML and Markdown in a value so it always reads as literal text.
     */
    public function escape(string $value): string
    {
        $value = htmlspecialchars(str_replace("\r\n", "\n", $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Inline syntax: emphasis, code, links/images, tables, strike, headings, placeholders.
        $value = (string) preg_replace('/([\\\\`*_\[\]{}#|~!])/', '\\\\$1', $value);

        // Block syntax at the start of a line: lists, setext underlines, numbered lists.
        $value = (string) preg_replace('/^(\s*)([-+=])/m', '$1\\\\$2', $value);
        $value = (string) preg_replace('/^(\s*\d+)([.)])/m', '$1\\\\$2', $value);

        // Keep the author's line breaks without starting new blocks.
        return str_replace("\n", "<br>\n", trim($value));
    }

    private function unescape(string $value): string
    {
        $value = (string) preg_replace('/\\\\(.)/', '$1', str_replace("<br>\n", ' ', $value));

        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function safeUrl(string $value): string
    {
        $value = trim($value);

        return preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : '';
    }

    /**
     * Characters that could end a Markdown link or break out of an attribute.
     */
    private function encodeUrl(string $url): string
    {
        return strtr($url, [
            ' ' => '%20', '"' => '%22', "'" => '%27', '(' => '%28', ')' => '%29', '*' => '%2A',
            '<' => '%3C', '>' => '%3E', '\\' => '%5C', '`' => '%60', '[' => '%5B', ']' => '%5D',
        ]);
    }

    /**
     * @param  list<array{type: string, text?: string, url?: string, label?: string}>  $blocks
     */
    private function pushText(array &$blocks, string $text): void
    {
        if (trim($text) !== '') {
            $blocks[] = ['type' => 'markdown', 'text' => trim($text, "\n")];
        }
    }
}
