<?php
/**
 * Шапка и подвал через HTTP на двух типовых сайтах (example-area.php): 8096 — прежний выпуск ядра и темы, 8095 — новые без пакета, 8094 — новые с пакетом.
 *  1. Мест нет или они выключены: страница — байт в байт прежняя. Четыре вида шапки темы, custom, телефон, магазин, кабинет, проект со своим header.php.
 *  2. Места есть: своя шапка на обычных и особых страницах, а остальное — title, счётчики, окно заявки, панель администратора — на месте.
 *  3. Вход у каждого свой: гость и вошедший по очереди на одном кеше.
 */
require __DIR__.'/../engine/check.php';
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140';
const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148';
const ALL = [8096, 8095, 8094];

/** @param array<string, array{0: int, 1: string}> $urls @return array<string, array{0: int, 1: string, 2: string}> код, HTML, куда переадресован */
function fetch(string $host, array $urls, string $agent = PC, string $cookie = ''): array
{
    $multi = curl_multi_init();
    $handles = $result = [];
    foreach ($urls as $key => [$port, $path]) {
        $handles[$key] = $curl = curl_init("http://127.0.0.1:$port$path");
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Host: $host"], CURLOPT_USERAGENT => $agent, CURLOPT_TIMEOUT => 40] + ($cookie === '' ? [] : [CURLOPT_COOKIEFILE => "$cookie-$port", CURLOPT_COOKIEJAR => "$cookie-$port"]));
        curl_multi_add_handle($multi, $curl);
    }
    do {
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.2);
    } while ($active);
    foreach ($handles as $key => $curl) {
        $result[$key] = [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($curl), (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
        curl_multi_remove_handle($multi, $curl);
        curl_close($curl); // куки пишутся здесь
    }

    return $result;
}
function normal(string $html): string
{
    $html = withoutBoxes($html);
    // Кнопки страницы товара тема 2.2.1.37 выводит теми же тегами, отступы между ними другие.
    $html = preg_replace_callback('~<div class="buttons-row ">.*?Купить в 1 клик</button>~su', fn ($m) => preg_replace('~\s+~', ' ', $m[0]), $html);
    preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m);

    return preg_replace(['~/assets/[0-9a-f]{5,8}/~', '~([\w-]\.\w{2,5})\?v=\d+~', '~(unify-default-template-)[0-9a-f]{32}~', '~/uploads/og/../[0-9a-f]{32}~', '~(?<=/)[0-9a-f]{32}(?=/sx-file)~', '~"(code|id|shop_order_id|shop_user_id|created_at|updated_at|status_at|hash)":("[^"]*"|\d+)~'], ['/assets/X/', '$1?v=X', '$1X', '/uploads/og/X', 'X', '"$1":X'], isset($m[1]) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html);
}
$flush = function () {
    foreach (['new', 'off', 'base'] as $copy) {
        exec("rm -rf /app/$copy/frontend/runtime/cache");
    }
};
exec('php '.__DIR__.'/example-area.php 8094 2>&1', $out, $exit);
$exit === 0 or exit("FAIL сайты не собраны:\n".implode("\n", $out));
$siteId = fn (string $host) => (int) $db->query('SELECT cms_site_id FROM cms_site_domain WHERE domain='.$db->quote($host))->fetchColumn();
const COMPANY = 'romashka.localhost';
const SHOP = 'gvozd.localhost';
$company = $siteId(COMPANY);
$shop = $siteId(SHOP);
$path = fn (string $code) => "/$code-".$db->query('SELECT id FROM cms_content_element WHERE code='.$db->quote($code)." AND cms_site_id IN ($company, $shop)")->fetchColumn();
$places = fn (bool $on) => $db->exec('UPDATE cms_site_view_place SET is_active='.(int) $on." WHERE cms_site_id IN ($company, $shop)");
/** Тема сайта: код и настройки. */
$theme = function (int $site, string $code, array $config) use ($db): void {
    $db->prepare('UPDATE cms_theme SET code=?, config=? WHERE cms_site_id=?')->execute([$code, serialize($config + ['logo' => '', 'is_header_auth' => 1, 'is_show_search_block' => 1]), $site]);
};
// Счётчик просмотров у трёх копий общий: каждая показала бы своё число.
$db->exec('UPDATE cms_content SET is_count_views=0');
// Обычный посетитель с учётной записью и администратор: вход по ключу, файл login.php есть только на стенде.
$people = [];
foreach (['client' => 'user', 'admin' => 'root'] as $key => $role) {
    $db->prepare('INSERT INTO cms_user (auth_key, cms_site_id, first_name, last_name, is_active, password_hash) VALUES (?, ?, ?, ?, 1, ?)')->execute([bin2hex(random_bytes(16)), $company, 'Иннокентий', "Секретов-$key", 'x']);
    $people[$key] = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO auth_assignment (item_name, cms_user_id) VALUES (?, ?)')->execute([$role, $people[$key]]);
}
$before = [];
foreach (['new', 'off', 'base'] as $copy) {
    foreach (['login.json', 'login.php', 'file-session'] as $file) {
        $before["/app/$copy/$file"] = is_file("/app/$copy/$file") ? file_get_contents("/app/$copy/$file") : null;
    }
    file_put_contents("/app/$copy/login.json", json_encode($people));
    copy(__DIR__.'/login.php', "/app/$copy/login.php");
    touch("/app/$copy/file-session");
}
register_shutdown_function(function () use ($before) {
    foreach ($before as $file => $text) {
        $text === null ? @unlink($file) : file_put_contents($file, $text);
    }
});
$enter = function (string $who, array $ports = ALL): string {
    $jar = "/tmp/sx-jar-$who-".getmypid();
    foreach (fetch(COMPANY, array_combine($ports, array_map(fn ($port) => [$port, "/?stand-login=$who&go=/"], $ports)), PC, $jar) as $port => [$status]) {
        same(302, $status, "вход $who, $port");
    }

    return $jar;
};
$pages = ['/', '/uslugi/kvartiry', '/akciya', '/kontakty', '/ceny', $path('kak-myt-okna'), '/net-takoy', '/~login', '/~search?q=%D0%BE%D0%BA%D0%BD%D0%B0'];
$store = ['/', '/catalog/instrument', $path('tovar-690'), '/shop/cart', '/~search?q=%D0%BC%D0%BE%D0%BB%D0%BE%D1%82%D0%BE%D0%BA'];

