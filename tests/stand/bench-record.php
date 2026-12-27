<?php
/**
 * Своя страница записи против штатной. Две записи с одним текстом: у раздела одной есть место, у другой — нет. Запрос через HTTP, по кругу, медиана.
 */
$argv[1] = '1;';
require __DIR__.'/change.php';
$db = Yii::$app->db;
$store = Yii::$app->siteBlocks->views();
$db->createCommand('UPDATE cms_content SET is_count_views=0')->execute();
$db->createCommand("DELETE FROM cms_content_element WHERE code LIKE 'sxb-%'")->execute();
[$with, $without] = $db->createCommand("SELECT id FROM cms_tree WHERE cms_site_id=6 AND level=1 AND active='Y' AND redirect_tree_id IS NULL ORDER BY id LIMIT 2")->queryColumn();
$text = '';
foreach ($db->createCommand("SELECT description_full FROM cms_content_element WHERE cms_site_id=6 AND content_id=1 AND active='Y' ORDER BY LENGTH(description_full) DESC LIMIT 30 OFFSET 5")->queryColumn() as $text) {
    if (skeeks\siteblocks\page\ClosedText::of($text.'<p>x') !== null) { // настоящая длинная статья без скриптов и фильмов
        break;
    }
}
$big = str_repeat('<h2>Раздел</h2><p>Текст <b>статьи</b> со <a href="/x?a=1">ссылкой</a>, обычный длинный рассказ для читателя.</p>', 6500);
$record = function (string $code, int $tree, string $text) use ($db): string {
    $db->createCommand()->insert('cms_content_element', ['content_id' => 1, 'cms_site_id' => 6, 'tree_id' => $tree, 'code' => $code, 'name' => "Запись $code", 'active' => 'Y', 'published_at' => time() - 1000, 'description_full' => $text, 'description_short' => 'Кратко', 'meta_title' => '', 'seo_h1' => ''])->execute();

    return "/$code-{$db->lastInsertID}";
};
$put = function (string $code, string $item, string $purpose = 'page') use ($store) {
    $view = $store->find($code) ?? $store->create($code, $code, 'content', $purpose);
    $store->publish($view, $store->addVersion($view, ['item' => $item]));

    return $view;
};
$put('bench-near', '<article><a href="{{ item.url }}"><img src="{{ item.image | thumb: 320, 200 }}" alt="{{ item.name }}">{{ item.name }}</a></article>', 'card');
$store->setPagePlace($put('bench-page', '<article class="post">{% part "breadcrumbs" %}<h1>{{ item.name }}</h1><time>{{ item.date | date: "%-d %B %Y" }}</time><div>{% part "text" %}</div>{% part "schema" %}{% if item.code contains "near" %}<sx-block type="content" content="news" exclude="current" limit="3" view="bench-near"></sx-block>{% endif %}</article>'), 'news', $with);
$cases = [
    'штатная страница' => $record('sxb-plain', $without, $text), 'своя, без блоков' => $record('sxb-own', $with, $text),
    'штатная, текст 1 МБ' => $record('sxb-plain-big', $without, $big), 'своя, текст 1 МБ' => $record('sxb-own-big', $with, $big),
    'штатная, незакрытый тег' => $record('sxb-plain-open', $without, $text.'<p>x'), 'своя, незакрытый тег' => $record('sxb-own-open', $with, $text.'<p>x'),
];
$ask = function (string $path) {
    $curl = curl_init("http://127.0.0.1:8094$path");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/140', CURLOPT_TIMEOUT => 20]);
    $html = curl_exec($curl);
    curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 || throw new Exception("$path: ".curl_getinfo($curl, CURLINFO_RESPONSE_CODE));

    return [curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, $html];
};
$questions = fn () => (int) $db->pdo->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetchColumn(1);
foreach ($cases as $name => $path) { // прогрев всех процессов сервера и сверка: где чья страница
    for ($i = 0; $i < 6; $i++) {
        [, $html] = $ask($path);
    }
    str_contains($html, '<article class="post">') === str_starts_with($name, 'своя') || throw new Exception("не та страница: $name");
}
$times = $sql = [];
for ($round = 0; $round < 25; $round++) {
    foreach ($cases as $name => $path) {
        $from = $questions();
        $times[$name][] = $ask($path)[0];
        $sql[$name][] = $questions() - $from - 1;
    }
}
$median = function (array $list) { sort($list); return $list[intdiv(count($list), 2)]; };
echo "  | страница | ответ, мс | запросов\n";
foreach ($cases as $name => $_) {
    printf("  | %s | %.1f | %d\n", $name, $median($times[$name]), $median($sql[$name]));
}
$slower = $median($times['своя, без блоков']) / $median($times['штатная страница']);
$store->offPagePlace('news', $with);
$db->createCommand("DELETE FROM cms_content_element WHERE code LIKE 'sxb-%'")->execute();
if ($slower > 1.15) {
    printf("FAIL своя страница без блоков медленнее штатной в %.2f раза\n", $slower);
    exit(1);
}
