<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\template\liquid\OutputNode;

/**
 * Приводит HTML-поле записи к виду, который нельзя «не закрыть»: разбирает текст в дерево и пишет его заново.
 * Каждый тег закрыт, каждое значение в кавычках, поэтому страница после блока от текста записи не зависит.
 *
 * Список тегов закрытый. Скрипты, стили, формы, SVG и обработчики on… убираются: карточка списка — не место для чужого кода,
 * а полный текст записи по-прежнему выводит её собственная страница.
 */
final class HtmlCleaner
{
    public const MAX_BYTES = 1048576;

    private const TAGS = [
        'a', 'abbr', 'address', 'article', 'aside', 'audio', 'b', 'bdi', 'bdo', 'big', 'blockquote', 'br', 'caption', 'center', 'cite', 'code',
        'col', 'colgroup', 'dd', 'del', 'details', 'dfn', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'font', 'footer', 'h1', 'h2', 'h3', 'h4',
        'h5', 'h6', 'header', 'hr', 'i', 'iframe', 'img', 'ins', 'kbd', 'li', 'main', 'mark', 'nav', 'nobr', 'ol', 'p', 'picture', 'pre', 'q', 's',
        'samp', 'section', 'small', 'source', 'span', 'strike', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead',
        'time', 'tr', 'track', 'tt', 'u', 'ul', 'var', 'video', 'wbr',
    ];

    /** Уходят вместе с содержимым. Остальные незнакомые теги уходят сами, а текст внутри остаётся. */
    private const DROP = [
        'script', 'style', 'head', 'title', 'template', 'noscript', 'noembed', 'noframes', 'object', 'embed', 'applet', 'svg', 'math', 'textarea',
        'select', 'button', 'input', 'frame', 'frameset', 'canvas', 'xmp', 'plaintext', 'listing', 'sx-block',
    ];

    private const EMPTY = ['br', 'col', 'hr', 'img', 'source', 'track', 'wbr'];

    private const ATTRIBUTES = [
        'class', 'id', 'title', 'lang', 'dir', 'role', 'style', 'href', 'target', 'rel', 'name', 'src', 'srcset', 'sizes', 'poster', 'cite',
        'alt', 'width', 'height', 'loading', 'decoding', 'align', 'valign', 'colspan', 'rowspan', 'scope', 'span', 'border', 'cellpadding',
        'cellspacing', 'bgcolor', 'color', 'face', 'size', 'start', 'reversed', 'value', 'type', 'datetime', 'open', 'controls', 'autoplay',
        'muted', 'loop', 'playsinline', 'preload', 'media', 'kind', 'label', 'srclang', 'default', 'allow', 'allowfullscreen', 'frameborder',
        'referrerpolicy', 'itemprop', 'itemscope', 'itemtype', 'content', 'download', 'hreflang',
    ];
    private const URLS = ['href', 'src', 'poster', 'cite'];

    public static function clean(string $html): string
    {
        // Обычный текст разбирать незачем.
        if (strpbrk($html, '<&') === false) {
            return htmlspecialchars(mb_scrub($html, 'UTF-8'), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        // Только ASCII: кодировку задаём мы, а не <meta> внутри текста.
        $source = mb_encode_numericentity(str_replace("\0", '', mb_scrub($html, 'UTF-8')), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument;
        // Закрывающих тегов нет: незакрытая кавычка в тексте забрала бы их в своё значение.
        $dom->loadHTML('<!DOCTYPE html><html><body><div>'.$source, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }
        // Лишний </div> в тексте закрыл бы нашу обёртку: остаток лежит рядом с ней, а не внутри.
        $result = '';
        foreach ($body->childNodes as $i => $node) {
            $result .= $i === 0 && $node->nodeName === 'div' ? self::children($node, 0) : self::node($node, 0);
        }

        return $result;
    }

    private static function children(\DOMNode $node, int $depth): string
    {
        $result = '';
        if ($depth < 200) {
            foreach ($node->childNodes as $child) {
                $result .= self::node($child, $depth + 1);
            }
        }

        return $result;
    }

    private static function node(\DOMNode $node, int $depth): string
    {
        if ($node instanceof \DOMText) { // и CDATA: он наследник
            return htmlspecialchars($node->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        if (!in_array($tag, self::TAGS, true)) {
            return self::children($node, $depth);
        }
        $attributes = '';
        foreach ($node->attributes as $attribute) {
            $attributes .= self::attribute($tag, strtolower($attribute->nodeName), (string) $attribute->nodeValue);
        }
        if ($tag === 'iframe') { // плеер или карта; содержимое браузер не показывает
            return str_contains($attributes, ' src="') ? "<iframe$attributes></iframe>" : '';
        }

        return in_array($tag, self::EMPTY, true) ? "<$tag$attributes>" : "<$tag$attributes>".self::children($node, $depth)."</$tag>";
    }

    private static function attribute(string $tag, string $name, string $value): string
    {
        if (!in_array($name, self::ATTRIBUTES, true) && !preg_match('~^(aria|data)-[a-z0-9][a-z0-9_.-]*$~D', $name)) {
            return '';
        }
        if (isset(AuthorHtml::RESERVED[$name])) {
            return '';
        }
        if (in_array($name, self::URLS, true) && !self::isAllowedUrl($tag, $value)) {
            return '';
        }
        if ($name === 'srcset') {
            foreach (explode(',', $value) as $candidate) {
                if (!OutputNode::isSafeUrl($candidate)) {
                    return '';
                }
            }
        }
        if ($name === 'style' && preg_match('~expression|javascript|behaviou?r|-moz-binding|\\\\~i', $value)) {
            return '';
        }

        return ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
    }

    private static function isAllowedUrl(string $tag, string $url): bool
    {
        if ($tag === 'iframe') {
            return (bool) preg_match('~^\s*(https?:)?//[^\s/]~i', $url);
        }
        // Картинку в тексте редактор вставляет и так.
        if ($tag === 'img' && preg_match('~^data:image/(png|gif|jpeg|webp);base64,[a-z0-9+/=\s]*$~iD', $url)) {
            return true;
        }

        return OutputNode::isSafeUrl($url);
    }
}
