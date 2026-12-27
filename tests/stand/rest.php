<?php
/**
 * Настоящий путь через HTTP: запросы к /cms/rest-api с ключом OAuth, страницы сайта и ссылки предпросмотра — как у помощника и посетителя.
 * Процессы сервера разные, кеш общий файловый. Сайт стенда №6.
 */
require __DIR__.'/boot.php';
require __DIR__.'/key.php';
use skeeks\cms\models\{CmsSite, CmsTree};
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\preview\PreviewLink;

$db = Yii::$app->db;
$site = CmsSite::findOne(6);
Fixture::$site = $site;
Fixture::enter($site);
$user = person('Анна');
$db->createCommand()->insert('{{%cms_oauth_client}}', ['client_id' => 'stand-'.bin2hex(random_bytes(4)), 'secret_hash' => 'x', 'name' => 'Помощник', 'is_active' => 1])->execute();
$token = bin2hex(random_bytes(24));
$db->createCommand()->insert('{{%cms_oauth_access_token}}', ['client_id' => $db->lastInsertID, 'cms_user_id' => $user->id, 'token_hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token), 'scopes' => json_encode(SCOPES), 'expires_at' => time() + 3600])->execute();

/** @return array{0: int, 1: string, 2: string} код, тело, заголовки */
function http(string $path, array $options = []): array
{
    $curl = curl_init('http://127.0.0.1:8094'.$path);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 30]);
    $answer = (string) curl_exec($curl);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($answer, $size), substr($answer, 0, $size)];
}
$rest = function (string $tool, array $arguments = [], int $status = 200) use ($token): array {
    [$code, $body] = http("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Host: stand.test', 'Content-Type: application/json', "Authorization: Bearer $token"]]);
    same($status, $code, "$tool: $body");
    $answer = json_decode($body, true, 64, JSON_THROW_ON_ERROR);

    return $status === 200 ? $answer['data'] : $answer;
};
/** Путь страницы из ссылки предпросмотра: адрес у сайта стенда другой. */
$local = fn (string $url) => (string) preg_replace('~^https?://[^/]+~', '', $url) ?: '/';
$hook = function (?string $code): void {
    $code === null ? @unlink(ROOT_DIR.'/hook.php') : file_put_contents(ROOT_DIR.'/hook.php', "<?php\nreturn function (\$app) {\n$code\n};\n");
};
$main = fn (string $html) => preg_match('~<main id="t">(.*?)</main>~s', $html, $m) ? trim($m[1]) : 'нет блока main';

// Своя страница и запись под этой проверкой.
$root = $site->rootCmsTree;
$db->createCommand()->delete('{{%cms_tree}}', ['code' => ['sxr-page', 'sxr-other'], 'cms_site_id' => 6])->execute();
$pages = [];
$type = (int) $db->createCommand('SELECT tree_type_id FROM {{%cms_tree}} WHERE cms_site_id=6 AND level=1 AND tree_type_id IS NOT NULL ORDER BY id LIMIT 1')->queryScalar();
foreach (['page', 'other'] as $name) {
    $db->createCommand()->insert('{{%cms_tree}}', ['cms_site_id' => 6, 'pid' => $root->id, 'pids' => (string) $root->id, 'level' => 1, 'code' => "sxr-$name", 'dir' => "sxr-$name", 'name' => "Проверка $name", 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => 'html-content',
        'tree_type_id' => $type, 'description_full' => '<main id="t"><h1>Прежний заголовок</h1><p>Цена: 100</p></main>', 'description_short' => 'Кратко'])->execute();
    $pages[$name] = (int) $db->lastInsertID;
}
$content = skeeks\cms\models\CmsContent::findOne((int) $db->createCommand("SELECT content_id FROM {{%cms_content_element}} WHERE cms_site_id=6 AND active='Y' GROUP BY content_id ORDER BY COUNT(*) DESC LIMIT 1")->queryScalar());
$db->createCommand('UPDATE {{%cms_theme}} SET created_by=NULL, updated_by=NULL')->execute(); // сотрудников на стенде нет, а ссылки на них остались
$theme = (int) $db->createCommand('SELECT id FROM {{%cms_theme}} WHERE cms_site_id=6 AND is_active=1')->queryScalar();
$db->createCommand('UPDATE {{%cms_site_view}} SET current_version_id=NULL WHERE cms_site_id=6 AND code IN ("sxr-btn","sxr-card")')->execute();
$db->createCommand()->delete('{{%cms_site_view}}', ['cms_site_id' => 6, 'code' => ['sxr-btn', 'sxr-card']])->execute();
exec('rm -rf /app/new/frontend/runtime/cache /app/new/frontend/web/uploads/site-blocks');
$hook(null);
$set = 0;
$links = [];

test('rest.scenario', function () use ($rest, $pages, $content, $theme, $local, $main, &$set, &$links, $user) {
    // фрагмент, шаблон и набор
    $set = $rest('cms_change_set_save', ['name' => 'Сценарий '.bin2hex(random_bytes(3))])['change_set']['id'];
    $rest('cms_view_draft_save', ['code' => 'sxr-btn', 'purpose' => 'fragment', 'parts' => ['item' => '<i class="sxr-btn">{{ text }}</i>', 'css' => '.sxr-btn{color:#123}'], 'params' => ['text' => 'string'], 'change_set_id' => $set]);
    $made = $rest('cms_view_draft_save', ['code' => 'sxr-card', 'source' => 'content', 'with' => ['content' => $content->code], 'parts' => ['item' => '{% render "sxr-btn", text: item.name %}', 'wrapper' => '<div class="sxr">{{ items }}</div>'], 'change_set_id' => $set]);
    same([true, 'draft'], [$made['valid'], $made['state']], 'шаблон видит фрагмент набора');
    // кусок текста страницы, блок и CSS темы — в наборе
    $read = $rest('cms_tree_get', ['id' => $pages['page']]);
    $patched = $rest('cms_html_patch', ['object' => 'cms_tree', 'id' => $pages['page'], 'field' => 'description_full', 'revision' => $read['revisions']['description_full']['revision'], 'change_set_id' => $set,
        'edits' => [['old' => 'Прежний заголовок', 'new' => 'ЧЕРНОВИК заголовка'], ['old' => '<p>Цена: 100</p>', 'new' => "<p>Цена: 120</p><sx-block type=\"content\" content=\"{$content->code}\" view=\"sxr-card\" limit=\"2\"></sx-block>"]]]);
    same('draft', $patched['state']);
    $rest('cms_theme_update', ['id' => $theme, 'config' => ['css_code' => '.sxr-draft-css{color:red}'], 'change_set_id' => $set]);
    same([true, [], []], array_values(array_intersect_key($rest('cms_change_set_validate', ['change_set_id' => $set]), ['valid' => 1, 'errors' => 1, 'warnings' => 1])));
    same(4, count($rest('cms_change_set_diff', ['change_set_id' => $set])['items']));

    // сайт прежний, предпросмотр — новый
    $before = http('/sxr-page');
    same([200, '<h1>Прежний заголовок</h1><p>Цена: 100</p>'], [$before[0], $main($before[1])]);
    $links = $rest('cms_change_set_preview', ['change_set_id' => $set])['links'];
    [$status, $html, $headers] = http($local($links[0]['url']));
    same(200, $status, $html);
    ok(str_contains($main($html), 'ЧЕРНОВИК заголовка') && substr_count($html, 'class="sxr-btn">') === 2, 'черновик и блок: '.$main($html));
    ok(str_contains($html, '.sxr-draft-css{color:red}') && str_contains($html, '.sxr-btn{color:#123}'), 'CSS темы и фрагмента — в самой странице');
    foreach (['cache-control: private, no-store', 'x-robots-tag: noindex', 'referrer-policy: no-referrer'] as $header) {
        ok(stripos($headers, $header) !== false, "$header: $headers");
    }
    ok(stripos($headers, 'set-cookie') === false && !str_contains($html, PreviewLink::PARAM), 'ни кук, ни токена в ссылках страницы');
    same($main($before[1]), $main(http('/sxr-page')[1]), 'обычная страница прежняя');

    // публикация
    $state = $rest('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
    same('published', $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state])['state']);
    $after = http('/sxr-page')[1];
    ok(str_contains($main($after), 'Цена: 120') && substr_count($after, 'class="sxr-btn">') === 2 && str_contains($after, '.sxr-draft-css') && preg_match('~/uploads/site-blocks/sxr-btn-\d+-[0-9a-f]{16}\.css~', $after), 'всё на сайте сразу');
    same('обычная', str_contains(http($local($links[0]['url']))[2], 'noindex, nofollow, noarchive') ? 'предпросмотр' : 'обычная', 'ссылка опубликованного набора — обычная страница');

    // чужая правка, возврат с предупреждением, возврат
    $page = CmsTree::findOne($pages['page']);
    $page->description_full = '<main id="t">Рукой сотрудника</main>';
    ok($page->save(true, ['description_full']), 'правка');
    exec('rm -rf /app/new/frontend/runtime/cache'); // у этого процесса свой кеш
    $warned = $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    same([false, true, 1], [$warned['changed'], $warned['requires_confirmation'], count($warned['later_changes'])]);
    same('Рукой сотрудника', $main(http('/sxr-page')[1]));
    same(true, $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true, 'confirm' => true, 'return_state' => $warned['return_state']])['changed']);
    $back = http('/sxr-page')[1];
    same('<h1>Прежний заголовок</h1><p>Цена: 100</p>', $main($back));
    ok(!str_contains($back, 'sxr-draft-css'), 'и CSS темы');
    $history = array_column($rest('cms_revision_list', ['object' => 'cms_tree', 'id' => $pages['page'], 'field' => 'description_full'])['items'], 'kind');
    same(['restore', 'change', 'change', 'initial'], $history);
});
/** Новый набор с черновиком страницы и ссылка на неё. */
$draft = function (string $text, array $more = []) use ($rest, $pages, $local): array {
    $id = $rest('cms_change_set_save', ['name' => 'Просмотр '.bin2hex(random_bytes(3))])['change_set']['id'];
    $rest('cms_tree_update', ['id' => $pages['page'], 'description_full' => "<main id=\"t\">$text</main>", 'change_set_id' => $id]);

    return [$id, $local($rest('cms_change_set_preview', ['change_set_id' => $id] + $more)['links'][0]['url'])];
};
test('rest.refusal', function () use ($rest, $pages) {
    $answer = $rest('cms_tree_type_list', ['change_set_id' => 1], 422);
    ok(str_contains($answer['error'], 'не работает с набором изменений'), $answer['error']);
    same(403, http('/cms/rest-api/tools/cms_view_list', [CURLOPT_POSTFIELDS => '{}'])[0] === 401 ? 403 : 0, 'без ключа не открывается');
});
test('rest.link', function () use ($draft, $local, $main, $rest, $pages) {
    // подделка, чужая страница, чужой набор, срок, чужой сайт, другой метод — обычная страница без единой ошибки
    [$id, $url] = $draft('СЕКРЕТ');
    same('СЕКРЕТ', $main(http($url)[1]));
    $plain = $main(http('/sxr-page')[1]);
    preg_match('~=(\d+)\.(\d+)\.(\d+)\.(.+)$~', $url, $m);
    [, $set, $until, $at, $sign] = $m;
    [$other] = $draft('ДРУГОЙ');
    $flip = substr($sign, 0, 10).($sign[10] === 'A' ? 'B' : 'A').substr($sign, 11);
    $model = CmsSiteChangeSet::findOne($id);
    $foreign = clone $model;
    $foreign->cms_site_id = 1;
    $cases = ['подпись' => "$set.$until.$at.$flip", 'набор' => "$other.$until.$at.$sign", 'срок' => "$set.".($until + 60).".$at.$sign", 'момент' => "$set.$until.".time().".$sign", 'пусто' => '', 'мусор' => str_repeat('x', 5000), 'без подписи' => "$set.$until.$at.", 'нули' => '0.0.0.'.$sign,
        'просрочена' => explode('=', PreviewLink::sign($model, '/sxr-page', null, time() - 1801))[1], 'из будущего' => explode('=', PreviewLink::sign($model, '/sxr-page', null, time() + 60))[1], 'другой сайт' => explode('=', PreviewLink::sign($foreign, '/sxr-page'))[1]];
    foreach ($cases as $name => $value) {
        [$status, $html, $headers] = http('/sxr-page?'.PreviewLink::PARAM.'='.rawurlencode($value));
        ok($status === 200 || $status === 301, "$name: $status");
        ok($status === 301 || $main($html) === $plain, "$name: ".$main($html));
        ok(!str_contains($html, 'СЕКРЕТ') && !str_contains($html, 'ДРУГОЙ') && !str_contains($headers, 'noarchive'), $name);
    }
    ok(in_array(http('/sxr-page?'.PreviewLink::PARAM.'[]='.$sign)[0], [200, 301], true), 'массив вместо строки');
    $moved = http(str_replace('sxr-page', 'sxr-other', $url));
    ok(!str_contains($moved[1], 'СЕКРЕТ') && !str_contains($moved[2], 'noarchive'), 'подпись другой страницы');
    $post = http($url, [CURLOPT_POSTFIELDS => 'a=1']);
    ok(!str_contains($post[1], 'СЕКРЕТ') && !str_contains($post[2], 'noarchive'), 'POST не показывает черновик');
    $options = http($url, [CURLOPT_CUSTOMREQUEST => 'OPTIONS']);
    ok(!str_contains($options[1], 'СЕКРЕТ') && !str_contains($options[2], 'noarchive'), 'и любой другой метод');
    $rest('cms_change_set_save', ['change_set_id' => $id, 'change_set_state' => 2, 'close' => true]);
    ok(!str_contains(http($url)[1], 'СЕКРЕТ'), 'закрытый набор');
});
test('rest.isolation', function () use ($draft, $hook, $main, $db, $pages, $content) {
    // чужие обработчики сохраняют запись при показе, пишут мимо моделей, меняют схему, сохраняют после ответа — черновик остаётся черновиком
    $hook(<<<'PHP'
        $app->seo->countersContent = '<script>СЧЁТЧИК</script>';
        $app->seo->header_content = '<link rel="x-test" href="/x"><script>СЧЁТЧИК2</script>';
        if (!str_contains($_SERVER['REQUEST_URI'], 'sx-preview')) { return; }
        $app->view->on(yii\web\View::EVENT_END_BODY, function () use ($app) {
            $log = [];
            $page = $app->controller->model;
            $page->name = 'СОХРАНЕНО ОБРАБОТЧИКОМ';
            $log['save'] = $page->save(false);
            foreach (['CREATE TABLE sxr_leak (id int)', 'TRUNCATE {{%cms_saved_filter}}', 'COMMIT', 'START TRANSACTION', 'ALTER TABLE {{%cms_tree}} ADD sxr int'] as $sql) {
                try { $app->db->createCommand($sql)->execute(); $log[$sql] = 'выполнено'; } catch (Throwable $e) { $log[$sql] = 'отказ'; }
            }
            $log['nested'] = $app->db->transaction(function () use ($page) { return $page->save(false); });
            try { $app->db->getTransaction()->commit(); $log['commit'] = 'выполнено'; } catch (Throwable $e) { $log['commit'] = 'отказ'; }
            $app->session->set('sxr', 1);
            $app->cache->set('sxr-leak', $page->description_full, 600);
            $app->response->cookies->add(new yii\web\Cookie(['name' => 'sxr', 'value' => '1']));
            $log['guest'] = $app->user->isGuest;
            $log['clean'] = !str_contains($app->request->url.serialize($app->request->queryParams).serialize($_GET).$_SERVER['QUERY_STRING'], 'sx-preview');
            register_shutdown_function(function () use ($page, $log, $app) {
                try { $log['shutdown'] = $page->save(false); } catch (Throwable $e) { $log['shutdown'] = $e->getMessage(); }
                try { $app->db->close(); $app->db->open(); $log['reopen'] = 'открыто'; } catch (Throwable $e) { $log['reopen'] = 'отказ'; }
                file_put_contents('/tmp/hook.json', json_encode($log, JSON_UNESCAPED_UNICODE));
            });
        });
        PHP);
    try {
        @unlink('/tmp/hook.json');
        $before = $db->createCommand('SELECT * FROM {{%cms_tree}} WHERE id=:id', [':id' => $pages['page']])->queryOne();
        $counter = http('/sxr-page');
        ok(str_contains($counter[1], 'СЧЁТЧИК'), 'на обычной странице счётчик есть');
        [, $url] = $draft('УТЕЧКА');
        [$status, $html, $headers] = http($url, [CURLOPT_COOKIE => 'PHPSESSID=abcdef1234567890abcdef1234; sxr=5']);
        same([200, 'УТЕЧКА'], [$status, $main($html)]);
        ok(!str_contains($html, 'СЧЁТЧИК') && str_contains($html, 'x-test'), 'счётчиков нет, остальное в head осталось');
        ok(stripos($headers, 'set-cookie') === false, $headers);
        for ($i = 0; $i < 100 && !is_file('/tmp/hook.json'); $i++) {
            usleep(20000);
        }
        $log = json_decode(file_get_contents('/tmp/hook.json'), true);
        same(['save' => true, 'nested' => true, 'commit' => 'отказ', 'guest' => true, 'clean' => true, 'shutdown' => true, 'reopen' => 'отказ'], array_intersect_key($log, ['save' => 1, 'nested' => 1, 'commit' => 1, 'guest' => 1, 'clean' => 1, 'shutdown' => 1, 'reopen' => 1]), json_encode($log, JSON_UNESCAPED_UNICODE));
        same(['отказ'], array_values(array_unique(array_intersect_key($log, array_flip(preg_grep('~ |COMMIT~', array_keys($log)))))), json_encode($log, JSON_UNESCAPED_UNICODE));
        same($before, $db->createCommand('SELECT * FROM {{%cms_tree}} WHERE id=:id', [':id' => $pages['page']])->queryOne(), 'строка раздела не изменилась ни в одном поле');
        same('', trim((string) shell_exec('grep -rlE "УТЕЧКА|СОХРАНЕНО" /app/new/frontend/runtime/cache /app/new/frontend/web/uploads /app/new/frontend/web/assets 2>/dev/null')), 'черновика нет ни в кеше, ни в файлах');
    } finally {
        $hook(null);
    }
});
test('rest.views', function () use ($db, $rest, $local) {
    // просмотр записи не считается просмотром
    foreach ([1, 3, 4, 6] as $kind) { // у остальных вид страницы из темы проекта, на стенде её нет
        $row = $db->createCommand("SELECT id, code FROM {{%cms_content_element}} WHERE cms_site_id=6 AND active='Y' AND content_id=:c ORDER BY id LIMIT 1", [':c' => $kind])->queryOne();
        if ($row && http("/{$row['code']}-{$row['id']}")[0] === 200) {
            break;
        }
    }
    $id = (int) $row['id'];
    $db->createCommand()->update('{{%cms_content}}', ['is_count_views' => 1], ['id' => $kind])->execute();
    exec('rm -rf /app/new/frontend/runtime/cache');
    $set = $rest('cms_change_set_save', ['name' => 'Запись '.bin2hex(random_bytes(3))])['change_set']['id'];
    $rest('cms_content_element_update', ['id' => $id, 'description_full' => 'ЧЕРНОВИК ЗАПИСИ', 'change_set_id' => $set]);
    $count = fn () => (int) $db->createCommand('SELECT show_counter FROM {{%cms_content_element}} WHERE id=:id', [':id' => $id])->queryScalar();
    $before = $count();
    $url = $local($rest('cms_change_set_preview', ['change_set_id' => $set])['links'][0]['url']);
    [$status, $html] = http($url);
    same([200, true, $before], [$status, str_contains($html, 'ЧЕРНОВИК ЗАПИСИ'), $count()]);
    http(explode('?', $url)[0]);
    same($before + 1, $count(), 'а обычный просмотр считается');
});
test('rest.cache', function () use ($draft, $main) {
    // до, во время и после предпросмотра — в разных процессах сервера
    $many = function (string $path) use ($main): array {
        $seen = [];
        for ($i = 0; $i < 8; $i++) {
            $seen[$main(http($path)[1])] = true;
        }

        return array_keys($seen);
    };
    $plain = $many('/sxr-page');
    same(1, count($plain));
    [, $a] = $draft('ЧЕРНОВИК-А');
    [, $b] = $draft('ЧЕРНОВИК-Б');
    same([['ЧЕРНОВИК-А'], ['ЧЕРНОВИК-Б'], $plain, ['ЧЕРНОВИК-А'], $plain], [$many($a), $many($b), $many('/sxr-page'), $many($a), $many('/sxr-page')]);
});
test('rest.date', function () use ($draft, $main) {
    $text = 'x<sx-block type="contacts" view="нет" from="2040-01-01" until="2040-02-01">СРОК</sx-block>';
    same(['x', 'xСРОК', 'x'], [$main(http($draft($text)[1])[1]), $main(http($draft($text, ['at' => '2040-01-15 10:00'])[1])[1]), $main(http($draft($text, ['at' => '2040-02-01'])[1])[1])]);
});
test('rest.busy', function () use ($draft, $db, $pages, $main) {
    // раздел сейчас сохраняют: предпросмотр не ждёт вечно и не показывает половину
    [, $url] = $draft('ЗАНЯТО');
    $transaction = $db->beginTransaction();
    $db->createCommand('SELECT id FROM {{%cms_tree}} WHERE id=:id FOR UPDATE', [':id' => $pages['page']])->queryScalar();
    $time = microtime(true);
    [$status, $html, $headers] = http($url);
    $transaction->rollBack();
    same([503, false], [$status, str_contains($html, 'ЗАНЯТО')]);
    ok(microtime(true) - $time < 6 && stripos($headers, 'retry-after') !== false && stripos($headers, 'no-store') !== false, $headers);
    same('ЗАНЯТО', $main(http($url)[1]), 'потом открывается');
});
test('rest.queries', function () {
    // обычной странице пакет и новое ядро запросов не добавили
    $counts = [];
    foreach (['new' => 8094, 'off' => 8095, 'base' => 8096] as $copy => $port) {
        file_put_contents("/app/$copy/hook.php", '<?php return function ($app) { $app->on(yii\\base\\Application::EVENT_AFTER_REQUEST, function () use ($app) { file_put_contents("/tmp/queries", $app->db->createCommand("SHOW SESSION STATUS LIKE \'Questions\'")->queryOne()["Value"]); }); };');
        try {
            exec("rm -rf /app/$copy/frontend/runtime/cache");
            foreach ([1, 2, 3, 4, 5, 6] as $_) { // у процессов сервера общий только файловый кеш
                http('/sxr-page', [CURLOPT_PORT => $port]);
                $counts[$copy][] = (int) file_get_contents('/tmp/queries');
            }
            $counts[$copy] = min($counts[$copy]);
        } finally {
            unlink("/app/$copy/hook.php");
        }
    }
    echo '  | запросов на обычной странице: '.json_encode($counts)."\n";
    ok($counts['new'] > 0 && $counts['new'] === $counts['base'] && $counts['off'] === $counts['base'], json_encode($counts));
});
$db->createCommand()->delete('{{%cms_tree}}', ['id' => array_values($pages)])->execute();
exec('rm -rf /app/new/frontend/runtime/cache');
finish();
