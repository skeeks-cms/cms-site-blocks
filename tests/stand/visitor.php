<?php
/**
 * Что видит посетитель, через HTTP на типовом сайте компании (example-area.php): 8094 — с пакетом блоков, 8095 — без него, 8096 — прежний выпуск.
 *  1. Блок в заголовке и описании: на <title>, описании, Open Graph и карточке ссылки — текст; без пакета и там, где блоков нет (сохранённый фильтр), — запасной.
 *  2. Телефон, почта, адрес и соцсеть, скрытые через API, пропадают сразу: из шапок темы, контактов, микроразметки, своей шапки, собранной в кеше, и заголовка.
 *  3. Адрес без точки: страница контактов работает, карты без точек нет.
 */
exec('php '.__DIR__.'/example-area.php 8094 2>&1', $out, $exit);
$exit === 0 or exit("FAIL сайты не собраны:\n".implode("\n", $out));
require __DIR__.'/http.php';
const HOST = 'romashka.localhost';
$siteId = (int) $db->createCommand('SELECT cms_site_id FROM cms_site_domain WHERE domain=:d', [':d' => HOST])->queryScalar();
$db->createCommand('UPDATE cms_content SET is_count_views=0')->execute();
$flush = function (): void {
    foreach (['new', 'off', 'base'] as $copy) {
        exec("rm -rf /app/$copy/frontend/runtime/cache");
    }
};
/** @return array<int, string> порт => страница */
$open = function (string $path, array $ports = [8094, 8095]): array {
    $multi = curl_multi_init();
    $handles = $result = [];
    foreach ($ports as $port) {
        curl_setopt_array($handles[$port] = curl_init("http://127.0.0.1:$port$path"), [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: '.HOST], CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 40]);
        curl_multi_add_handle($multi, $handles[$port]);
    }
    do {
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.2);
    } while ($active);
    foreach ($handles as $port => $curl) {
        $result[$port] = (string) curl_multi_getcontent($curl);
        same(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), "$port $path: ".substr(strip_tags($result[$port]), 0, 300));
    }

    return $result;
};
/** Заголовок, описание и Open Graph — уже раскодированные. */
$head = function (string $html): array {
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8">'.$html, LIBXML_NOERROR);
    $xpath = new DOMXPath($document);
    $get = fn (string $path) => $xpath->query($path)->item(0)?->nodeValue;

    return ['title' => $get('//head/title'), 'og:title' => $get('//meta[@property="og:title"]/@content'), 'description' => $get('//meta[@name="description"]/@content'), 'og:description' => $get('//meta[@property="og:description"]/@content')];
};
$tree = fn (string $code) => (int) $db->createCommand('SELECT id FROM cms_tree WHERE cms_site_id=:s AND code=:c', [':s' => $siteId, ':c' => $code])->queryScalar();
$post = $db->createCommand("SELECT id FROM cms_content_element WHERE cms_site_id=$siteId AND code='kak-myt-okna'")->queryScalar();
$root = (int) $db->createCommand("SELECT id FROM cms_tree WHERE cms_site_id=$siteId AND level=0")->queryScalar();
$places = fn (bool $on) => $db->createCommand('UPDATE cms_site_view_place SET is_active='.(int) $on." WHERE cms_site_id=$siteId")->execute();
// Пятый вид шапки работает только с темой магазина.
$theme = fn (string $header) => $db->createCommand()->update('cms_theme', ['code' => $header === 'v5' ? 'unify_shop' : 'unify', 'config' => serialize(['header' => $header, 'footer' => 'v1', 'yandex_map' => '', 'logo' => '', 'is_header_auth' => 1, 'is_show_search_block' => 1])], ['cms_site_id' => $siteId])->execute();
$phone = '+7 495 000-11-22'; // так его записывает сама модель при любой правке
$db->createCommand()->update('cms_site_phone', ['value' => $phone], ['cms_site_id' => $siteId])->execute();
$tag = '<sx-block type="contacts" view="rm-phone">на странице «Контакты»</sx-block>';
// Заголовки и описания с блоком — у раздела, главной и записи.
foreach (['cms_tree' => [$tree('kontakty'), $root], 'cms_content_element' => [$post]] as $table => $ids) {
    $db->createCommand()->update($table, ['meta_title' => "A \"Б\" & В: $tag", 'meta_description' => "<b>Звоните</b> $tag"], ['id' => $ids])->execute();
}
$list = fn (string $kind) => $rest("cms_site_{$kind}_list", ['cms_site_id' => $siteId])['items'];
$show = fn (string $kind, int $id, bool $on) => $rest("cms_site_{$kind}_update", ['cms_site_id' => $siteId, 'id' => $id, 'is_active' => $on]);

