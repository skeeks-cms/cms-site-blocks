<?php
namespace skeeks\siteblocks\changes;

/** Отличие коротко: где начинается изменение и что в нём. Тексты целиком запрашиваются отдельно. */
final class Diff
{
    private const MAX = 1500;

    /** @return array{line: int, before: string, after: string, size_before: int, size_after: int, cut?: bool} */
    public static function short(string $was, string $new): array
    {
        [$a, $b] = [explode("\n", $was), explode("\n", $new)];
        $start = 0;
        while (isset($a[$start], $b[$start]) && $a[$start] === $b[$start]) {
            $start++;
        }
        $end = 0;
        while ($end < min(count($a), count($b)) - $start && $a[count($a) - 1 - $end] === $b[count($b) - 1 - $end]) {
            $end++;
        }
        $before = implode("\n", array_slice($a, $start, count($a) - $start - $end));
        $after = implode("\n", array_slice($b, $start, count($b) - $start - $end));
        // Вся страница бывает одной строкой: тогда показывается место внутри неё.
        $same = 0;
        if (max(strlen($before), strlen($after)) > self::MAX) {
            $limit = min(strlen($before), strlen($after));
            while ($same < $limit && $before[$same] === $after[$same]) {
                $same++;
            }
            $same = max(0, $same - 100);
        }
        $cut = fn (string $text) => mb_strcut($text, $same, self::MAX, 'UTF-8');

        return ['line' => $start + 1, 'before' => $cut($before), 'after' => $cut($after), 'size_before' => strlen($was), 'size_after' => strlen($new)] + (max(strlen($before), strlen($after)) > self::MAX ? ['cut' => true] : []);
    }
}
