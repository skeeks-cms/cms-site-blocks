<?php
// Места отдельными процессами: два назначения сразу, прямое вместе с набором, два набора, возврат вместе с назначением.
require_once __DIR__.'/key.php';
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace, CmsSiteViewPlaceVersion};

$anna = person('Анна');
$folder = sys_get_temp_dir().'/sx-prace-'.getmypid();
@mkdir($folder);
putenv("SX_CACHE=$folder/cache");
$news = Fixture::$news->code;
foreach (['a', 'b', 'c'] as $code) {
    call('cms_view_draft_save', ['code' => "p-$code", 'purpose' => 'page', 'parts' => ['item' => "$code {{ item.name }}"]]);
    call('cms_view_publish', ['code' => "p-$code", 'version' => 1, 'current_version' => 0]);
}
$start = function (string $tool, array $arguments, string $file) use ($anna, $folder) {
    $process = proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) Fixture::$site->id, 'tool', $tool, json_encode($arguments, JSON_UNESCAPED_UNICODE), (string) $anna->id, $file], [1 => ['pipe', 'w'], 2 => ['file', "$folder/errors", 'a']], $pipes);

    return function () use ($process, $pipes, $tool): string {
        $out = stream_get_contents($pipes[1]);
        same(0, proc_close($process), "$tool: $out");

        return $out;
    };
};
$go = function (array ...$calls) use ($folder, $start): array {
    static $round = 0;
    $file = "$folder/go".(++$round);
    $waits = array_map(fn ($call) => $start($call[0], $call[1], $file), $calls);
    usleep(500000);
    touch($file);

    return array_map(fn ($wait) => $wait(), $waits);
};
$rows = fn () => CmsSiteViewPlace::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'place' => 'page.content.'.Fixture::$news->id])->all();
/** Указатель, действующий шаблон и история не расходятся, номера записей — подряд. */
$whole = function (string $what) use ($rows): CmsSiteViewPlace {
    same(1, count($rows()), "$what: место одно");
    [$place] = $rows();
    $history = CmsSiteViewPlaceVersion::find()->andWhere(['cms_site_view_place_id' => $place->id])->orderBy(['version' => SORT_ASC])->all();
    same(range(1, count($history)), array_map(fn ($version) => (int) $version->version, $history), "$what: история без пропусков");
    if ($place->is_active) {
        same([(int) $place->cms_site_view_id, 1], [(int) $place->currentVersion->cms_site_view_id, (int) $place->currentVersion->is_active], "$what: указатель и место об одном");
    }

    return $place;
};
$codeOf = fn (CmsSiteViewPlace $place) => $place->is_active ? CmsSiteView::findOne($place->cms_site_view_id)->code : null;
$now = fn () => skeeks\siteblocks\services\PlaceStore::revision($rows()[0] ?? null);

