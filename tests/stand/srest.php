<?php
/** Страница из секций настоящим путём: REST с ключом помощника, предпросмотр по ссылке, страница сайта целиком, снятый пакет. Сайт стенда №6. */
require __DIR__.'/http.php';
use skeeks\cms\models\CmsTree;

$root = $site->rootCmsTree;
$type = (int) $db->createCommand("SELECT id FROM {{%cms_tree_type}} WHERE code='text' OR view_file='text' ORDER BY id LIMIT 1")->queryScalar() ?: (int) $db->createCommand('SELECT MIN(tree_type_id) FROM {{%cms_tree}} WHERE cms_site_id=6 AND level=1')->queryScalar();
$db->createCommand()->delete('{{%cms_tree}}', ['code' => 'sxs-page', 'cms_site_id' => 6])->execute();
$text = "<section data-part=\"hero\"><h1>Прежний заголовок</h1></section>\n<div data-part=\"price\" data-common=\"Сколько это стоит?\"><p>Цена: 100</p></div>\n";
$db->createCommand()->insert('{{%cms_tree}}', ['cms_site_id' => 6, 'pid' => $root->id, 'pids' => (string) $root->id, 'level' => 1, 'code' => 'sxs-page', 'dir' => 'sxs-page', 'name' => 'Секции', 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => 'html-content', 'tree_type_id' => $type, 'description_full' => $text, 'description_short' => 'Кратко'])->execute();
$id = (int) $db->lastInsertID;
exec('rm -rf /app/new/frontend/runtime/cache /app/off/frontend/runtime/cache');
$hook(null);
/** Содержимое страницы между шапкой и подвалом: всё, что стоит от первой секции до последней. */
$part = fn (string $html, string $code) => preg_match('~<(section|div)[^>]*data-part="'.$code.'"[^>]*>(.*?)</\1>~s', $html, $m) ? strip_tags($m[2]) : null;