$count = 0;
/** Все три копии отдают одно и то же. */
$equal = function (string $name, string $host, array $list, string $agent = PC, string $jar = '', string $must = '') use (&$count, $flush) {
    $flush();
    foreach ($list as $page) { // по одной: штатное меню темы кеширует HTML вместе с отметкой открытого пункта, и порядок страниц меняет вывод
        $got = fetch($host, array_combine(ALL, array_map(fn ($port) => [$port, $page], ALL)), $agent, $jar);
        [$status, $html] = $got[8096];
        ok($html !== '' && $status < 500, "$name $page: $status");
        ok($must === '' || str_contains($html, $must), "$name $page: нет «{$must}»");
        ok(!str_contains($html, 'sx-part-') && !str_contains($got[8094][1], 'sx-part-'), "$name $page: своя шапка");
        foreach ([8095 => 'без пакета', 8094 => 'с пакетом'] as $port => $with) {
            same($status, $got[$port][0], "$name $page $with");
            [$a, $b] = [normal($html), normal($got[$port][1])];
            if ($a !== $b) {
                $at = strspn($a ^ $b, "\0");
                throw new Exception("$name $page $with, байт $at:\n   ".substr($a, max(0, $at - 80), 200)."\n   ".substr($b, max(0, $at - 80), 200));
            }
        }
        $count++;
    }
};

