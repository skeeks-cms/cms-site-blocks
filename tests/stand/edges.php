<?php
// Края: закрытые страницы в просмотре, ключ «пишет, но не читает», две правки сразу, отказ базы, реплика, враждебные тексты.
require_once __DIR__.'/key.php';
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewVersion};
use skeeks\siteblocks\theme\SharedAssets;

$anna = person();
$theme = theme();
$db = Yii::$app->db;
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$first = Fixture::$ids['first'];
$folder = sys_get_temp_dir().'/sx-edges-'.getmypid();
@mkdir($folder);
putenv("SX_CACHE=$folder/cache");
/** То же соединение, но читает реплика: пустая база рядом. */
$replica = function (callable $do) use ($db) {
    $db->createCommand('CREATE DATABASE IF NOT EXISTS sx_empty')->execute();
    $db->close();
    $db->slaveConfig = ['username' => $db->username, 'password' => $db->password];
    $db->slaves = [['dsn' => preg_replace('~dbname=\w+~', 'dbname=sx_empty', $db->dsn)]];
    $forget = function () { $this->_slave = false; };
    $forget->bindTo($db, yii\db\Connection::class)();
    try {
        ok($db->getSlave(false) !== null && $db->getSlavePdo() !== $db->getMasterPdo(), 'реплика подключена');

        return $do();
    } finally {
        $db->close();
        $db->slaves = [];
        $forget->bindTo($db, yii\db\Connection::class)();
    }
};

