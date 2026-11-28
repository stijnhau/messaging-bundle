<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Service;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Message bodies are rich text from an editor, stored and rendered as HTML -
 * so they're cut down to a safe subset on the way in (and may be again on
 * the way out). The endpoint can be called directly, bypassing any editor,
 * so this is what stands between a crafted <script>/onclick and the page.
 */
final class RichTextSanitizer
{
    private readonly HtmlSanitizerInterface $sanitizer;

    public function __construct(?HtmlSanitizerInterface $sanitizer = null)
    {
        $this->sanitizer = $sanitizer ?? new HtmlSanitizer((new HtmlSanitizerConfig())->allowSafeElements());
    }

    public function sanitize(string $html): string
    {
        return $this->sanitizer->sanitize($html);
    }

    /** Whether the HTML has any visible text at all (an editor's empty "<p><br></p>" doesn't). */
    public static function isBlank(string $html): bool
    {
        return '' === self::toPlainText($html);
    }

    /** The visible text of a body, for previews, notifications and plain-text clients. */
    public static function toPlainText(string $html): string
    {
        $text = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/blockquote)\b[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\u{00A0}]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/ *\n */", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Text from a plain textarea (no editor, e.g. JavaScript off) as HTML:
     * escaped, paragraphs on blank lines, <br> on single newlines. Input
     * that already looks like HTML is returned untouched.
     */
    public static function plainTextToHtml(string $text): string
    {
        if (preg_match('#<(p|br|div|ul|ol|li|strong|em|b|i|u|s|a|blockquote|h[1-6])\b#i', $text)) {
            return $text;
        }

        $paragraphs = preg_split("/\R{2,}/", trim($text)) ?: [];
        $paragraphs = array_filter(array_map('trim', $paragraphs), static fn (string $p) => '' !== $p);

        return implode('', array_map(
            static fn (string $p) => '<p>'.preg_replace('/\R/', '<br>', htmlspecialchars($p, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')).'</p>',
            $paragraphs,
        ));
    }
}
