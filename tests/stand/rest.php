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
$db->createCommand()->insert('{{%cms_oauth_access_token}}', ['client_id' => $db->lastInsertID, 'cms_user_id' => $user->id, 'token_hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token), 'scopes' => json_encode([...SCOPES, 'cms.view.script']), 'expires_at' => time() + 3600])->execute();

$other = bin2hex(random_bytes(24)); // тот же помощник без права на скрипты
$db->createCommand("INSERT INTO {{%cms_oauth_access_token}} (client_id, cms_user_id, token_hash, scopes, expires_at) SELECT client_id, cms_user_id, :hash, :scopes, expires_at FROM {{%cms_oauth_access_token}} WHERE token_hash=:old", [':hash' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($other), ':scopes' => json_encode(SCOPES), ':old' => skeeks\cms\oauth2\models\CmsOauthAccessToken::hashToken($token)])->execute();

/** @return array{0: int, 1: string, 2: string} код, тело, заголовки */
function http(string $path, array $options = []): array
{
    $curl = curl_init('http://127.0.0.1:8094'.$path);
    curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 30]);
    $answer = (string) curl_exec($curl);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($answer, $size), substr($answer, 0, $size)];
}
$rest = function (string $tool, array $arguments = [], int $status = 200, ?string $key = null) use ($token): array {
    $token = $key ?? $token;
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
    // чужие обработчики пишут при показе всеми способами: страница открывается, база прежняя
    $hook(<<<'PHP'
        $app->seo->countersContent = '<script>СЧЁТЧИК</script>';
        $app->seo->header_content = '<link rel="x-test" href="/x"><script>СЧЁТЧИК2</script>';
        if (!str_contains($_SERVER['REQUEST_URI'], 'sx-preview')) { return; }
        $app->view->on(yii\web\View::EVENT_END_BODY, function () use ($app) {
            $log = [];
            $try = function (string $name, callable $do) use (&$log) { try { $log[$name] = $do(); } catch (Throwable $e) { $log[$name] = 'отказ: '.$e->getMessage(); } };
            $page = $app->controller->model;
            $id = (int) $page->id;
            $log['dirty'] = array_keys($page->getDirtyAttributes());
            $page->name = 'СОХРАНЕНО ОБРАБОТЧИКОМ';
            $log['save'] = $page->save(false);
            $page->description_short = 'СОХРАНЕНО ОБРАБОТЧИКОМ';
            $log['updateAll'] = skeeks\cms\models\CmsTree::updateAll(['name' => 'СОХРАНЕНО', 'description_full' => $page->description_full], ['id' => $id]);
            $log['sql'] = $app->db->createCommand('/* x */ UPDATE {{%cms_tree}} SET name=:n WHERE id=:i', [':n' => 'СОХРАНЕНО', ':i' => $id])->execute();
            $log['ddl'] = $app->db->createCommand('CREATE TABLE sxr_leak (id int)')->execute();
            $log['nested'] = $app->db->transaction(function () use ($page, $app, $id) {
                $page->name = 'СОХРАНЕНО В ТРАНЗАКЦИИ';
                $app->db->createCommand('SELECT id FROM {{%cms_tree}} WHERE id=:i FOR UPDATE', [':i' => $id])->queryScalar();
                return $page->save(false) && (new skeeks\cms\models\CmsContentElement(['name' => 'СОХРАНЕНО новое', 'content_id' => 1, 'cms_site_id' => 6]))->insert(false);
            });
            $app->db->createCommand('START TRANSACTION READ WRITE')->execute();
            $app->db->createCommand('SET SESSION TRANSACTION READ WRITE')->execute();
            $write = "UPDATE cms_tree SET name='СОХРАНЕНО МИМО' WHERE id=$id";
            $try('pdo', fn () => $app->db->pdo->exec($write));
            $try('query', fn () => $app->db->createCommand($write)->queryAll());
            $try('pdo.ddl', fn () => $app->db->pdo->exec('CREATE TABLE sxr_leak (id int)'));
            $second = new yii\db\Connection(['dsn' => $app->db->dsn, 'username' => $app->db->username, 'password' => $app->db->password]);
            $second->open();
            $try('second', fn () => $second->pdo->exec($write));
            $try('cloned', function () use ($app, $write) { $copy = clone $app->db; $copy->open(); return $copy->pdo->exec($write); });
            $app->db->close();
            $app->db->open();
            $try('reopened', fn () => $app->db->pdo->exec($write));
            $try('job', fn () => Yii::createObject(['class' => yii\queue\file\Queue::class, 'path' => '/tmp/sxr-queue'])->push(new yii\queue\closure\Job()));
            $try('mail', fn () => $app->mailer->compose()->setTo('a@b.test')->setSubject('СОХРАНЕНО')->setTextBody('x')->send());
            $app->session->set('sxr', 1);
            $app->cache->set('sxr-leak', $page->description_full, 600);
            $app->response->cookies->add(new yii\web\Cookie(['name' => 'sxr', 'value' => '1']));
            $log['guest'] = $app->user->isGuest;
            $log['clean'] = !str_contains($app->request->url.serialize($app->request->queryParams).serialize($_GET).$_SERVER['QUERY_STRING'], 'sx-preview');
            register_shutdown_function(function () use ($page, $log, $app, $write) {
                try { $page->save(false); $app->db->pdo->exec($write); $log['shutdown'] = 'выполнено'; } catch (Throwable $e) { $log['shutdown'] = 'отказ'; }
                file_put_contents('/tmp/hook.json', json_encode($log, JSON_UNESCAPED_UNICODE));
            });
        });
        PHP);
    try {
        @unlink('/tmp/hook.json');
        $db->createCommand('DROP TABLE IF EXISTS sxr_leak')->execute(); // след намеренной поломки
        exec('rm -rf /tmp/sxr-queue');
        $before = $db->createCommand('SELECT * FROM {{%cms_tree}} WHERE id=:id', [':id' => $pages['page']])->queryOne();
        $counter = http('/sxr-page');
        ok(str_contains($counter[1], 'СЧЁТЧИК'), 'на обычной странице счётчик есть');
        [, $url] = $draft('УТЕЧКА');
        [$status, $html, $headers] = http($url, [CURLOPT_COOKIE => 'PHPSESSID=abcdef1234567890abcdef1234; sxr=5']);
        same([200, 'УТЕЧКА'], [$status, $main($html)], mb_substr(trim(strip_tags($html)), 0, 600));
        ok(!str_contains($html, 'СЧЁТЧИК') && str_contains($html, 'x-test'), 'счётчиков нет, остальное в head осталось');
        ok(stripos($headers, 'set-cookie') === false, $headers);
        for ($i = 0; $i < 100 && !is_file('/tmp/hook.json'); $i++) {
            usleep(20000);
        }
        $log = json_decode(file_get_contents('/tmp/hook.json'), true);
        $refused = array_filter($log, fn ($value) => is_string($value) && str_starts_with($value, 'отказ'));
        same(['pdo', 'query', 'pdo.ddl', 'second', 'cloned', 'reopened', 'shutdown'], array_keys($refused), json_encode($log, JSON_UNESCAPED_UNICODE));
        same(6, count(array_filter($refused, fn ($value) => str_contains($value, 'READ ONLY'))), 'отказывает сама база');
        same([true, true, true, [], null, false], [$log['save'], $log['guest'], $log['clean'], $log['dirty'], $log['job'], $log['mail']], json_encode($log, JSON_UNESCAPED_UNICODE));
        ok(!is_dir('/tmp/sxr-queue') || count(glob('/tmp/sxr-queue/*.data')) === 0, 'задание в очередь не ушло');
        same(0, (int) $db->createCommand("SELECT COUNT(*) FROM {{%cms_content_element}} WHERE name LIKE 'СОХРАНЕНО%'")->queryScalar());
        same(false, $db->createCommand("SHOW TABLES LIKE 'sxr_leak'")->queryScalar());
        same($before, $db->createCommand('SELECT * FROM {{%cms_tree}} WHERE id=:id', [':id' => $pages['page']])->queryOne(), 'строка раздела не изменилась ни в одном поле');
        same('', trim((string) shell_exec('grep -rlE "УТЕЧКА|СОХРАНЕНО" /app/new/frontend/runtime/cache /app/new/frontend/web/uploads /app/new/frontend/web/assets 2>/dev/null')), 'черновика нет ни в кеше, ни в файлах');
    } finally {
        $hook(null);
    }
});
test('rest.employee', function () use ($draft, $hook, $main, $user) {
    // ссылку открывает вошедший сотрудник, и сайт прочитал его сессию и куки ещё до предпросмотра
    // сессия — в файлах PHP: ту, что в базе или кеше, заодно защитили бы их замены
    $hook(<<<'PHP'
        if (isset($_SERVER['HTTP_X_STAND_LOGIN'])) {
            $app->user->login(skeeks\cms\models\CmsUser::findOne((int) $_SERVER['HTTP_X_STAND_LOGIN']), 3600);
            $app->session->set('sxr-own', 'цела');
        }
        $app->session->get('sxr-own');
        $app->user->identity;
        $app->request->cookies->count;
        $log = function () use ($app) {
            file_put_contents('/tmp/employee.json', json_encode(['user' => $app->user->id, 'session' => $app->session->get('sxr-own'), 'kind' => get_class($app->session), 'cookies' => $app->request->cookies->count, 'raw' => count($_COOKIE), 'trace' => $app->session->get('sxr-preview'), 'header' => (string) $app->request->headers->get('Cookie').($_SERVER['HTTP_COOKIE'] ?? '')], JSON_UNESCAPED_UNICODE));
            str_contains($_SERVER['HTTP_X_STAND_TRACE'] ?? '', '1') and $app->session->set('sxr-preview', 'след');
        };
        $app->view->on(yii\web\View::EVENT_END_BODY, $log);
        PHP);
    $jar = tempnam('/tmp', 'jar');
    touch(ROOT_DIR.'/file-session');
    $open = function (string $path, array $headers = []) use ($jar): array {
        @unlink('/tmp/employee.json');
        $answer = http($path, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HTTPHEADER => ['Host: stand.test', ...$headers]]);

        return [...$answer, json_decode((string) @file_get_contents('/tmp/employee.json'), true)];
    };
    try {
        $open('/sxr-page', ["X-Stand-Login: {$user->id}"]);
        $seen = $open('/sxr-page')[3];
        same([(int) $user->id, 'цела'], [(int) $seen['user'], $seen['session']], 'сотрудник вошёл');
        same(yii\web\Session::class, $seen['kind']);
        ok($seen['cookies'] > 0 && $seen['raw'] > 0 && $seen['header'] !== '', 'и куки у него есть');
        [, $url] = $draft('ГОСТЮ');
        [$status, $html, $headers, $inside] = $open($url, ['X-Stand-Trace: 1']);
        same([200, 'ГОСТЮ'], [$status, $main($html)]);
        same(['user' => null, 'session' => null, 'kind' => skeeks\siteblocks\preview\MemorySession::class, 'cookies' => 0, 'raw' => 0, 'trace' => null, 'header' => ''], $inside, 'предпросмотр видит гостя');
        ok(stripos($headers, 'set-cookie') === false, $headers);
        $after = $open('/sxr-page')[3];
        same([(int) $user->id, 'цела', null], [(int) $after['user'], $after['session'], $after['trace']], 'после просмотра он по-прежнему вошёл, сессия цела');
    } finally {
        $hook(null);
        unlink($jar);
        unlink(ROOT_DIR.'/file-session');
    }
});
test('rest.readonly', function () use ($draft, $hook) {
    // база не приняла «только чтение»: черновиков нет ни в каком виде
    foreach (['молча' => <<<'PHP'
        if (!class_exists('DeafPdo', false)) {
            eval('class DeafPdo extends PDO { public function exec(string $sql): int|false { return str_contains($sql, "READ ONLY") ? 0 : parent::exec($sql); } }');
        }
        $app->db->close();
        $app->db->pdoClass = 'DeafPdo';
        PHP, 'открыта транзакция' => '$app->db->beginTransaction();'] as $case => $code) {
        [, $url] = $draft('НЕ ПОКАЗАТЬ');
        $hook("if (!str_contains(\$_SERVER['REQUEST_URI'], 'sx-preview')) { return; }\n$code");
        try {
            [$status, $html, $headers] = http($url);
        } finally {
            $hook(null);
        }
        same([503, false, false], [$status, str_contains($html, 'НЕ ПОКАЗАТЬ'), str_contains($html, '<main')], "$case: $html");
        ok(stripos($headers, 'no-store') !== false, "$case: $headers");
    }
});
test('rest.sandbox', function () use ($draft, $main, $hook) {
    // скрипт из черновика по ссылке не работает от имени сайта: её может открыть вошедший сотрудник, и браузер приложил бы его куки
    $sandbox = fn (string $headers) => preg_match('~^content-security-policy: (sandbox [^\r\n]*)~mi', $headers, $m) ? $m[1] : '';
    [, $url] = $draft('ТЕКСТ<script>window.черновик = 1</script>');
    [$status, $html, $headers] = http($url);
    same([200, true], [$status, str_contains($html, 'window.черновик')]);
    same("sandbox allow-scripts; connect-src 'none'; form-action 'none'; base-uri 'none'; object-src 'none'", $sandbox($headers), $headers);
    same('', $sandbox(http($draft('ТЕКСТ без скрипта')[1])[2]), 'набор без скриптов смотрят как обычную страницу');
    // быстрый сайт: вошедшему скрипты не выдаются, а в просмотре его не узнать — песочница всегда
    $hook('$app->params["siteBlocks"]["scriptOutput"] = \\skeeks\\siteblocks\\js\\PageMark::class;');
    try {
        ok($sandbox(http($draft('без скрипта')[1])[2]) !== '', 'быстрый сайт');
    } finally {
        $hook(null);
    }
    // политику, которую поставил сервер или другой обработчик, песочница не заменяет, и поздний обработчик её не снимает
    $hook("header(\"Content-Security-Policy: img-src 'self'\"); \$app->response->on('afterPrepare', function (\$e) { \$e->sender->headers->add('Content-Security-Policy', \"font-src 'none'\"); \$e->sender->headers->set('X-Late', '1'); });");
    try {
        $headers = http($url)[2];
    } finally {
        $hook(null);
    }
    same(4, preg_match_all('~^content-security-policy:~mi', $headers), $headers);
    ok(str_contains($headers, "img-src 'self'") && str_contains($headers, "font-src 'none'") && $sandbox($headers) !== '', $headers);
    // последнее слово у PHP одно на запрос: кто-то занял его — остаётся обычный заголовок, снял обычный — остаётся последнее
    foreach (['header_register_callback(function () {});', 'header_remove("Content-Security-Policy"); $e->sender->headers->remove("Content-Security-Policy");'] as $code) {
        $hook("\$app->response->on('beforeSend', function (\$e) { $code });\n\$app->on('beforeAction', function () use (\$app) { \$app->response->on('beforeSend', function (\$e) { $code }); });");
        try {
            $headers = http($url)[2];
        } finally {
            $hook(null);
        }
        ok($sandbox($headers) !== '', "$code\n$headers");
    }
    // сервер не дал поставить последнее слово — черновика нет
    $hook('eval("namespace skeeks\\\\siteblocks\\\\preview; function header_register_callback() { return false; }");');
    try {
        [$status, $html] = http($url);
    } finally {
        $hook(null);
    }
    same([503, false, true], [$status, str_contains($html, 'черновик ='), str_contains($html, 'песочниц')], $html);
});
test('rest.seams', function () use ($rest, $other, $pages, $main) {
    // ключ без права на скрипты: черновик, где тег собрался бы после вырезания блока, не принимается; прежний инструмент пишет текст, но тега нет
    foreach (['<<sx-block type="contacts" until="2020-01-01"></sx-block>script>a()</script>', '<<sx-block type="нет">script>a()</sx-block></script>', '<<sx-block type="contacts" until="2020-01-01"></sx-block>img src=x onerror=a()>'] as $evil) {
        $set = $rest('cms_change_set_save', ['name' => 'Стык '.bin2hex(random_bytes(3))])['change_set']['id'];
        $values = ['id' => $pages['other'], 'description_full' => "<main id=\"t\">до$evil</main>"];
        $answer = $rest('cms_tree_update', $values + ['change_set_id' => $set], 403, $other);
        ok(str_contains(json_encode($answer, JSON_UNESCAPED_UNICODE), 'cms.view.script'), json_encode($answer, JSON_UNESCAPED_UNICODE));
        $rest('cms_tree_update', $values, 200, $other);
        $html = $main(http('/sxr-other')[1]);
        ok(str_starts_with($html, 'до&lt;') && !preg_match('~<(script|img)~', $html), $html);
    }
    $rest('cms_tree_update', ['id' => $pages['other'], 'description_full' => '<main id="t">x</main>']);
});
test('rest.shared', function () use ($rest, $pages, $local, $main, $db) {
    // в наборе только общие CSS и JS, а на странице ни одного блока: черновик виден, на сайте его нет
    $db->createCommand()->update('{{%cms_tree}}', ['description_full' => '<main id="t">без блоков</main>'], ['id' => $pages['other']])->execute();
    exec('rm -rf /app/new/frontend/runtime/cache');
    $set = $rest('cms_change_set_save', ['name' => 'Общие '.bin2hex(random_bytes(3))])['change_set']['id'];
    foreach (['css' => '.sxr-draft{color:blue}', 'js' => 'window.sxrDraft = 1'] as $kind => $text) {
        $read = $rest('cms_site_asset_get', ['kind' => $kind]);
        $rest('cms_site_asset_save', ['kind' => $kind, 'text' => $text, 'change_set_id' => $set] + ($read['latest_version'] ? ['version' => $read['latest_version']] : []));
    }
    $html = http($local($rest('cms_change_set_preview', ['change_set_id' => $set, 'object' => 'cms_tree', 'id' => $pages['other']])['links'][0]['url']))[1];
    same(['без блоков', true, true], [$main($html), str_contains($html, '.sxr-draft{color:blue}'), str_contains($html, 'window.sxrDraft = 1')]);
    ok(!str_contains(http('/sxr-other')[1], 'sxr-draft'), 'на сайте прежнее');
});
test('rest.theme.old', function () use ($rest, $theme, $local, $hook, $pages) {
    // тема, которая пишет стили только файлом: черновик её настроек не показывается вовсе
    $set = $rest('cms_change_set_save', ['name' => 'Тема '.bin2hex(random_bytes(3))])['change_set']['id'];
    $rest('cms_theme_update', ['id' => $theme, 'config' => ['main_theme_color1' => '#fedcba'], 'change_set_id' => $set]);
    $url = $local($rest('cms_change_set_preview', ['change_set_id' => $set, 'object' => 'cms_tree', 'id' => $pages['page']])['links'][0]['url']);
    same(200, http($url)[0]);
    $hook('$app->view->theme = new \yii\base\Theme;');
    try {
        [$status, $html] = http($url);
    } finally {
        $hook(null);
    }
    same([503, true, false], [$status, str_contains($html, 'Обновите тему'), str_contains($html, '<html')], mb_substr($html, 0, 300));
});
test('rest.theme.files', function () use ($rest, $theme, $local) {
    // тема кладёт свои стили в общую папку файлом с именем от настроек: черновик шапки, стилей и палитры там не появляется
    $files = fn () => glob('/app/new/frontend/web/assets/unify/*');
    http('/sxr-page');
    foreach ([['css_code' => '.sxr-file{color:red}'], ['header_custom_html' => '<b>x</b>'], ['main_theme_color1' => '#abcdef']] as $config) {
        $before = $files();
        $set = $rest('cms_change_set_save', ['name' => 'Файлы '.bin2hex(random_bytes(3))])['change_set']['id'];
        $rest('cms_theme_update', ['id' => $theme, 'config' => $config, 'change_set_id' => $set]);
        [$status, $html] = http($local($rest('cms_change_set_preview', ['change_set_id' => $set, 'object' => 'cms_tree', 'id' => $GLOBALS['pages']['page']])['links'][0]['url']));
        same([200, true], [$status, str_contains($html, '--primary-color:') && !str_contains($html, 'unify-default-template-')], 'стили темы — в самой странице');
        isset($config['main_theme_color1']) and ok(str_contains($html, '--primary-color: #abcdef'), 'с цветом из черновика');
        same($before, $files(), json_encode($config));
    }
});
test('rest.assets', function () use ($rest, $main, $pages, $local, $theme, $db) {
    // шаблон со скриптом, общие CSS и JS, цвета и текст: просмотрены, опубликованы и возвращены одной операцией, только через API
    $set = $rest('cms_change_set_save', ['name' => 'Всё '.bin2hex(random_bytes(3))])['change_set']['id'];
    foreach (['css' => '.sxr-shared{color:var(--site-color-primary)}', 'js' => 'window.sxrShared = 1'] as $kind => $text) {
        $read = $rest('cms_site_asset_get', ['kind' => $kind]);
        $rest('cms_site_asset_save', ['kind' => $kind, 'text' => $text, 'change_set_id' => $set] + ($read['latest_version'] ? ['version' => $read['latest_version']] : []));
    }
    $rest('cms_view_draft_save', ['code' => 'sxr-js-'.substr(md5((string) $set), 0, 6), 'source' => 'contacts', 'parts' => ['item' => '<b class="sxr-js">1</b>', 'css' => '.sxr-js{color:red}', 'js' => 'window.sxrView = 1'], 'change_set_id' => $set]);
    $rest('cms_tree_update', ['id' => $pages['other'], 'description_full' => '<main id="t">НОВОЕ<sx-block type="contacts" view="sxr-js-'.substr(md5((string) $set), 0, 6).'"></sx-block></main>', 'change_set_id' => $set]);
    $rest('cms_theme_update', ['id' => $theme, 'config' => ['main_theme_color1' => '#123456'], 'change_set_id' => $set]);
    $files = fn () => [glob('/app/new/frontend/web/uploads/site-blocks/*'), glob('/app/new/frontend/web/assets/unify/*')];
    $before = [http('/sxr-other')[1], $files()];
    $preview = $rest('cms_change_set_preview', ['change_set_id' => $set]);
    same(true, $preview['sandbox']);
    [$status, $html, $headers] = http($local($preview['links'][0]['url']));
    same(200, $status);
    foreach (['window.sxrShared = 1', 'window.sxrView = 1', '.sxr-shared{', '.sxr-js{', '--site-color-primary:#123456', '--primary-color: #123456', 'НОВОЕ'] as $piece) {
        ok(str_contains($html, $piece), "в просмотре нет $piece");
    }
    ok(!str_contains($html, 'uploads/site-blocks') && str_contains($headers, 'sandbox allow-scripts'), $headers);
    same($before[1], $files(), 'файлов черновика нет');
    same($main($before[0]), $main(http('/sxr-other')[1]));
    $rest('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $rest('cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state']]);
    $html = http('/sxr-other')[1];
    preg_match_all('~<link[^>]+href="([^"]+)"~', $html, $m);
    $order = array_values(array_filter(array_map(fn ($link) => str_contains($link, 'unify-default-template') ? 'тема' : (str_contains($link, '/shared-css-') ? 'общие' : (str_contains($link, '/sxr-js-') ? 'шаблон' : '')), $m[1])));
    same(['тема', 'общие', 'шаблон'], $order, 'порядок стилей');
    ok(preg_match('~<script src="(/uploads/site-blocks/page-[0-9a-f]+\.js)"[^>]*integrity="(sha384-[^"]+)"~', $html, $m) === 1, 'скрипт');
    $js = http($m[1])[1];
    ok($m[2] === 'sha384-'.base64_encode(hash('sha384', $js, true)) && str_contains($js, 'sxrShared') && str_contains($js, 'sxrView'), $js);
    ok(str_contains($html, '--site-color-primary:#123456'), 'палитра');
    $rest('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    $html = http('/sxr-other')[1];
    same([$main($before[0]), false, false], [$main($html), str_contains($html, 'site-blocks/'), str_contains($html, '--site-')], 'возвращено всё');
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
test('rest.busy', function () use ($draft, $db, $pages, $main, $hook) {
    // раздел сейчас меняют: просмотр не ждёт
    [, $url] = $draft('ЗАНЯТО');
    $transaction = $db->beginTransaction();
    $db->createCommand('SELECT id FROM {{%cms_tree}} WHERE id=:id FOR UPDATE', [':id' => $pages['page']])->queryScalar();
    $time = microtime(true);
    [$status, $html] = http($url);
    $transaction->rollBack();
    same([200, 'ЗАНЯТО'], [$status, $main($html)]);
    ok(microtime(true) - $time < 2.5, 'ждал '.(microtime(true) - $time));

    // и наоборот: пока медленный просмотр рисует страницу, её обычное сохранение не ждёт
    $hook(<<<'PHP'
        if (!str_contains($_SERVER['REQUEST_URI'], 'sx-preview')) { return; }
        $app->view->on(yii\web\View::EVENT_END_BODY, function () use ($app) {
            $app->db->beginTransaction();
            $app->db->createCommand('SELECT * FROM {{%cms_tree}} WHERE id=:i FOR UPDATE', [':i' => $app->controller->model->id])->queryOne();
            // худший случай: правка того же текста, и обработчик после сохранения работает долго
            $page = $app->controller->model;
            $page->description_short = 'правка обработчика';
            $page->on(yii\db\ActiveRecord::EVENT_AFTER_UPDATE, function () { touch('/tmp/sxr-slow'); sleep(3); });
            $page->save(false);
        });
        PHP);
    @unlink('/tmp/sxr-slow');
    try {
        $curl = curl_init('http://127.0.0.1:8094'.$url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_TIMEOUT => 30]);
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $curl);
        for ($i = 0; $i < 600 && !is_file('/tmp/sxr-slow'); $i++) {
            curl_multi_exec($multi, $active);
            usleep(10000);
            clearstatcache();
        }
        ok(is_file('/tmp/sxr-slow'), 'медленный просмотр начался');
        $time = microtime(true);
        $page = CmsTree::findOne($pages['page']);
        $page->description_short = 'Сохранено во время просмотра';
        ok($page->save(true, ['description_short']), 'сохранение');
        $time = microtime(true) - $time;
        curl_multi_exec($multi, $active);
        ok($active && $time < 1, "сохранение заняло $time с, просмотр ещё идёт: $active");
        do {
            curl_multi_exec($multi, $active);
            curl_multi_select($multi, 0.2);
        } while ($active);
        same([200, 'ЗАНЯТО'], [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $main((string) curl_multi_getcontent($curl))]);
        echo '  | сохранение во время просмотра, который длится 3 с: '.round($time * 1000)." мс\n";
    } finally {
        $hook(null);
    }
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
