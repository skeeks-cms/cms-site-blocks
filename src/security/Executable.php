<?php
namespace skeeks\siteblocks\security;

use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\HtmlLexer;

/**
 * Что в HTML автора выполняет код: script, обработчики on…, опасные адреса, srcdoc, теги с чужим содержимым.
 *
 * Правило одно: чего разбор не понимает точно так же, как браузер, то считается исполняемым. Лишний отказ исправит человек с правом
 * cms.view.script, а пропуск дал бы код на страницах сайта тому, у кого права нет.
 *
 * Судят текст автора, а посетитель видит его уже без блоков: на месте блока — его вывод, запасной текст или ничего. Поэтому исполняемым
 * считается и то, что изменило бы чтение соседей: «<» прямо перед блоком и запасной текст, который открывает или закрывает чужое окружение.
 */
final class Executable
{
    /** Выполняют или подменяют содержимое сами по себе. */
    private const TAGS = ['base' => 1, 'object' => 1, 'embed' => 1, 'applet' => 1, 'frame' => 1, 'frameset' => 1, 'portal' => 1, 'fencedframe' => 1, 'plaintext' => 1];
    /** Анимация SVG ставит адрес позже: её значение проверяется целиком. */
    private const ANIMATION = ['animate' => 1, 'set' => 1, 'animatetransform' => 1, 'animatemotion' => 1, 'discard' => 1];
    /** Внутри SVG и MathML браузер читает их содержимое как обычную разметку. */
    private const RAW = ['style' => 1, 'textarea' => 1, 'title' => 1, 'xmp' => 1, 'iframe' => 1, 'noembed' => 1, 'noframes' => 1, 'noscript' => 1, 'script' => 1];
    /** Внутри этих тегов тот же кусок браузер читает иначе или не читает вовсе: обёртка способна оживить то, что стояло текстом. */
    private const CONTEXT = ['svg' => 1, 'math' => 1, 'template' => 1, 'select' => 1, 'table' => 1, 'foreignobject' => 1, 'desc' => 1, 'mi' => 1, 'mo' => 1, 'mn' => 1, 'ms' => 1, 'mtext' => 1, 'annotation-xml' => 1, 'frameset' => 1, 'form' => 1] + self::RAW;

    /** Обычный тег внутри SVG и MathML выводит браузер из них: дальше тот же кусок читается по-другому. */
    private const BREAKOUT = '~^(b|big|blockquote|body|br|center|code|dd|div|dl|dt|em|embed|font|h[1-6]|head|hr|i|img|li|listing|menu|meta|nobr|ol|p|pre|ruby|s|small|span|strong|strike|sub|sup|table|tt|u|ul|var)$~';

    private const DATA = ['script' => ['application/json' => 1, 'application/ld+json' => 1]];

    /**
     * Чего не было и что появилось. Сравниваются сами куски, байт в байт, с числом повторов: правка текста рядом, перестановка и
     * удаление скрипта ничего не добавляют. Кусок помнит, внутри чего он стоит.
     *
     * @param string $field css_code — стили темы: они стоят внутри тега style
     * @return list<string>
     */
    public static function added(?string $before, ?string $after, string $field = ''): array
    {
        if ((string) $before === (string) $after) {
            return [];
        }
        $known = array_count_values(self::find((string) $before, $field));
        $added = [];
        foreach (self::find((string) $after, $field) as $piece) {
            if (($known[$piece] ?? 0) > 0) {
                $known[$piece]--;
            } else {
                $added[] = ltrim(strstr($piece, "\0") ?: $piece, "\0");
            }
        }

        return $added;
    }

    /** @return list<string> кусок вместе с тем, внутри чего он стоит: «svg>desc», нулевой байт, сам кусок */
    public static function find(string $html, string $field = ''): array
    {
        if ($field === 'css_code') {
            // Выйти из стилей можно только закрывающим тегом; дальше — обычный HTML страницы.
            $end = stripos($html, '</style');

            return $end === false ? [] : [substr($html, $end)];
        }

        return array_map(fn ($piece) => $piece[0]."\0".$piece[1], self::scan($html));
    }

