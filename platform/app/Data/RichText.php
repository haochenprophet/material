<?php
declare(strict_types=1);

/** 富文本安全层：仅保留白名单标签/样式/资源 URL，供问题追踪等编辑器使用。 */
final class RichText
{
    private const ALLOWED_TAGS = ['p', 'div', 'br', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'ul', 'ol', 'li', 'a', 'img', 'video', 'audio', 'source', 'figure', 'figcaption', 'blockquote', 'pre', 'code', 'h1', 'h2', 'h3', 'h4', 'font'];

    private const REMOVE_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math', 'template'];

    private const STYLE_PROPS = ['color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-decoration', 'text-align'];

    public static function isRich(string $value): bool
    {
        return preg_match('/<\s*(p|div|br|span|b|strong|i|em|u|s|ul|ol|li|a|img|video|audio|figure|figcaption|blockquote|pre|code|h[1-4]|font)\b/i', $value) === 1;
    }

    /** 展示：富文本安全渲染；旧纯文本走 CommentText（保留自动链接/@）。 */
    public static function html(string $value): string
    {
        if (!self::isRich($value)) { return CommentText::html($value); }
        return self::sanitize($value);
    }

    public static function plainText(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\xC2\xA0", "\xE2\x80\x8B"], [' ', ''], $text);
        return trim($text);
    }

    public static function sanitize(string $html, int $maxText = 8000): string
    {
        $html = trim($html);
        if ($html === '') { return ''; }
        if (strlen($html) > 200000) {
            return nl2br(CuiHtml::e(mb_substr(self::plainText($html), 0, $maxText)), false);
        }
        if (!self::isRich($html)) {
            $html = nl2br(CuiHtml::e($html), false);
        }
        if (self::plainText($html) === '' && preg_match('/<\s*(img|video|audio|source|figure)\b/i', $html) !== 1) { return ''; }
        if (mb_strlen(self::plainText($html), 'UTF-8') > $maxText) {
            return nl2br(CuiHtml::e(mb_substr(self::plainText($html), 0, $maxText)), false);
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="rich-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('rich-root');
        if ($root === null) { return ''; }
        self::cleanChildren($root);
        $out = '';
        foreach ($root->childNodes as $child) { $out .= $doc->saveHTML($child); }
        return $out;
    }

    private static function cleanChildren(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) { $children[] = $child; }
        foreach ($children as $child) {
            if ($child instanceof DOMText) { continue; }
            if (!$child instanceof DOMElement) { $child->parentNode?->removeChild($child); continue; }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::REMOVE_TAGS, true)) {
                $child->parentNode?->removeChild($child);
                continue;
            }
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrap($child);
                continue;
            }
            self::cleanAttributes($child, $tag);
            if (in_array($tag, ['img', 'video', 'audio', 'source'], true) && !$child->hasAttribute('src')) {
                $child->parentNode?->removeChild($child);
                continue;
            }
            self::cleanChildren($child);
        }
    }

    private static function unwrap(DOMElement $el): void
    {
        $parent = $el->parentNode;
        if ($parent === null) { return; }
        while ($el->firstChild !== null) { $parent->insertBefore($el->firstChild, $el); }
        $parent->removeChild($el);
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        $remove = [];
        foreach ($el->attributes as $attr) {
            $name = strtolower($attr->nodeName);
            $value = trim((string) $attr->nodeValue);
            if (str_starts_with($name, 'on') || in_array($name, ['id', 'name', 'class', 'contenteditable', 'data-*'], true)) {
                $remove[] = $name;
                continue;
            }
            if ($name === 'style') {
                $safe = self::cleanStyle($value);
                if ($safe === '') { $remove[] = $name; } else { $el->setAttribute('style', $safe); }
                continue;
            }
            if ($tag === 'a') {
                if ($name === 'href') {
                    if (!self::safeLink($value)) { $remove[] = $name; }
                    continue;
                }
                if (in_array($name, ['target', 'rel', 'title'], true)) { continue; }
                $remove[] = $name;
                continue;
            }
            if ($tag === 'img') {
                if ($name === 'src') {
                    if (!self::safeMediaUrl($value)) { $remove[] = $name; }
                    continue;
                }
                if (in_array($name, ['alt', 'title', 'width', 'height', 'loading'], true)) { continue; }
                $remove[] = $name;
                continue;
            }
            if (in_array($tag, ['video', 'audio', 'source'], true)) {
                if ($name === 'src' && !self::safeMediaUrl($value)) { $remove[] = $name; }
                elseif ($name === 'poster' && !self::safeMediaUrl($value)) { $remove[] = $name; }
                elseif (!in_array($name, ['src', 'type', 'controls', 'preload', 'poster', 'title'], true)) { $remove[] = $name; }
                continue;
            }
            if ($tag === 'font') {
                if (in_array($name, ['color', 'face', 'size'], true)) { continue; }
                $remove[] = $name;
                continue;
            }
            $remove[] = $name;
        }
        foreach ($remove as $name) {
            if ($el->hasAttribute($name)) { $el->removeAttribute($name); }
        }
        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'nofollow ugc noopener noreferrer');
        }
        if ($tag === 'img' && $el->hasAttribute('src')) { $el->setAttribute('loading', 'lazy'); }
        if (in_array($tag, ['video', 'audio'], true)) { $el->setAttribute('controls', 'controls'); }
    }

    private static function cleanStyle(string $style): string
    {
        $out = [];
        foreach (explode(';', $style) as $piece) {
            $parts = explode(':', $piece, 2);
            if (count($parts) !== 2) { continue; }
            $prop = strtolower(trim($parts[0]));
            $value = trim($parts[1]);
            if (!in_array($prop, self::STYLE_PROPS, true) || $value === '') { continue; }
            if (preg_match('/(url\s*\(|expression|javascript:|behavior\s*:|-moz-binding)/i', $value) === 1) { continue; }
            if (!preg_match('/^[#(),.%\-\s\p{L}\p{N}]+$/u', $value)) { continue; }
            $out[] = $prop . ': ' . mb_substr($value, 0, 120);
        }
        return implode('; ', $out);
    }

    private static function safeLink(string $url): bool
    {
        $url = self::normalizeBaseUrl($url);
        if (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false) { return true; }
        if (str_contains($url, '..') || str_contains($url, '\\')) { return false; }
        return preg_match('#^/issues/media/\d+$#i', $url) === 1
            || preg_match('#^/resources/\d+$#i', $url) === 1
            || preg_match('#^/uploads/(tasks|comments|messages)/[A-Za-z0-9/._-]+$#', $url) === 1
            || preg_match('#^/files/(view|raw|download)\?[^"\s]+$#i', $url) === 1;
    }

    private static function safeMediaUrl(string $url): bool
    {
        $url = self::normalizeBaseUrl($url);
        if (str_contains($url, '..') || str_contains($url, '\\')) { return false; }
        return preg_match('#^/issues/media/\d+$#', $url) === 1
            || preg_match('#^/resources/\d+$#', $url) === 1
            || preg_match('#^/uploads/(tasks|comments|messages)/[A-Za-z0-9/._-]+$#', $url) === 1;
    }

    private static function normalizeBaseUrl(string $url): string
    {
        $base = defined('APP_BASE_URL') ? rtrim((string) APP_BASE_URL, '/') : '';
        if ($base !== '' && str_starts_with($url, $base . '/')) {
            return substr($url, strlen($base));
        }
        return $url;
    }
}