test('prace.first', function () use ($go, $whole, $codeOf, $news) {
    $out = $go(...array_map(fn ($code) => ['cms_view_place_set', ['content' => $news, 'view' => "p-$code"]], ['a', 'b', 'c']));
    $won = array_values(array_filter(array_keys($out), fn ($i) => str_starts_with($out[$i], 'ok')));
    same(1, count($won), 'первое назначение одно: '.implode(' | ', $out));
    foreach ($out as $i => $text) {
        $i === $won[0] or ok(preg_match('~^refused (place\.stale|busy) ~', $text) === 1, $text);
    }
    same('p-'.['a', 'b', 'c'][$won[0]], $codeOf($whole('первое')));
});
test('prace.replace', function () use ($go, $whole, $codeOf, $now, $news) {
    for ($round = 0; $round < 4; $round++) {
        $revision = $now();
        $current = $codeOf($whole('до'));
        $codes = array_values(array_diff(['p-a', 'p-b', 'p-c'], [$current]));
        $out = $go(...array_map(fn ($code) => ['cms_view_place_set', ['content' => $news, 'view' => $code, 'revision' => $revision]], $codes));
        $won = array_keys(array_map(fn ($text) => str_starts_with($text, 'ok'), $out), true, true);
        same(1, count($won), "круг $round: ".implode(' | ', $out));
        same($codes[$won[0]], $codeOf($whole("круг $round")));
    }
});
test('prace.sets', function () use ($go, $whole, $codeOf, $now, $news) {
    for ($round = 0; $round < 4; $round++) {
        $current = $codeOf($whole('до'));
        $codes = array_values(array_diff(['p-a', 'p-b', 'p-c'], [$current]));
        $calls = [];
        foreach ($codes as $code) {
            $set = newSet($code);
            call('cms_view_place_set', ['content' => $news, 'view' => $code, 'revision' => $now(), 'change_set_id' => $set]);
            $calls[] = ['cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)]];
        }
        // Третий участник меняет место прямо, без набора.
        $round % 2 and $calls[] = ['cms_view_place_set', ['content' => $news, 'is_active' => false, 'revision' => $now()]];
        $out = $go(...$calls);
        $won = array_keys(array_map(fn ($text) => str_starts_with($text, 'ok'), $out), true, true);
        same(1, count($won), "круг $round: ".implode(' | ', $out));
        foreach ($out as $i => $text) {
            $i === $won[0] or ok(preg_match('~^refused (conflict|busy|stale|place\.stale) ~', $text) === 1, $text);
        }
        same($codes[$won[0]] ?? null, $codeOf($whole("круг $round")));
        $codeOf($whole('после')) === null and call('cms_view_place_set', ['content' => $news, 'view' => 'p-a', 'revision' => $now()]);
    }
});
test('prace.snapshot', function () use ($rows, $start, $folder, $whole, $codeOf, $now, $news) {
    // Порядок задан, а не угадан: второй процесс упёрся в замок, место за это время сменили. Прочитай он место до замка — видел бы прежнее и молча затёр бы чужое.
    $db = Yii::$app->db;
    $rows() or call('cms_view_place_set', ['content' => $news, 'view' => 'p-a']);
    $current = $codeOf($whole('до'));
    [$first, $late] = array_values(array_diff(['p-a', 'p-b', 'p-c'], [$current]));
    $transaction = $db->beginTransaction();
    Fixture::page()->views()->lock();
    touch($file = "$folder/snapshot");
    $wait = $start('cms_view_place_set', ['content' => $news, 'view' => $late, 'revision' => $now()], $file);
    $isWaiting = false;
    for ($i = 0; $i < 400 && !$isWaiting; $i++) {
        usleep(25000);
        foreach ($db->createCommand('SHOW FULL PROCESSLIST')->queryAll() as $process) {
            $isWaiting = $isWaiting || str_contains((string) $process['Info'], 'FOR UPDATE') && str_contains((string) $process['Info'], (string) Fixture::$site->id);
        }
    }
    ok($isWaiting, 'второй процесс ждёт замка');
    $places = Fixture::page()->views()->places();
    $places->set($places->pageKey($news), Yii::$app->get('siteBlocks')->views()->find($first));
    $transaction->commit();
    $out = $wait();
    ok(preg_match('~^refused place\.stale ~', $out) === 1, "опоздавший узнаёт о чужом назначении: $out");
    same($first, $codeOf($whole('после')));
});
test('prace.revert', function () use ($go, $whole, $codeOf, $now, $news) {
    $before = $codeOf($whole('до'));
    [$new, $hand] = array_values(array_diff(['p-a', 'p-b', 'p-c'], [$before]));
    $set = newSet();
    call('cms_view_place_set', ['content' => $news, 'view' => $new, 'revision' => $now(), 'change_set_id' => $set]);
    publishSet($set);
    $out = $go(['cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]], ['cms_view_place_set', ['content' => $news, 'view' => $hand, 'revision' => $now()]]);
    $after = $codeOf($whole('после'));
    // Первым возврат — ручная правка видит чужое; первой правка — возврат сначала спрашивает. Молча не пропало ничего.
    if (str_starts_with($out[1], 'ok')) {
        ok(str_contains($out[0], 'requires_confirmation') || str_starts_with($out[0], 'refused'), $out[0]);
        same($hand, $after);
    } else {
        ok(str_contains($out[0], '"changed":true'), implode(' | ', $out));
        same($before, $after);
    }
});
same('', trim((string) @file_get_contents("$folder/errors")), 'ошибки процессов');
exec('rm -rf '.escapeshellarg($folder));
putenv('SX_CACHE');
