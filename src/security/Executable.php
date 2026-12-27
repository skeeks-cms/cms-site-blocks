<?php
namespace skeeks\siteblocks\security;

use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\HtmlLexer;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\PcreError;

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

    /** Глубже в тексте автора не бывает, а в незакрытых <svg> разбор завяз бы. */
    private const MAX_DEPTH = 100;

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
        try {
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
        } catch (PcreError) {
            return [(string) $after]; // проверить не удалось
        }
    }

    /** @return list<string> кусок вместе с тем, внутри чего он стоит: «svg>desc», нулевой байт, сам кусок */
    public static function find(string $html, string $field = ''): array
    {
        if ($field === 'css_code') {
            // Выйти из стилей можно только закрывающим тегом; дальше — обычный HTML страницы.
            $end = stripos($html, '</style');

            return $end === false ? [] : [substr($html, $end)];
        }
        $found = [];
        self::scan($html, '', 0, $found);

        return $found;
    }

    /**
     * Текст читается за один проход, тег за тегом: память и время не зависят от того, как он написан. Кусок «…» — всё до конца текста,
     * и на нём проход кончается: дальше судить не о чем.
     *
     * @param list<string> $found
     */
    private static function scan(string $html, string $around, int $depth, array &$found): void
    {
        if ($depth > 5) {
            $found[] = "$around\0$html";

            return;
        }
        $inside = [];
        $length = strlen($html);
        // Код внутри блока показан, только когда блока нет. Он принадлежит своему блоку: вынести его или сменить блок — поставить заново.
        $fallbacks = $depth === 0 && stripos($html, '<'.AuthorHtml::TAG) !== false ? self::fallbacks($html) : [];
        $fallback = null; // [начало, конец, метка блока, внутри чего он стоит]
        $tokens = HtmlLexer::tokens($html);
        $take = static function () use ($tokens): ?array {
            $token = $tokens->valid() ? $tokens->current() : null;
            $tokens->next();

            return $token;
        };
        $where = static function () use (&$inside, &$fallback, $around): string {
            return self::short(($fallback[2] ?? $around).implode('>', $inside));
        };
        $add = static function (string $piece, string $mark = '') use (&$found, $where) {
            $found[] = $where()."$mark\0$piece";
        };
        $next = $take();
        for ($previous = null; $token = $next; $previous = $token) {
            $next = $take();
            $raw = substr($html, $token['start'], $token['end'] - $token['start']);
            if ($token['type'] === 'text') {
                if ($depth === 0 && str_ends_with(rtrim($raw, '/'), '<') && (!$next || ($next['name'] ?? '') === AuthorHtml::TAG)) {
                    $add(substr($html, $token['start'] + strrpos($raw, '<')), '>…'); // тег достроит то, что окажется следом
                    break;
                }
                continue;
            }
            $foreign = $inside && end($inside) !== '!' && array_intersect(['svg', 'math'], $inside);
            if ($token['type'] === 'other') {
                $content = ($previous['type'] ?? '') === 'open' && isset(self::RAW[$previous['name']]); // уже проверено вместе со своим тегом
                if (str_starts_with($raw, $foreign ? '<![' : '<![CDATA[') && ($foreign || !$content)) {
                    // CDATA в SVG кончается не там, где в HTML, а незакрытый <svg> может прийти и из шаблона, раньше этого текста.
                    $add(substr($html, $token['start']), ($content ? ">{$previous['name']}" : '').'>…');
                    break;
                }
                // Незакрытый комментарий, объявление или тег: чем он закончится, решит текст, который стоит на странице дальше.
                if ($token['end'] === $length && !$content && !self::closed($raw)) {
                    $add($raw);
                }
                continue;
            }
            if (!$token['complete']) {
                $add($raw);
                continue;
            }
            $name = $token['name'];
            if ($fallback && $token['start'] >= $fallback[1]) {
                if ($fallback[3] !== $inside) {
                    // Показан запасной текст или нет, решится при показе: от этого зависит, внутри чего стоит всё дальше.
                    $add(substr($html, $fallback[0]), '|'.implode('>', $fallback[3]).'>…');
                    break;
                }
                $fallback = null;
            }
            if ($foreign && ($token['type'] === 'open' ? Pcre::match(self::BREAKOUT, $name) : in_array($name, ['p', 'br'], true))) {
                $inside[] = '!';
            }
            if ($token['type'] === 'close') {
                // Закрылось то, что внутри, вместе с ним; лишний закрывающий тег ничего не меняет.
                $at = isset(self::CONTEXT[$name]) ? array_search($name, array_reverse($inside, true), true) : false;
                $at === false or array_splice($inside, $at);
                continue;
            }
            $content = ($next['type'] ?? '') === 'other' && isset(self::RAW[$name]) ? substr($html, $next['start'], $next['end'] - $next['start']) : '';
            if (isset(self::RAW[$name]) && $token['end'] + strlen($content) >= $length) {
                // Без закрывающего тега: такой скрипт ещё не работает, а закрытый — уже да, поэтому это разные куски.
                $add(substr($html, $token['start']), '>…');
                break;
            }
            if ($name === 'script') {
                if (str_contains($content, '<!--') || ($foreign && str_contains($content, '<'))) {
                    // «<!--<script>» внутри скрипта и любой тег в скрипте SVG: где он кончится, браузер решает по своим правилам. Дальше — всё его.
                    $add(substr($html, $token['start']), '>…');
                    break;
                }
                if (!isset(self::DATA['script'][self::type($token['attributes'])])) {
                    $add($raw.$content);
                } else {
                    self::scan($content, $where().'>script>', $depth + 1, $found);
                }
            } elseif ($content !== '') {
                self::scan($content, $where().">$name>", $depth + 1, $found);
            }
            if (isset($token['more']) || self::runs($name === 'script' ? '' : $name, $token['attributes'])) {
                $add($raw);
            }
            if (isset(self::CONTEXT[$name])) {
                $inside[] = $name;
                if (count($inside) > self::MAX_DEPTH) {
                    $add(substr($html, $token['start']), '>…');
                    break;
                }
            }
            if ($fallbacks && $token['start'] === $fallbacks[0][3]) {
                $fallback = array_shift($fallbacks);
                $fallback[3] = $inside;
            }
        }
    }

    /** Внутри чего стоит кусок. Длинный путь заменяет отпечаток: он повторяется в каждом куске. */
    private static function short(string $where): string
    {
        return strlen($where) > 64 ? md5($where) : $where;
    }

    /** @return list<array{0: int, 1: int, 2: string, 3: int}> запасные тексты по порядку: начало, конец, метка блока, место его тега */
    private static function fallbacks(string $html): array
    {
        $result = [];
        $open = null;
        foreach (HtmlLexer::tokens($html) as $token) {
            if (($token['name'] ?? '') !== AuthorHtml::TAG || !$token['complete']) {
                continue;
            }
            if ($token['type'] === 'close' && $open !== null) {
                $result[] = [$open['end'], $token['start'], 'sx:'.md5(substr($html, $open['start'], $open['end'] - $open['start'])).'>', $open['start']];
            }
            $open = $token['type'] === 'open' && !$token['selfClosing'] ? $token : null;
        }

        return $result;
    }

    private static function closed(string $raw): bool
    {
        if (!str_starts_with($raw, '<!--')) {
            return str_ends_with($raw, '>');
        }
        $end = substr($raw, max(4, strlen($raw) - 4));

        return $raw === '<!-->' || $raw === '<!--->' || str_ends_with($end, '-->') || $end === '--!>';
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
            // «<» или кавычка в имени — след незакрытой кавычки раньше, «=» в начале — знак, что значение оторвано от своего имени: границы не те, что видит автор.
            if (Pcre::match('~^on|^=|[<"\'\x00]~', $name) || $name === 'srcdoc' || ($tag === 'meta' && $name === 'http-equiv')) {
                return true;
            }
            $value = self::address($attribute['value']);
            $script = '~(java|vb|live)script:~';
            if (isset(self::ANIMATION[$tag]) || $tag === 'meta' ? Pcre::match($script, $value) || str_contains($value, 'data:') : Pcre::match('~^(java|vb|live)script:~', $value)) {
                return true;
            }
            if (str_starts_with($value, 'data:') && ($tag === 'iframe' || $tag === 'use' || $tag === 'a' || !Pcre::match('~^data:(image|font|audio|video)/~', $value))) {
                return true;
            }
        }

        return false;
    }

    /** Адрес глазами браузера: сущности раскрыты, в том числе без «;», управляющие знаки, табуляция и переводы строк выброшены. */
    private static function address(string $value): string
    {
        $value = Pcre::replace('~&#(x[0-9a-f]+|[0-9]+);?~i', '&#$1;', $value);
        $value = Pcre::replaceCallback('~&#(x[0-9a-f]+|[0-9]+);~i', function ($m) {
            $code = stripos($m[1], 'x') === 0 ? hexdec(substr($m[1], 1)) : (float) $m[1];

            return $code > 0 && $code < 0x110000 && ($code < 0xD800 || $code > 0xDFFF) ? (string) mb_chr((int) $code, 'UTF-8') : "\u{FFFD}";
        }, $value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return strtolower(Pcre::replace('~[\x00-\x20]+~', '', $value));
    }
}
