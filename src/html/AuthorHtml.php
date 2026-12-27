<?php
namespace skeeks\siteblocks\html;

/**
 * HTML, который написал автор сайта: где в нём стоят блоки и какие служебные признаки надо убрать.
 * Остальное возвращается байт в байт.
 */
final class AuthorHtml
{
    public const TAG = 'sx-block';

    /** Ставит только платформа: по ним помощник отличает живой текст от написанного. */
    public const RESERVED = ['data-sx-block' => 1, 'data-sx-list' => 1, 'data-sx-item' => 1];

    /** Быстрая проверка: на странице без блоков и признаков разбирать нечего. */
    public static function isPlain(string $html): bool
    {
        return stripos($html, '<'.self::TAG) === false && stripos($html, 'data-sx-') === false;
    }

    /** @return list<string|BlockTag> готовые куски и блоки по порядку */
    public static function split(string $html): array
    {
        if (self::isPlain($html)) {
            return $html === '' ? [] : [$html];
        }
        $cuts = [];
        $blocks = [];
        $open = null;
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] !== 'open' && $token['type'] !== 'close') {
                continue;
            }
            if ($token['name'] === self::TAG && $token['complete']) {
                if ($token['type'] === 'close') {
                    // Запасной текст — до ближайшего закрывающего тега.
                    if ($open !== null) {
                        $blocks[$open][1] = $token['start'];
                        $blocks[$open][2] = $token['end'];
                        $open = null;
                    }
                    continue;
                }
                $blocks[] = [$token['end'], $token['end'], $token['end'], $token];
                $open = $token['selfClosing'] ? null : array_key_last($blocks);
                continue;
            }
            foreach ($token['attributes'] as $attribute) {
                if (isset(self::RESERVED[$attribute['name']])) {
                    $cuts[] = [$attribute['start'], $attribute['end']];
                }
            }
        }

        $parts = [];
        $at = 0;
        foreach ($blocks as [$fallbackStart, $fallbackEnd, $end, $token]) {
            $parts[] = self::cut($html, $at, $token['start'], $cuts);
            $attributes = [];
            foreach ($token['attributes'] as $attribute) {
                $attributes[$attribute['name']] ??= html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $parts[] = new BlockTag($attributes, self::cut($html, $fallbackStart, $fallbackEnd, $cuts), substr($html, $token['start'], $token['end'] - $token['start']));
            $at = $end;
        }
        $parts[] = self::cut($html, $at, strlen($html), $cuts);

        return array_values(array_filter($parts, fn ($part) => $part !== ''));
    }

    /**
     * Кусок, после которого на странице встанет другой: блок, его запасной текст или текст за блоком. Блоки стоят только между тегами,
     * поэтому срастись может одно — «<» в конце с началом соседа, и вышел бы тег, которого никто не писал.
     */
    public static function seal(string $html): string
    {
        return str_ends_with($html, '<') ? substr($html, 0, -1).'&lt;' : $html;
    }

    /** Убирает признаки платформы, блоки не трогает. */
    public static function withoutReserved(string $html): string
    {
        if (stripos($html, 'data-sx-') === false) {
            return $html;
        }
        $cuts = [];
        foreach (HtmlLexer::tokens($html) as $token) {
            foreach ($token['attributes'] ?? [] as $attribute) {
                if (isset(self::RESERVED[$attribute['name']])) {
                    $cuts[] = [$attribute['start'], $attribute['end']];
                }
            }
        }

        return self::cut($html, 0, strlen($html), $cuts);
    }

    private static function cut(string $html, int $from, int $to, array $cuts): string
    {
        $result = '';
        foreach ($cuts as [$start, $end]) {
            if ($start >= $from && $end <= $to) {
                // Признак убирается вместе с пробелом перед ним; class="a"data-…="b"id="c" — без пробелов соседи слиплись бы.
                $result .= substr($html, $from, $start - $from).($end < $to && !str_contains(" \t\r\n\f/>", $html[$end]) ? ' ' : '');
                $from = $end;
            }
        }

        return $result.substr($html, $from, $to - $from);
    }
}
