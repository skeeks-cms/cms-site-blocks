<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\Pcre;

/**
 * Служебные признаки в готовом HTML блока. Один корневой тег — признак ставится на него, разметка автора не меняется.
 * Иначе вокруг ставится <span style="display:contents">: в сетке и в списке он места не занимает, а разбор HTML не ломает
 * ни внутри <p>, ни внутри <a>. Строкам таблицы и пунктам <select> обёртка нельзя — признак получает каждый корневой тег.
 */
final class Markup
{
    private const VOID = ['area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1, 'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1];
    private const NO_WRAP = ['tr' => 1, 'td' => 1, 'th' => 1, 'thead' => 1, 'tbody' => 1, 'tfoot' => 1, 'caption' => 1, 'colgroup' => 1, 'col' => 1, 'option' => 1, 'optgroup' => 1];

    /**
     * @param array<string, string> $attributes признак => значение
     * @param array<string, string> $wrapperOnly признаки, которые нужны только своей обёртке
     */
    public static function mark(string $html, array $attributes, array $wrapperOnly = []): string
    {
        $roots = [];
        $names = [];
        $stack = [];
        $clean = true;
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] === 'text') {
                $clean = $clean && ($stack !== [] || trim(substr($html, $token['start'], $token['end'] - $token['start'])) === '');
            } elseif ($token['type'] === 'open') {
                if ($stack === []) {
                    $roots[] = $token['nameEnd'];
                    $names[] = $token['name'];
                    // Место вложенного блока — ещё не тег: что там встанет, неизвестно.
                    $clean = $clean && !str_starts_with($token['name'], 'sx-');
                }
                if (!self::isClosed($token, $stack)) {
                    $stack[] = [$token['name']];
                }
            } elseif ($token['type'] === 'close') {
                if ($stack && end($stack)[0] === $token['name']) {
                    array_pop($stack);
                } else {
                    $clean = false;
                }
            }
        }
        $clean = $clean && $stack === [];
        $text = self::attributes($attributes);
        if ($clean && count($roots) === 1) {
            return substr_replace($html, $text, $roots[0], 0);
        }
        if ($roots && !array_diff_key(array_flip($names), self::NO_WRAP)) {
            return self::insert($html, $roots, $text);
        }

        return '<span'.$text.self::attributes($wrapperOnly).' style="display:contents">'.$html.'</span>';
    }

    /**
     * Кладёт готовый HTML внутрь внешнего тега, первым. Внешних тегов несколько или внутрь нельзя (картинка) — вокруг ставится <div>.
     *
     * @return string|null null — строка таблицы и пункт списка выбора: внутрь нельзя, а <div> вокруг браузер вынес бы наружу
     */
    public static function cover(string $html, string $cover): ?string
    {
        $stack = [];
        $roots = [];
        $isPlain = true;
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] === 'text') {
                $isPlain = $isPlain && ($stack || trim(substr($html, $token['start'], $token['end'] - $token['start'])) === '');
            } elseif ($token['type'] === 'open') {
                $isClosed = self::isClosed($token, $stack);
                $stack or $roots[] = [$token['name'], $token['end'], $isClosed];
                $isClosed or $stack[] = [$token['name']];
            } elseif ($token['type'] === 'close') {
                $isPlain = $isPlain && $stack && array_pop($stack)[0] === $token['name'];
            }
        }
        if ($roots && !array_diff_key(array_flip(array_column($roots, 0)), self::NO_WRAP)) {
            return null;
        }

        return $isPlain && !$stack && count($roots) === 1 && !$roots[0][2] && !str_starts_with($roots[0][0], 'sx-') ? substr_replace($html, $cover, $roots[0][1], 0) : "<div>$cover$html</div>";
    }

    /** Тег без содержимого. «/» закрывает тег только в SVG и MathML: <div/> браузер читает как открытый. @param list<array{0: string}> $stack */
    private static function isClosed(array $token, array $stack): bool
    {
        return isset(self::VOID[$token['name']]) || $token['selfClosing'] && ($token['name'] === 'svg' || $token['name'] === 'math' || SectionHtml::isForeign($stack));
    }

    /** Ставит признак на тег, внутри которого лежит $place. Верхний уровень — null: тега там нет. */
    public static function markParent(string $html, string $place, array $attributes): ?string
    {
        $stack = [];
        $found = [];
        $lost = false;
        $marker = Pcre::match('~^<([a-z0-9-]+)~', $place, $m) ? $m[1] : '';
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] === 'open') {
                if ($token['name'] === $marker) {
                    $stack ? $found[end($stack)[1]] = true : $lost = true;
                }
                if (!self::isClosed($token, $stack)) {
                    $stack[] = [$token['name'], $token['nameEnd']];
                }
            } elseif ($token['type'] === 'close' && $stack && end($stack)[0] === $token['name']) {
                array_pop($stack);
            }
        }
        if (!$found || $lost) {
            return null;
        }
        ksort($found);

        return self::insert($html, array_keys($found), self::attributes($attributes));
    }

    /** @param list<int> $places по возрастанию */
    private static function insert(string $html, array $places, string $text): string
    {
        $result = '';
        $from = 0;
        foreach ($places as $place) {
            $result .= substr($html, $from, $place - $from).$text;
            $from = $place;
        }

        return $result.substr($html, $from);
    }

    private static function attributes(array $attributes): string
    {
        $text = '';
        foreach ($attributes as $name => $value) {
            $text .= ' '.$name.($value === '' ? '' : '="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"');
        }

        return $text;
    }
}