test('srest.scenario', function () use ($rest, $id, $local, $part, $text, $other) {
    $before = http('/sxs-page');
    same([200, 'Прежний заголовок'], [$before[0], $part($before[1], 'hero')]);
    $set = $rest('cms_change_set_save', ['name' => 'Секции '.bin2hex(random_bytes(3))])['change_set']['id'];
    $shown = $rest('cms_section_split', ['tree_id' => $id]);
    $rest('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'split_state' => $shown['split_state'], 'change_set_id' => $set]);
    $hero = $rest('cms_section_get', ['tree_id' => $id, 'code' => 'hero', 'change_set_id' => $set]);
    $rest('cms_html_patch', ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'hero', 'field' => 'html', 'revision' => $hero['revision'], 'change_set_id' => $set, 'edits' => [['old' => 'Прежний', 'new' => 'НОВЫЙ']]]);
    $rest('cms_section_save', ['tree_id' => $id, 'code' => 'fresh', 'name' => 'Новая', 'html' => '<p>Секция из набора</p>', 'css' => '.sxs{color:#123}', 'js' => 'window.sxs=1', 'change_set_id' => $set]);
    $rest('cms_section_save', ['tree_id' => $id, 'code' => 'later', 'name' => 'Потом', 'html' => '<p>В новом году</p>', 'from' => '2090-01-01', 'change_set_id' => $set]);
    $rest('cms_section_order', ['tree_id' => $id, 'codes' => ['fresh', 'hero', 'price', 'later'], 'order_revision' => $rest('cms_section_list', ['tree_id' => $id, 'change_set_id' => $set])['order_revision'], 'change_set_id' => $set]);
    same([true, []], array_values(array_intersect_key($rest('cms_change_set_validate', ['change_set_id' => $set]), ['valid' => 1, 'errors' => 1])));
    same($before[1] === '' ? '' : 'Прежний заголовок', $part(http('/sxs-page')[1], 'hero'), 'сайт прежний');

    // предпросмотр: черновики, песочница из-за нового скрипта, другой день
    $preview = $rest('cms_change_set_preview', ['change_set_id' => $set]);
    same([1, true], [count($preview['links']), $preview['sandbox']]);
    [$status, $html, $headers] = http($local($preview['links'][0]['url']));
    same([200, 'Секция из набора', 'НОВЫЙ заголовок', null], [$status, $part($html, 'fresh'), $part($html, 'hero'), $part($html, 'later')]);
    ok(strpos($html, 'data-part="fresh"') < strpos($html, 'data-part="hero"') && str_contains($html, '.sxs{color:#123}') && str_contains($html, 'window.sxs=1') && str_contains($headers, 'sandbox allow-scripts'), 'порядок, стили, скрипт, песочница');
    $future = $rest('cms_change_set_preview', ['change_set_id' => $set, 'at' => '2090-01-02']);
    same('В новом году', $part(http($local($future['links'][0]['url']))[1], 'later'));

    // публикация: всё сразу, шапка и подвал сайта на месте
    $state = $rest('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
    $denied = $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state], 403, $other);
    ok(str_contains(json_encode($denied, JSON_UNESCAPED_UNICODE), 'cms.view.script'), json_encode($denied, JSON_UNESCAPED_UNICODE));
    same('published', $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state])['state']);
    [$status, $html] = http('/sxs-page');
    same([200, 'НОВЫЙ заголовок', 'Секция из набора', null], [$status, $part($html, 'hero'), $part($html, 'fresh'), $part($html, 'later')]);
    ok(preg_match('~/uploads/site-blocks/section-\d+-1-[0-9a-f]{16}\.css~', $html, $css) && preg_match('~/uploads/site-blocks/page-[0-9a-f]{32}\.js~', $html, $js) && str_contains($html, 'data-common="Сколько это стоит?"'), 'стили и скрипт файлами');
    same(['.sxs{color:#123}', true], [http($css[0])[1], str_contains(http($js[0])[1], '/* section:fresh */')]);
    $skeleton = fn (string $html) => [substr_count($html, '<header'), substr_count($html, '<footer'), (bool) preg_match('~<title>[^<]+</title>~', $html), substr_count($html, '</body>')];
    same($skeleton(http('/sxs-page')[1]), $skeleton($html));
    ok(!str_contains($html, 'Прежний'), 'прежнего текста на странице нет');
    same('sections', $rest('cms_tree_get', ['id' => $id])['page_mode']);
    ok(str_contains(json_encode($rest('cms_tree_update', ['id' => $id, 'description_full' => 'x'], 422)), 'cms_section_save'), 'запись прежнего текста');

    // чужая правка сразу на сайте, возврат с предупреждением, всё как было
    $rest('cms_section_save', ['tree_id' => $id, 'code' => 'price', 'revision' => $rest('cms_section_get', ['tree_id' => $id, 'code' => 'price'])['revision'], 'html' => '<div data-part="price">Рукой</div>'], 200, $other);
    same('Рукой', $part(http('/sxs-page')[1], 'price'));
    CmsTree::getDb()->createCommand()->update('{{%cms_site_section_version}}', ['client' => 'Сотрудник'], ['client' => 'Помощник', 'html' => '<div data-part="price">Рукой</div>'])->execute();
    $warned = $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    same([false, true, 1], [$warned['changed'], $warned['requires_confirmation'], count($warned['later_changes'])]);
    same(true, $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true, 'confirm' => true, 'return_state' => $warned['return_state']])['changed']);
    $csrf = fn (string $html) => preg_replace(['~name="csrf-token" content="[^"]*"~', '~name="_csrf[^>]*>~'], '', $html);
    same($csrf($before[1]), $csrf(http('/sxs-page')[1]), 'страница прежняя байт в байт');
    same($text, stored('cms_tree', $id, 'description_full'));
});
test('srest.removed', function () use ($rest, $id, $part, $db, $type) {
    // пакет сняли, а страница осталась с его видом: прежний текст в оформлении типа, а не ошибка 500
    $rest('cms_section_save', ['tree_id' => $id, 'code' => 'solo', 'name' => 'Одна', 'html' => '<p>Секция</p>']);
    $rest('cms_tree_update', ['id' => $id, 'view_file' => 'site-sections']);
    same('Секция', $part(http('/sxs-page')[1], 'solo'));
    exec('rm -rf /app/off/frontend/runtime/cache /app/base/frontend/runtime/cache; echo > /tmp/off.log');
    [$status, $html] = http('/sxs-page', [CURLOPT_PORT => 8095]);
    same([200, true, false], [$status, str_contains($html, 'Прежний заголовок'), str_contains($html, 'data-part="solo"')], 'без пакета');
    same(200, http('/sxs-page', [CURLOPT_PORT => 8096])[0], 'и на ядре 6.4.9.110, с которым сверяется стенд');
    // ошибка внутри вида остаётся ошибкой; нет и вида типа — как раньше
    foreach (['throw new Exception("внутри");' => 500, 'echo $this->render("@app/views/нет-такого");' => 500] as $code => $expected) {
        file_put_contents('/app/off/vendor/skeeks/cms/src/views/tree/sxs-broken.php', "<?php $code");
        $db->createCommand()->update('{{%cms_tree}}', ['view_file' => 'sxs-broken'], ['id' => $id])->execute();
        exec('rm -rf /app/off/frontend/runtime/cache');
        same($expected, http('/sxs-page', [CURLOPT_PORT => 8095])[0], $code);
        unlink('/app/off/vendor/skeeks/cms/src/views/tree/sxs-broken.php');
    }
    foreach (['sxs-net', '@app/views/sxs-net', 'sxs/net'] as $gone) {
        $db->createCommand()->update('{{%cms_tree}}', ['view_file' => $gone], ['id' => $id])->execute();
        exec('rm -rf /app/off/frontend/runtime/cache');
        same([200, true], [http('/sxs-page', [CURLOPT_PORT => 8095])[0], str_contains(http('/sxs-page', [CURLOPT_PORT => 8095])[1], 'Прежний заголовок')], "$gone: вид типа");
    }
    $was = $db->createCommand('SELECT view_file, code FROM {{%cms_tree_type}} WHERE id=:id', [':id' => $type])->queryOne();
    $db->createCommand()->update('{{%cms_tree_type}}', ['view_file' => 'sxs-net-type'], ['id' => $type])->execute();
    exec('rm -rf /app/off/frontend/runtime/cache');
    $status = http('/sxs-page', [CURLOPT_PORT => 8095])[0];
    $db->createCommand()->update('{{%cms_tree_type}}', $was, ['id' => $type])->execute();
    same(500, $status, 'нет и вида типа');
});
test('srest.filter', function () use ($db, $id) {
    // страница сохранённого фильтра раздела: у неё свой текст, секций раздела на ней нет
    $db->createCommand()->update('{{%cms_tree}}', ['view_file' => 'site-sections'], ['id' => $id])->execute();
    $db->createCommand()->insert('{{%cms_saved_filter}}', ['cms_site_id' => 6, 'cms_tree_id' => $id, 'code' => 'sxs-filter', 'short_name' => 'Фильтр', 'seo_h1' => 'Фильтр', 'description_full' => '<p>Текст фильтра</p>'])->execute();
    $filter = (int) $db->lastInsertID;
    exec('rm -rf /app/new/frontend/runtime/cache');
    $path = (string) preg_replace('~^https?://[^/]+~', '', skeeks\cms\models\CmsSavedFilter::findOne($filter)->url);
    [$status, $html] = http($path);
    $db->createCommand()->delete('{{%cms_saved_filter}}', ['id' => $filter])->execute();
    same([200, true, false], [$status, str_contains($html, 'Текст фильтра'), str_contains($html, 'data-part="solo"')], $path);
});
test('srest.bench', function () use ($rest, $id, $db) {
    // страница из 50 секций против той же страницы одним текстом
    $db->createCommand()->delete('{{%cms_site_section}}', ['cms_tree_id' => $id])->execute();
    $piece = fn (int $i) => "<section class=\"s$i\"><h2>Секция $i</h2>".str_repeat('<div class="card"><p>Текст <b>карточки</b>, <a href="/x">ссылка</a></p></div>', 40).'</section>';
    $db->createCommand()->update('{{%cms_tree}}', ['view_file' => 'html-content', 'description_full' => implode("\n", array_map($piece, range(1, 50)))], ['id' => $id])->execute();
    exec('rm -rf /app/new/frontend/runtime/cache');
    $measure = function () {
        $times = [];
        for ($i = 0; $i < 25; $i++) {
            $curl = curl_init('http://127.0.0.1:8094/sxs-page');
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/140']);
            $html = curl_exec($curl);
            $i > 7 and $times[] = curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000;
        }
        sort($times);

        return [$times[intdiv(count($times), 2)], strlen($html)];
    };
    [$text, $size] = $measure();
    $set = $rest('cms_change_set_save', ['name' => 'Замер '.bin2hex(random_bytes(3))])['change_set']['id'];
    $shown = $rest('cms_section_split', ['tree_id' => $id, 'by' => 'tags']);
    same([50, []], [count($shown['sections']), $shown['problems']]);
    $time = microtime(true);
    $rest('cms_section_split', ['tree_id' => $id, 'by' => 'tags', 'confirm' => true, 'split_state' => $shown['split_state'], 'change_set_id' => $set]);
    $split = microtime(true) - $time;
    $time = microtime(true);
    $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $rest('cms_change_set_list', ['status' => 'open'])['items'][0]['change_set_state']]);
    $publish = microtime(true) - $time;
    [$sections, $size2] = $measure();
    printf("  | страница %d КБ: одним текстом %.1f мс, из 50 секций %.1f мс; деление в набор %.2f с, публикация %.2f с\n", $size / 1024, $text, $sections, $split, $publish);
    ok($size2 > $size && $sections - $text < 40, "добавлено ".($sections - $text)." мс");
    // сколько стоит HTML на пределе страницы
    $tree = CmsTree::findOne($id);
    foreach ([[50, 10], [50, 40], [80, 25]] as [$many, $kb]) {
        $db->createCommand()->delete('{{%cms_site_section}}', ['cms_tree_id' => $id])->execute();
        $store = Fixture::page()->sections($tree->cms_site_id);
        $html = '<section>'.str_repeat('<div class="card"><p>Текст <b>карточки</b>, <a href="/x">ссылка</a></p></div>', (int) ($kb * 1024 / 90)).'</section>';
        $db->transaction(function () use ($store, $tree, $many, $html) {
            for ($i = 0; $i < $many; $i++) {
                $section = $store->claim((int) $tree->id, "b-$i");
                [$content, $facts] = $store->content("b-$i", ['name' => 'x', 'html' => $html]);
                $section->updateAttributes(['current_version_id' => $store->insert($section, $content, $facts)->id]);
            }
        });
        $list = [];
        for ($i = 0; $i < 7; $i++) {
            $page = Fixture::page();
            $time = hrtime(true);
            $page->sectionsPage($tree);
            $list[] = (hrtime(true) - $time) / 1e6;
        }
        sort($list);
        printf("  | %d секций по %d КБ, всего %d КБ: показ %.1f мс\n", $many, $kb, $many * strlen($html) / 1024, $list[3]);
    }
});
$db->createCommand()->delete('{{%cms_tree}}', ['id' => $id])->execute();
exec('rm -rf /app/new/frontend/runtime/cache /app/off/frontend/runtime/cache');
finish();
