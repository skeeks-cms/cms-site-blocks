<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\Pcre;

/**
 * Делит HTML на теги, текст и комментарии так же, как браузер, и ничего не меняет: только сообщает границы.
 * Один на весь пакет: поиск блоков, служебные признаки и корневой тег элемента видят один и тот же HTML.
 *
 * Незаконченный тег в конце текста — тоже тег (complete = false): браузер достроит его тем, что стоит на странице дальше.
 */
final class HtmlLexer
{
    /** Внутри них браузер тегов не видит. noscript — потому что сценарии у посетителя включены. */
    private const RAW = ['script' => 1, 'style' => 1, 'textarea' => 1, 'title' => 1, 'xmp' => 1, 'iframe' => 1, 'noembed' => 1, 'noframes' => 1, 'noscript' => 1];

    /** Пробелы для браузера — эти пять знаков. У \s и trim() в PHP их больше: по лишнему разбор разошёлся бы с браузером. */
    private const SPACE = " \t\r\n\f";

    /** Сколько атрибутов одного тега разбор помнит. Остальные он проходит, а тег помечает (more): судить о нём нельзя. */
    public const MAX_ATTRIBUTES = 500;

    /**
     * @return \Generator<int, array{type: string, start: int, end: int, name?: string, nameEnd?: int, attributes?: list<array{name: string, start: int, end: int, value: string}>, selfClosing?: bool, complete?: bool, more?: bool}>
     *   type: text, open, close, other (комментарий, объявление, содержимое script). У атрибута start — вместе с пробелом перед ним,
     *   value — как в тексте, сущности не раскрыты.
     */
    public static function tokens(string $html): \Generator
    {
        $length = strlen($html);
        $i = 0;
        while ($i < $length) {
            $start = $i;
            // Текст до тега: «<», после которого не буква, «/», «!» и «?», — обычный знак.
            while (true) {
                $i += strcspn($html, '<', $i);
                if ($i >= $length) {
                    break;
                }
                $next = $html[$i + 1] ?? '';
                if (ctype_alpha($next) || $next === '!' || $next === '?' || ($next === '/' && ($html[$i + 2] ?? '') !== '')) {
                    break;
                }
                $i++;
            }
            if ($i > $start) {
                yield ['type' => 'text', 'start' => $start, 'end' => $i];
                continue;
            }

            $next = $html[$i + 1];
            if ($next === '!' || $next === '?' || ($next === '/' && !ctype_alpha($html[$i + 2]))) {
                $i = self::skip($html, $i, $length);
                yield ['type' => 'other', 'start' => $start, 'end' => $i];
                continue;
            }

            $token = self::tag($html, $i, $length);
            $i = $token['end'];
            yield $token;

            if ($token['type'] === 'open' && $token['complete']) {
                $end = $i;
                if (isset(self::RAW[$token['name']])) {
                    $end = Pcre::match('~</'.$token['name'].'(?=[ \t\r\n\f/>]|\z)~i', $html, $m, PREG_OFFSET_CAPTURE, $i) ? $m[0][1] : $length;
                } elseif ($token['name'] === 'plaintext') {
                    $end = $length;
                }
                if ($end > $i) {
                    yield ['type' => 'other', 'start' => $i, 'end' => $end];
                    $i = $end;
                }
            }
        }
    }

    /** Комментарий, <!doctype>, <?…> и </…> без имени. */
    private static function skip(string $html, int $i, int $length): int
    {
        if (substr_compare($html, '<!--', $i, 4) === 0) {
            if (Pcre::match('~\G<!---?>~', $html, $m, 0, $i)) {
                return $i + strlen($m[0]);
            }

            return Pcre::match('~--!?>~', $html, $m, PREG_OFFSET_CAPTURE, $i + 4) ? $m[0][1] + strlen($m[0][0]) : $length;
        }
        $end = strpos($html, '>', $i);

        return $end === false ? $length : $end + 1;
    }

    private static function tag(string $html, int $start, int $length): array
    {
        $close = $html[$start + 1] === '/';
        $i = $start + ($close ? 2 : 1);
        $size = strcspn($html, self::SPACE.'/>', $i);
        $name = strtolower(substr($html, $i, $size));
        $i += $size;
        $token = ['type' => $close ? 'close' : 'open', 'start' => $start, 'end' => $length, 'name' => $name, 'nameEnd' => $i, 'attributes' => [], 'selfClosing' => false, 'complete' => false];

        while (true) {
            $from = $i;
            $i += strspn($html, self::SPACE.'/', $i);
            if ($i >= $length) {
                return $token;
            }
            if ($html[$i] === '>') {
                $token['selfClosing'] = $i > $from && $html[$i - 1] === '/';
                $token['complete'] = true;
                $token['end'] = $i + 1;

                return $token;
            }
            $nameStart = $i;
            $i++; // первый знак имени — любой, даже «=»
            $i += $i < $length ? strcspn($html, self::SPACE.'/>=', $i) : 0;
            $attribute = ['name' => strtolower(substr($html, $nameStart, $i - $nameStart)), 'start' => $from, 'end' => $i, 'value' => ''];
            $value = $i + ($i < $length ? strspn($html, self::SPACE, $i) : 0);
            if ($value < $length && $html[$value] === '=') {
                $i = $value + 1;
                $i += $i < $length ? strspn($html, self::SPACE, $i) : 0;
                $quote = $html[$i] ?? '';
                if ($quote === '"' || $quote === "'") {
                    $end = strpos($html, $quote, $i + 1);
                    $attribute['value'] = substr($html, $i + 1, ($end === false ? $length : $end) - $i - 1);
                    $i = $end === false ? $length : $end + 1;
                } elseif ($i < $length) {
                    $size = strcspn($html, self::SPACE.'>', $i);
                    $attribute['value'] = substr($html, $i, $size);
                    $i += $size;
                }
                $attribute['end'] = $i;
            }
            if (count($token['attributes']) < self::MAX_ATTRIBUTES || isset(AuthorHtml::RESERVED[$attribute['name']])) {
                $token['attributes'][] = $attribute;
            } else {
                $token['more'] = true;
            }
        }
    }
}
