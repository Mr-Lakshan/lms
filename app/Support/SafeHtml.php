<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Phase 15 security fix: cleans rich HTML written in the lesson editor before it is shown.
 * Keeps normal formatting (headings, lists, tables, links, images, video embeds) and removes
 * anything that can run code: <script>, event attributes (onclick...), javascript: links, forms.
 */
class SafeHtml
{
    /** Tags that are removed together with everything inside them. */
    private const DROP = ['script', 'style', 'noscript', 'template', 'object', 'embed', 'applet', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math', 'frame', 'frameset', 'head', 'title'];

    /** Allowed tags and their allowed attributes (plus the global ones). */
    private const TAGS = [
        'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [],
        's' => [], 'strike' => [], 'del' => [], 'ins' => [], 'mark' => [], 'small' => [], 'sub' => [], 'sup' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => ['start', 'type', 'reversed'], 'li' => ['value'], 'dl' => [], 'dt' => [], 'dd' => [],
        'blockquote' => ['cite'], 'pre' => [], 'code' => [], 'kbd' => [], 'samp' => [], 'abbr' => [], 'cite' => [], 'q' => [],
        'figure' => [], 'figcaption' => [], 'caption' => [],
        'table' => ['border', 'cellpadding', 'cellspacing', 'width', 'summary'], 'thead' => [], 'tbody' => [], 'tfoot' => [],
        'tr' => [], 'th' => ['colspan', 'rowspan', 'scope', 'width', 'height'], 'td' => ['colspan', 'rowspan', 'width', 'height'],
        'colgroup' => ['span', 'width'], 'col' => ['span', 'width'],
        'a' => ['href', 'target', 'rel', 'name'], 'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'iframe' => ['src', 'width', 'height', 'allow', 'allowfullscreen', 'frameborder', 'title'],
        'video' => ['src', 'controls', 'width', 'height', 'poster'], 'audio' => ['src', 'controls'], 'source' => ['src', 'type'],
    ];

    private const GLOBAL_ATTRS = ['class', 'style', 'title', 'id', 'dir', 'lang', 'align'];

    private const STYLE_PROPS = ['text-align', 'padding-left', 'margin-left', 'margin-right', 'width', 'height', 'max-width',
        'color', 'background-color', 'font-weight', 'font-style', 'text-decoration', 'vertical-align', 'float',
        'border', 'border-width', 'border-style', 'border-color', 'border-collapse', 'list-style-type', 'display'];

    /** Video embeds allowed in iframes. */
    private const IFRAME_HOSTS = ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        'drive.google.com', 'docs.google.com', 'www.loom.com', 'fast.wistia.net', 'player.cloudinary.com'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__safe_root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__safe_root');
        if (! $root) {
            return e(strip_tags($html));
        }
        self::walk($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            if (! array_key_exists($tag, self::TAGS)) {
                // Unknown tag: keep its text and children, drop the tag itself.
                self::walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            self::cleanAttributes($child, $tag);
            if ($tag === 'iframe' && ! $child->hasAttribute('src')) {
                $node->removeChild($child);

                continue;
            }
            self::walk($child);
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        $allowed = array_merge(self::GLOBAL_ATTRS, self::TAGS[$tag]);

        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            $value = trim($attr->value);

            if (! in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->name);

                continue;
            }
            if ($name === 'style') {
                $style = self::cleanStyle($value);
                $style === '' ? $el->removeAttribute($attr->name) : $el->setAttribute('style', $style);
            } elseif ($name === 'id' && str_starts_with($value, '__')) {
                $el->removeAttribute($attr->name);
            } elseif (in_array($name, ['href', 'src', 'poster', 'cite'], true) && ! self::urlAllowed($tag, $name, $value)) {
                $el->removeAttribute($attr->name);
            }
        }

        if ($tag === 'a' && strtolower($el->getAttribute('target')) === '_blank') {
            $el->setAttribute('rel', 'noopener noreferrer nofollow');
        }
    }

    private static function urlAllowed(string $tag, string $attr, string $url): bool
    {
        // Strip characters browsers ignore inside a scheme ("java\tscript:", "&#0;").
        $plain = strtolower(preg_replace('/[\x00-\x20]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5)));

        if ($tag === 'iframe') {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            return str_starts_with($plain, 'https://') && in_array($host, self::IFRAME_HOSTS, true);
        }
        if ($tag === 'img' && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#', $plain)) {
            return true;
        }
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#', $plain, $m)) {
            $scheme = rtrim($m[0], ':');
            $ok = $tag === 'a' ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];

            return in_array($scheme, $ok, true);
        }

        return true; // relative links (/page, #part, page.html) and //host links
    }

    private static function cleanStyle(string $style): string
    {
        $keep = [];
        foreach (explode(';', $style) as $rule) {
            [$prop, $val] = array_pad(array_map('trim', explode(':', $rule, 2)), 2, '');
            $prop = strtolower($prop);
            if ($prop === '' || $val === '' || ! in_array($prop, self::STYLE_PROPS, true)) {
                continue;
            }
            if (preg_match('/url\s*\(|expression|javascript:|behavior|@import|[<>\\\\]/i', $val)) {
                continue;
            }
            $keep[] = $prop . ': ' . $val;
        }

        return implode('; ', $keep);
    }
}
