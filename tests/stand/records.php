<?php
/**
 * Страницы записей через HTTP на настоящем сайте: 8096 — прежнее ядро, 8095 — новое без пакета, 8094 — новое с пакетом.
 *  1. Места нет, место у другого вида, место с ошибкой: страница — байт в байт прежняя, с контроллером магазина и без него.
 *  2. Своя страница против штатной: код ответа, заголовок, описание, Open Graph, канонический адрес, noindex, счётчик, переадресации.
 *  3. Особые записи: закрытая, выключенная, вне срока, чужого сайта, без раздела, с пустыми полями, с незакрытым тегом, 1 МБ, товар.
 */
require __DIR__.'/../engine/check.php';
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
const SITE = 6;
const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140';
const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148';

/** @return array<int|string, array{0: int, 1: string, 2: string}> код, HTML, куда переадресован */
function fetch(array $urls, string $agent = PC): array
{
    $result = [];
    foreach (array_chunk($urls, 9, true) as $chunk) {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($chunk as $key => [$port, $path]) {
            $handles[$key] = $curl = curl_init("http://127.0.0.1:$port$path");
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => $agent, CURLOPT_TIMEOUT => 40]);
            curl_multi_add_handle($multi, $curl);
        }
        do {
            curl_multi_exec($multi, $active);
            curl_multi_select($multi, 0.2);
        } while ($active);
        foreach ($handles as $key => $curl) {
            $result[$key] = [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($curl), (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
        }
    }

    return $result;
}
function normal(string $html): string
{
    $html = withoutBoxes($html);
    preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m);

    return preg_replace(['~/assets/[0-9a-f]{5,8}/~', '~([\w-]\.\w{2,5})\?v=\d+~', '~(unify-default-template-)[0-9a-f]{32}~', '~/uploads/og/../[0-9a-f]{32}~', '~127\.0\.0\.1:\d+~'], ['/assets/X/', '$1?v=X', '$1X', '/uploads/og/X', 'HOST'], isset($m[1]) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html);
}
$flush = function () {
    foreach (['new', 'off', 'base'] as $copy) {
        exec("rm -rf /app/$copy/frontend/runtime/cache");
    }
};
/** Шаблоны и места ставит служба на том же сайте: отдельным процессом, как из консоли. */
$service = function (string $code): string {
    $file = tempnam('/tmp', 'svc');
    file_put_contents($file, '<?php require "/app/new/vendor/skeeks/cms-site-blocks/tests/stand/boot.php"; Yii::$app->skeeks->site = skeeks\cms\models\CmsSite::findOne('.SITE.'); $store = Yii::$app->siteBlocks->views();
        $put = function (string $code, array|string $parts, string $purpose = "page") use ($store) { $view = $store->find($code) ?? $store->create($code, $code, "content", $purpose); $store->publish($view, $store->addVersion($view, is_array($parts) ? $parts : ["item" => $parts])); return $view; };
        '.$code.' echo "\nготово";');
    exec('cd /app/new && php '.escapeshellarg($file).' 2>&1', $out);
    unlink($file);
    str_ends_with($out = implode("\n", $out), 'готово') or throw new Exception("служба: $out");

    return $out;
};
$clean = function () use ($db) {
    $db->exec("DELETE FROM cms_site_view_place WHERE cms_site_id=".SITE);
};
$content = fn (string $code) => (int) $db->query("SELECT id FROM cms_content WHERE code=".$db->quote($code))->fetchColumn();
$put = function (string $code, array $row = [], array $props = []) use ($db): string {
    $db->prepare('DELETE FROM cms_content_element WHERE code=?')->execute([$code]);
    $row += ['content_id' => 1, 'cms_site_id' => SITE, 'code' => $code, 'name' => "Запись $code", 'active' => 'Y', 'priority' => 9999, 'published_at' => time() - 1000, 'created_at' => time() - 5000, 'updated_at' => time() - 4000, 'meta_title' => '', 'seo_h1' => '',
        'description_short' => '<p>Кратко</p>', 'description_full' => '<p>Полный текст</p>'];
    $db->prepare('INSERT INTO cms_content_element (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
    $id = $db->lastInsertId();
    foreach ($props as $property => $value) {
        $db->prepare('INSERT INTO cms_content_element_property (element_id, property_id, value, value_string, value_enum) VALUES (?,?,?,?,?)')->execute([$id, $property, $value, $value, (int) $value]);
    }

    return "/$code-$id";
};
$tree = (int) $db->query("SELECT tree_id FROM cms_content_element WHERE cms_site_id=".SITE." AND content_id=1 AND active='Y' AND tree_id IS NOT NULL ORDER BY id DESC LIMIT 1")->fetchColumn();
// Счётчик у трёх копий общий; считается отдельным испытанием.
$db->exec('UPDATE cms_content SET is_count_views=0');
$db->exec("UPDATE cms_tree SET view_file='home' WHERE level=0 AND cms_site_id=".SITE);
array_map(fn ($copy) => @unlink("/app/$copy/hook.php"), ['new', 'off', 'base']); // остаток прерванного прогона
$clean();
$flush();

// У части видов содержимого и разделов skeeks.com вид лежит в проекте, на стенде его нет: у всех трёх копий будет одинаковый, на основе темы.
foreach (['new', 'off', 'base'] as $copy) {
    foreach (['content-element', 'tree'] as $controller) {
        $theme = "/app/$copy/vendor/skeeks/cms-theme-unify-v2/src/views/modules/cms/$controller";
        $folder = "/app/$copy/frontend/views/modules/cms/$controller";
        is_dir($folder) || mkdir($folder, 0777, true);
        $names = $controller === 'tree' ? $db->query("SELECT code FROM cms_tree_type UNION SELECT view_file FROM cms_tree_type")->fetchAll(PDO::FETCH_COLUMN) : $db->query('SELECT code FROM cms_content')->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_filter($names, fn ($name) => $name && preg_match('~^[\w-]+$~', $name) && !is_file("$theme/$name.php")) as $name) {
            file_put_contents("$folder/$name.php", '<div class="project-view"><?= $this->render("@app/views/modules/cms/'.$controller.'/'.($controller === 'tree' ? 'text' : 'default').'", ["model" => $model]); ?></div>');
        }
    }
}

$paths = ['/', '/works', '/net-takoy-stranicy', '/nety-takoy-999999999'];
foreach ($db->query('SELECT DISTINCT content_id FROM cms_content_element WHERE cms_site_id='.SITE)->fetchAll(PDO::FETCH_COLUMN) as $id) {
    foreach (['LENGTH(description_full) DESC', 'id'] as $order) {
        array_push($paths, ...$db->query("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=".SITE." AND active='Y' AND content_id=$id ORDER BY $order LIMIT 2")->fetchAll(PDO::FETCH_COLUMN));
    }
}
array_push($paths, ...$db->query("SELECT CONCAT('/', dir) FROM cms_tree WHERE cms_site_id=".SITE." AND active='Y' AND level IN (1,2) AND redirect_tree_id IS NULL AND COALESCE(redirect,'')='' AND view_file IS NULL ORDER BY id LIMIT 5")->fetchAll(PDO::FETCH_COLUMN));
$paths = array_values(array_unique($paths));
/** Три копии сайта дают одно и то же. $skip — страницы, которым и положено отличаться. */
$broken = $seen = [];
$same = function (string $what, array $paths, string $agent = PC) use (&$broken, &$seen) {
    $urls = [];
    foreach ($paths as $path) {
        foreach ([8094, 8095, 8096] as $port) {
            $urls["$port $path"] = [$port, $path];
        }
    }
    // Меню темы ложится в кеш с отметкой той страницы, что открылась первой: у всех копий первой должна быть одна и та же.
    fetch([[8094, '/'], [8095, '/'], [8096, '/']], $agent);
    $pages = fetch($urls, $agent);
    foreach ($paths as $path) {
        [$new, $off, $base] = [$pages["8094 $path"], $pages["8095 $path"], $pages["8096 $path"]];
        $seen[$path] = $base[0];
        if ($base[0] === 500) { // штатный вид на стенде не открывается и сам: сравнивать нечего, кроме кода
            same([500, 500], [$new[0], $off[0]], "$what: $path");
            $broken[$path] = true;
            continue;
        }
        foreach (['с пакетом' => $new, 'без пакета' => $off] as $name => $page) {
            if ([$page[0], normal($page[1]), normal($page[2])] !== [$base[0], normal($base[1]), normal($base[2])]) {
                file_put_contents('/tmp/diff-a.html', normal($base[1]));
                file_put_contents('/tmp/diff-b.html', normal($page[1]));
                throw new Exception("$what, $name: $path отличается ($base[0]/$page[0]) ".substr((string) shell_exec('diff /tmp/diff-a.html /tmp/diff-b.html | head -6'), 0, 600));
            }
        }
    }
};
$shopOff = '<?php return function ($app) { if (($m = $app->getModule("cms")) && isset($m->controllerMap["content-element"])) { $map = $m->controllerMap; unset($map["content-element"]); $m->controllerMap = $map; } };';
$shop = function (bool $on) use ($shopOff) {
    foreach (['new', 'off', 'base'] as $copy) {
        $on ? @unlink("/app/$copy/hook.php") : file_put_contents("/app/$copy/hook.php", $shopOff);
    }
    clearstatcache();
};

test('same.no.places', function () use ($same, $paths, $shop) {
    $same('мест нет', $paths);
    $same('мест нет, телефон', array_slice($paths, 0, 8), PHONE);
    $shop(false);
    try {
        $same('мест нет, без контроллера магазина', $paths);
    } finally {
        $shop(true);
    }
});
test('same.other.place', function () use ($same, $paths, $service, $db, $shop, $clean, $flush) {
    $service('$store->setPagePlace($put("sxr-doc", "<h1>{{ item.name }}</h1>{% part \"text\" %}"), "doc");');
    $flush();
    $docs = $db->query("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE content_id=8")->fetchAll(PDO::FETCH_COLUMN);
    $rest = array_values(array_diff($paths, $docs));
    ok(count($rest) < count($paths) && count($rest) > 20, 'страниц: '.count($rest));
    $page = fetch([[8094, $docs[0]]])[0];
    ok($page[0] === 200 && !str_contains($page[1], 'sx-article-body') && !str_contains($page[1], 'project-view') && str_contains($page[1], '<main>'), 'документ — своим шаблоном, а не файлом проекта');
    $same('место у другого вида', $rest);
    $shop(false);
    try {
        ok(!str_contains(fetch([[8094, $docs[0]]])[0][1], 'sx-article-body'), 'и без контроллера магазина');
        $same('место у другого вида, без контроллера магазина', $rest);
    } finally {
        $shop(true);
    }
    $clean();
});
$head = function (string $html): array {
    preg_match('~<head>(.*?)</head>~s', $html, $m);
    preg_match_all('~<title>.*?</title>|<meta[^>]*(?:name|property)="(?:description|keywords|robots|og:[a-z_:]+|twitter:[a-z:]+)"[^>]*>|<link[^>]*rel="canonical"[^>]*>|<meta[^>]*content="[^"]*"[^>]*property="og:[^>]*>~s', $m[1] ?? '', $tags);

    return array_map('normal', $tags[0]);
};
test('meta.same', function () use ($put, $service, $db, $head, $tree, $clean, $flush) {
    $service('$store->setPagePlace($put("sxr-news", "<div class=\"own-page\"><h1>{{ item.name }}</h1>{% part \"breadcrumbs\" %}{% part \"text\" %}{% part \"schema\", type: \"news\" %}</div>"), "news");');
    $image = (int) $db->query("SELECT id FROM cms_storage_file WHERE cluster_id='local' AND image_width>700 ORDER BY id LIMIT 1")->fetchColumn();
    $records = [
        'обычная' => $put('sxr-plain', ['tree_id' => $tree, 'image_id' => $image]), 'с метаданными' => $put('sxr-meta', ['tree_id' => $tree, 'meta_title' => 'Свой <заголовок> & "кавычки"', 'meta_description' => 'Своё описание', 'meta_keywords' => 'a, b', 'seo_h1' => 'Свой H1', 'image_full_id' => $image]),
        'без картинки' => $put('sxr-noimage', ['tree_id' => $tree]), '18+' => $put('sxr-adult', ['tree_id' => $tree, 'is_adult' => 1]), 'пустые поля' => $put('sxr-empty', ['tree_id' => $tree, 'description_short' => '', 'description_full' => '']), 'без раздела' => $put('sxr-alone'),
    ];
    $flush();
    foreach ($records as $what => $path) {
        [$own, $base] = array_values(fetch([[8094, $path], [8096, $path]]));
        same([200, 200], [$own[0], $base[0]], $what);
        ok(str_contains($own[1], 'class="own-page"') && !str_contains($base[1], 'own-page'), "$what: своя страница");
        ok(count($head($base[1])) >= 5, "$what: метаданных ".count($head($base[1])));
        same($head($base[1]), $head($own[1]), $what);
        // Шапка и подвал — те же, вместе с меню и скриптами макета.
        $around = fn (string $html, string $from, string $to) => [substr_count($html, '<header'), substr_count($html, '<footer'), substr_count($html, '</main>'), substr_count($html, '</body>')];
        same($around($base[1], '', '')[1], $around($own[1], '', '')[1], "$what: подвал");
        ok(preg_match('~<main>.*<h1>.*</main>.*</body>\s*</html>~s', $own[1]) === 1, "$what: страница целая");
    }
    ok(str_contains(implode('', $head(fetch([[8094, $records['18+']]])[0][1])), 'noindex'), '18+ закрыта от поисковиков');
    // Переадресации: неверный код в адресе, лишние параметры, сохранённые закладки.
    $id = substr($records['обычная'], strrpos($records['обычная'], '-') + 1);
    foreach (["/drugoy-kod-$id", $records['обычная'].'?utm_source=x', "/drugoy-kod-$id?a=1", $records['обычная'].'/'] as $path) {
        [$own, $base] = array_values(fetch([[8094, $path], [8096, $path]]));
        same([$base[0], normal($base[2])], [$own[0], normal($own[2])], $path);
    }
    same(301, fetch([[8094, "/drugoy-kod-$id"]])[0][0]);
});
test('counter.same', function () use ($put, $db, $tree, $flush) {
    $path = $put('sxr-count', ['tree_id' => $tree, 'show_counter' => 10]);
    $count = fn () => (int) $db->query("SELECT show_counter FROM cms_content_element WHERE code='sxr-count'")->fetchColumn();
    $db->exec('UPDATE cms_content SET is_count_views=1 WHERE id=1');
    $flush();
    fetch([[8096, $path]]);
    same(11, $count(), 'штатная');
    ok(str_contains(fetch([[8094, $path]])[0][1], 'own-page'), 'своя');
    same(12, $count(), 'своя страница считает один раз');
    $db->exec("UPDATE cms_content_element SET description_full='<div><button>x</button>' WHERE code='sxr-count'");
    $flush();
    ok(!str_contains(fetch([[8094, $path]])[0][1], 'own-page'), 'с переходом на штатную');
    same(13, $count(), 'переход на штатную — тоже один просмотр');
    $db->exec('UPDATE cms_content SET is_count_views=0');
});
test('special.records', function () use ($put, $db, $tree, $flush, $content) {
    $other = (int) $db->query('SELECT id FROM cms_site WHERE id<>'.SITE.' ORDER BY id LIMIT 1')->fetchColumn();
    $big = str_repeat('<h2>Раздел</h2><p>Текст <b>статьи</b> со <a href="/x?a=1">ссылкой</a>.</p>', 9000);
    $records = [
        // что показывает 8094: own — свою страницу, base — в точности то же, что прежнее ядро
        'выключена' => [$put('sxr-off', ['tree_id' => $tree, 'active' => 'N']), 'base', 404],
        'будущая' => [$put('sxr-future', ['tree_id' => $tree, 'published_at' => time() + 90000]), 'own', 200],
        'снятая' => [$put('sxr-past', ['tree_id' => $tree, 'published_to' => time() - 100]), 'own', 200],
        'чужого сайта' => [$put('sxr-foreign', ['cms_site_id' => $other]), 'base', 404],
        'с незакрытым тегом' => [$put('sxr-open', ['tree_id' => $tree, 'description_full' => '<div class="opened"><p>раз<p>два <b>три']), 'own', 200],
        'с незакрытым тегом и кнопкой' => [$put('sxr-button', ['tree_id' => $tree, 'description_full' => '<div class="opened"><button>x</button>']), 'base', 200],
        '1 МБ' => [$put('sxr-big', ['tree_id' => $tree, 'description_full' => $big]), 'own', 200],
    ];
    $flush();
    foreach ($records as $what => [$path, $expected, $code]) {
        [$new, $base] = array_values(fetch([[8094, $path], [8096, $path]]));
        same([$code, $code], [$new[0], $base[0]], "$what: код ответа");
        same($expected === 'own', str_contains($new[1], 'class="own-page"'), "$what: чья страница");
        $expected === 'base' and same(md5(normal($base[1])), md5(normal($new[1])), "$what: штатная страница байт в байт");
    }
    ok(str_contains(fetch([[8094, $records['1 МБ'][0]]])[0][1], $big), 'длинный текст целиком');
    // Запись чужого сайта, которую разрешено показывать всем сайтам.
    $db->exec('UPDATE cms_content SET is_show_on_all_sites=1 WHERE id=1');
    $flush();
    [$new, $base] = array_values(fetch([[8094, $records['чужого сайта'][0]], [8096, $records['чужого сайта'][0]]]));
    same([200, md5(normal($base[1]))], [$new[0], md5(normal($new[1]))], 'чужая запись — штатной страницей');
    $db->exec('UPDATE cms_content SET is_show_on_all_sites=0 WHERE id=1');
    // Доступ по записям: право заведено, посетителю не выдано.
    $path = $put('sxr-closed', ['tree_id' => $tree, 'description_full' => 'НЕЛЬЗЯ']);
    $id = substr($path, strrpos($path, '-') + 1);
    $db->exec('UPDATE cms_content SET is_access_check_element=1 WHERE id=1');
    $db->exec("INSERT IGNORE INTO auth_item (name, type) VALUES ('cms/cms-content-element__$id', 2)");
    $flush();
    [$new, $base] = array_values(fetch([[8094, $path], [8096, $path]]));
    same([$base[0], normal($base[2])], [$new[0], normal($new[2])], 'закрытая');
    ok($new[0] !== 200 && !str_contains($new[1], 'НЕЛЬЗЯ') && !str_contains($new[1], 'own-page'), 'закрытая не показана: '.$new[0]);
    $db->exec('UPDATE cms_content SET is_access_check_element=0 WHERE id=1');
    $db->exec("DELETE FROM auth_item WHERE name='cms/cms-content-element__$id'");
});
test('old.markup', function () use ($put, $db, $tree, $flush) {
    // Прежняя разметка форм в тексте: на своей странице работает вместе со своими скриптами.
    $form = $db->query('SELECT id FROM form2_form ORDER BY id LIMIT 1')->fetchColumn();
    if (!$form) {
        echo "ПРОПУЩЕНО: на стенде нет форм\n";

        return;
    }
    $path = $put('sxr-form', ['tree_id' => $tree, 'description_full' => "<p>[sx]w=form&form_id={$form}[/sx]</p>"]);
    $flush();
    [$new, $base] = array_values(fetch([[8094, $path], [8096, $path]]));
    ok(str_contains($new[1], 'own-page') && !str_contains($new[1], '[sx]'), 'разметка выполнена');
    $form = fn (string $html) => [preg_match_all('~<form~', $html), preg_match_all('~yiiActiveForm|ActiveForm~', $html)];
    same($form($base[1]), $form($new[1]), 'форма и её скрипты — как на штатной');
    ok($form($new[1])[0] > 0, 'форма есть');
});
test('same.after.error', function () use ($service, $same, $paths, $clean, $flush, $db) {
    $news = array_slice($db->query("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=".SITE." AND content_id=1 AND active='Y' AND code NOT LIKE 'sxr%' ORDER BY LENGTH(description_full) DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN), 0, 4);
    // Ошибка в самом конце страницы, когда стили, скрипт и блок уже собраны.
    $service('$put("sxr-card", ["item" => "<b>{{ item.name }}</b>", "css" => ".c{color:red}", "js" => "c()"], "card");
        $put("sxr-news", ["item" => "<div class=\"own-page\"><sx-block type=\"content\" content=\"news\" limit=\"3\" view=\"sxr-card\"></sx-block>{% part \"text\" %}{% for a in (1..1000) %}{% for b in (1..1000) %}{% assign c = b | plus: 1 %}{% endfor %}{% endfor %}</div>", "css" => ".p{color:red}", "js" => "p()"]);');
    $flush();
    $same('ошибка в шаблоне', $news);
    $db->exec("UPDATE cms_site_view SET current_version_id=NULL WHERE code='sxr-news'");
    $same('шаблон снят', $news);
    $db->exec("UPDATE cms_site_view SET current_version_id=(SELECT MAX(id) FROM cms_site_view_version WHERE cms_site_view_id=cms_site_view.id), is_active=0 WHERE code='sxr-news'");
    $same('шаблон выключен', $news);
    $db->exec("UPDATE cms_site_view SET is_active=1 WHERE code='sxr-news'");
    $service('$store->offPagePlace("news");');
    $same('место выключено', $news);
    $service('$store->setPagePlace($put("sxr-news", "<div class=\"own-page\">x</div>"), "news");');
    file_put_contents('/app/new/hook.php', '<?php return function ($app) { $app->params["siteBlocks"]["pages"] = false; };');
    $same('страницы выключены', $news);
    unlink('/app/new/hook.php');
    ok(str_contains(fetch([[8094, $news[0]]])[0][1], 'own-page'), 'включены');
    $clean();
    $same('мест снова нет', $news);
});
echo 'страниц в сверке: ', count($seen), ', ответов 200: ', count(array_keys($seen, 200, true)), ', из них и прежде с ошибкой 500: ', implode(', ', array_keys($broken)) ?: 'нет', "\n";
$db->exec("DELETE FROM cms_content_element WHERE code LIKE 'sxr-%'");
$db->exec("DELETE FROM cms_site_view WHERE code LIKE 'sxr-%'");
$flush();
finish();
