<?php
/**
 * Примеры своих страниц записей на сайте стенда — посмотреть глазами: статья и дилер. Полный набор их не создаёт и не трогает.
 *   docker exec <стенд>-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/example-record.php 8144
 * Те же записи штатной страницей — на соседних портах: без пакета (+1) и на прежнем ядре (+2).
 */
$argv[1] = ($port = (int) ($argv[1] ?? 8094)) ? '1;' : '';
require __DIR__.'/change.php';
use skeeks\siteblocks\cache\DataTags;

$db = Yii::$app->db;
$site = 6;
$db->createCommand("DELETE FROM cms_content_element WHERE code LIKE 'primer-%'")->execute();
$db->createCommand("DELETE FROM cms_content_property WHERE code IN ('dealer_city','city_region','dealer_address','dealer_phone')")->execute();
$db->createCommand("DELETE FROM cms_content WHERE code LIKE 'primer-%'")->execute();
$content = function (string $code, string $name) use ($db): int {
    $db->createCommand()->insert('cms_content', ['code' => $code, 'name' => $name, 'is_active' => 1, 'is_have_page' => 1, 'view_file' => 'default'])->execute();

    return (int) $db->lastInsertID;
};
[$regions, $cities, $dealers] = [$content('primer-regions', 'Регионы'), $content('primer-cities', 'Города'), $content('primer-dealers', 'Дилеры')];
$property = function (int $content, string $code, string $name, ?int $target = null) use ($db, $site): int {
    $db->createCommand()->insert('cms_content_property', ['name' => $name, 'code' => $code, 'property_type' => $target ? 'E' : 'S', 'is_multiple' => 0, 'cms_site_id' => $site,
        'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyType'.($target ? 'Element' : 'Text'), 'component_settings' => $target ? serialize(['content_id' => (string) $target]) : null])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->insert('cms_content_property2content', ['cms_content_property_id' => $id, 'cms_content_id' => $content])->execute();

    return $id;
};
$region = $property($cities, 'city_region', 'Регион', $regions);
$city = $property($dealers, 'dealer_city', 'Город', $cities);
$address = $property($dealers, 'dealer_address', 'Адрес');
$phone = $property($dealers, 'dealer_phone', 'Телефон');
$tree = (int) $db->createCommand("SELECT id FROM cms_tree WHERE cms_site_id=$site AND level=1 AND active='Y' AND redirect_tree_id IS NULL ORDER BY id LIMIT 1")->queryScalar();
$record = function (int $content, string $code, string $name, array $props = [], array $more = []) use ($db, $site): int {
    $db->createCommand()->insert('cms_content_element', $more + ['content_id' => $content, 'cms_site_id' => $site, 'code' => $code, 'name' => $name, 'active' => 'Y', 'published_at' => time() - 1000, 'created_at' => time() - 1000, 'updated_at' => time() - 900, 'meta_title' => '', 'seo_h1' => '',
        'description_short' => '', 'description_full' => ''])->execute();
    $id = (int) $db->lastInsertID;
    foreach ($props as $property => $value) {
        $db->createCommand()->insert('cms_content_element_property', ['element_id' => $id, 'property_id' => $property, 'value' => (string) $value, 'value_string' => (string) $value, 'value_enum' => (int) $value])->execute();
    }

    return $id;
};
$oblast = $record($regions, 'primer-mo', 'Московская область');
$khimki = $record($cities, 'primer-khimki', 'Химки', [$region => $oblast]);
$tver = $record($cities, 'primer-tver', 'Тверь', [$region => $record($regions, 'primer-to', 'Тверская область')]);
$list = [];
foreach ([['Салон «Керамика на Мира»', $khimki, 'ул. Мира, 1', '+7 495 000-00-01'], ['Плитка и камень', $khimki, 'Ленинградское шоссе, 12', '+7 495 000-00-02'], ['Дом плитки', $khimki, 'ул. Победы, 7', ''], ['Верхневолжский салон', $tver, 'пр-т Чайковского, 3', '+7 4822 00-00-03']] as $i => [$name, $town, $street, $number]) {
    $list[] = '/primer-dealer-'.$i.'-'.$record($dealers, "primer-dealer-$i", $name, array_filter([$city => $town, $address => $street, $phone => $number]), ['tree_id' => $tree, 'description_full' => '<p>Салон работает с 2012 года. Образцы можно взять домой на два дня.</p>']);
}
DataTags::invalidate([DataTags::schema(), DataTags::content($site, $dealers), DataTags::content($site, $cities), DataTags::content($site, $regions)]);

