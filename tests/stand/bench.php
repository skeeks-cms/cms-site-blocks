<?php
/**
 * Сколько блоки добавляют к странице. Одна и та же страница: без блоков, с блоками из кеша и с блоками, у которых кеш сброшен
 * перед каждым запросом. Настоящие записи сайта, запрос через HTTP, медиана.
 */
$argv[1] = '1;';
require __DIR__.'/change.php';
use skeeks\siteblocks\cache\DataTags;

$db = Yii::$app->db;
$root = (int) $db->createCommand('SELECT id FROM cms_tree WHERE level=0 AND cms_site_id=6')->queryScalar();
$page = function (string $code, string $text) use ($db, $root): string {
    $db->createCommand()->delete('cms_tree', ['code' => $code, 'cms_site_id' => 6])->execute();
    $db->createCommand()->insert('cms_tree', ['cms_site_id' => 6, 'pid' => $root, 'level' => 1, 'code' => $code, 'dir' => $code, 'name' => $code, 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => 'html-content', 'description_full' => $text])->execute();
    $id = $db->lastInsertID;
    $db->createCommand()->update('cms_tree', ['pids' => "$root/$id"], ['id' => $id])->execute();

    return "/$code";
};
$store = Yii::$app->siteBlocks->views();
foreach (['bench-card' => ['content', '<article><a href="{{ item.url }}">{% if item.image %}<img src="{{ item.image | thumb: 640, 360 }}" alt="{{ item.name }}">{% endif %}</a><time>{{ item.date | date: "%-d %B %Y" }}</time> {{ item.section.name }}<h3><a href="{{ item.url }}">{{ item.name }}</a></h3><p>{{ item.intro | strip_html | truncate: 190 }}</p></article>'],
    'bench-menu' => ['menu', '<li{% if item.open %} class="open"{% endif %}><a href="{{ item.url }}">{{ item.name }}</a><ul>{% for x in item.items %}<li><a href="{{ x.url }}">{{ x.name }}</a></li>{% endfor %}</ul></li>'],
    'bench-contacts' => ['contacts', '{% for x in item.phones %}<a href="{{ x.url }}">{{ x.value }}</a>{% endfor %}'],
    'bench-section' => ['section', '<a href="{{ item.url }}">{{ item.name }}</a>']] as $code => [$source, $item]) {
    $view = $store->find($code) ?? $store->create($code, $code, $source);
    $store->publish($view, $store->addVersion($view, ['wrapper' => '<div class="list">{{ items }}</div>', 'item' => $item]));
}
$list = fn (int $limit) => '<sx-block type="content" content="news" sort="date" limit="'.$limit.'" view="bench-card"></sx-block>';
$four = '<sx-block type="menu" view="bench-menu"></sx-block>'.$list(24).'<sx-block type="section" view="bench-section"></sx-block><sx-block type="contacts" view="bench-contacts"></sx-block>';
$tags = [DataTags::content(6, 1), DataTags::tree(6), DataTags::contacts(6), DataTags::schema(), DataTags::files()];
$cases = [
    'без блоков' => [$page('sxb-static', Yii::$app->siteBlocks->prepare($four)), false],
    '24 статьи, из кеша' => [$page('sxb-24', $list(24)), false],
    '24 статьи, без кеша' => ['/sxb-24', true],
    '60 статей, без кеша' => [$page('sxb-60', $list(60)), true],
    '4 блока, из кеша' => [$page('sxb-four', $four), false],
    '4 блока, без кеша' => ['/sxb-four', true],
];
(new skeeks\cms\models\CmsTree)->getTableCacheTag();
yii\caching\TagDependency::invalidate(Yii::$app->cache, [(new skeeks\cms\models\CmsTree)->getTableCacheTag(), (new skeeks\cms\models\CmsTree)->getTableCacheTagCmsSite(6)]);
DataTags::invalidate($tags);
$questions = fn () => (int) $db->pdo->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetchColumn(1);
$ask = function (string $path) {
    $curl = curl_init("http://127.0.0.1:8094$path");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/140', CURLOPT_TIMEOUT => 20]);
    $html = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($code !== 200) {
        throw new Exception("$path: $code");
    }

    return [curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, strlen($html)];
};
$times = $sql = $size = [];
foreach ($cases as [$path]) { // opcache всех процессов сервера
    for ($i = 0; $i < 6; $i++) {
        $ask($path);
    }
}
for ($round = 0; $round < 25; $round++) { // по кругу: нагрузка компьютера достаётся всем поровну
    foreach ($cases as $name => [$path, $cold]) {
        $cold ? DataTags::invalidate($tags) : $ask($path); // соседний случай сбросил кеш: показ из кеша — второй
        $from = $questions();
        [$times[$name][], $size[$name]] = $ask($path);
        $sql[$name][] = $questions() - $from - 1;
    }
}
$median = function (array $list) { sort($list); return $list[intdiv(count($list), 2)]; };
$base = $median($times['без блоков']);
$baseSql = $median($sql['без блоков']);
echo "  | случай | ответ, мс | добавлено, мс | запросов | добавлено | КБ\n";
foreach ($cases as $name => $_) {
    printf("  | %s | %.1f | %+.1f | %d | %+d | %d\n", $name, $median($times[$name]), $median($times[$name]) - $base, $median($sql[$name]), $median($sql[$name]) - $baseSql, $size[$name] / 1024);
}
// Из чего состоит: тот же процесс, прогретый
$blocks = function (string $html, bool $cold) use ($tags) {
    $list = [];
    for ($i = 0; $i < 30; $i++) {
        $cold and DataTags::invalidate($tags);
        Yii::$app->siteBlocks->beginPage();
        $time = hrtime(true);
        Yii::$app->siteBlocks->prepare($html);
        $list[] = (hrtime(true) - $time) / 1e6;
    }
    sort($list);

    return $list[15];
};
foreach (['24 статьи' => $list(24), '60 статей' => $list(60), '4 блока' => $four] as $name => $html) {
    printf("  | в одном процессе, %s: без кеша %.1f мс, из кеша %.2f мс\n", $name, $blocks($html, true), $blocks($html, false));
}
$text = str_repeat('<div class="a" data-id="5"><p>Текст <b>страницы</b></p><script>if (a < b) {}</script></div>', 2200);
$time = hrtime(true);
skeeks\siteblocks\SiteBlocks::filter($text);
$plain = (hrtime(true) - $time) / 1e6;
$time = hrtime(true);
skeeks\siteblocks\html\AuthorHtml::split($text.'<sx-block type="x"></sx-block>');
printf("  | текст страницы %d КБ: без блоков %.3f мс, разбор с блоком %.1f мс\n", strlen($text) / 1024, $plain, (hrtime(true) - $time) / 1e6);
$db->createCommand()->delete('cms_tree', ['like', 'code', 'sxb-%', false])->execute();
