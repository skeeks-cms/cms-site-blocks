<?php
/**
 * Страница «Дилеры» через HTTP (example-dealers.php): набор «шаблоны, страницы, общий CSS» просмотрен, опубликован и возвращён, страницы после возврата — прежние
 * до байта; правка записи и общего фрагмента видна сразу везде; ключа карт нет ни в ответах API, ни в журнале.
 */
require __DIR__.'/../engine/check.php';
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
const HOST = 'romashka.localhost:8094';
const SECRET = 'stand-secret-map-key';
exec('php '.__DIR__.'/example-dealers.php 8094 json 2>&1', $out, $exit);
$exit === 0 or exit("FAIL сайт не собран:\n".implode("\n", $out));
$made = json_decode(end($out), true, 16, JSON_THROW_ON_ERROR);
$db->exec('UPDATE cms_content SET is_count_views=0');
$db->prepare("INSERT INTO cms_component_settings (component, value, cms_site_id) VALUES ('skeeks\\\\cms\\\\ya\\\\map\\\\YaMapComponent', ?, ?)")->execute([json_encode(['api_key' => SECRET]), $made['site']]);
exec('rm -rf /app/new/frontend/runtime/cache');
/** @return array{0: int, 1: string} */
function get(string $path, array $more = [], string $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140'): array
{
    $curl = curl_init('http://127.0.0.1:8094'.$path);
    curl_setopt_array($curl, $more + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: '.HOST], CURLOPT_USERAGENT => $agent, CURLOPT_TIMEOUT => 30]);
    $html = (string) curl_exec($curl);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $html];
}
$answers = '';
$api = function (string $tool, array $arguments = []) use ($made, &$answers): array {
    [$code, $body] = get("/cms/rest-api/tools/$tool", [CURLOPT_POSTFIELDS => json_encode($arguments, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Host: '.HOST, 'Content-Type: application/json', 'Authorization: Bearer '.$made['token']]]);
    same(200, $code, "$tool: $body");
    $answers .= $body;

    return json_decode($body, true, 64, JSON_THROW_ON_ERROR)['data'];
};
$state = fn () => $api('cms_change_set_diff', ['change_set_id' => $made['set']])['change_set']['change_set_state'];
$see = function (): array {
    $result = [];
    foreach ([1, 2] as $pass) {
        foreach (['/', '/uslugi/kvartiry', '/dilery', '/dilery-slayder', '/v-obertke', '/net-takoy', '/~search?q=окна'] as $path) {
            [$status, $html] = get($path);
            $result[$path] = [$status, preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html];
        }
    }

    return $result;
};
$cards = fn (string $html) => preg_match_all('~<article data-sx-item="content_element:(\d+)" class="card"~', $html, $m) ? array_map('intval', $m[1]) : [];
$buttons = fn (string $html) => preg_match_all('~class="sx-part-choices__button"[^>]*>([^<]*)<~', $html, $m) ? $m[1] : [];
$points = fn (string $html) => preg_match('~data-sx-points="([^"]+)"~', $html, $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true) : [];

test('dealers.set', function () use ($api, $made, $state, $see, $cards, $buttons, $points) {
    $before = $see();
    ok(str_contains($before['/dilery'][1], 'Скоро') && !str_contains($before['/dilery'][1], 'sx-part-choices'), 'черновик на сайте');
    // Просмотр: части, скрипты и стили из набора, формы выключены.
    [$status, $html] = get(preg_replace('~^https?://[^/]+~', '', $made['preview']));
    same(200, $status);
    same([7, ['Все города', 'Казань', 'Москва', 'Рязань', 'Тверь'], 5], [count($cards($html)), $buttons($html), count($points($html))]);
    ok(str_contains($html, 'choices.js') && str_contains($html, 'map.js') && str_contains($html, 'sx-form2-off') && str_contains($html, '--sx-map-height:360px') && !str_contains($html, 'form2/backend/submit'), 'просмотр');
    same($before, $see(), 'просмотр ничего не оставил');
    $api('cms_change_set_publish', ['change_set_id' => $made['set'], 'change_set_state' => $state()]);
    $after = $see();
    same([7, 7], [count($cards($after['/dilery'][1])), count($cards($after['/dilery-slayder'][1]))]);
    ok(str_contains($after['/dilery-slayder'][1], 'cards-slider__track') && !str_contains($after['/dilery-slayder'][1], 'sx-part-map') && !str_contains($after['/dilery-slayder'][1], 'map.js'), 'слайдер');
    ok(!str_contains($after['/v-obertke'][1], 'choices.js') && !str_contains($after['/v-obertke'][1], 'list.css'), 'скрипты частей на странице без частей');
    // Возврат — и обратно.
    $api('cms_change_set_publish', ['change_set_id' => $made['set'], 'revert' => true]);
    foreach ($see() as $path => $page) {
        same(md5(implode($before[$path])), md5(implode($page)), "после возврата $path не прежняя");
    }
});

test('dealers.live', function () use ($api, $made, $cards, $buttons, $points, $db) {
    foreach ([['dealer-card', 1], ['dealers-map', 1], ['dealers-slider', 1]] as [$code, $version]) {
        $api('cms_view_publish', ['code' => $code, 'version' => $version, 'current_version' => 0]);
    }
    foreach (['dilery' => 'dealers-map', 'dilery-slayder' => 'dealers-slider'] as $page => $view) {
        $api('cms_tree_update', ['id' => $made['pages'][$page], 'description_full' => '<main><sx-block type="content" content="dealers" limit="200" view="'.$view.'"></sx-block></main>']);
    }
    [$map, $slider] = [get('/dilery')[1], get('/dilery-slayder')[1]];
    same([7, 7], [count($cards($map)), count($cards($slider))]);
    // Правка записи: город, адрес и точка — сразу в списке, кнопках и на карте, на обеих страницах.
    $id = $made['ids']['Север'];
    $api('cms_content_element_update', ['id' => $id, 'properties' => ['city' => 'Астрахань', 'address' => 'ул. Новая, 7', 'coords' => '46.35,48.04']]);
    [$map, $slider] = [get('/dilery')[1], get('/dilery-slayder')[1]];
    foreach ([$map, $slider] as $html) {
        same(['Все города', 'Астрахань', 'Казань', 'Москва', 'Рязань'], $buttons($html));
        ok(str_contains($html, 'ул. Новая, 7') && !str_contains($html, 'Условная'), 'адрес');
    }
    same([46.35, 48.04], array_slice(array_values(array_filter($points($map), fn ($point) => $point[0] === $id))[0], 1, 2));
    // Запись сняли — её нет ни в списке, ни в кнопках, ни на карте.
    $api('cms_content_element_update', ['id' => $id, 'publish' => false]);
    $map = get('/dilery')[1];
    ok(!in_array($id, $cards($map), true) && !str_contains($map, 'Астрахань') && count($points($map)) === 4, 'снятая запись');
    // Один фрагмент — в обоих шаблонах.
    $card = $api('cms_view_get', ['code' => 'dealer-card']);
    $saved = $api('cms_view_draft_save', ['code' => 'dealer-card', 'version' => 1, 'parts' => ['item' => str_replace('class="card__text"', 'class="card__text card__text--new"', $card['parts']['item'])]]);
    $api('cms_view_publish', ['code' => 'dealer-card', 'version' => $saved['version'], 'current_version' => 1]);
    foreach (['/dilery', '/dilery-slayder'] as $path) {
        same(6, substr_count(get($path)[1], 'card__text--new'), "$path: правка фрагмента");
    }
});

test('dealers.key', function () use ($api, &$answers, $db) {
    $html = get('/dilery')[1];
    ok(str_contains($html, 'apikey='.SECRET), 'на странице ключ нужен');
    $api('cms_view_preview', ['code' => 'dealers-map', 'with' => ['content' => 'dealers', 'limit' => '200']]);
    $api('cms_view_source_get', ['source' => 'content', 'with' => ['content' => 'dealers']]);
    ok(strlen($answers) > 10000 && !str_contains($answers, SECRET), 'ключ в ответах API');
    // Ключ сняли: список есть, карты нет, причина в журнале, и без самого ключа.
    $db->exec("DELETE FROM cms_component_settings WHERE component LIKE '%YaMapComponent'");
    exec('rm -rf /app/new/frontend/runtime/cache');
    $html = get('/dilery')[1];
    ok(!str_contains($html, 'sx-part-map') && !str_contains($html, 'map.js') && str_contains($html, 'sx-part-choices') && substr_count($html, 'class="card"') === 6, 'без ключа');
    $log = implode($db->query("SELECT message FROM log_db_target ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_COLUMN));
    ok(str_contains($log, 'part.map.key') && !str_contains($log, SECRET), 'журнал');
});
finish();
