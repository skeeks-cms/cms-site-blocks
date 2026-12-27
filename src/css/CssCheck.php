<?php
namespace skeeks\siteblocks\css;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\PcreError;

/**
 * Можно ли отдать этот CSS посетителю. Запрещено то, чем стиль выходит за свой файл: чужой адрес (через него же утекает содержимое
 * полей страницы), подключение других файлов и незакрытые скобки, кавычки и комментарии, которые испортили бы стили после него.
 * Как выглядит страница, проверка не судит: стиль пишет тот, кому доверено её менять.
 */
final class CssCheck
{
    /** Подключают файл или меняют чтение всего текста. */
    private const AT_RULES = ['import', 'charset', 'namespace'];
    /** Строка внутри них — адрес, как в url(). */
    private const URL_FUNCTIONS = ['url', 'src', 'image', 'image-set', '-webkit-image-set', 'cross-fade', '-webkit-cross-fade', 'url-prefix', 'domain'];

    /**
     * Что может стоять внутри таких функций. Остальное — var(), env(), attr(), if(), свои функции — подставит строку, которой отсюда не
     * видно, и она станет адресом. Внутри градиента переменная безвредна: адреса там не бывает.
     */
    private const INSIDE = '~^(url|src|image|(-webkit-)?(image-set|cross-fade)|type|format|tech|(-webkit-)?(repeating-)?(linear|radial|conic)-gradient|calc|min|max|clamp|rgba?|hsla?|hwb|(ok)?(lab|lch)|color|color-mix|light-dark)$~D';

    private const NAME = '(?:[a-z0-9_-]++|[^\x00-\x7F]++|\\\\(?:[0-9a-f]{1,6}(?:\r\n|[ \t\r\n\f])?|[^0-9a-f\r\n\f]))';
    /** Больше ошибок сразу никто не читает. */
    private const MAX_ERRORS = 50;
    private const SPACE = " \t\r\n\f";

    /** @return array{0: string, 1: string, 2: int}|null код, сообщение и строка первой ошибки */
    public static function error(string $css): ?array
    {
        return self::errors($css)[0] ?? null;
    }

    /** @return list<array{0: string, 1: string, 2: int}> все ошибки; после ошибки записи дальше не понять, поэтому она последняя */
    public static function errors(string $css): array
    {
        try {
            return self::found($css);
        } catch (PcreError) {
            return [['css.syntax', 'Стили не удалось разобрать', 1]];
        }
    }

    private static function found(string $css): array
    {
        $found = [];
        $length = strlen($css);
        $line = fn (int $at) => substr_count($css, "\n", 0, min($at, $length)) + 1;
        if (!mb_check_encoding($css, 'UTF-8') || Pcre::match('~[\x00-\x08\x0B\x0E-\x1F\x7F]~', $css)) {
            return [['css.encoding', 'В стилях есть управляющие символы или неверная кодировка', 1]];
        }
        // В файле это безвредно, но те же стили могут попасть в тег style.
        if (Pcre::match('~</|<!--|-->~', $css, $m, PREG_OFFSET_CAPTURE)) {
            return [['css.html', 'В стилях нет места тегам и комментариям HTML', $line($m[0][1])]];
        }
        $stack = [];
        $i = 0;
        while ($i < $length) {
            if (count($found) >= self::MAX_ERRORS) {
                return $found;
            }
            $char = $css[$i];
            if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                if ($end === false) {
                    return [...$found, ['css.syntax', 'Комментарий не закрыт', $line($i)]];
                }
                $i = $end + 2;
                continue;
            }
            if ($char === '"' || $char === "'") {
                // Перевод строки внутри кавычек браузер считает их концом и ошибкой.
                if (!Pcre::match($char === '"' ? '~\G"((?:[^"\\\\\r\n\f]|\\\\(?:\r\n|.))*+)"~s' : "~\\G'((?:[^'\\\\\r\n\f]|\\\\(?:\r\n|.))*+)'~s", $css, $m, 0, $i)) {
                    return [...$found, ['css.syntax', 'Кавычки не закрыты', $line($i)]];
                }
                if (in_array(end($stack)[1] ?? '', self::URL_FUNCTIONS, true) && !self::isOwnUrl(self::decode($m[1]))) {
                    $found[] = self::foreign($m[1], $line($i));
                }
                $i += strlen($m[0]);
                continue;
            }
            if (Pcre::match('~\G(@?)('.self::NAME.'++)(\(?)~i', $css, $m, 0, $i)) {
                $name = strtolower(self::decode($m[2]));
                if ($m[1] === '@' && in_array($name, self::AT_RULES, true)) {
                    $found[] = ['css.import', "Правило @$name не ставится: стили пишутся в самом шаблоне", $line($i)];
                }
                if (in_array($name, ['expression', 'behavior', '-moz-binding'], true)) {
                    $found[] = ['css.code', "Стиль $name выполняет код в старых браузерах", $line($i)];
                }
                $i += strlen($m[0]);
                if ($m[3] === '(') {
                    if (in_array(end($stack)[1] ?? '', self::URL_FUNCTIONS, true) && !Pcre::match(self::INSIDE, $name)) {
                        $found[] = ['css.url', "Значение $name() внутри ".end($stack)[1].'() не ставится: оно могло бы оказаться чужим адресом. Пишите адрес прямо', $line($i)];
                    }
                    // Адрес без кавычек браузер читает целиком, до скобки.
                    if (in_array($name, ['url', 'url-prefix', 'domain'], true) && !in_array($css[$i + strspn($css, self::SPACE, $i)] ?? '', ['"', "'"], true)) {
                        $address = self::bare($css, $i, $end);
                        if ($address === null) {
                            return [...$found, ['css.syntax', 'Адрес в url() записан неверно', $line($i)]];
                        }
                        if (!self::isOwnUrl(self::decode($address))) {
                            $found[] = self::foreign($address, $line($i));
                        }
                        $i = $end;
                        continue;
                    }
                    $stack[] = ['(', $name];
                }
                continue;
            }
            if ($char === '(' || $char === '[' || $char === '{') {
                $stack[] = [$char, ''];
            } elseif ($char === ')' || $char === ']' || $char === '}') {
                $open = array_pop($stack);
                if ($open === null || $open[0] !== ['}' => '{', ']' => '[', ')' => '('][$char]) {
                    return [...$found, ['css.syntax', "Лишняя скобка «{$char}»", $line($i)]];
                }
            } elseif ($char === '\\') {
                return [...$found, ['css.syntax', 'Непонятный знак «\\»', $line($i)]];
            }
            $i++;
        }