test('areas.same', function () use ($places, $theme, $equal, $company, $shop, $pages, $store, $db, &$count) {
    $places(false);
    foreach (['v1' => 'v1', 'v2' => 'v2', 'v4' => 'v3'] as $header => $footer) {
        $theme($company, 'unify', ['header' => $header, 'footer' => $footer]);
        $equal("шапка $header", COMPANY, $header === 'v1' ? $pages : array_slice($pages, 0, 3), PC, '', '<header');
    }
    $theme($shop, 'unify_shop', ['header' => 'v5', 'footer' => 'v4']); // четвёртый вид работает только с темой магазина
    $equal('шапка v5', SHOP, array_slice($store, 0, 3), PC, '', '<header');
    $theme($shop, 'unify_shop', []);
    $equal('телефон', COMPANY, array_slice($pages, 0, 6), PHONE, '', 'sx-menu');
    $theme($company, 'unify', ['header' => 'custom', 'footer' => 'custom', 'header_custom_html' => "<header>\r\n<b title=\"<sx-\">Своя</b></header>", 'footer_custom_html' => '<footer><script>f("<b>")</script></footer>']);
    $equal('custom', COMPANY, array_slice($pages, 0, 6), PC, '', '<b title="<sx-">Своя</b>');
    foreach ([PC, PHONE] as $agent) {
        $equal('магазин', SHOP, $store, $agent, '', 'sx-top-cart');
    }
    echo "  | страниц без своих шапки и подвала совпало у трёх вариантов байт в байт: $count\n";
});
test('areas.same.cabinet', function () use ($places, $theme, $equal, $enter, $company, $pages) {
    $places(false);
    $theme($company, 'unify', ['header' => 'v1', 'footer' => 'v1', 'upa_layout' => 'site']);
    $jar = $enter('client');
    $equal('кабинет', COMPANY, ['/~upa/cms/upa-personal/view'], PC, $jar, 'id="sideNav"');
    $equal('вошедший', COMPANY, ['/', '/uslugi/kvartiry'], PC, $jar, 'js-header');
});
test('areas.same.project', function () use ($places, $theme, $company, $flush, $pages) {
    // Проект со своим header.php: место назначено, но файл проекта точку не спрашивает — страница прежняя.
    $places(true);
    $theme($company, 'app', []);
    $flush();
    foreach (['/', '/uslugi/kvartiry', '/net-takoy'] as $page) {
        $got = fetch(COMPANY, array_combine(ALL, array_map(fn ($port) => [$port, $page], ALL)));
        ok($got[8096][0] < 500 && !str_contains($got[8094][1], 'rm-head') && !str_contains($got[8094][1], 'rm-foot'), "$page {$got[8096][0]}: ".substr($got[8094][1], 0, 300));
        same([$got[8096][0], normal($got[8096][1])], [$got[8094][0], normal($got[8094][1])], $page);
    }
});
$own = function (string $html, string $prefix, string $page): void {
    same(1, preg_match_all("~class=\"$prefix-head[ \"]~", $html), "$page: своя шапка одна");
    foreach (["class=\"$prefix-foot\"" => 1, 'id="js-header"' => 0, 'class="sx-footer-wrapper"' => 0, 'id="sx-callback"' => 1, '<title>' => 1, 'id="sx-menu"' => 0, 'header.css' => 0] as $piece => $times) {
        same($times, substr_count($html, $piece), "$page: $piece");
    }
    ok(strpos($html, "class=\"$prefix-head") < strpos($html, "class=\"$prefix-foot\""), "$page: порядок");
    ok(str_contains(strstr($html, '</head>', true), '--site-color-primary') && str_contains(strstr($html, '</head>', true), "/uploads/site-blocks/$prefix-header"), "$page: палитра и стили");
};
test('areas.pages', function () use ($places, $theme, $flush, $company, $shop, $pages, $store, $own, $db) {
    $places(true);
    $theme($company, 'unify', ['header' => 'v2', 'footer' => 'v2']);
    // Счётчик из настроек поисковой оптимизации: от шапки он не зависит.
    $db->prepare("INSERT INTO cms_component_settings (component, cms_site_id, value) VALUES (?, ?, ?)")->execute(['skeeks\cms\seo\CmsSeoComponent', $company, json_encode(['countersContent' => '<!--stand-counter-->'])]);
    $flush();
    foreach ([PC, PHONE] as $agent) {
        foreach ([[COMPANY, 'rm', $pages], [SHOP, 'gv', $store]] as [$host, $prefix, $list]) {
            $status = fetch($host, array_combine($list, array_map(fn ($page) => [8094, $page], $list)), $agent);
            $was = fetch($host, array_combine($list, array_map(fn ($page) => [8095, $page], $list)), $agent);
            foreach ($status as $page => [$code, $html]) {
                same($was[$page][0], $code, $page);
                $own($html, $prefix, $page);
                $title = fn (string $text) => preg_match('~<title>.*?</title>~s', $text, $m) ? $m[0] : '';
                same($title($was[$page][1]), $title($html), "$page: title");
                $prefix === 'rm' and ok(str_contains($html, '<!--stand-counter-->') === str_contains($was[$page][1], '<!--stand-counter-->') && ($page !== '/' || str_contains($html, '<!--stand-counter-->')), "$page: счётчик");
                same($page === '/akciya' ? 0 : 1, substr_count($html, 'class="sx-part-search '), "$page: короткая шапка — только у своего раздела");
            }
        }
    }
    same('http://127.0.0.1:8094/o-kompanii', preg_replace('~//[^/:]+(:\d+)?/~', '//127.0.0.1:8094/', fetch(COMPANY, [[8094, '/uslugi/o-nas']])[0][2]), 'раздел-ссылка');
    // Товар и корзина магазина целы.
    [$product, $cart] = array_column(fetch(SHOP, [[8094, $store[2]], [8094, '/shop/cart']]), 1);
    ok(str_contains($product, 'Молоток') && preg_match('~690~', $product) && str_contains($product, 'application/ld+json') || str_contains($product, 'itemprop="price"'), 'товар');
    ok(str_contains($cart, 'Корзина'), 'корзина');
    // Нынешний запрос стоит в поле, вредный — текстом.
    $evil = fetch(COMPANY, [[8094, '/~search?q='.rawurlencode('"><script>hit()</script>[sx]w=form[/sx]<sx-block type="menu" view="rm-menu"></sx-block>')]])[0][1];
    $head = substr($evil, $at = strpos($evil, '<header class="rm-head"'), strpos($evil, '</header>', $at) - $at);
    ok(str_contains($head, '&quot;&gt;&lt;script&gt;hit()&lt;/script&gt;&#91;sx]w=form&#91;/sx]&lt;sx-block') && !str_contains($head, '<script>hit') && substr_count($head, 'data-sx-block="menu:') === 1, $head);
});
test('areas.leak', function () use ($places, $enter, $flush) {
    // Гость и вошедший по очереди на одном кеше: у каждого свой вход, и ничего личного у гостя.
    $places(true);
    $jar = $enter('client', [8094]);
    $flush();
    $login = fn (string $html) => preg_match('~<a class="sx-part-login (sx-part-login--\w+)[^>]*>([^<]*)~', $html, $m) ? [$m[1], $m[2]] : null;
    foreach (['/', '/uslugi/kvartiry', '/net-takoy'] as $page) {
        for ($i = 0; $i < 3; $i++) {
            $user = fetch(COMPANY, [[8094, $page]], PC, $jar)[0][1];
            $guest = fetch(COMPANY, [[8094, $page]])[0][1];
            same([['sx-part-login--user', 'Личный кабинет'], ['sx-part-login--guest', 'Войти']], [$login($user), $login($guest)], "$page, заход $i");
            $head = substr($user, $at = strpos($user, '<header class="rm-head"'), strpos($user, '</header>', $at) - $at);
            ok(!preg_match('~Иннокентий|Секретов~u', $head.$guest), "$page: имя");
        }
    }
});
test('areas.kept', function () use ($places, $enter, $flush) {
    // Собранная шапка в кеше сайта: гость, вошедший, компьютер, телефон, два сайта и просмотр адреса с запросом — вперемешку и разом, на одном кеше.
    // Каждый показ сверяется с показом на пустом кеше.
    $places(true);
    $jar = $enter('client', [8094]);
    $cut = function (string $html): string {
        $piece = fn (string $tag, string $class) => ($at = strpos($html, "class=\"$class\"")) === false && ($at = strpos($html, "class=\"$class ")) === false ? '' : substr($html, $at, strpos($html, "</$tag>", $at) - $at);
        return implode("\n", [$piece('header', 'rm-head'), $piece('header', 'gv-head'), $piece('footer', 'rm-foot'), $piece('footer', 'gv-foot')]);
    };
    $cases = [];
    foreach (['/', '/uslugi/kvartiry', '/uslugi', '/ceny', '/net-takoy', '/uslugi/net-takoy', '/~search?q=okna', '/~search?q=dveri'] as $page) {
        foreach ([[PC, ''], [PHONE, ''], [PC, $jar]] as [$agent, $cookie]) {
            $cases[] = [COMPANY, $page, $agent, $cookie];
        }
    }
    $cases[] = [SHOP, '/', PC, ''];
    $cases[] = [SHOP, '/net-takoy', PHONE, ''];
    $right = [];
    foreach ($cases as $i => [$host, $page, $agent, $cookie]) {
        $flush();
        $right[$i] = $cut(fetch($host, [[8094, $page]], $agent, $cookie)[0][1]);
        ok(strlen($right[$i]) > 500, "$page: своей шапки нет");
    }
    ok($right[0] !== $right[2] && $right[18] !== $right[21], 'вход и запрос у шапок разные');
    $flush();
    mt_srand(11);
    for ($round = 0; $round < 6; $round++) {
        $order = array_keys($cases);
        shuffle($order);
        foreach (array_chunk($order, 6) as $few) { // шесть запросов разом: на пустом кеше шапку собирают сразу несколько процессов
            $multi = curl_multi_init();
            $handles = [];
            foreach ($few as $i) {
                [$host, $page, $agent, $cookie] = $cases[$i];
                $handles[$i] = $curl = curl_init("http://127.0.0.1:8094$page");
                curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Host: $host"], CURLOPT_USERAGENT => $agent, CURLOPT_TIMEOUT => 40] + ($cookie === '' ? [] : [CURLOPT_COOKIEFILE => "$cookie-8094"]));
                curl_multi_add_handle($multi, $curl);
            }
            do {
                curl_multi_exec($multi, $active);
                curl_multi_select($multi, 0.2);
            } while ($active);
            foreach ($handles as $i => $curl) {
                $html = $cut((string) curl_multi_getcontent($curl));
                $at = strspn($html ^ $right[$i], "\0");
                ok($html === $right[$i], "круг $round, ".implode(' ', array_slice($cases[$i], 0, 2)).($cases[$i][3] === '' ? ' гость' : ' вошедший')."\n   ".substr($right[$i], max(0, $at - 80), 200)."\n   ".substr($html, max(0, $at - 80), 200));
            }
        }
    }
});
test('areas.cabinet', function () use ($places, $theme, $company, $enter, $own, $flush) {
    $places(true);
    $theme($company, 'unify', ['upa_layout' => 'site']); // кабинет в оформлении сайта; отдельная оболочка кабинета шапку сайта не выводит
    $flush();
    [$status, $html] = fetch(COMPANY, [[8094, '/~upa/cms/upa-personal/view']], PC, $enter('client', [8094]))[0];
    same(200, $status, substr($html, 0, 300));
    ok(str_contains($html, 'rm-head'), 'своей шапки нет: '.substr((string) strstr($html, '<body'), 0, 1500));
    $own($html, 'rm', 'кабинет');
    ok(str_contains($html, 'id="sideNav"') && str_contains($html, 'sx-part-login--user'), 'меню кабинета и вход');
});
test('areas.toolbar', function () use ($places, $enter) {
    // Панель администратора выводит ядро: своя шапка её не отнимает.
    $places(true);
    $jar = $enter('admin', [8094, 8095]);
    $got = fetch(COMPANY, [8094 => [8094, '/uslugi/kvartiry'], 8095 => [8095, '/uslugi/kvartiry']], PC, $jar);
    $panel = fn (string $html) => substr_count($html, 'id="sx-cms-toolbar"');
    ok($panel($got[8095][1]) > 0, 'на стенде панели нет: проверять нечего');
    same($panel($got[8095][1]), $panel($got[8094][1]));
    ok(str_contains($got[8094][1], 'rm-head'), 'своя шапка');
});
$db->exec("DELETE FROM cms_component_settings WHERE cms_site_id=$company");
array_map('unlink', glob('/tmp/sx-jar-*-'.getmypid().'-*') ?: []);
exec('php '.__DIR__.'/example-area.php 8094 2>&1'); // сайты снова такие, как их смотрят в браузере
finish();
