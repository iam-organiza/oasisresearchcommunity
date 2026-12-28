<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Article HTML, kept to what an article needs: text formatting, lists,
 * links, pictures and tables. Scripts, event handlers, forms and embeds are
 * dropped, so nothing typed into the editor can run on the public site.
 * Inline styles stay: imported articles carry their colours and alignment
 * that way, and CSS cannot run code.
 */
final class ArticleHtml
{
    private const BLOCKS = ['p', 'br', 'hr', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'ul', 'ol', 'li', 'figure', 'figcaption', 'div'];

    private const INLINE = ['span', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark', 'small'];

    private const TABLE = ['table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col'];

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): string
    {
        return self::sanitizer()->sanitize((string) $html);
    }

    /**
     * Cleaned article HTML for the public post page, with the leftovers of
     * imported articles tidied away: justified text (wide gaps between words
     * on a phone), fonts and line spacing set on single paragraphs, and empty
     * paragraphs used as spacers. The site's own type and spacing take over.
     * Other styles, such as centred text or colours, stay.
     */
    public static function forReading(?string $html): string
    {
        $html = preg_replace_callback(
            '/\sstyle="([^"]*)"/',
            static function (array $match): string {
                $kept = array_filter(
                    array_map('trim', explode(';', html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5))),
                    static fn (string $rule): bool => $rule !== ''
                        && preg_match('/^(font-family|font-size|line-height)\s*:|^text-align\s*:\s*justify\b/i', $rule) !== 1,
                );

                return $kept === [] ? '' : ' style="'.htmlspecialchars(implode('; ', $kept).';', ENT_QUOTES | ENT_HTML5).'"';
            },
            self::clean($html),
        ) ?? '';

        return preg_replace('/<p\b[^>]*>(?:\s|&nbsp;|&#160;|\x{00A0}|<br\s*\/?>)*<\/p>/iu', '', $html) ?? '';
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(2_000_000);

        foreach ([...self::BLOCKS, ...self::INLINE] as $element) {
            $config = $config->allowElement($element, ['class', 'style']);
        }

        foreach (self::TABLE as $element) {
            $config = $config->allowElement($element, ['class', 'style', 'colspan', 'rowspan', 'scope', 'span']);
        }

        $config = $config
            ->allowElement('a', ['href', 'title', 'target', 'class'])
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height', 'class', 'style'])
            // Links that open a new tab cannot reach back into this one.
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        return self::$sanitizer = new HtmlSanitizer($config);
    }
}