test('visitor.meta', function () use ($post, $open, $head, $flush, $phone, $places, $theme) {
    $places(false);
    $theme('v1');
    $flush();
    foreach (['/kontakty', '/', "/kak-myt-okna-$post"] as $path) {
        foreach ($open($path) as $port => $html) {
            $says = $port === 8094 ? $phone : 'на странице «Контакты»';
            same(['title' => $title = "A \"Б\" & В: $says", 'og:title' => $title, 'description' => "Звоните $says", 'og:description' => "Звоните $says"], array_map(fn ($text) => trim((string) $text), $head($html)), "$port $path");
            ok(!str_contains((string) strstr($html, '</head>', true), 'sx-block'), "$port $path: тег в <head>");
        }
    }
    // Ничего, кроме текста, на странице от этого не осталось: ни палитры, ни стилей шаблона.
    $with = $open('/kontakty', [8094])[8094];
    ok(!str_contains($with, '/uploads/site-blocks/') && !str_contains($with, 'site-palette'), 'страница блоков не показывала');
});
test('visitor.card', function () use ($db, $root, $open, $flush, $tag, $rest, $list, $siteId, $phone) {
    // Карточка ссылки главной рисуется с её заголовком: сменили телефон — карточка другая.
    $card = fn () => preg_match('~og:image" content="([^"]+)~', $open('/', [8094])[8094], $m) ? $m[1] : null;
    $row = $list('phone')[0];
    $first = $card();
    ok($first !== null, 'карточки нет');
    $rest('cms_site_phone_update', ['cms_site_id' => $siteId, 'id' => $row['id'], 'value' => '+7 (495) 000-11-33']);
    ok($card() !== $first, 'заголовок карточки — не тот, что на странице');
    $rest('cms_site_phone_update', ['cms_site_id' => $siteId, 'id' => $row['id'], 'value' => $phone]);
    same($first, $card());
});
test('visitor.attack', function () use ($db, $open, $head, $flush, $siteId, $phone) {
    $evil = '"></title><script>hit()</script>';
    $db->createCommand()->update('cms_site_phone', ['value' => $evil], ['cms_site_id' => $siteId])->execute();
    $flush();
    $html = $open('/kontakty', [8094])[8094];
    same("A \"Б\" & В: $evil", $head($html)['title']);
    ok(!str_contains((string) strstr($html, '</head>', true), '<script>hit()'), 'код в <head>');
    $db->createCommand()->update('cms_site_phone', ['value' => $phone], ['cms_site_id' => $siteId])->execute();
    $flush();
});
test('visitor.filter', function () use ($db, $open, $head, $flush, $siteId, $tree, $tag) {
    // Сохранённый фильтр блоков в заголовке не показывает, но и тега посетитель не видит.
    $db->createCommand()->insert('cms_saved_filter', ['cms_site_id' => $siteId, 'cms_tree_id' => $tree('ceny'), 'short_name' => 'Фильтр', 'seo_h1' => 'Фильтр', 'code' => 'stand-filter', 'meta_title' => "Фильтр: $tag", 'meta_description' => "Описание: $tag", 'country_alpha2' => 'RU'])->execute();
    $id = (int) $db->lastInsertID;
    $flush();
    foreach ($open("/stand-filter-f$id") as $port => $html) {
        same(['Фильтр: на странице «Контакты»', 'Фильтр: на странице «Контакты»', 'Описание: на странице «Контакты»', 'Описание: на странице «Контакты»'], array_values(array_map(fn ($text) => trim((string) $text), $head($html))), (string) $port);
    }
    $db->createCommand()->delete('cms_saved_filter', ['id' => $id])->execute();
});
test('visitor.hidden', function () use ($db, $open, $flush, $places, $theme, $list, $show, $rest, $siteId, $phone, $head) {
    $digits = '000-11-22';
    $rest('cms_site_social_create', ['cms_site_id' => $siteId, 'social_type' => 'vk', 'url' => 'https://vk.com/stand-visitor']);
    $texts = ['phone' => $digits, 'email' => 'hello@example.test', 'address' => 'ул. Примерная, 5', 'social' => 'vk.com/stand-visitor'];
    foreach (['v1' => false, 'v2' => false, 'v4' => false, 'v5' => false, 'своя' => true] as $header => $own) {
        $places($own);
        $theme($own ? 'v1' : $header);
        $flush();
        $see = function () use ($open): array {
            $pages = [];
            foreach (['/kontakty', '/uslugi/kvartiry'] as $path) {
                foreach ($open($path) as $port => $html) {
                    $pages["$port $path"] = preg_replace(['~csrf-token" content="[^"]+~', '~name="_csrf[^>]+~', '~[0-9a-f]{32}~', '~\?v=\d+~', '~"(code|id|shop_order_id|shop_user_id|created_at|updated_at|status_at|hash)":("[^"]*"|\d+)~'], '', $html);
                }
            }

            return $pages;
        };
        $see();
        $before = $see();
        foreach ($texts as $kind => $text) {
            $seen = array_keys(array_filter($before, fn ($html) => str_contains($html, $text)));
            $kind === 'social' or ok((bool) $seen, "$header $kind: на сайте его и не было");
            $id = (int) array_values(array_filter($list($kind), fn ($row) => str_contains((string) ($row['value'] ?? $row['url']), $text)))[0]['id'];
            $show($kind, $id, false);
            // Кеш сайта без пакета свой: на настоящем сайте он один, поэтому здесь сбрасывается только он.
            exec('rm -rf /app/off/frontend/runtime/cache');
            foreach ($see() as $page => $html) {
                ok(!str_contains($html, $text), "$header $page: скрытое видно — ".substr($html, max(0, strpos($html, $text) - 200), 300));
            }
            $kind === 'phone' and same('A "Б" & В: на странице «Контакты»', trim((string) $head($open('/kontakty', [8094])[8094])['title']), 'в заголовке — запасной текст');
            $show($kind, $id, true);
            exec('rm -rf /app/off/frontend/runtime/cache');
            same(true, $before === ($after = $see()), "$header $kind: показано снова — страницы прежние".(function () use ($before, $after) {
                foreach ($before as $page => $html) {
                    if ($html !== $after[$page]) {
                        $at = strspn($html ^ $after[$page], "\0");

                        return "\n$page\n".substr($html, max(0, $at - 80), 200)."\n---\n".substr($after[$page], max(0, $at - 80), 200);
                    }
                }
            })());
        }
    }
});
test('visitor.point', function () use ($open, $places, $theme, $flush, $list, $rest, $siteId, $db) {
    $places(false);
    $theme('v1');
    $flush();
    $address = $list('address')[0];
    $map = fn (string $html) => str_contains($html, 'YaPluginDealer');
    same([true, true], array_values(array_map($map, $open('/kontakty'))), 'точка есть — карта есть');
    $rest('cms_site_address_update', ['cms_site_id' => $siteId, 'id' => $address['id'], 'latitude' => null, 'longitude' => null]);
    foreach (['contacts', 'contacts-list'] as $view) {
        $db->createCommand()->update('cms_tree', ['view_file' => $view], ['cms_site_id' => $siteId, 'code' => 'kontakty'])->execute();
        $flush();
        foreach ($open('/kontakty') as $port => $html) {
            ok(!$map($html) && str_contains($html, 'ул. Примерная, 5'), "$port $view: адрес есть, карты нет");
        }
    }
});
exec('php '.__DIR__.'/example-area.php 8094 2>&1'); // сайты снова такие, как их смотрят в браузере
finish();
