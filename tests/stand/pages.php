<?php
/**
 * Страницы настоящего сайта через HTTP: прежние ядро и тема (8096), новые без пакета (8095), новые с пакетом (8094).
 * Без блоков HTML обязан совпасть байт в байт; различаются только ключ формы, папки ресурсов и имя картинки превью (они считаются от пути копии).
 * Затем — живая проверка: статья, раздел и телефон появляются на странице с блоками без правки её HTML.
 */
require __DIR__.'/../engine/check.php';
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
const SITE = 6;

/** @return array<int, string> порт => HTML; все сразу */
function fetch(array $urls, string $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140'): array
{
    $multi = curl_multi_init();
    $handles = $result = [];
    foreach ($urls as $key => [$port, $path]) {
        $handles[$key] = $curl = curl_init("http://127.0.0.1:$port$path");
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => $agent, CURLOPT_TIMEOUT => 40]);
        curl_multi_add_handle($multi, $curl);
    }
    do {
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.2);
    } while ($active);
    foreach ($handles as $key => $curl) {
        $result[$key] = [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($curl)];
    }

    return $result;
}
function normal(string $html): string
{
    $html = withoutBoxes($html);
    preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m);

    return preg_replace(['~/assets/[0-9a-f]{5,8}/~', '~([\w-]\.\w{2,5})\?v=\d+~', '~(unify-default-template-)[0-9a-f]{32}~', '~/uploads/og/../[0-9a-f]{32}~'], ['/assets/X/', '$1?v=X', '$1X', '/uploads/og/X'], isset($m[1]) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html);
}
function put(PDO $db, string $code, string $view, string $text, array $more = []): string
{
    $root = $db->query('SELECT id FROM cms_tree WHERE level=0 AND cms_site_id='.SITE)->fetchColumn();
    $row = $more + ['cms_site_id' => SITE, 'pid' => $root, 'level' => 1, 'code' => $code, 'dir' => $code, 'name' => "Испытание $code", 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => $view, 'description_full' => $text, 'description_short' => '<p>Кратко</p>'];
    $db->prepare("DELETE FROM cms_tree WHERE cms_site_id=".SITE." AND code=?")->execute([$code]);
    $db->prepare('INSERT INTO cms_tree (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
    $id = $db->lastInsertId();
    $db->exec("UPDATE cms_tree SET pids='$root/$id' WHERE id=$id");

    return "/$code";
}
$flush = function () { // база менялась запросами, мимо моделей
    foreach (['new', 'off', 'base'] as $copy) {
        exec("rm -rf /app/$copy/frontend/runtime/cache");
    }
};

$db->exec("DELETE FROM cms_tree WHERE code='sxt-part'"); // остаток прерванного прогона
$plain = "<style>a{color:red}</style>\r\n<div data-id=5>{{ не шаблон }} [sx]w=nope[/sx] &nbsp;<b\n>x</B><script>if (a<b && c>d) { x = '</b>' }</script><!-- <sx-blok> --></div>";
put($db, 'sxt-html', 'html-content', $plain);
put($db, 'sxt-landing', 'content-landing', $plain);
$landing = $db->query("SELECT id FROM cms_tree WHERE code='sxt-landing' AND cms_site_id=".SITE)->fetchColumn();
$db->prepare("INSERT INTO cms_tree (cms_site_id,pid,pids,level,code,dir,name,seo_h1,active,description_full,description_short) VALUES (?,?,?,2,'sxt-part','sxt-landing/sxt-part','Часть','','Y',?,'<p>1')")->execute([SITE, $landing, "0/$landing/1", $plain]);
put($db, 'sxt-advantage', 'advantage', $plain);
$flush();

// Счётчик просмотров у трёх копий общий: каждая показала бы своё число.
$db->exec('UPDATE cms_content SET is_count_views=0');
// У главной skeeks.com вид из своей темы проекта, на стенде — штатный.
$db->exec("UPDATE cms_tree SET view_file='home' WHERE level=0 AND cms_site_id=".SITE);
$flush();
$paths = ['/', '/sxt-html', '/sxt-landing', '/sxt-advantage', '/net-takoy-stranicy', '/~login'];
foreach ($db->query("SELECT MIN(dir) FROM cms_tree WHERE cms_site_id=".SITE." AND active='Y' AND level>0 AND code NOT LIKE 'sxt%' AND redirect_tree_id IS NULL AND COALESCE(redirect,'')='' AND (view_file IS NULL OR view_file IN ('contacts','works','content-landing')) GROUP BY COALESCE(view_file,''), tree_type_id LIMIT 12")->fetchAll(PDO::FETCH_COLUMN) as $dir) {
    $paths[] = "/$dir";
}
foreach ([1 => 6, 3 => 2, 4 => 2, 6 => 2] as $content => $limit) { // самые длинные тексты
    $sql = "SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=".SITE." AND active='Y' AND content_id=$content ORDER BY LENGTH(description_full) DESC, id LIMIT $limit";
    array_push($paths, ...$db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
}

test('pages.same', function () use ($paths, $db, $flush) {
    $done = 0;
    $config = $db->query('SELECT config FROM cms_theme WHERE is_active=1 AND cms_site_id='.SITE)->fetchColumn();
    foreach (['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140' => [$paths, null], 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148' => [array_slice($paths, 0, 4), null],
        'Mozilla/5.0 (X11; Linux x86_64) Chrome/140' => [array_slice($paths, 0, 3), ['header' => 'custom', 'footer' => 'custom', 'header_custom_html' => "<header>\r\n<b title=\"<sx-\">Своя</b></header>", 'footer_custom_html' => '<footer><script>f("<b>")</script></footer>']]] as $agent => [$list, $theme]) {
        if ($theme) {
            $db->prepare('UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id='.SITE)->execute([serialize($theme + (unserialize((string) $config, ['allowed_classes' => false]) ?: []))]);
            $flush();
        }
        // По одной: штатное меню темы кеширует HTML вместе с отметкой открытого пункта, и порядок страниц меняет вывод.
        foreach (array_chunk($list, 1) as $chunk) {
            $urls = [];
            foreach ($chunk as $path) {
                foreach ([8096, 8095, 8094] as $port) {
                    $urls["$port$path"] = [$port, $path];
                }
            }
            $got = fetch($urls, $agent);
            foreach ($chunk as $path) {
                [$status, $base] = $got["8096$path"];
                ok($base !== '' && $status > 0, "$path: $status");
                foreach ([8095 => 'без пакета', 8094 => 'с пакетом'] as $port => $name) {
                    if ($status >= 500) { // вид из темы проекта, которой на стенде нет: прежнее ядро отвечало ошибкой, новое берёт вид типа раздела
                        ok(in_array($got["$port$path"][0], [200, $status], true), "$path $name: {$got["$port$path"][0]}"); // нет и вида типа — как раньше
                        $port === 8095 and $got["$port$path"][0] === 200 and print("  $path: был $status, теперь открывается в виде своего типа\n");
                        continue;
                    }
                    same($status, $got["$port$path"][0], "$path $name");
                    $a = normal($base);
                    $b = normal($got["$port$path"][1]);
                    if ($a !== $b) {
                        $at = strspn($a ^ $b, "\0");
                        throw new Exception("$path $name, байт $at:\n   ".substr($a, max(0, $at - 60), 160)."\n   ".substr($b, max(0, $at - 60), 160));
                    }
                }
                if ($theme) {
                    ok(str_contains($base, '<b title="<sx-">Своя</b>'), 'своя шапка не выведена');
                }
                $done += $status === 200 ? 1 : 0;
                $status === 200 or print("  $path: $status\n");
            }
        }
    }
    $db->prepare('UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id='.SITE)->execute([$config]);
    $flush();
    echo "  | страниц с ответом 200 совпало у всех трёх вариантов: $done\n";
    ok($done >= 20, "мало страниц: $done");
});

// --- живая проверка
$yii = fn (string $code) => trim((string) shell_exec('cd /app/new && php '.escapeshellarg(__DIR__.'/change.php').' '.escapeshellarg($code).' 2>&1'));
test('pages.live', function () use ($db, $flush, $yii) {
    $dir = '/tmp/sxt-views';
    foreach (['post-card' => ['content', "<div class=\"posts\"><h2>Блог</h2>{{ items }}</div>", "<article><h3><a href=\"{{ item.url }}\">{{ item.name }}</a></h3><time>{{ item.date | date: '%-d %B %Y' }}</time>{% if item.image %}<img src=\"{{ item.image | thumb: 640, 360 }}\" alt=\"{{ item.name }}\">{% endif %}<p>{{ item.intro | strip_html | truncate: 120 }}</p></article>"],
        'top-menu' => ['menu', '<nav><ul>{{ items }}</ul></nav>', '<li{% if item.open %} class="open"{% endif %}><a href="{{ item.url }}">{{ item.name }}</a></li>'],
        'phones' => ['contacts', '', '<address>{% for phone in item.phones %}<a href="{{ phone.url }}">{{ phone.value }}</a>{% endfor %}</address>']] as $code => [$source, $wrapper, $item]) {
        @mkdir("$dir/$code", 0777, true);
        file_put_contents("$dir/$code/wrapper.liquid", $wrapper);
        file_put_contents("$dir/$code/item.liquid", $item);
        exec('cd /app/new && php yii site-blocks/save '.escapeshellarg($source).' '.escapeshellarg($code).' '.escapeshellarg("$dir/$code").' --site='.SITE.' --publish 2>&1', $out, $exit);
        same(0, $exit, implode("\n", $out));
    }
    $block = fn (string $attributes) => "<sx-block $attributes>запасной</sx-block>";
    $path = put($db, 'sxt-live', 'html-content', '<main>'.$block('type="menu" view="top-menu"').$block('type="content" content="news" sort="date" limit="4" view="post-card"').$block('type="contacts" view="phones"').'</main><p>Ищете: '.htmlspecialchars('<sx-block type="contacts" view="phones"></sx-block>').'</p>');
    $flush();
    $get = fn (int $port = 8094) => fetch([[$port, $path]])[0][1];
    $main = function (string $html) {
        ok((bool) preg_match('~<main>.*?</main>~s', $html, $m), 'нет страницы: '.substr($html, 0, 300));

        return $m[0];
    };
    $html = $main($get());
    ok(!str_contains($html, 'запасной') && substr_count($html, '<article') === 4 && str_contains($html, 'tel:+7'), $html);
    same($html, $main($get()), 'из кеша — тот же HTML');
    ok(str_contains($main($get(8095)), '<sx-block type="menu"'), 'без пакета текст как есть');

    $mark = 'Проба'.random_int(1000, 9999);
    foreach ([
        'статья' => ['$x = new skeeks\cms\models\CmsContentElement(["name" => "'.$mark.' статья", "content_id" => 1, "active" => "Y"]); $x->save() or die(json_encode($x->errors));', "$mark статья</a></h3>"],
        'раздел' => ['$x = new skeeks\cms\models\CmsTree(["name" => "'.$mark.' раздел"]); $x->appendTo(skeeks\cms\models\CmsTree::find()->where(["level" => 0, "cms_site_id" => 6])->one())->save() or die(json_encode($x->errors));', "$mark раздел</a></li>"],
        'телефон' => ['$x = new skeeks\cms\models\CmsSitePhone(["value" => "+7 900 111-'.random_int(10, 99).'-'.random_int(10, 99).'", "name" => "'.$mark.'"]); $x->save() or die(json_encode($x->errors)); echo $x->value;', null],
    ] as $what => [$code, $expected]) {
        $out = $yii($code);
        $html = $main($get());
        ok(str_contains($html, $expected ?? $out) && ($expected !== null || $out !== ''), "$what: $out $html");
    }
    // строка поиска и отзыв: текст посетителя на странице остаётся текстом
    foreach (['/search?q='.rawurlencode('<sx-block type="contacts" view="phones"></sx-block>'), $path.'?x='.rawurlencode('<sx-block type="contacts" view="phones"></sx-block>')] as $url) {
        $html = fetch([[8094, $url]])[0][1];
        ok(!str_contains(str_replace($main($get()), '', $html), 'data-sx-block'), $url);
    }
});
test('pages.places', function () use ($db, $flush) {
    // каждая точка вывода: своя шапка и подвал, текст раздела и записи в штатных видах темы
    $block = '<sx-block type="contacts" view="phones"></sx-block>';
    $config = $db->query('SELECT config FROM cms_theme WHERE is_active=1 AND cms_site_id='.SITE)->fetchColumn();
    $db->prepare('UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id='.SITE)->execute([serialize(['header' => 'custom', 'footer' => 'custom', 'header_custom_html' => "<header>$block</header>", 'footer_custom_html' => "<footer>$block</footer>"] + (unserialize((string) $config, ['allowed_classes' => false]) ?: []))]);
    put($db, 'sxt-default', 'default', $block);
    put($db, 'sxt-advantage', 'advantage', $block, ['description_short' => $block]);
    $db->prepare("UPDATE cms_tree SET description_full=?, description_short=? WHERE code='sxt-part' AND cms_site_id=".SITE)->execute([$block, $block]);
    $db->prepare("INSERT INTO cms_content_element (cms_site_id,content_id,code,name,active,published_at,meta_title,seo_h1,description_full,description_short) VALUES (?,1,'sxt-post','Испытание','Y',1,'','',?,?)")->execute([SITE, $block, $block]);
    $post = $db->lastInsertId();
    $flush();
    $count = fn (string $path) => substr_count(fetch([[8094, $path]])[0][1], 'data-sx-block="contacts:phones"');
    $result = array_map($count, ['раздел' => '/sxt-default', 'преимущества' => '/sxt-advantage', 'лендинг' => '/sxt-landing', 'запись' => "/sxt-post-$post"]);
    $db->exec("DELETE FROM cms_content_element WHERE id=$post");
    $db->prepare('UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id='.SITE)->execute([$config]);
    $flush();
    same(['раздел' => 3, 'преимущества' => 4, 'лендинг' => 4, 'запись' => 4], $result, 'шапка, подвал и тексты');
});
test('pages.part-b', function () use ($db, $flush) {
    // настоящая страница статьи: current, данные страницы, стили в <head>, разметка вопросов
    $dir = '/tmp/sxt-views';
    foreach (['tag/item.liquid' => '<u class="tag">{{ text }}</u>', 'tag/params.json' => '{"text": "string"}', 'tag/style.css' => '.tag{color:red}',
        'more/wrapper.liquid' => '<section class="more"><h2>{{ page.name }}|{{ page.kind }}|{{ section.name }}</h2>{{ items }}</section>', 'more/item.liquid' => '<p>{{ item.name }}{% render "tag", text: item.section.name %}</p>', 'more/style.css' => ".more{background:url(/uploads/x.png)}",
        'ask/item.liquid' => '<details><summary>{{ item.name }}</summary>{{ item.text | strip_html }}</details>'] as $file => $text) {
        @mkdir(dirname("$dir/$file"), 0777, true);
        file_put_contents("$dir/$file", $text);
    }
    $yii = function (string $arguments) {
        exec("cd /app/new && php yii $arguments --site=6 --publish 2>&1", $out, $exit);
        same(0, $exit, implode("\n", $out));
    };
    $yii("site-blocks/fragment tag $dir/tag");
    $yii("site-blocks/save content more $dir/more");
    $yii("site-blocks/save content ask $dir/ask");
    $db->exec("DELETE FROM cms_content_element WHERE code LIKE 'sxt-%'"); // остаток прерванного прогона
    [$tree, $name] = $db->query("SELECT id, name FROM cms_tree WHERE cms_site_id=6 AND dir='blog'")->fetch(PDO::FETCH_NUM);
    $ids = [];
    foreach (['a', 'b'] as $key) {
        $text = '<p>Текст</p><sx-block type="content" content="news" section="current" exclude="current" sort="date" limit="3" view="more">запасной</sx-block><sx-block type="content" content="news" sort="date" limit="2" schema="faq" view="ask"></sx-block>';
        $db->prepare("INSERT INTO cms_content_element (cms_site_id,content_id,tree_id,code,name,active,published_at,meta_title,seo_h1,description_full) VALUES (6,1,?,?,?,'Y',?,'','',?)")->execute([$tree, "sxt-$key", "Испытание $key", time() - 5, $text]);
        $ids[$key] = $db->lastInsertId();
    }
    $flush();
    exec('rm -rf /app/new/frontend/web/uploads/site-blocks');
    foreach (['первый показ', 'из кеша'] as $try) {
        $html = fetch([[8094, "/sxt-a-{$ids['a']}"]])[0][1];
        ok((bool) preg_match('~<section[^>]*class="more">.*?</section>~s', $html, $m), "$try: ".substr($html, 0, 300));
        ok(str_contains($m[0], "<h2>Испытание a|record|$name</h2>") && str_contains($m[0], 'Испытание b') && substr_count($m[0], 'Испытание a') === 1, "$try: ".$m[0]);
        $head = strstr($html, '</head>', true);
        same(2, preg_match_all('~<link href="(/uploads/site-blocks/[^"]+)" rel="stylesheet">~', $head, $css), "$try: стили в head");
        ok(str_contains($css[1][0], '/tag-') && str_contains($css[1][1], '/more-') && strpos($head, '/uploads/site-blocks/') > strrpos($head, '.css?v='), "$try: после темы, фрагмент раньше шаблона");
        ok(!str_contains(strstr($html, '</head>'), '/uploads/site-blocks/'), $try);
        same(1, substr_count($html, '"@type":"FAQPage"'), $try);
    }
    foreach ($css[1] as $path) {
        [$status, $text] = fetch([[8094, $path]])[0];
        same(200, $status, $path);
        ok(str_contains($text, '{'), $text);
    }
    // на странице раздела current — сам раздел, исключать нечего
    $path = put($db, 'sxt-now', 'html-content', '<sx-block type="content" content="news" section="current" view="more">запасной</sx-block>');
    $flush();
    ok(str_contains($html = fetch([[8094, $path]])[0][1], '<h2>') === false && !str_contains($html, 'запасной'), 'в разделе нет статей — нет и обёртки');
    same(0, preg_match_all('~/uploads/site-blocks/~', $html), 'и стилей');
    $db->exec("DELETE FROM cms_content_element WHERE code LIKE 'sxt-%'");
});
$db->exec("DELETE FROM cms_tree WHERE code='sxt-part'");
$db->exec("DELETE FROM cms_tree WHERE code LIKE 'sxt-%' AND code<>'sxt-live'");
finish();
