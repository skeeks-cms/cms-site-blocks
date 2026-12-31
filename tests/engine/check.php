<?php
// Общее у испытаний с сайтом и без него.
$GLOBALS['failed'] = 0;
$GLOBALS['passed'] = 0;
function test(string $id, callable $body): void
{
    $only = getenv('SX_ONLY');
    if ($only && !in_array($id, explode(',', $only), true)) {
        return;
    }
    // SX_UNTIL — испытания набора по порядку до этого включительно: ему нужно то, что оставили прежние.
    static $isDone = false;
    if ($isDone) {
        return;
    }
    $isDone = getenv('SX_UNTIL') === $id;
    echo "> $id\n"; // имя печатается до выполнения: если PHP упал, видно на чём
    try {
        // Одно исходное состояние у каждого испытания набора: поломки гоняют их поодиночке.
        isset($GLOBALS['sxBefore']) && $GLOBALS['sxBefore']();
        $time = microtime(true);
        $body();
        $time = microtime(true) - $time;
        $time > 0.5 and printf("  %.1f с\n", $time);
        $GLOBALS['passed']++;
    } catch (Throwable $e) {
        $GLOBALS['failed']++;
        echo "FAIL $id: ".$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().")\n";
    }
}
function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new Exception("$what\n   ждали ".var_export($expected, true)."\n   вышло ".var_export($actual, true));
    }
}
function ok(bool $value, string $what): void
{
    if (!$value) {
        throw new Exception($what);
    }
}
/** Страница без исправления флажков в скрипте прежних видов формы (cms-module-form2 после 3.0.2.17): остальное обязано совпасть с прежним выпуском. */
function withoutBoxes(string $html): string
{
    return preg_replace('~[ \t]*var boxes = name \? .*?\breturn;\r?\n[ \t]*\}\r?\n~s', '', $html);
}
function finish(): never
{
    echo "\nпройдено {$GLOBALS['passed']}, не прошло {$GLOBALS['failed']}\n";
    exit($GLOBALS['failed'] ? 1 : 0);
}
