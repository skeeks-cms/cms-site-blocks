<?php
namespace skeeks\siteblocks;

/** Срок показа блока: from="2026-10-01" until="2026-11-01 12:30", время сайта. Момент until уже не входит. */
final class Period
{
    public static function isOpen(?string $from, ?string $until, int $now): bool
    {
        $start = $from === null ? null : self::moment('from', $from);
        $end = $until === null ? null : self::moment('until', $until);
        if ($start !== null && $end !== null && $start >= $end) {
            throw new BlockError('param.value', 'from не раньше until: блок не показался бы никогда');
        }

        return ($start === null || $now >= $start) && ($end === null || $now < $end);
    }

    /**
     * Срок секции хранится строкой «2026-10-01 00:00» и сверяется с now() как строка — одинаково здесь и в запросе к базе: поиск и
     * страница отвечают одно и то же в одну и ту же секунду.
     */
    public static function includes(?string $from, ?string $until, string $now): bool
    {
        return ($from === null || $from <= $now) && ($until === null || $until > $now);
    }

    /** Минута сайта, с которой сверяют сроки секций. */
    public static function now(?int $at = null): string
    {
        return SiteTime::minute($at ?? time());
    }

    /** Срок в том виде, в каком он хранится: слова автора, в другой пояс не переводятся; пусто — без границы. */
    public static function stored(string $name, ?string $text): ?string
    {
        return trim((string) $text) === '' ? null : self::minute($name, (string) $text);
    }

    /** Время сайта: 2026-10-01 или 2026-10-01 12:30. */
    public static function moment(string $name, string $text): int
    {
        return SiteTime::moment(self::minute($name, $text));
    }

    private static function minute(string $name, string $text): string
    {
        $text = str_replace('T', ' ', trim($text));
        foreach (['!Y-m-d', '!Y-m-d H:i'] as $format) {
            // createFromFormat переносит 31 сентября на октябрь: принимается только то, что написано. Пояс здесь ни при чём: сверяется календарь.
            $date = \DateTimeImmutable::createFromFormat($format, $text, new \DateTimeZone('UTC'));
            if ($date && $date->format(substr($format, 1)) === $text) {
                return $date->format('Y-m-d H:i');
            }
        }
        throw new BlockError('param.value', "Параметр $name: дата вида 2026-10-01 или 2026-10-01 12:30");
    }
}