    /** @return list<array{0: string, 1: string}> окружение и кусок */
    private static function scan(string $html, string $around = '', int $depth = 0): array
    {
        if ($depth > 5) {
            return [[$around, $html]];
        }
        $found = [];
        $inside = [];
        $block = null; // открытый <sx-block>: где начался запасной текст и внутри чего он стоит
        $length = strlen($html);
        $tokens = iterator_to_array(HtmlLexer::tokens($html), false);
        $fallback = $depth === 0 ? self::fallbacks($html, $tokens) : [];
        foreach ($tokens as $i => $token) {
            $raw = substr($html, $token['start'], $token['end'] - $token['start']);
            $where = ($fallback[$i] ?? $around).implode('>', $inside);
            if ($token['type'] === 'text') {
                $next = $tokens[$i + 1] ?? null;
                if ($depth === 0 && str_ends_with(rtrim($raw, '/'), '<') && (!$next || ($next['name'] ?? '') === AuthorHtml::TAG)) {
                    $found[] = ["$where>…", substr($html, $token['start'] + strrpos($raw, '<'))]; // тег достроит то, что окажется следом
                }
                continue;
            }
            $foreign = end($inside) !== '!' && array_intersect(['svg', 'math'], $inside);
            if ($token['type'] === 'other') {
                $content = ($tokens[$i - 1]['type'] ?? '') === 'open' && isset(self::RAW[$tokens[$i - 1]['name']]); // уже проверено вместе со своим тегом
                if (str_starts_with($raw, $foreign ? '<![' : '<![CDATA[') && ($foreign || !$content)) {
                    // CDATA в SVG кончается не там, где в HTML, а незакрытый <svg> может прийти и из шаблона, раньше этого текста.
                    $found[] = [$where.($content ? ">{$tokens[$i - 1]['name']}" : '').'>…', substr($html, $token['start'])];
                    break;
                }
                // Незакрытый комментарий, объявление или тег: чем он закончится, решит текст, который стоит на странице дальше.
                if ($token['end'] === $length && !$content && !self::closed($raw)) {
                    $found[] = [$where, $raw];
                }
                continue;
            }
            if (!$token['complete']) {
                $found[] = [$where, $raw];
                continue;
            }
            $name = $token['name'];
            if ($name === AuthorHtml::TAG && $depth === 0) {
                if ($token['type'] === 'close' && $block && $block[1] !== $inside) {
                    // Показан запасной текст или нет, решится при показе: от этого зависит, внутри чего стоит всё дальше.
                    $found[] = [implode('>', $block[1])."|$where>…", substr($html, $block[0])];
                    break;
                }
                $block = $token['type'] === 'open' && !$token['selfClosing'] ? [$token['end'], $inside] : null;
            }
            if ($foreign && ($token['type'] === 'open' ? preg_match(self::BREAKOUT, $name) : in_array($name, ['p', 'br'], true))) {
                $inside[] = '!';
            }
            if ($token['type'] === 'close') {
                // Закрылось то, что внутри, вместе с ним; лишний закрывающий тег ничего не меняет.
                $at = isset(self::CONTEXT[$name]) ? array_search($name, array_reverse($inside, true), true) : false;
                $at === false or array_splice($inside, $at);
                continue;
            }
            $content = ($tokens[$i + 1]['type'] ?? '') === 'other' && isset(self::RAW[$name]) ? substr($html, $tokens[$i + 1]['start'], $tokens[$i + 1]['end'] - $tokens[$i + 1]['start']) : '';
            if (isset(self::RAW[$name]) && $token['end'] + strlen($content) >= $length) {
                // Без закрывающего тега: такой скрипт ещё не работает, а закрытый — уже да, поэтому это разные куски.
                $found[] = ["$where>…", substr($html, $token['start'])];
                continue;
            }
            if ($name === 'script') {
                if (str_contains($content, '<!--') || ($foreign && str_contains($content, '<'))) {
                    // «<!--<script>» внутри скрипта и любой тег в скрипте SVG: где он кончится, браузер решает по своим правилам. Дальше — всё его.
                    $found[] = ["$where>…", substr($html, $token['start'])];
                    break;
                }
                if (!isset(self::DATA['script'][self::type($token['attributes'])])) {
                    $found[] = [$where, $raw.$content];
                } else {
                    array_push($found, ...self::scan($content, "$where>script>", $depth + 1));
                }
            } elseif ($content !== '') {
                array_push($found, ...self::scan($content, "$where>$name>", $depth + 1));
            }
            if (self::runs($name === 'script' ? '' : $name, $token['attributes'])) {
                $found[] = [$where, $raw];
            }
            isset(self::CONTEXT[$name]) and $inside[] = $name;
        }

        return $found;
    }

