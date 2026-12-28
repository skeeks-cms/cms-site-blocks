<?php
/**
 * Список с картой и выбором: 12, 60 и 200 карточек с картинкой, связанной записью и точкой. Сколько стоит показ и какую долю пределов он берёт.
 * Рядом — тот же список без частей. Свой сайт, один прогретый процесс; ответ страницы целиком — в конце, через HTTP, на сайте стенда.
 */
require __DIR__.'/boot.php';
Fixture::make();
use skeeks\siteblocks\cache\DataTags;

$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$towns = new skeeks\cms\models\CmsContent(['name' => 'Города', 'code' => Fixture::$key.'-towns']);
Fixture::saved($towns);
Fixture::linkField(Fixture::$news, 'town', $towns);
$db->createCommand()->insert('{{%cms_content_property}}', ['name' => 'Точка', 'code' => 'coords', 'property_type' => 'S', 'component' => 'skeeks\cms\ya\map\related\YaMap', 'cms_site_id' => $site])->execute();
$coords = (int) $db->lastInsertID;
$db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => $coords, 'cms_content_id' => Fixture::$news->id])->execute();
$town = [];
for ($i = 0; $i < 25; $i++) {
    $town[] = Fixture::element("town$i", ['content_id' => $towns->id, 'name' => "Город $i"]);
}
$images = $db->createCommand("SELECT id FROM {{%cms_storage_file}} WHERE cluster_id='local' AND extension IN ('jpg','png','webp') AND image_width > 300 ORDER BY id LIMIT 200")->queryColumn();
for ($i = 0; $i < 200; $i++) {
    $id = Fixture::element("d$i", ['name' => "Дилер номер $i", 'priority' => $i, 'image_id' => $images[$i % count($images)], 'description_short' => '<p>Короткий рассказ о дилере и его работе в городе, две строки текста.</p>']);
    foreach ([[Fixture::$ids['prop.town'], (string) $town[$i % 25]], [$coords, (50 + $i / 20).','.(30 + $i / 10)], [Fixture::$ids['prop.city'], 'ул. Примерная, '.$i]] as [$property, $value]) {
        $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => $id, 'property_id' => $property, 'value' => $value, 'value_string' => $value, 'value_enum' => (int) $value])->execute();
    }
}
DataTags::invalidate([DataTags::schema()]);
Yii::$app->yaMap->api_key = 'bench';
$card = '<article class="card">{% if item.image %}<img src="{{ item.image | thumb: 640, 400, "crop" }}" alt="{{ item.name }}">{% endif %}<h3><a href="{{ item.url }}">{{ item.name }}</a></h3><p>{{ item.props.town.name }}, {{ item.props.city }}</p><p>{{ item.intro | strip_html | truncate: 160 }}</p></article>';
fragment('dealer', $card, ['item' => 'content']);
$item = '{% render "dealer", item: item %}';
view('bl-plain', 'content', ['item' => $item, 'wrapper' => '<div class="grid">{{ items }}</div>']);
view('bl-parts', 'content', ['item' => $item, 'wrapper' => '<div>{% part "choices", field: "town" %}{% part "map" %}<div class="grid">{{ items }}</div></div>']);
$tags = [DataTags::content($site, (int) Fixture::$news->id)];
$page = Fixture::page();
$show = function (string $view, int $limit, bool $cold) use ($page, $tags): array {
    $times = [];
    for ($i = 0; $i < 15; $i++) {
        $cold and DataTags::invalidate($tags);
        $page->beginPage();
        $time = hrtime(true);
        $html = $page->prepare('<sx-block '.news("limit=\"$limit\"")." view=\"$view\"></sx-block>");
        $times[] = (hrtime(true) - $time) / 1e6;
    }
    sort($times);
    $result = $page->results()[0];
    $result->status === 'ok' && substr_count($html, 'data-sx-item') === $limit or throw new Exception("$view $limit: {$result->code} {$result->message}");
    $budget = (function () { return [$this->page->steps, $this->page->bytes]; })->call($page);

    return [$times[7], strlen($html), ...$budget];
};
echo "  | карточек | шаблон | без кеша, мс | из кеша, мс | запросов без кеша | шагов из 50000 | HTML, КБ | HTML сжатый, КБ\n";
foreach ([['bl-plain', 12], ['bl-parts', 12], ['bl-plain', 60], ['bl-parts', 60], ['bl-parts', 200]] as [$view, $limit]) {
    $show($view, $limit, true);
    [$cold, $size, $steps] = $show($view, $limit, true);
    $sql = count(queries(function () use ($page, $tags, $view, $limit) { DataTags::invalidate($tags); $page->beginPage(); $page->prepare('<sx-block '.news("limit=\"$limit\"")." view=\"$view\"></sx-block>"); }));
    [$warm] = $show($view, $limit, false);
    $page->beginPage();
    $html = $page->prepare('<sx-block '.news("limit=\"$limit\"")." view=\"$view\"></sx-block>");
    printf("  | %d | %s | %.1f | %.2f | %d | %d | %.0f | %.0f\n", $limit, $view === 'bl-parts' ? 'карта и выбор' : 'без частей', $cold, $warm, $sql, $steps, $size / 1024, strlen(gzencode($html)) / 1024);
}
foreach (['choices.js', 'map.js', 'list.css'] as $file) {
    $text = file_get_contents(dirname(__DIR__, 2)."/src/assets/parts/$file");
    printf("  | %s: %.1f КБ, сжатый %.1f КБ\n", $file, strlen($text) / 1024, strlen(gzencode($text)) / 1024);
}
