<?php
namespace skeeks\siteblocks;

/**
 * Регулярные выражения пакета. PHP на сбой PCRE (кончился предел, негодный UTF-8) отвечает false, и проверка «запрещённого не найдено»
 * прошла бы. Здесь сбой — исключение: проверяющий его ловит и отказывает, а показ выводит запасной текст.
 */
final class Pcre
{
    public static function match(string $pattern, string $text, ?array &$found = null, int $flags = 0, int $offset = 0): bool
    {
        return self::sure(preg_match($pattern, $text, $found, $flags, $offset)) === 1;
    }

    public static function matchAll(string $pattern, string $text, ?array &$found = null, int $flags = 0): int
    {
        return self::sure(preg_match_all($pattern, $text, $found, $flags));
    }

    public static function replace(string|array $pattern, string|array $to, string $text): string
    {
        return self::sure(preg_replace($pattern, $to, $text));
    }

    public static function replaceCallback(string $pattern, callable $to, string $text, int $flags = 0): string
    {
        return self::sure(preg_replace_callback($pattern, $to, $text, -1, $count, $flags));
    }

    public static function split(string $pattern, string $text, int $limit = -1, int $flags = 0): array
    {
        return self::sure(preg_split($pattern, $text, $limit, $flags));
    }

    private static function sure(mixed $result): mixed
    {
        return $result === false || $result === null ? throw new PcreError('PCRE: '.preg_last_error_msg()) : $result;
    }
}
