<?php
/**
 * «Весь сайт одним набором» на двух типовых сайтах без своих файлов (example-area.php): компания на стандартной теме и магазин. Всё — только инструментами API
 * через HTTP: шапка, подвал, страница из секций, страница записи, карточки, палитра и общий CSS собраны в набор, просмотрены по ссылкам, опубликованы и возвращены.
 *   php whole.php                 сценарий, после возврата страницы прежние до байта
 *   php whole.php example 8154    оставить оба сайта собранными и напечатать адреса
 */
require __DIR__.'/http.php';
$example = ($argv[1] ?? '') === 'example';
$port = (int) ($argv[2] ?? 8094);
$hook(null);
$plan = sys_get_temp_dir().'/whole-'.getmypid().'.json';
exec('php '.__DIR__."/example-area.php $port $plan 2>&1", $out, $exit);
$exit === 0 or exit("FAIL сайты не собраны:\n".implode("\n", $out));
$plan = json_decode(file_get_contents($plan), true, 64, JSON_THROW_ON_ERROR);
$db->createCommand('UPDATE cms_content SET is_count_views=0')->execute();
$flush = fn () => exec('rm -rf /app/new/frontend/runtime/cache');
$flush();
$id = fn (string $sql) => (int) $db->createCommand($sql)->queryScalar();
$sites = [];
foreach (['romashka.localhost', 'gvozd.localhost'] as $host) {
    $site = $id("SELECT cms_site_id FROM cms_site_domain WHERE domain='$host'");
    $sites[$host] = $plan[$site] + ['site' => $site, 'theme' => $id("SELECT id FROM cms_theme WHERE cms_site_id=$site AND is_active=1")];
}
/** Страница этого сайта. @return array{0: int, 1: string, 2: string} */
$get = fn (string $host, string $path, array $options = []) => http($path, $options + [CURLOPT_HTTPHEADER => ["Host: $host:$port"]]);
$api = function (string $host, string $tool, array $arguments = [], ?string $key = null, int $status = 200) use ($token, $port): array {
    [$code, $body] = http("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments ?: new stdClass, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ["Host: $host:$port", 'Content-Type: application/json', 'Authorization: Bearer '.($key ?? $token)]]);
    same($status, $code, "$tool: $body");
    $answer = json_decode($body, true, 64, JSON_THROW_ON_ERROR);

    return $status === 200 ? $answer['data'] : $answer;
};
/** Без того, что у каждого ответа своё: ключ формы и номер заказа новой корзины. */
$csrf = fn (string $html) => preg_replace('~"(code|id|shop_order_id|shop_user_id|created_at|updated_at|status_at|hash)":("[^"]*"|\d+)~', '"$1":0', preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html);
/** Байт в байт; первое расхождение — с соседним текстом. */
$equal = function (array $was, array $now, string $what): void {
    foreach ($now as $page => [$status, $html]) {
        if ([$status, $html] !== $was[$page]) {
            $at = strspn($html ^ $was[$page][1], "\0");
            throw new Exception("$page — $what, байт $at:\n   ".substr($was[$page][1], max(0, $at - 80), 200)."\n   ".substr($html, max(0, $at - 80), 200));
        }
    }
};
/** Набор со всем сайтом. */
$build = function (string $host) use ($api, $sites, $id): int {
    ['site' => $site, 'views' => $views, 'places' => $places, 'theme' => $theme] = $sites[$host];
    $set = $api($host, 'cms_change_set_save', ['name' => 'Весь сайт '.bin2hex(random_bytes(3))])['change_set']['id'];
    $of = ['change_set_id' => $set];
    // Места раньше шаблонов быть не могут — шаблон ещё неизвестен, а порядок самих шаблонов ничего не решает.
    foreach (array_reverse($views) as $view) {
        $saved = $api($host, 'cms_view_draft_save', $of + ['name' => ($name = ['header' => 'Шапка', 'footer' => 'Подвал'][$view['purpose']] ?? $view['code']) === 'Шапка' && str_contains($view['code'], 'short') ? 'Короткая шапка' : $name] + array_filter($view, fn ($value) => $value !== ''));
        same([], $saved['issues'], $view['code']);
        same([], array_diff(array_column($saved['advice'] ?? [], 'code'), ['view.unknown', 'view.draft', 'area.menu']), "$view[code]: ".json_encode($saved['advice'] ?? [], JSON_UNESCAPED_UNICODE));
    }
    foreach ($places as $place) {
        same(true, $api($host, 'cms_view_place_set', $of + ['place' => $place['area'], 'view' => $place['code']] + ($place['section'] ? ['section' => $place['section']] : []))['changed']);
    }
    // Страница из секций вместо главной, палитра и общий CSS.
    $home = $id("SELECT id FROM cms_tree WHERE cms_site_id=$site AND level=0");
    $sections = ['hero' => '<section class="ws-hero"><h1>Собрано через API</h1><p>Первый экран страницы из секций.</p></section>', 'more' => '<section class="ws-more"><sx-block type="section" parent="'.($site === reset($sites)['site'] ? 'uslugi' : 'catalog').'" view="ws-card"></sx-block></section>'];
    $api($host, 'cms_view_draft_save', $of + ['code' => 'ws-card', 'name' => 'Карточка раздела', 'source' => 'section', 'parts' => ['wrapper' => '<h2>Разделы</h2><div class="ws-cards">{{ items }}</div>', 'item' => '<a class="ws-card" href="{{ item.url }}">{{ item.name }}</a>', 'css' => '.ws-cards{display:flex;flex-wrap:wrap;gap:16px}.ws-card{padding:24px;border-radius:12px;background:var(--site-color-bg-alt,#f3f5f6);color:inherit}']]);
    foreach ($sections as $code => $html) {
        $api($host, 'cms_section_save', $of + ['tree_id' => $home, 'code' => $code, 'name' => $code, 'html' => $html]);
    }
    $api($host, 'cms_tree_update', $of + ['id' => $home, 'view_file' => 'site-sections']);
    if ($site === reset($sites)['site']) {
        same([], $api($host, 'cms_view_draft_save', $of + ['code' => 'ws-post', 'name' => 'Страница статьи', 'purpose' => 'page', 'with' => ['content' => 'news'], 'parts' => ['item' => '<article class="ws-post">{% part "breadcrumbs" %}<h1>{{ item.name }}</h1>{% part "text" %}</article>{% part "schema", type: "article" %}']])['issues']);
        $api($host, 'cms_view_place_set', $of + ['content' => 'news', 'view' => 'ws-post']);
    }
    $api($host, 'cms_theme_update', $of + ['id' => $theme, 'config' => ['main_theme_color1' => '#0a7d55']]);
    $api($host, 'cms_site_asset_save', $of + ['kind' => 'css', 'text' => '.ws-hero,.ws-more,.ws-post{max-width:1200px;margin:0 auto;padding:48px 16px;box-sizing:border-box}.ws-hero h1{color:var(--site-color-primary)}']);

    return $set;
};
$state = fn (string $host, int $set) => $api($host, 'cms_change_set_diff', ['change_set_id' => $set])['change_set']['change_set_state'];
$pages = ['romashka.localhost' => ['/', '/uslugi/kvartiry', '/akciya', '/kontakty', '/uslugi/o-nas', '/net-takoy', '/~login', '/~search?q=%D0%BE%D0%BA%D0%BD%D0%B0'], 'gvozd.localhost' => ['/', '/catalog/instrument', '/shop/cart', '/net-takoy', '/~search?q=%D0%BC%D0%BE%D0%BB%D0%BE%D1%82%D0%BE%D0%BA']];
$pages['romashka.localhost'][] = $post = '/kak-myt-okna-'.$id("SELECT id FROM cms_content_element WHERE cms_site_id={$sites['romashka.localhost']['site']} LIMIT 1");
$pages['gvozd.localhost'][] = '/tovar-690-'.$id("SELECT id FROM cms_content_element WHERE cms_site_id={$sites['gvozd.localhost']['site']} AND code='tovar-690'");
if ($example) {
    foreach (array_keys($sites) as $host) {
        $set = $build($host);
        $check = $api($host, 'cms_change_set_validate', ['change_set_id' => $set]);
        $check['valid'] or exit(json_encode($check, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $api($host, 'cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state($host, $set)]);
        echo "Собрано через API, набор #$set:\n";
        foreach ($pages[$host] as $page) {
            echo "  http://$host:$port".urldecode($page)."\n";
        }
    }
    exit;
}
$mine = ['romashka.localhost' => ['rm-head', 'rm-foot'], 'gvozd.localhost' => ['gv-head', 'gv-foot']];
foreach ($pages as $host => $list) {
    test("whole.$host", function () use ($host, $list, $get, $api, $csrf, $build, $state, $mine, $other, $db, $sites, $post, $equal) {
        // Два прохода: первый наполняет кеш темы, со второго страница повторяется.
        $see = function () use ($get, $host, $list, $csrf): array {
            $result = [];
            foreach ([1, 2] as $pass) {
                foreach ($list as $page) {
                    [$status, $html] = $get($host, $page);
                    $result[$page] = [$status, $csrf($html)];
                }
            }

            return $result;
        };
        $before = $see();
        [$head, $foot] = $mine[$host];
        foreach ($before as $page => [$status, $html]) {
            ok($status < 500 && !str_contains($html, "\"$head"), "$page сначала штатная: $status");
        }
        $set = $build($host);
        $equal($before, $see(), 'черновики сайта не меняют');
        $check = $api($host, 'cms_change_set_validate', ['change_set_id' => $set]);
        same([true, [], []], [$check['valid'], $check['errors'], $check['warnings']]);
        ok(in_array('весь сайт', array_column($check['areas'], 'where'), true), json_encode($check['areas'], JSON_UNESCAPED_UNICODE));
        // Просмотр: главная, внутренняя, запись, страница без раздела — по готовым ссылкам, любая другая — по адресу.
        $links = array_column($api($host, 'cms_change_set_preview', ['change_set_id' => $set])['links'], 'url');
        ok(count($links) >= 4, implode("\n", $links));
        foreach (array_filter($list, fn ($page) => $page !== '/uslugi/o-nas') as $page) {
            $links[] = $api($host, 'cms_change_set_preview', ['change_set_id' => $set, 'url' => $page])['links'][0]['url'];
        }
        foreach ($links as $link) {
            $path = preg_replace('~^https?://[^/]+~', '', $link);
            // Кто бы ни открыл ссылку, вход там — как у гостя.
            [$status, $html, $headers] = $get($host, $path, [CURLOPT_COOKIE => 'PHPSESSID=x; _identity=y']);
            ok(in_array($status, [200, 404], true) && str_contains($html, "\"$head") && str_contains($html, "\"$foot"), "$status $path: ".substr(strip_tags($html), 0, 200));
            ok(stripos($headers, 'no-store') !== false && !str_contains($html, 'sx-part-login--user') && !str_contains($html, 'sx-preview='), $path);
            ok(str_contains($html, '#0a7d55'), "$path: палитра из набора");
        }
        $equal($before, $see(), 'просмотр ничего не оставил в общем кеше');
        // Чужая подпись: та же ссылка на другую страницу шапки не покажет.
        ok(!str_contains($get($host, '/net-takoy-2?'.explode('?', end($links))[1])[1], "\"$head"), 'подпись не от этой страницы');

        $done = $api($host, 'cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state($host, $set)]);
        same(true, $done['changed']);
        $after = $see();
        foreach ($after as $page => [$status, $html]) {
            same($before[$page][0], $status, $page);
            $page === '/uslugi/o-nas' or ok(str_contains($html, "\"$head") && str_contains($html, "\"$foot") && str_contains($html, '#0a7d55') && substr_count($html, '<title>') === 1, $page);
        }
        ok(str_contains($after['/'][1], 'Собрано через API') && str_contains($after['/'][1], 'class="ws-card"'), 'страница из секций');
        if ($host === 'romashka.localhost') {
            ok(str_contains($after[$post][1], 'class="ws-post"'), 'страница записи');
            ok(str_contains($after['/akciya'][1], 'rm-head--short') && !str_contains($after['/'][1], 'rm-head--short'), 'короткая шапка у раздела');
            ok(str_contains($after['/'][1], '© '.(new DateTime('now', new DateTimeZone('Europe/Moscow')))->format('Y').' Ромашка') && !str_contains($after['/'][1], 'skeeks.com/img/logo'), 'год и логотип');
            [$logo, $light] = array_values(array_intersect_key(unserialize($db->createCommand('SELECT config FROM cms_theme WHERE id='.$sites[$host]['theme'])->queryScalar()), ['logo' => 1, 'footer_logo' => 1]));
            foreach ([$logo, $light] as $src) {
                ok(str_contains($after['/'][1], pathinfo($src, PATHINFO_FILENAME)), "логотип $src");
            }
        }
        // Возврат: прав на скрипты он не требует — кода темы и набора нет.
        $back = $api($host, 'cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], $other);
        same([true, 'returned'], [$back['changed'], $back['change_set']['status']], json_encode($back, JSON_UNESCAPED_UNICODE));
        $equal($before, $see(), 'после возврата прежняя');
        echo '  | '.$host.': '.count($sites[$host]['views'])." шаблонов, ".count($links)." просмотров, ".count($list)." страниц до и после — байт в байт\n";
    });
}
finish();
