<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\Pcre;

/** Телефон и режим работы так, как их пишут людям. */
final class ContactText
{
    /** Для остальных языков — английские, как у готовых частей шапки. */
    private const WORDS = [
        'ru' => ['short' => [1 => 'пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс'], 'full' => [1 => 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье'], 'from' => 'с ', 'to' => 'до ', 'ext' => 'доб.'],
        'en' => ['short' => [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'full' => [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], 'from' => 'from ', 'to' => 'until ', 'ext' => 'ext.'],
    ];

    /** @return array<string, mixed> */
    private static function words(): array
    {
        return self::WORDS[strtolower(substr((string) \Yii::$app->language, 0, 2))] ?? self::WORDS['en'];
    }

    /** «+7 495 789-02-52 ext. 12» → «+7 (495) 789-02-52 доб. 12». Иностранный номер и тот, что не разобрать, — как хранится. */
    public static function phone(string $value): string
    {
        // Коды 6xx и 7xx — Казахстан.
        if (!Pcre::match('~^\s*\+7[\s.-]*(?:\(\s*([3489]\d{2,4})\s*\)|([3489]\d{2,4})(?=\D)|([3489]\d\d)(?=\d{7}(?:\D|$)))([\d\s.-]*)(?:[\s,;]*(?:доб|ext|#|,)[\s.:]*(\d{1,10})\s*)?$~uiD', $value, $m)) {
            return $value;
        }
        $code = ($m[1] ?? '').($m[2] ?? '').($m[3] ?? '');
        $rest = Pcre::replace('~\D~', '', $m[4]);
        if (strlen($code.$rest) !== 10) {
            return $value;
        }

        return "+7 ($code) ".substr($rest, 0, -4).'-'.substr($rest, -4, 2).'-'.substr($rest, -2).(($m[5] ?? '') === '' ? '' : ' '.self::words()['ext'].' '.$m[5]);
    }

    /**
     * «Пн–пт, 9:00–18:00; сб, 10:00–15:00»; null — режима нет.
     *
     * @param list<array{ranges: list<array{0: int, 1: int}>, from: ?string, to: ?string}> $rows дни подряд — парой «первый, последний»
     */
    public static function hours(array $rows, bool $full): ?string
    {
        $words = self::words();
        $days = $words[$full ? 'full' : 'short'];
        $time = fn (string $text) => (string) (int) $text.strstr($text, ':');
        $lines = [];
        foreach ($rows as ['ranges' => $ranges, 'from' => $from, 'to' => $to]) {
            $names = array_map(fn ($range) => $range[0] === $range[1] ? $days[$range[0]] : $days[$range[0]].($range[1] - $range[0] > 1 ? '–' : ', ').$days[$range[1]], $ranges);
            $lines[] = implode(', ', $names).match (true) {
                $from !== null && $to !== null => ', '.$time($from).'–'.$time($to),
                $from !== null => ', '.$words['from'].$time($from),
                $to !== null => ', '.$words['to'].$time($to),
                default => '',
            };
        }
        $text = implode('; ', $lines);

        return $text === '' ? null : mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
