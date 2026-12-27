<?php
// Публикации отдельными процессами: два набора сразу, набор вместе с обычными сохранениями, возврат вместе с публикацией.
require_once __DIR__.'/key.php';
use skeeks\cms\models\CmsSiteRevision;

$anna = person('Анна');
$theme = theme();
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$tips = Fixture::$trees[Fixture::$site->id.'/blog/tips']->id;
$first = Fixture::$ids['first'];
$folder = sys_get_temp_dir().'/sx-race-'.getmypid();
@mkdir($folder);
putenv("SX_CACHE=$folder/cache");

$start = function (string ...$arguments) use ($folder) {
    $process = proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) Fixture::$site->id, ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', "$folder/errors", 'a']], $pipes);

    return function () use ($process, $pipes, $arguments): string {
        $out = stream_get_contents($pipes[1]);
        same(0, proc_close($process), implode(' ', $arguments).": $out");

        return $out;
    };
};
$go = function (callable ...$prepare) use ($folder) {
    static $round = 0;
    $file = "$folder/go".(++$round);
    $waits = array_map(fn ($step) => $step($file), $prepare);
    usleep(350000); // процессы загрузились и ждут файла
    touch($file);

    return array_map(fn ($wait) => $wait(), $waits);
};
$publish = fn (int $set) => fn (string $file) => $start('publish', (string) $set, (string) setState($set), (string) $anna->id, $file);
/** Один и тот же состав, добавленный в разном порядке. */
$fill = function (string $mark, bool $back, array $only = ['view', 'tree', 'element', 'theme']) use ($blog, $first, $theme): int {
    $set = newSet($mark);
    $steps = array_intersect_key([
        'view' => function () use ($mark, $set) {
            $view = skeeks\siteblocks\models\CmsSiteView::findOne(['code' => 'race', 'cms_site_id' => Fixture::$site->id]);
            $latest = $view ? (int) $view->getVersions()->max('version') : 0;
            call('cms_view_draft_save', ['code' => 'race', 'source' => 'content', 'parts' => ['item' => "$mark {{ item.name }}"], 'change_set_id' => $set] + ($latest ? ['version' => $latest] : []));
        },
        'tree' => fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => $mark, 'change_set_id' => $set]),
        'element' => fn () => call('cms_content_element_update', ['id' => $first, 'description_full' => $mark, 'change_set_id' => $set]),
        'theme' => fn () => call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => $mark], 'change_set_id' => $set]),
    ], array_flip($only));
    foreach ($back ? array_reverse($steps) : $steps as $step) {
        $step();
    }

    return $set;
};
$now = fn () => [stored('cms_tree', $blog, 'description_full'), stored('cms_content_element', $first, 'description_full'), stored('cms_theme', $theme->id, 'css_code')];

