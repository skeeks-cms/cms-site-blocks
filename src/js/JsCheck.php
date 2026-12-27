<?php
namespace skeeks\siteblocks\js;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\PcreError;

/** Что нельзя в скрипте шаблона и общем скрипте. Саму запись языка PHP не проверяет: ошибка в ней видна в браузере. */
final class JsCheck
{
    /** @return array{0: string, 1: string, 2: int}|null */
    public static function error(string $js): ?array
    {
        try {
            return self::found($js);
        } catch (PcreError) {
            return ['js.encoding', 'Скрипт не удалось проверить', 1];
        }
    }

    private static function found(string $js): ?array
    {
        if (!mb_check_encoding($js, 'UTF-8') || Pcre::match('~[\x00-\x08\x0B\x0E-\x1F\x7F]~', $js)) {
            return ['js.encoding', 'В скрипте есть управляющие символы или неверная кодировка', 1];
        }
        // В предпросмотре скрипт стоит в самой странице, и такая запись закрыла бы его тег.
        if (Pcre::match('~</script|<!--~i', $js, $m, PREG_OFFSET_CAPTURE)) {
            return ['js.html', 'В скрипте нельзя писать «</script» и «<!--»: разбейте строку, например "<" + "/script"', substr_count($js, "\n", 0, $m[0][1]) + 1];
        }

        return null;
    }
}
