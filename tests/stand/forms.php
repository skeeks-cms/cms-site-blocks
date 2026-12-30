<?php
/**
 * Формы, значок и окно заявки через HTTP на типовом сайте (example-form.php): 8096 — прежний выпуск, 8095 — новый код без пакета блоков, 8094 — с пакетом.
 * После себя оставляет сайт примера без изменений.
 */
require __DIR__.'/../engine/check.php';
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
const HOST = 'romashka.localhost';
const PORTS = [8096 => 'base', 8095 => 'off', 8094 => 'new'];
exec('php '.__DIR__.'/example-form.php 8094 2>&1', $out, $exit);
$exit === 0 or exit("FAIL сайт не собран:\n".implode("\n", $out));
$db->exec('UPDATE cms_content SET is_count_views=0');
$site = (int) $db->query("SELECT cms_site_id FROM cms_site_domain WHERE domain='".HOST."'")->fetchColumn();
$flush = function () {
    foreach (PORTS as $copy) {
        exec("rm -rf /app/$copy/frontend/runtime/cache");
    }
};
$flush();
/** @return array{0: int, 1: string, 2: string} */
function get(string $path, int $port = 8094, array $headers = [], array $more = []): array
{
    $curl = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($curl, $more + [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Host: '.HOST, ...$headers], CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 30]);
    $answer = (string) curl_exec($curl);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($answer, $size), substr($answer, 0, $size)];
}
function normal(string $html): string
{
    $html = withoutBoxes($html);
    preg_match('~name="csrf-token" content="([^"]+)"~', $html, $m);

    return preg_replace(['~/assets/[0-9a-f]{5,8}/~', '~([\w-]\.\w{2,5})\?v=\d+~', '~(unify-default-template-)[0-9a-f]{32}~', '~/uploads/og/../[0-9a-f]{32}~', '~(?<=/)[0-9a-f]{32}(?=/sx-file)~'], ['/assets/X/', '$1?v=X', '$1X', '/uploads/og/X', 'X'], isset($m[1]) ? str_replace([$m[1], htmlspecialchars($m[1])], 'CSRF', $html) : $html);
}
$header = fn (string $headers, string $name) => preg_match("~^$name:\s*(.*?)\r?$~mi", $headers, $m) ? $m[1] : null;
$theme = function (array $change) use ($db, $site, $flush): string {
    $was = (string) $db->query("SELECT config FROM cms_theme WHERE is_active=1 AND cms_site_id=$site")->fetchColumn();
    $db->prepare("UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id=$site")->execute([serialize($change + (unserialize($was, ['allowed_classes' => false]) ?: []))]);
    $flush();

    return $was;
};

test('forms.old', function () use ($db, $site, $theme, $flush) {
    // Прежняя вставка всеми записями, которые встречаются на сайтах; шапка и подвал — темы, заголовок окна не задан.
    $id = $db->query("SELECT id FROM form2_form WHERE code='partner' AND cms_site_id=$site ORDER BY id DESC")->fetchColumn();
    $db->exec("UPDATE cms_site_view_place SET is_active=0 WHERE cms_site_id=$site");
    $was = $theme(['callback_title' => '']);
    $tree = $db->query("SELECT id, description_full FROM cms_tree WHERE code='vstavka' AND cms_site_id=$site")->fetch(PDO::FETCH_NUM);
    foreach (["[sx]w=form&form_id={$id}[/sx]", '[sx]w=form&form_code=partner[/sx]', '[sx]w=form&form_code=callback&viewFile=with-messages[/sx]', '[sx]w=form&form_code=partner&viewFile=fancybox[/sx]',
        '[sx]w=skeeks\modules\cms\form2\cmsWidgets\form2\FormWidget&form_code=partner[/sx]', '[sx]w=form&form_code=nope[/sx]', '<p>без формы</p>'] as $text) {
        $db->prepare('UPDATE cms_tree SET description_full=? WHERE id=?')->execute(["<main>$text</main>", $tree[0]]);
        $flush();
        $pages = array_map(fn ($port) => get('/vstavka', $port), array_combine(array_keys(PORTS), array_keys(PORTS)));
        same(200, $pages[8096][0]);
        ok(str_contains($pages[8096][1], 'Заказ звонка') && !str_contains($text, 'partner') || str_contains($pages[8096][1], 'data-form_namespace'), $text);
        same(normal($pages[8096][1]), normal($pages[8095][1]), "$text: без пакета блоков");
        same(normal($pages[8096][1]), normal($pages[8094][1]), "$text: с пакетом");
        ok(str_contains($pages[8096][1], ">Заказ звонка\n") || preg_match('~>\s*Заказ звонка\s*<~u', $pages[8094][1]) === 1, 'заголовок окна');
    }
    $db->prepare('UPDATE cms_tree SET description_full=? WHERE id=?')->execute([$tree[1], $tree[0]]);
    // Заголовок — текст, а не HTML.
    $theme(['callback_title' => '  <script>hit()</script> & "Мы" ']);
    $html = get('/vstavka')[1];
    ok(str_contains($html, '&lt;script&gt;hit()&lt;/script&gt; &amp; &quot;Мы&quot;') && !str_contains($html, '<script>hit()') && !preg_match('~>\s*Заказ звонка\s*<~u', $html), 'заголовок окна не экранирован');
    $db->prepare("UPDATE cms_theme SET config=? WHERE is_active=1 AND cms_site_id=$site")->execute([$was]);
    $db->exec("UPDATE cms_site_view_place SET is_active=1 WHERE cms_site_id=$site");
    $flush();
});

test('forms.visitors', function () {
    // Двое подряд на одном кеше: список с формой в обёртке собран для первого, а ключ и метка у каждого свои.
    $keys = [];
    foreach (['a', 'b', 'a'] as $who) {
        [$status, $html] = get('/v-obertke', 8094, [], [CURLOPT_COOKIEFILE => "/tmp/forms-$who", CURLOPT_COOKIEJAR => "/tmp/forms-$who"]);
        same(200, $status);
        preg_match('~name="csrf-token" content="([^"]+)"~', $html, $own);
        preg_match('~<form data-sx-block="form:".*?</form>~s', $html, $form);
        ok(str_contains($form[0] ?? '', 'name="_csrf" value="'.$own[1].'"') && str_contains($form[0], 'name="form2_protect" value=""'), "ключ чужой: $who");
        $keys[] = $own[1];
        preg_match('~form=(\d+)|"formId":(\d+)~', $html, $id);
        $token = json_decode(get('/form2/backend/challenge?form='.end($id), 8094, [], [CURLOPT_COOKIEFILE => "/tmp/forms-$who"])[1], true)['token'];
        $keys[] = $token;
    }
    same(6, count(array_unique($keys)));
    array_map('unlink', glob('/tmp/forms-?'));
    // Кеш сайта на диске не знает ни одного ключа и ни одной формы блока.
    exec('grep -rlE "sx-form2-block|name=.{1,3}_csrf" /app/new/frontend/runtime/cache', $found);
    $blocks = array_filter($found, fn ($file) => str_contains((string) file_get_contents($file), 'sx-form2-block'));
    same([], array_values($blocks), 'форма блока в общем кеше');
});

test('forms.favicon', function () use ($db, $site, $header, $flush) {
    $folder = '/app/new/frontend/web';
    @mkdir("$folder/uploads/all/stand", 0777, true);
    $standard = file_get_contents('/app/new/vendor/skeeks/cms/src/assets/src/favicon.ico');
    /** Смена значка, как её делает сайт: через модель. Кеш никто не чистит, а смена обязана быть видна сразу. */
    $set = function (int $id) use ($site): void {
        exec('php '.__DIR__.'/change.php '.escapeshellarg("\$site = skeeks\cms\models\CmsSite::findOne($site); \$site->favicon_storage_file_id = $id ?: null; \$site->save(false) or exit(1);").' 2>&1', $out, $exit);
        $exit === 0 or throw new Exception(implode("\n", $out));
    };
    $put = function (string $name, string $data, string $cluster = 'local', array $more = []) use ($db, $site, $folder, $set): void {
        $data === '' or file_put_contents("$folder/uploads/all/stand/$name", $data);
        $row = $more + ['cms_site_id' => $site, 'cluster_id' => $cluster, 'cluster_file' => "stand/$name", 'extension' => pathinfo($name, PATHINFO_EXTENSION), 'mime_type' => 'image/png', 'size' => strlen($data), 'original_name' => $name];
        $db->prepare('INSERT INTO cms_storage_file (`'.implode('`,`', array_keys($row)).'`) VALUES ('.rtrim(str_repeat('?,', count($row)), ',').')')->execute(array_values($row));
        $set((int) $db->lastInsertId());
    };
    // Каждая следующая картинка другая: одинаковые дали бы одну метку, и смена значка выглядела бы несостоявшейся.
    $tone = random_int(0, 200);
    $image = function (string $function) use (&$tone): string { $im = imagecreatetruecolor(32, 32); imagefill($im, 0, 0, imagecolorallocate($im, ++$tone, 90, 10)); ob_start(); $function($im); return ob_get_clean(); };
    $set(0);
    $clean = fn () => $db->exec("DELETE FROM cms_storage_file WHERE cluster_file REGEXP '^stand/(a|fake|page|gone|far)[.]'");
    $clean(); // остаток прерванного прогона
    [$status, $body, $headers] = get('/favicon.ico');
    same([200, true, 'image/x-icon'], [$status, $body === $standard, $header($headers, 'Content-Type')], 'ничего не загружено');
    $tags = [$header($headers, 'ETag')];
    same(304, get('/favicon.ico', 8094, ['If-None-Match: '.$tags[0]])[0]);
    foreach ([['a.png', $image('imagepng'), 'image/png'], ['a.jpg', $image('imagejpeg'), 'image/jpeg'], ['a.webp', $image('imagewebp'), 'image/webp'], ['a.gif', $image('imagegif'), 'image/gif'], ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><script>1</script><path d="M0 0h9v9z"/></svg>', 'image/svg+xml'],
        ['a.ico', $standard.'x', null], ['fake.ico', $image('imagepng'), 'image/png'], ['page.html', '<script>1</script>', 'image/x-icon']] as [$name, $data, $type]) {
        $put($name, $data);
        [$status, $body, $headers] = get('/favicon.ico', 8094, ['If-None-Match: '.end($tags)]);
        same([200, true], [$status, $body === $data], "$name: виден сразу");
        $got = $header($headers, 'Content-Type');
        ok($type === null ? in_array($got, ['image/x-icon', 'image/vnd.microsoft.icon'], true) : $got === $type, "$name: $got");
        same('nosniff', $header($headers, 'X-Content-Type-Options'));
        $type === 'image/svg+xml' and ok(str_contains((string) $header($headers, 'Content-Security-Policy'), 'sandbox'), 'SVG без песочницы');
        ok(str_contains((string) $header($headers, 'Cache-Control'), 'no-cache') && !str_contains($headers, 'no-store'), $headers);
        $tags[] = $header($headers, 'ETag');
        [$status, $body] = get('/favicon.ico', 8094, ['If-None-Match: '.end($tags)]);
        same([304, ''], [$status, $body], $name);
    }
    same(count($tags), count(array_unique($tags)));
    // Файл не на диске сайта — переход на его адрес.
    $put('gone.png', '');
    [$status, , $headers] = get('/favicon.ico');
    same(302, $status);
    ok(str_ends_with((string) $header($headers, 'Location'), '/stand/gone.png'), $headers);
    $put('far.png', '', 'sx', ['sx_data' => json_encode(['src' => 'https://cdn.example.test/i.png'])]);
    [$status, , $headers] = get('/favicon.ico');
    same([302, 'https://cdn.example.test/i.png'], [$status, $header($headers, 'Location')]);
    // Свой файл в папке сайта сильнее, и он остаётся.
    file_put_contents("$folder/favicon.ico", 'своя');
    same('своя', get('/favicon.ico')[1]);
    ok(is_file("$folder/favicon.ico"), 'пакет удалил файл клиента');
    unlink("$folder/favicon.ico");
    array_map('unlink', glob("$folder/uploads/all/stand/{a,fake,page}.*", GLOB_BRACE));
    $set(0);
    $clean();
});
finish();
