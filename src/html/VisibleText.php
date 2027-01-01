<?php
namespace skeeks\siteblocks\html;

use skeeks\siteblocks\Pcre;

/**
 * Текст, который видит посетитель: без тегов, атрибутов, комментариев и содержимого script, style, template.
 * Скрытое через CSS отсюда не узнать, оно считается видимым.
 */
final class VisibleText
{
    /** Эти теги слово не разрывают: «<b>сло</b>во» — одно слово. Остальные начинают новое. */
    private const INLINE = ['a' => 1, 'abbr' => 1, 'b' => 1, 'bdi' => 1, 'bdo' => 1, 'big' => 1, 'cite' => 1, 'code' => 1, 'del' => 1, 'dfn' => 1, 'em' => 1, 'font' => 1, 'i' => 1, 'ins' => 1, 'kbd' => 1,
        'mark' => 1, 'nobr' => 1, 'q' => 1, 's' => 1, 'samp' => 1, 'small' => 1, 'span' => 1, 'strike' => 1, 'strong' => 1, 'sub' => 1, 'sup' => 1, 'time' => 1, 'tt' => 1, 'u' => 1, 'var' => 1, 'wbr' => 1];

    /** Место вложенного блока: что там встанет, неизвестно, и найденный текст через него не проходит. */
    private const BREAK = "\x1E";

    /** Стык двух соседних элементов. */
    private const NEXT = "\x1F";

    private const SPACE = '[\s\x{200B}\p{Z}]';
    /** Одно и то же короткое слово в длинном тексте дальше искать незачем. */
    private const MAX_PLACES = 500;

    public static function of(string $html): string
    {
        $text = '';
        $hidden = 0;
        $isClosed = false;
        foreach (HtmlLexer::tokens($html) as $token) {
            $name = $token['name'] ?? '';
            // «<span>Плитка</span><span>Мозаика</span>» — два слова, а «<b>сло</b><i>во</i>» — одно: решает заглавная буква.
            if ($isClosed && $token['type'] === 'open' && !$hidden) {
                $text .= self::NEXT;
            }
            $isClosed = $token['type'] === 'close' || $isClosed && $token['type'] !== 'text';
            if ($name === 'template') {
                $hidden = max(0, $hidden + ($token['type'] === 'open' ? 1 : -1));
            } elseif ($hidden) {
                continue;
            } elseif ($token['type'] === 'text') {
                $text .= str_replace([self::BREAK, self::NEXT], ' ', html_entity_decode(substr($html, $token['start'], $token['end'] - $token['start']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            } elseif (str_starts_with($name, 'sx-')) {
                $text .= self::BREAK;
            } elseif ($name !== '' && !isset(self::INLINE[$name])) {
                $text .= ' ';
            }
        }

        return self::plain(Pcre::replace(['~(?<=[\p{Ll}\p{N}])'.self::NEXT.'+(?=\p{Lu})~u', '~'.self::NEXT.'~u'], [' ', ''], mb_scrub($text, 'UTF-8')));
    }

    public static function plain(string $text): string
    {
        return trim(Pcre::replace('~'.self::SPACE.'+~u', ' ', mb_scrub($text, 'UTF-8')));
    }

    /**
     * Какой из ответов стоит на странице рядом с вопросом: самый длинный из найденных целиком, null — ни один.
     *
     * Место вопроса — не место ответа: «Да» внутри «Да или нет?» ответом не считается. А ответ, который сам повторяет вопрос,
     * подходит, если вопрос выведен и отдельно от него.
     *
     * @param list<string> $answers
     */
    public static function answer(string $visible, string $question, array $answers): ?string
    {
        $page = self::squeeze($visible);
        $questions = self::places($page, $question);
        usort($answers, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($questions ? $answers : [] as $answer) {
            foreach (self::places($page, $answer) as [$start, $end]) {
                $apart = false;
                $clean = true;
                foreach ($questions as [$from, $to]) {
                    if ($to <= $start || $from >= $end) {
                        $apart = true;
                    } elseif (!($from >= $start && $to <= $end && $to - $from < $end - $start)) {
                        $clean = false;
                        break;
                    }
                }
                if ($apart && $clean) {
                    return $answer;
                }
            }
        }

        return null;
    }

    /**
     * Пробелы вокруг тегов и знаков у шаблона и у поля свои, поэтому сравнение идёт без них. Где они стояли — помнится:
     * по ним видно, что найдено слово, а не кусок слова.
     *
     * @return array{0: string, 1: array<int, true>} текст без пробелов и места, перед которыми пробел был
     */
    private static function squeeze(string $text): array
    {
        $result = '';
        $gaps = [];
        foreach (Pcre::split('~'.self::SPACE.'+~u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $gaps[strlen($result)] = true;
            $result .= $word;
        }
        $gaps[strlen($result)] = true;

        return [$result, $gaps];
    }

    /** @return list<array{0: int, 1: int}> */
    private static function places(array $page, string $text): array
    {
        [$text] = self::squeeze($text);
        [$visible, $gaps] = $page;
        $places = [];
        if ($text === '') {
            return [];
        }
        $size = strlen($text);
        for ($at = 0; count($places) < self::MAX_PLACES && ($at = strpos($visible, $text, $at)) !== false; $at++) {
            if (self::isEdge($visible, $gaps, $at) && self::isEdge($visible, $gaps, $at + $size)) {
                $places[] = [$at, $at + $size];
            }
        }

        return $places;
    }

    /** Граница слова: пробел, край текста или хотя бы с одной стороны не буква и не цифра. */
    private static function isEdge(string $text, array $gaps, int $at): bool
    {
        return isset($gaps[$at]) || !Pcre::match('~[\p{L}\p{N}\p{M}]$~u', mb_strcut($text, max(0, $at - 8), $at - max(0, $at - 8), 'UTF-8'))
            || !Pcre::match('~^[\p{L}\p{N}\p{M}]~u', mb_strcut($text, $at, 8, 'UTF-8'));
    }
}