$store = Yii::$app->siteBlocks->views();
$put = function (string $code, string $name, array $parts, string $purpose = 'page') use ($store) {
    $view = $store->find($code) ?? $store->create($code, $name, 'content', $purpose);
    $store->publish($view, $store->addVersion($view, $parts + ['wrapper' => '', 'css' => ''] + ['item' => '']));

    return $view;
};
$base = '.rp{max-width:1080px;margin:0 auto;padding:32px 24px 64px;box-sizing:border-box;color:var(--site-color-text)}.rp h1{margin:12px 0 16px;font-size:clamp(28px,4vw,44px);line-height:1.15;font-family:var(--site-font-heading)}.rp h2{margin:40px 0 16px;font-size:26px}'
    .'.rp-crumbs ol{display:flex;flex-wrap:wrap;gap:4px 10px;margin:0;padding:0;list-style:none;font-size:14px}.rp-crumbs li+li:before{content:"/";margin-right:10px;opacity:.5}';
$put('primer-near', 'Соседняя запись', ['wrapper' => '<div class="rp-cards">{{ items }}</div>', 'item' => '<a class="rp-card" href="{{ item.url }}">{% if item.image %}<img src="{{ item.image | thumb: 480, 280, "crop" }}" alt="{{ item.name }}" loading="lazy">{% endif %}<b>{{ item.name }}</b></a>',
    'css' => '.rp-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}.rp-card{display:block;overflow:hidden;border:1px solid rgba(0,0,0,.12);border-radius:12px;color:inherit}.rp-card img{display:block;width:100%;height:150px;object-fit:cover}.rp-card b{display:block;padding:14px 16px}'], 'card');
$store->setPagePlace($put('primer-post', 'Страница статьи', ['item' => '<article class="rp">
  {% part "breadcrumbs", class: "rp-crumbs" %}
  <h1>{{ item.name }}</h1>
  <p class="rp-about">{{ item.date | date: "%-d %B %Y" }}{% if item.section %} · {{ item.section.name }}{% endif %}</p>
  {% if item.image %}<img class="rp-cover" src="{{ item.image | thumb: 1080, 460, "crop" }}" alt="{{ item.name }}">{% endif %}
  <div class="rp-text">{% part "text" %}</div>
  {% if item.faq.size > 0 %}<h2>Вопросы и ответы</h2>{% for q in item.faq %}<details><summary>{{ q.question }}</summary>{{ q.answer | raw }}</details>{% endfor %}{% endif %}
  <h2>Ещё статьи</h2>
  <sx-block type="content" content="news" exclude="current" has="image" sort="date" limit="3" view="primer-near"></sx-block>
</article>
{% part "schema", type: "article" %}', 'css' => $base.'.rp-about{opacity:.7}.rp-cover{display:block;width:100%;height:auto;border-radius:14px}.rp-text{max-width:760px;margin-top:28px;font-size:18px;line-height:1.65}.rp-text img{height:auto}']), 'news');
$store->setPagePlace($put('primer-dealer', 'Страница дилера', ['item' => '<article class="rp">
  {% part "breadcrumbs", class: "rp-crumbs" %}
  <h1>{{ item.name }}</h1>
  <dl class="rp-facts">
    <div><dt>Город</dt><dd>{{ item.props.dealer_city.name }}{% if item.props.dealer_city.props.city_region %}, {{ item.props.dealer_city.props.city_region.name }}{% endif %}</dd></div>
    <div><dt>Адрес</dt><dd>{{ item.props.dealer_address }}</dd></div>
    {% if item.props.dealer_phone %}<div><dt>Телефон</dt><dd><a href="tel:{{ item.props.dealer_phone }}">{{ item.props.dealer_phone }}</a></dd></div>{% endif %}
  </dl>
  <div class="rp-text">{% part "text" %}</div>
  <h2>Другие дилеры</h2>
  <sx-block type="content" content="primer-dealers" exclude="current" limit="6" view="primer-near"></sx-block>
</article>', 'css' => $base.'.rp-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:0}.rp-facts div{padding:18px 20px;border-radius:12px;background:var(--site-color-bg-alt)}.rp-facts dt{font-weight:400;font-size:14px;opacity:.7}.rp-facts dd{margin:4px 0 0;font-size:20px}']), 'primer-dealers');
foreach (['new', 'off', 'base'] as $copy) {
    exec("rm -rf /app/$copy/frontend/runtime/cache");
}
$post = $db->createCommand("SELECT CONCAT('/', code, '-', id) FROM cms_content_element WHERE cms_site_id=$site AND content_id=1 AND active='Y' AND image_id IS NOT NULL ORDER BY LENGTH(description_full) DESC LIMIT 1 OFFSET 8")->queryScalar();
foreach (['статья' => $post, 'дилер' => $list[0], 'дилер без телефона' => $list[2]] as $name => $path) {
    printf("%s\n  своя:     http://127.0.0.1:%d%s\n  штатная:  http://127.0.0.1:%d%s\n", $name, $port, $path, $port + 1, $path);
}
