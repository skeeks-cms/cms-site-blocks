<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\html\AuthorHtml;
use skeeks\siteblocks\html\HtmlCleaner;
use skeeks\siteblocks\html\HtmlLexer;
use skeeks\siteblocks\html\VisibleText;

/**
 * Полный текст записи, в котором забыли закрыть тег. Закрывает его чистка полей, но она же убирает блоки, кнопки, скрипты и формы, поэтому годится,
 * только если всё осталось на месте. Сверяется готовое с исходным, а не список правил чистки: так сюда не попадёт то, чего она о себе не знает.
 */
final class ClosedText
{
    /** Следы редакторов: посетитель без них ничего не теряет. */
    private const MINOR = ['lang' => 1, 'xml:lang' => 1, 'tabindex' => 1, 'contenteditable' => 1, 'spellcheck' => 1, 'scrolling' => 1];

    /** @return string|null null — без потерь закрыть нельзя */
    public static function of(string $html): ?string
    {
        if (strlen($html) > HtmlCleaner::MAX_BYTES) {
            return null;
        }
        $html = self::withoutWord($html);
        $closed = HtmlCleaner::clean($html, $simple);
        if ($simple || self::squeeze(VisibleText::of($html)) !== self::squeeze(VisibleText::of($closed))) {
            return null;
        }
        $kept = self::tags($closed);
        foreach (self::tags($html) as $tag => $count) {
            if (($kept[$tag] ?? 0) < $count) { // больше — можно: незакрытое оформление браузер и сам повторяет в следующем абзаце
                return null;
            }
        }

        return $closed;
    }

    /** <o:p> из Word: браузер его не замечает, а разбор прочёл бы как <p> и добавил пустой абзац. Текст внутри остаётся. */
    private static function withoutWord(string $html): string
    {
        if (!str_contains($html, ':')) {
            return $html;
        }
        $result = '';
        $from = 0;
        foreach (HtmlLexer::tokens($html) as $token) {
            if (str_starts_with($token['name'] ?? '', 'o:') && $token['complete']) {
                $result .= substr($html, $from, $token['start'] - $from);
                $from = $token['end'];
            }
        }

        return $result.substr($html, $from);
    }

    /** @return array<string, int> тег со всеми атрибутами => сколько раз */
    private static function tags(string $html): array
    {
        $result = [];
        foreach (HtmlLexer::tokens($html) as $token) {
            if ($token['type'] !== 'open') {
                continue;
            }
            $attributes = [];
            foreach ($token['attributes'] as $attribute) {
                if (!isset(self::MINOR[$attribute['name']]) && !str_starts_with($attribute['name'], 'xmlns') && !isset(AuthorHtml::RESERVED[$attribute['name']])) {
                    $attributes[$attribute['name']] ??= self::squeeze(html_entity_decode($attribute['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
            ksort($attributes);
            $key = $token['name'].' '.serialize($attributes).(isset($token['more']) || !$token['complete'] ? ' не разобран' : '');
            $result[$key] = ($result[$key] ?? 0) + 1;
        }

        return $result;
    }

    private static function squeeze(string $text): string
    {
        return \skeeks\siteblocks\Pcre::replace('~[\s\x{A0}]+~u', '', mb_scrub($text, 'UTF-8'));
    }
}