        return $stack ? [...$found, ['css.syntax', 'Не закрыта скобка «'.end($stack)[0].'»', $line($length)]] : $found;
    }

    /**
     * Свой адрес: от корня сайта, метка внутри страницы или картинка и шрифт прямо в стиле. Относительный адрес считался бы от папки
     * файла стилей, а не от страницы, — его автор почти наверняка имел в виду другим.
     */
    private static function isOwnUrl(string $url): bool
    {
        // Браузер выбрасывает табуляцию и переводы строк и читает «\» как «/»: /\t/чужой.сайт — чужой.
        if (Pcre::match('~[\x00-\x20\\\\]~', $url)) {
            return false;
        }

        return Pcre::match('~^(/(?!/)|\#|data:(image/(png|gif|jpeg|webp|avif|svg\+xml)|font/[\w.+-]+|application/(x-)?font[\w.+-]*)[;,])~i', $url);
    }

    /** Адрес без кавычек, до закрывающей скобки; null — записан неверно. @param int|null $end место после скобки */
    private static function bare(string $css, int $from, ?int &$end): ?string
    {
        $from += strspn($css, self::SPACE, $from);
        $i = $from;
        $length = strlen($css);
        while (true) {
            $i += strcspn($css, self::SPACE."\"'()\\", $i);
            if (($css[$i] ?? '') !== '\\') {
                break;
            }
            // «\2f » и «\)»: пробел после кода — его часть.
            $size = min(6, strspn($css, '0123456789abcdefABCDEF', $i + 1));
            $i += 1 + ($size ?: 1);
            $size && $i < $length && str_contains(self::SPACE, $css[$i]) and $i += substr($css, $i, 2) === "\r\n" ? 2 : 1;
        }
        $address = substr($css, $from, min($i, $length) - $from);
        $i += strspn($css, self::SPACE, min($i, $length));
        $end = $i + 1;

        return ($css[$i] ?? '') === ')' ? $address : null;
    }

    private static function foreign(string $url, int $line): array
    {
        return ['css.url', 'Адрес «'.mb_substr($url, 0, 60).'» в стилях не ставится: только файлы этого сайта от корня, например /uploads/…', $line];
    }

    private static function decode(string $text): string
    {
        return Pcre::replaceCallback('~\\\\(?:([0-9a-f]{1,6})(?:\r\n|[ \t\r\n\f])?|(\r\n|[\r\n\f])|(.))~isu', function ($m) {
            if ($m[1] !== '') {
                $code = hexdec($m[1]);

                return $code > 0 && $code <= 0x10FFFF && ($code < 0xD800 || $code > 0xDFFF) ? mb_chr($code, 'UTF-8') : "\u{FFFD}";
            }

            return ($m[2] ?? '') !== '' ? '' : $m[3];
        }, $text);
    }
}
