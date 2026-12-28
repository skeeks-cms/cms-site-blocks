<?php
namespace skeeks\siteblocks\html;

/** Стоит ли место внутри чужой <form>. Вложенную форму браузер выбрасывает, а её поля достаются внешней. */
final class OpenForm
{
    /** Открыта ли форма после этого куска. @param bool $open была ли открыта до него */
    public static function after(string $html, bool $open = false): bool
    {
        if (stripos($html, '<form') === false && stripos($html, '</form') === false) {
            return $open;
        }
        foreach (HtmlLexer::tokens($html) as $token) {
            if (($token['name'] ?? '') === 'form') {
                $open = $token['type'] === 'open';
            }
        }

        return $open;
    }
}
