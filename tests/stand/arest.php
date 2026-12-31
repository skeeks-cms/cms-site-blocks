<?php
/** Админка и поиск настоящим путём: вкладка раздела, окна, запись с защитой от подделки запроса, подсказки и результаты поиска. Сайт стенда №6. */
require __DIR__.'/http.php';
use skeeks\siteblocks\section\{PageState, SectionStore};

$root = $site->rootCmsTree;
$type = (int) $db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar();
$db->createCommand()->delete('{{%cms_tree}}', ['code' => 'sxa-page', 'cms_site_id' => 6])->execute();
$db->createCommand()->insert('{{%cms_tree}}', ['cms_site_id' => 6, 'pid' => $root->id, 'level' => 1, 'code' => 'sxa-page', 'dir' => 'sxa-page', 'name' => 'Страница для админки', 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => PageState::VIEW, 'tree_type_id' => $type, 'description_full' => '<p>Старыйтекст</p>'])->execute();
$id = (int) $db->lastInsertID;
$db->createCommand()->update('{{%cms_tree}}', ['pids' => "{$root->id}/$id"], ['id' => $id])->execute();
for ($i = 1; $i <= 50; $i++) {
    call('cms_section_save', ['tree_id' => $id, 'code' => "part-$i", 'name' => "Секция $i", 'html' => "<section><h2>Секция $i</h2><p>Редкоеслово$i</p></section>", 'is_shown' => $i !== 7]);
}
$staff = function (skeeks\cms\models\CmsUser $user) use ($db): skeeks\cms\models\CmsUser {
    $db->createCommand()->update('{{%cms_user}}', ['password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'last_activity_at' => time(), 'last_admin_activity_at' => time()], ['id' => $user->id])->execute();
    $db->createCommand()->insert('{{%cms_user_email}}', ['cms_site_id' => 6, 'cms_user_id' => $user->id, 'value' => "stand{$user->id}@example.test", 'sort' => 1])->execute();

    return $user;
};
$anna = $staff(person('Анна'));
$boris = $staff(editor('Борис'));
enter($anna);
$own = is_file(ROOT_DIR.'/file-session');
touch(ROOT_DIR.'/file-session');
$hook('$menu = static function () { $m = skeeks\cms\backend\BackendComponent::getCurrent()?->menu; $m and $m->data = array_filter((array) $m->data, "is_string", ARRAY_FILTER_USE_KEY); };
    $app->on(yii\base\Application::EVENT_BEFORE_ACTION, $menu);
    isset($_SERVER["HTTP_X_STAND_LOGIN"]) and $app->user->login(skeeks\cms\models\CmsUser::findOne((int) $_SERVER["HTTP_X_STAND_LOGIN"]));');
exec('rm -rf /app/new/frontend/runtime/cache /app/off/frontend/runtime/cache /app/base/frontend/runtime/cache');
$jars = [];
$open = function (?skeeks\cms\models\CmsUser $user, string $path, ?array $post = null) use (&$jars): array {
    $jar = $jars[$user?->id ?? 0] ??= tempnam('/tmp', 'jar');

    return http($path, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HTTPHEADER => ['Host: stand.test', ...($user && !filesize($jar) ? ["X-Stand-Login: {$user->id}"] : []), ...($post === null ? [] : ['X-Requested-With: XMLHttpRequest'])]]
        + ($post === null ? [] : [CURLOPT_POSTFIELDS => http_build_query($post)]));
};
$token = fn (string $html) => preg_match('~csrf-token" content="([^"]+)~', $html, $m) ? html_entity_decode($m[1]) : '';
$window = fn (string $action, array $params) => "/~sxx/cmsSiteBlocks/admin-section/$action?".http_build_query(['tree' => $id] + $params);
$tab = "/~sxx/cms/admin-tree/sections?pk=$id";
$section = (int) $db->createCommand('SELECT id FROM {{%cms_site_section}} WHERE cms_tree_id=:t AND code="part-1"', [':t' => $id])->queryScalar();
$rev = fn () => SectionStore::revision(Fixture::page()->sections()->byCode($id, 'part-1')->currentVersion);

try {
    test('arest.tab', function () use ($open, $tab, $anna, $boris, $id) {
        [$status, $html] = $open($anna, $tab);
        same([200, 50, 1], [$status, substr_count($html, 'data-sections-post="') / 2, substr_count($html, 'data-code="part-50"')], 'список из 50 секций: '.mb_substr(strip_tags($html), 0, 300));
        $time = [];
        for ($i = 0; $i < 5; $i++) {
            $start = hrtime(true);
            $open($anna, $tab);
            $time[] = (hrtime(true) - $start) / 1e6;
        }
        $plain = [];
        for ($i = 0; $i < 5; $i++) {
            $start = hrtime(true);
            $open($anna, "/~sxx/cms/admin-tree/update?pk=$id");
            $plain[] = (hrtime(true) - $start) / 1e6;
        }
        printf("  | вкладка с 50 секциями %.0f мс, «Редактировать» того же раздела %.0f мс\n", min($time), min($plain));
        ok(min($time) < 3000, 'медленно');
        same(200, $open($boris, $tab)[0], 'редактор разделов');
        ok(in_array($open(null, $tab)[0], [302, 401, 403], true), 'гость');
    });

    test('arest.write', function () use ($open, $window, $token, $anna, $section, $rev) {
        $get = $window('edit', ['id' => $section]);
        [$status, $html] = $open($anna, $get);
        same([200, true], [$status, str_contains($html, 'Редкоеслово1')]);
        $fields = ['name' => 'Имя', 'question' => '', 'is_shown' => '1', 'from' => '', 'until' => '', 'html' => '<p>Правка из админки</p>', 'css' => '', 'js' => '', 'revision' => $before = $rev()];
        [$status] = $open($anna, $window('save', ['id' => $section]), $fields);
        same([400, $before], [$status, $rev()], 'без ключа формы');
        [$status, $body] = $open($anna, $window('save', ['id' => $section]), $fields + ['_csrf' => $token($html)]);
        same([200, true], [$status, json_decode($body, true)['success'] ?? $body]);
        ok(str_contains(http('/sxa-page')[1], 'Правка из админки'), 'на сайте сразу');
        same(405, $open($anna, $window('toggle', ['id' => $section]))[0], 'по ссылке');
        foreach (['history', 'edit'] as $action) {
            same(200, $open($anna, $window($action, ['id' => $section]))[0], $action);
        }
        same([200, 404], [$open($anna, $window('orders', []))[0], $open($anna, $window('edit', ['id' => 999999999]))[0]]);
    });

    test('arest.search', function () {
        [$status, $body] = http('/cmsSearch/suggest?q='.rawurlencode('редкоеслово50'));
        $groups = array_column(json_decode($body, true)['groups'] ?? [], null, 'id');
        same([200, ['Страница для админки']], [$status, array_column($groups['pages']['items'] ?? [], 'name')], $body);
        same([], json_decode(http('/cmsSearch/suggest?q='.rawurlencode('редкоеслово7'))[1], true)['groups'], 'скрытая секция');
        same([200, 1], [($page = http('/cmsSearch/suggest/page?group=pages&q='.rawurlencode('редкоеслово50')))[0], count(json_decode($page[1], true)['items'])]);
        [$status, $html] = http('/~search?q='.rawurlencode('редкоеслово50'));
        same([200, 1, true], [$status, substr_count($html, 'data-group="pages"'), str_contains($html, '/sxa-page"')], 'результаты сайта без магазина');
        $none = http('/~search?q='.rawurlencode('редкоеслово7'))[1];
        ok(!str_contains($none, 'sx-search-results__group') && !str_contains($none, 'search-results.css'), 'нечего показать — ничего не добавлено');
        same(1, substr_count(http('/~search?q='.rawurlencode('редкоеслово50').'&page=2')[1], 'data-group="pages"') + 1, 'на второй странице записей группы нет');
    });

    test('arest.content.note', function () use ($open, $anna, $db) {
        // строка рядом с полем шаблона: чей шаблон выводит страницы записей
        $view = fn (string $code) => $db->createCommand('SELECT id FROM cms_site_view WHERE cms_site_id=6 AND code=:c', [':c' => $code])->queryScalar();
        $db->createCommand("DELETE FROM cms_site_view_place WHERE cms_site_id=6 AND place LIKE 'page.content.%'")->execute();
        $db->createCommand("DELETE FROM cms_site_view WHERE cms_site_id=6 AND code='sxa-post'")->execute();
        $note = function () use ($open, $anna): ?string {
            [$status, $html] = $open($anna, '/~sxx/cms/admin-cms-content/update?pk=1');
            // Упавшая форма — тоже «строки нет»: сначала убедиться, что это она.
            ok($status === 200 && str_contains($html, 'CmsContent[view_file]'), "форма вида содержимого не открылась: $status, ".strlen($html).' байт, '.mb_substr(trim(preg_replace('~\s+~', ' ', strip_tags($html))), -200));

            return preg_match('~<p class="sx-content-page-note">(.*?)</p>~s', $html, $m) ? $m[1] : null;
        };
        same(null, $note(), 'без места строки нет');
        call('cms_view_draft_save', ['code' => 'sxa-post', 'name' => 'Страница <b>статьи</b>', 'purpose' => 'page', 'parts' => ['item' => '<h1>{{ item.name }}</h1>']]);
        call('cms_view_publish', ['code' => 'sxa-post', 'version' => 1, 'current_version' => 0]);
        call('cms_view_place_set', ['content' => 'news', 'view' => 'sxa-post']);
        same('Страницу записей выводит шаблон сайта «Страница &lt;b&gt;статьи&lt;/b&gt;».', $note());
        $db->createCommand()->update('cms_site_view', ['current_version_id' => null], ['id' => $view('sxa-post')])->execute();
        ok(str_contains((string) $note(), 'не работает'), (string) $note());
        $db->createCommand("DELETE FROM cms_site_view_place WHERE cms_site_id=6 AND place LIKE 'page.content.%'")->execute();
        $db->createCommand()->delete('cms_site_view', ['cms_site_id' => 6, 'code' => 'sxa-post'])->execute();
    });

    test('arest.off', function () {
        // сайт без пакета блоков: новый cms-search отдаёт то же, что прежний
        $clean = fn (string $html) => preg_replace(['~csrf-token" content="[^"]+~', '~name="_csrf[^>]+~', '~\?v=\d+~', '~/assets/[0-9a-f]+/~', '~[0-9.]+ ?(ms|мс|сек)~', '~\b(w|i|sx-[a-z-]*)\d+\b~'], '', withoutBoxes($html));
        $ask = function (int $port, string $path) use ($clean): string {
            $curl = curl_init("http://127.0.0.1:$port$path");
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/140', CURLOPT_TIMEOUT => 30]);

            return $clean((string) curl_exec($curl));
        };
        foreach (['/~search?q='.rawurlencode('сайт'), '/~search?q=', '/cmsSearch/suggest?q='.rawurlencode('сайт')] as $path) {
            $base = $ask(8096, $path);
            ok(strlen($base) > 50, $path);
            same(md5($base), md5($ask(8095, $path)), $path);
        }
    });
} finally {
    $hook(null);
    $own or @unlink(ROOT_DIR.'/file-session');
    array_map('unlink', $jars);
    $db->createCommand()->delete('{{%cms_tree}}', ['id' => $id])->execute();
    exec('rm -rf /app/new/frontend/runtime/cache');
}
finish();