    /**
     * Что стоит внутри блока, то показано, только когда блока нет. Код там принадлежит своему блоку: вынести его наружу или сменить сам
     * блок — всё равно что поставить код заново.
     *
     * @return array<int, string> номер куска => тег блока, для которого он запасной
     */
    private static function fallbacks(string $html, array $tokens): array
    {
        $result = [];
        $open = null;
        foreach ($tokens as $i => $token) {
            if (($token['name'] ?? '') !== AuthorHtml::TAG || !$token['complete']) {
                continue;
            }
            if ($token['type'] === 'close' && $open !== null) {
                $start = $tokens[$open]['start'];
                $result += array_fill_keys(range($open + 1, $i), substr($html, $start, $tokens[$open]['end'] - $start));
            }
            $open = $token['type'] === 'open' && !$token['selfClosing'] ? $i : null;
        }

        return $result;
    }

    private static function closed(string $raw): bool
    {
        return str_starts_with($raw, '<!--') ? (bool) preg_match('~^<!--(?:-?>|.*--!?>)\z~s', $raw) : str_ends_with($raw, '>');
    }

    /** Вид скрипта, как его прочтёт браузер: действует первый атрибут. */
    private static function type(array $attributes): string
    {
        foreach ($attributes as $attribute) {
            if ($attribute['name'] === 'type') {
                return strtolower(trim(html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\f"));
            }
        }

        return '';
    }

    private static function runs(string $tag, array $attributes): bool
    {
        if (isset(self::TAGS[$tag]) || str_contains($tag, '<') || str_contains($tag, "\0")) {
            return true;
        }
        foreach ($attributes as $attribute) {
            $name = $attribute['name'];
            // «<» или кавычка в имени — след незакрытой кавычки раньше: границы атрибутов уже не те, что видит автор.
            if (preg_match('~^on|[<"\'\x00]~', $name) || $name === 'srcdoc' || ($tag === 'meta' && $name === 'http-equiv')) {
                return true;
            }
            $value = self::address($attribute['value']);
            $script = '~(java|vb|live)script:~';
            if (isset(self::ANIMATION[$tag]) || $tag === 'meta' ? preg_match($script, $value) || str_contains($value, 'data:') : preg_match('~^(java|vb|live)script:~', $value)) {
                return true;
            }
            if (str_starts_with($value, 'data:') && ($tag === 'iframe' || $tag === 'use' || $tag === 'a' || !preg_match('~^data:(image|font|audio|video)/~', $value))) {
                return true;
            }
        }

        return false;
    }

    /** Адрес глазами браузера: сущности раскрыты, в том числе без «;», управляющие знаки, табуляция и переводы строк выброшены. */
    private static function address(string $value): string
    {
        $value = preg_replace('~&#(x[0-9a-f]+|[0-9]+);?~i', '&#$1;', $value) ?? $value;
        $value = preg_replace_callback('~&#(x[0-9a-f]+|[0-9]+);~i', function ($m) {
            $code = stripos($m[1], 'x') === 0 ? hexdec(substr($m[1], 1)) : (float) $m[1];

            return $code > 0 && $code < 0x110000 && ($code < 0xD800 || $code > 0xDFFF) ? (string) mb_chr((int) $code, 'UTF-8') : "\u{FFFD}";
        }, $value) ?? $value;
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return strtolower(preg_replace('~[\x00-\x20]+~', '', $value) ?? $value);
    }
}