test('edges.page', function () use ($db, $first) {
    // закрытая страница и страница, которой нет, — один и тот же ответ, без названия
    view('pg', 'contacts', '{{ page.name }}|{{ page.url }}');
    $key = new TestKey(['cms.view.read']);
    $see = fn (string $object, int $id) => call('cms_view_preview', ['code' => 'pg', 'page' => ['object' => $object, 'id' => $id]], $key);
    ok(str_contains($see('cms_content_element', $first)['html']['text'], '|'), 'открытая запись');
    ok(str_contains($see('cms_tree', Fixture::$trees[Fixture::$site->id.'/blog']->id)['html']['text'], 'Блог'), 'открытый раздел');
    $says = fn (string $object, int $id) => str_replace("#$id", '#N', denied('открытой посетителю страницы с таким номером', fn () => $see($object, $id)));
    $none = $says('cms_content_element', 999999999);
    foreach (['future', 'past', 'off'] as $name) {
        same($none, $says('cms_content_element', Fixture::$ids[$name]), $name);
    }
    // собственный доступ записи: посетителю без него она не видна
    $id = Fixture::element('own', ['name' => 'НЕЛЬЗЯ своя']);
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => Fixture::$news->id])->execute();
    $db->createCommand()->insert('{{%auth_item}}', ['name' => 'cms/cms-content-element__'.$id, 'type' => 2])->execute();
    Yii::$app->cache->flush();
    Yii::$app->authManager->invalidateCache();
    $user = Yii::$app->user->identity;
    // сотрудник, которому можно только инструменты API
    $plain = person('Обычный');
    $db->createCommand()->update('{{%auth_assignment}}', ['item_name' => Yii::$app->cmsMcp->permissionName], ['cms_user_id' => $plain->id])->execute();
    Yii::$app->authManager->invalidateCache();
    Yii::$app->user->setIdentity(skeeks\cms\models\CmsUser::findOne($plain->id));
    try {
        same($none, $says('cms_content_element', $id), 'запись со своим доступом');
        ok(str_contains($see('cms_content_element', $first)['html']['text'], '|'), 'соседняя запись открыта');
    } finally {
        Yii::$app->user->setIdentity($user);
        $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 0], ['id' => Fixture::$news->id])->execute();
        $db->createCommand()->delete('{{%auth_item}}', ['name' => 'cms/cms-content-element__'.$id])->execute();
        Yii::$app->cache->flush();
        Yii::$app->authManager->invalidateCache();
    }
    $tree = Fixture::$trees[Fixture::$site->id.'/blog/tips']->id;
    $db->createCommand()->update('{{%cms_tree}}', ['active' => 'N'], ['id' => $tree])->execute();
    same($says('cms_tree', 999999999), $says('cms_tree', $tree), 'выключенный раздел');
    $db->createCommand()->update('{{%cms_tree}}', ['active' => 'Y'], ['id' => $tree])->execute();
    same($none, $says('cms_content_element', (int) $db->createCommand('SELECT MIN(id) FROM {{%cms_content_element}} WHERE cms_site_id <> :s', [':s' => Fixture::$site->id])->queryScalar()), 'чужой сайт');
});
test('edges.write-only', function () use ($db, $blog) {
    // ключ пишет, но не читает: чужого текста, названия и кода шаблона в отказах и предупреждениях нет
    $db->createCommand()->update('{{%cms_tree}}', ['description_full' => '<b>A</b><p><script>var secret="ТАЙНА"</script></p>'], ['id' => $blog])->execute();
    $patch = fn (string $new, TestKey $key) => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'description_full', 'edits' => [['old' => '<b>A</b>', 'new' => $new]], 'change_set_id' => newSet()], $key);
    foreach (['<svg>', '<style>', '<!--'] as $new) {
        $says = barred('cms.view.script', fn () => $patch($new, keyOf(['cms.tree.read'])));
        ok(!str_contains($says, 'ТАЙНА') && !str_contains($says, 'secret'), "$new: $says");
    }
    ok(str_contains(barred('cms.view.script', fn () => $patch('<svg>', keyOf())), 'secret'), 'кто читает, видит, из-за чего отказ');
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'secret-code', 'source' => 'contacts', 'parts' => ['item' => '<b>1</b>'], 'change_set_id' => $set]);
    publishSet($set);
    byHand('cms_tree', $blog, 'description_full', '<sx-block type="contacts" view="secret-code"></sx-block>');
    $back = fn (TestKey $key) => implode(' ', call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], $key)['warnings']);
    ok(!str_contains($hidden = $back(keyOf(['cms.view.read'])), 'secret-code') && str_contains($hidden, 'снимется с сайта'), $hidden);
    ok(str_contains($back(keyOf()), 'secret-code'), 'кто читает шаблоны, видит код');
});
test('edges.draft.race', function () use ($folder, $anna, $db) {
    // несколько черновиков одного шаблона сразу: одна редакция, остальным — понятный отказ, без SQL и без потери
    $seen = [];
    for ($round = 0; $round < 8; $round++) {
        $code = "race$round";
        $exists = $round % 4 !== 3; // и создание одного и того же
        $exists and call('cms_view_draft_save', ['code' => $code, 'source' => 'contacts', 'parts' => ['item' => '<b>0</b>']]);
        $file = "$folder/go$round";
        $running = [];
        foreach (['A', 'B', 'C'] as $mark) {
            $process = proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) Fixture::$site->id, 'draft', $code, $exists ? '1' : '0', $mark, (string) $anna->id, $file], [1 => ['pipe', 'w'], 2 => ['file', "$folder/errors", 'a']], $pipes);
            $running[] = [$process, $pipes[1]];
        }
        for ($i = 0; $i < 600 && count(glob("$file.ready.*")) < 3; $i++) {
            usleep(10000);
        }
        touch($file);
        $out = array_map(fn ($item) => [stream_get_contents($item[1]), proc_close($item[0])][0], $running);
        same(1, count(preg_grep('~^ok~', $out)), "круг $round: ".implode(' | ', $out));
        foreach (preg_grep('~^ok~', $out, PREG_GREP_INVERT) as $refusal) {
            ok(preg_match($exists ? '~^refused view\.stale ~' : '~^refused (view\.exists|busy) ~', $refusal) === 1 && !preg_match('~SQL|INSERT|cms_site_view~', $refusal), "круг $round: $refusal");
        }
        $versions = CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => CmsSiteView::find()->select('id')->andWhere(['code' => $code, 'cms_site_id' => Fixture::$site->id])])->select('version')->orderBy('version')->column();
        same($exists ? [1, 2] : [1], array_map('intval', $versions));
    }
});
test('edges.database', function () use ($db) {
    // отказ базы: в ответе нет ни SQL, ни таблиц, ни значений
    $db->createCommand('CREATE TEMPORARY TABLE {{%cms_site_change_set}} (x INT)')->execute(); // видна только этому соединению
    try {
        $says = denied('База данных не выполнила запрос', fn () => call('cms_change_set_save', ['name' => 'ТАЙНОЕ']));
    } finally {
        $db->createCommand('DROP TEMPORARY TABLE {{%cms_site_change_set}}')->execute();
    }
    ok(!preg_match('~SQL|cms_site|ТАЙНОЕ~', $says), $says);
});
test('edges.replica', function () use ($replica, $blog, $db) {
    // замок текста держит основной сервер: на реплике его никто бы не ждал
    $revisions = Yii::$app->siteRevisions;
    $revisions->isReady();
    $tree = skeeks\cms\models\CmsTree::findOne($blog);
    $tree->description_full = 'другой';
    call('cms_site_asset_save', ['kind' => 'css', 'text' => '.a{color:red}']);
    SharedAssets::of((int) Fixture::$site->id, new yii\caching\ArrayCache); // описание таблиц прочитано
    $replica(function () use ($revisions, $tree, $db) {
        $name = $revisions->hold($tree);
        $held = fn (PDO $pdo) => (int) $pdo->query('SELECT IS_USED_LOCK('.$db->quoteValue($name).') = CONNECTION_ID()')->fetchColumn();
        same([1, 0], [$held($db->getMasterPdo()), $held($db->getSlavePdo())], 'замок на основном');
        $revisions->release($name);
        same(0, (int) $db->getMasterPdo()->query('SELECT IS_USED_LOCK('.$db->quoteValue($name).') IS NOT NULL')->fetchColumn(), 'и снят');
        same(['css'], array_keys(SharedAssets::of((int) Fixture::$site->id, new yii\caching\ArrayCache)), 'общие стили — с основного сервера');
    });
});
test('edges.hostile', function () use ($blog, $db) {
    // текст, который пишут, чтобы занять сервер: и черновик, и показ быстрые, чужой текст на месте
    foreach ([str_repeat('<table>', 7000), str_repeat('<svg>', 12000), '<p '.str_repeat('a=1 ', 20000).'>x</p>', str_repeat('<sx-block type="net">', 8000)] as $html) {
        $time = microtime(true);
        try {
            call('cms_tree_update', ['id' => $blog, 'description_full' => $html, 'change_set_id' => newSet()]);
        } catch (yii\web\ForbiddenHttpException) {
        }
        ok(microtime(true) - $time < 1.5, sprintf('черновик %s: %.1f с', substr($html, 0, 12), microtime(true) - $time));
    }
    denied('больше', fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => str_repeat('<svg>', 500000), 'change_set_id' => newSet()]));
    $time = microtime(true);
    $page = Fixture::page()->prepare(str_repeat('<sx-block type="net"><a data-sx-item>ТЕКСТ</a></sx-block>', 8000));
    same([8000, false], [substr_count($page, 'ТЕКСТ'), str_contains($page, 'data-sx')], 'запасной текст цел и сверх предела блоков');
    ok(microtime(true) - $time < 3, sprintf('показ: %.1f с', microtime(true) - $time));
    $id = Fixture::element('slow', ['name' => 'x', 'description_full' => '<p '.implode(' ', array_map(fn ($i) => "data-a$i=1", range(1, 20000))).'>ПОЛЕ']);
    view('txt', 'content', '{{ item.text | raw }}');
    $time = microtime(true);
    $page = Fixture::page();
    $html = $page->prepare(block(news("view=\"txt\" ids=\"$id\"")));
    ok(str_contains($html, 'ПОЛЕ') && !str_contains($html, 'data-a1'), mb_substr($html, 0, 200));
    same(['html.simple'], array_column($page->results()[0]->notices, 0));
    ok(microtime(true) - $time < 1, sprintf('поле записи: %.1f с', microtime(true) - $time));
});
