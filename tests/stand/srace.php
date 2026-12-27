<?php
// Секции одной страницы отдельными процессами: порядок, правка, создание, проверка кодов, набор вместе с правкой на сайте.
require_once __DIR__.'/key.php';
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\section\PageState;

$anna = person('Анна');
$folder = sys_get_temp_dir().'/sx-srace-'.getmypid();
@mkdir($folder);
putenv("SX_CACHE=$folder/cache");
$type = (int) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar();
$make = fn (string $code) => (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], $code, $code, ['tree_type_id' => $type, 'view_file' => 'html-content', 'description_full' => '<div data-part="aa">1</div><div data-part="bb">2</div>'])->id;
$save = fn (int $tree, string $code, string $html, array $more = []) => call('cms_section_save', $more + ['tree_id' => $tree, 'code' => $code, 'name' => $code, 'html' => $html]);
/** @param array<array{0: string, 1: array}> $calls инструменты, которые начнут вместе */
$together = function (array ...$calls) use ($folder, $anna): array {
    static $round = 0;
    $file = "$folder/go".(++$round);
    $running = [];
    foreach ($calls as [$tool, $arguments]) {
        $running[] = [proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) Fixture::$site->id, 'tool', $tool, json_encode($arguments, JSON_UNESCAPED_UNICODE), (string) $anna->id, $file], [1 => ['pipe', 'w'], 2 => ['file', "$folder/errors", 'a']], $pipes), $pipes];
    }
    usleep(450000);
    touch($file);

    return array_map(function ($one) {
        $out = stream_get_contents($one[1][1]);
        same(0, proc_close($one[0]), $out);

        return $out;
    }, $running);
};
$wins = fn (array $out) => count(array_filter($out, fn ($line) => str_starts_with($line, 'ok ')));

test('srace.order', function () use ($make, $save, $together, $wins) {
    $id = $make('order');
    foreach (['aa', 'bb', 'cc'] as $code) {
        $save($id, $code, "<p>$code</p>");
    }
    for ($round = 0; $round < 4; $round++) {
        $list = call('cms_section_list', ['tree_id' => $id]);
        $now = array_column($list['items'], 'code');
        $new = [[$now[1], $now[2], $now[0]], [$now[2], $now[1], $now[0]]];
        $out = $together(...array_map(fn ($codes) => ['cms_section_order', ['tree_id' => $id, 'codes' => $codes, 'order_revision' => $list['order_revision']]], $new));
        same(1, $wins($out), "круг $round: ".implode(' | ', $out));
        ok(in_array(PageState::of($id)->codes(), $new, true) && preg_match('~^refused (stale|busy) ~m', implode("\n", $out)) === 1, implode(' | ', $out));
    }
});
test('srace.edit', function () use ($make, $save, $together, $wins) {
    $id = $make('edit');
    $revision = $save($id, 'aa', '<p>0</p>')['revision'];
    for ($round = 1; $round < 5; $round++) {
        $out = $together(...array_map(fn ($who) => ['cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision, 'html' => "<p>$round-$who</p>"]], ['А', 'Б', 'В']));
        same(1, $wins($out), "круг $round: ".implode(' | ', $out));
        $revision = call('cms_section_get', ['tree_id' => $id, 'code' => 'aa'])['revision'];
        same($round + 1, (int) $revision, 'лишних редакций нет');
    }
});
test('srace.create', function () use ($make, $save, $together, $wins) {
    $id = $make('create');
    // один код — одна секция; разные коды и копии — все на месте
    $out = $together(...array_map(fn ($who) => ['cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'name' => 'x', 'html' => "<p>$who</p>"]], ['А', 'Б', 'В']));
    same([1, 1], [$wins($out), (int) CmsSiteSection::find()->andWhere(['cms_tree_id' => $id])->count()], implode(' | ', $out));
    $out = $together(...array_map(fn ($i) => $i < 3 ? ['cms_section_save', ['tree_id' => $id, 'copy_from' => 'aa']] : ['cms_section_save', ['tree_id' => $id, 'name' => 'Без кода', 'html' => "<p>$i</p>"]], range(0, 5)));
    $codes = PageState::of($id)->codes();
    same([1 + $wins($out), count($codes)], [count($codes), count(array_unique($codes))], implode(' | ', $out));
    ok($wins($out) >= 5, 'очередь, а не отказ: '.implode(' | ', $out));
    // один и тот же вложенный код в двух разных секциях: вторая видит первую
    $out = $together(['cms_section_save', ['tree_id' => $id, 'code' => 'n1', 'name' => 'x', 'html' => '<div><b data-part="same">1</b></div>']], ['cms_section_save', ['tree_id' => $id, 'code' => 'n2', 'name' => 'x', 'html' => '<div><b data-part="same">2</b></div>']]);
    same(1, $wins($out), implode(' | ', $out));
    ok(str_contains(implode($out), 'Код «same»'), implode(' | ', $out));
});
test('srace.set', function () use ($make, $save, $together, $wins) {
    // публикация набора вместе с правкой той же секции на сайте и с другим набором той же страницы
    $id = $make('set');
    $save($id, 'aa', '<p>0</p>');
    $save($id, 'bb', '<p>0</p>');
    for ($round = 1; $round < 5; $round++) {
        $revision = call('cms_section_get', ['tree_id' => $id, 'code' => 'aa'])['revision'];
        $sets = [];
        foreach (['Н', 'М'] as $mark) {
            $sets[] = $set = newSet();
            call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision, 'html' => "<p>$mark$round</p>", 'change_set_id' => $set]);
        }
        $out = $together(...[...array_map(fn ($set) => ['cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)]], $sets), ['cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision, 'html' => "<p>Р$round</p>"]],
            ['cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => call('cms_section_get', ['tree_id' => $id, 'code' => 'bb'])['revision'], 'html' => "<p>рядом $round</p>"]]]);
        same(1, $wins(array_slice($out, 0, 3)), "круг $round: ".implode(' | ', $out));
        ok(str_starts_with($out[3], 'ok ') || str_starts_with($out[3], 'refused busy'), $out[3]);
    }
});
test('srace.split', function () use ($make, $together, $wins) {
    // деление в набор вместе с правкой текста: старый текст на сайт не выйдет
    for ($round = 0; $round < 7; $round++) {
        $id = $make("split$round");
        $shown = call('cms_section_split', ['tree_id' => $id]);
        call('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'split_state' => $shown['split_state'], 'change_set_id' => $set = newSet()]);
        $out = $together(['cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)]], ['cms_tree_update', ['id' => $id, 'description_full' => '<p>новый</p>']]);
        $view = stored('cms_tree', $id, 'view_file');
        ok(($view === PageState::VIEW) === str_starts_with($out[0], 'ok '), implode(' | ', $out));
        // первым вышел набор — текст страницы из секций уже не правят; первым вышел текст — набор откажет
        same(1, $wins($out), "круг $round: ".implode(' | ', $out));
    }
});
exec('rm -rf '.escapeshellarg($folder));
putenv('SX_CACHE');
