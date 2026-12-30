<?php
namespace skeeks\siteblocks;

/**
 * Время сайта — то, которым сайт печатает даты: пояс форматтера, а не приложения. В заготовках проектов приложение живёт в UTC, а форматтер — в поясе
 * магазина. Пояс спрашивают только здесь; он не запоминается: у двух сайтов в одном процессе он может быть разным.
 */
final class SiteTime
{
    public static function zone(): \DateTimeZone
    {
        // Движок шаблонов работает и без Yii: тогда пояс — тот, что у PHP.
        $app = class_exists(\Yii::class, false) ? \Yii::$app : null;

        return new \DateTimeZone((string) ($app?->get('formatter')->timeZone ?: $app?->timeZone) ?: date_default_timezone_get());
    }

    public static function at(int $time): \DateTimeImmutable
    {
        return (new \DateTimeImmutable("@$time"))->setTimezone(self::zone());
    }

    public static function format(int $time, string $format): string
    {
        return self::at($time)->format($format);
    }

    /**
     * Минута сайта строкой для сравнения со сроками. Назад не идёт: когда часы переводят на час назад, второй проход этого часа отвечает его последней
     * минутой, и вышедший срок не открывается снова.
     */
    public static function minute(int $time): string
    {
        $changes = self::zone()->getTransitions($time - 86400, $time) ?: [];
        $last = count($changes) - 1;
        if ($last > 0 && $time < $changes[$last]['ts'] + $changes[$last - 1]['offset'] - $changes[$last]['offset']) {
            return gmdate('Y-m-d H:i', $changes[$last]['ts'] + $changes[$last - 1]['offset'] - 60);
        }

        return self::format($time, 'Y-m-d H:i');
    }

    /** Когда на часах сайта станет столько: «2026-10-01 12:30». Такой минуты нет, часы перевели вперёд, — момент перевода; она бывает дважды — первый раз. */
    public static function moment(string $minute): int
    {
        $zone = self::zone();
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $minute, $zone);
        if ($date->format('Y-m-d H:i') !== $minute && ($changes = $zone->getTransitions($date->getTimestamp() - 86400, $date->getTimestamp()))) {
            return end($changes)['ts'];
        }

        return $date->getTimestamp();
    }

    /**
     * Значение поля «Дата» моментом времени: сайт покажет тот же день, который выбрали.
     *
     * @param bool $isDay поле «только дата». Прежний календарь хранит его полночью приложения, нынешний — полночью сайта: день берётся там, где это полночь.
     */
    public static function value(string $value, bool $isDay): ?int
    {
        $value = trim($value);
        if (Pcre::match('~^-?\d+$~D', $value)) {
            $time = (int) $value;
            if (!$isDay || self::format($time, 'H:i:s') === '00:00:00') {
                return $time;
            }

            return self::moment((new \DateTimeImmutable("@$time"))->setTimezone(new \DateTimeZone(\Yii::$app->timeZone))->format('Y-m-d').' 00:00');
        }
        $parts = date_parse($value);
        if ($value === '' || $parts['error_count']) {
            return null;
        }
        if ($parts['hour'] === false && !isset($parts['relative']) && $parts['year'] !== false) {
            return self::moment(sprintf('%04d-%02d-%02d 00:00', $parts['year'], $parts['month'], $parts['day']));
        }
        // Время без пояса читается так же, как его прочтёт форматтер на странице записи.
        $date = date_create_immutable($value, new \DateTimeZone(\Yii::$app->formatter->defaultTimeZone ?: 'UTC'));

        return $date ? $date->getTimestamp() : null;
    }
}