test('race.two', function () use ($go, $publish, $fill, $now) {
    for ($round = 0; $round < 5; $round++) {
        [$a, $b] = [$fill("А$round", false), $fill("Б$round", true)];
        $out = $go($publish($a), $publish($b));
        $won = array_keys($out, 'ok', true);
        same(1, count($won), "круг $round: ".implode(' | ', $out));
        ok(preg_match('~^refused (conflict|busy) ~', $out[1 - $won[0]]) === 1, $out[1 - $won[0]]);
        same(array_fill(0, 3, ['А', 'Б'][$won[0]].$round), $now(), "круг $round: на сайте один набор целиком");
    }
});
test('race.sections', function () use ($go, $publish) {
    // одни и те же разделы, добавленные в обратном порядке: публикуется ровно один набор, второй не ждёт замка по кругу
    $ids = [];
    for ($i = 0; $i < 14; $i++) {
        $ids[] = (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "race$i", "Гонка $i")->id;
    }
    for ($round = 0; $round < 4; $round++) {
        $sets = [];
        foreach (['А' => $ids, 'Б' => array_reverse($ids)] as $mark => $list) {
            $sets[] = $set = newSet($mark);
            foreach ($list as $id) {
                call('cms_tree_update', ['id' => $id, 'description_full' => "$mark$round", 'change_set_id' => $set]);
            }
        }
        $out = $go($publish($sets[0]), $publish($sets[1]));
        $won = array_keys($out, 'ok', true);
        same(1, count($won), "круг $round: ".implode(' | ', $out));
        ok(str_starts_with($out[1 - $won[0]], 'refused conflict '), "круг $round: второй дождался и увидел чужое: ".$out[1 - $won[0]]);
        same([['А', 'Б'][$won[0]].$round], array_values(array_unique(array_map(fn ($id) => stored('cms_tree', $id, 'description_full'), $ids))));
    }
});
test('race.apart', function () use ($go, $publish, $fill, $now) {
    [$a, $b] = [$fill('Врозь1', false, ['tree', 'theme']), $fill('Врозь2', false, ['element', 'view'])];
    same(['ok', 'ok'], $go($publish($a), $publish($b)));
    same(['Врозь1', 'Врозь2', 'Врозь1'], $now());
});
test('race.saves', function () use ($go, $publish, $fill, $start, $anna, $blog) {
    // публикация вместе с обычными сохранениями той же страницы: ни один текст не пропал, порядок истории верный
    for ($round = 0; $round < 3; $round++) {
        $from = (int) CmsSiteRevision::find()->max('id');
        $set = $fill("Набор$round", false, ['tree', 'element', 'theme']);
        $out = $go($publish($set), fn ($file) => $start('texts', (string) $blog, "Рука$round", '12', (string) $anna->id, $file));
        same('ok', $out[1]);
        ok($out[0] === 'ok' || preg_match('~^refused (conflict|busy|stale) ~', $out[0]), $out[0]);
        $texts = array_map(fn ($row) => $row->getText(), CmsSiteRevision::find()->andWhere(['object_type' => 'cms_tree', 'object_id' => $blog, 'field' => 'description_full'])->andWhere(['>', 'id', $from])->orderBy(['id' => SORT_ASC])->all());
        $expected = array_map(fn ($i) => "Рука$round $i", range(0, 11));
        same($expected, array_values(array_filter($texts, fn ($text) => str_starts_with($text, 'Рука'))), "круг $round: каждое сохранение в истории один раз и по порядку");
        same($out[0] === 'ok' ? 1 : 0, count(array_keys($texts, "Набор$round", true)), $out[0]);
        same(end($texts), stored('cms_tree', $blog, 'description_full'), 'последняя редакция — то, что на сайте');
    }
});
test('race.revert', function () use ($go, $publish, $fill, $start, $anna, $now) {
    $old = $fill('Прежний', false);
    publishSet($old);
    $new = $fill('Новый', true);
    $out = $go($publish($new), fn ($file) => $start('revert', (string) $old, '0', (string) $anna->id, $file));
    // Первым вышел новый — возврат прежнего видит чужую правку и ждёт подтверждения; первым возврат — новый отказывает.
    $state = $now();
    same($out[0] === 'ok' ? ['Новый', 'Новый', 'Новый'] : [], $out[0] === 'ok' ? $state : array_values(array_intersect($state, ['Новый', 'Прежний'])), implode(' | ', $out).' — '.implode(', ', $state));
});
test('race.deadlock', function () use ($start, $folder, $blog, $tips) {
    // настоящая взаимная блокировка внутри общей транзакции: отказ с советом повторить, сайт прежний
    $before = siteState();
    $file = "$folder/deadlock";
    $wait = $start('deadlock', (string) $blog, (string) $tips, $file);
    for ($i = 0; $i < 4000 && !is_file("$file.ready"); $i++) {
        usleep(2500);
        clearstatcache();
    }
    $told = null;
    try {
        Yii::$app->siteRevisions->together([skeeks\cms\models\CmsTree::findOne($blog)], function (array $models) use ($file, $tips) {
            touch($file);
            Yii::$app->db->createCommand('UPDATE {{%cms_tree}} SET priority = priority + 1 WHERE id = :id', [':id' => $tips])->execute();
        });
    } catch (skeeks\cms\revision\RevisionException $error) {
        $told = $error;
    }
    same('ok', $wait());
    ok($told !== null && $told->reason === 'busy' && str_contains($told->getMessage(), 'повторите') && (int) ($told->getPrevious()->errorInfo[1] ?? 0) === 1213, 'отказ: '.$told?->getMessage());
    same([$before, null, 0], [siteState(), Yii::$app->db->getTransaction(), count((fn () => $this->_held)->call(Yii::$app->siteRevisions))]);
});
test('race.views', function () use ($blog) {
    // публикация шаблона вне набора ждёт тот же замок, что и набор: здесь его держит другое соединение на ДРУГОМ шаблоне сайта
    call('cms_view_draft_save', ['code' => 'alone', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}']]);
    $id = (int) skeeks\siteblocks\models\CmsSiteView::findOne(['code' => 'race', 'cms_site_id' => Fixture::$site->id])->id;
    $other = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
    $transaction = $other->beginTransaction();
    $other->createCommand('SELECT id FROM {{%cms_site_view}} WHERE id = :id FOR UPDATE', [':id' => $id])->queryScalar();
    Yii::$app->db->createCommand('SET SESSION innodb_lock_wait_timeout = 1')->execute();
    try {
        denied('сейчас публикуют', fn () => call('cms_view_publish', ['code' => 'alone', 'version' => 1, 'current_version' => 0]));
        $store = Fixture::page()->views();
        denied('сейчас публикуют', fn () => $store->publish($store->find('alone'), $store->version($store->find('alone'), 1)));
        denied('сейчас публикуют', fn () => $store->setActive($store->find('alone'), false));
    } finally {
        $transaction->rollBack();
        $other->close();
        Yii::$app->db->createCommand('SET SESSION innodb_lock_wait_timeout = 50')->execute();
    }
    same(true, call('cms_view_publish', ['code' => 'alone', 'version' => 1, 'current_version' => 0])['changed']);
});
same('', trim((string) @file_get_contents("$folder/errors")), 'ошибки процессов');
exec('rm -rf '.escapeshellarg($folder));
putenv('SX_CACHE');
