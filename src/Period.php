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

    /** Время сайта: 2026-10-01 или 2026-10-01 12:30. */
    public static function moment(string $name, string $text): int
    {
        $text = trim($text);
        $zone = new \DateTimeZone(\Yii::$app->timeZone);
        foreach (['!Y-m-d', '!Y-m-d H:i'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, str_replace('T', ' ', $text), $zone);
            // createFromFormat переносит 31 сентября на октябрь: принимается только то, что написано.
            if ($date && $date->format(substr($format, 1)) === str_replace('T', ' ', $text)) {
                return $date->getTimestamp();
            }
        }
        throw new BlockError('param.value', "Параметр $name: дата вида 2026-10-01 или 2026-10-01 12:30");
    }
}
