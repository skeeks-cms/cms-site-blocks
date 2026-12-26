<?php
// Связи: поля связанной записи и раздела, пределы, доступ, кеш и число запросов.
use skeeks\cms\models\{CmsContent, CmsContentElement, CmsTree};

$db = Yii::$app->db;
$types = [];
foreach (['city' => 'Города', 'region' => 'Области', 'country' => 'Страны'] as $code => $name) {
    Fixture::saved($types[$code] = new CmsContent(['name' => $name, 'code' => Fixture::$key."-$code"]));
}
Fixture::linkField(Fixture::$news, 'place', $types['city']);
Fixture::linkField(Fixture::$news, 'places', $types['city'], true);
Fixture::linkField(Fixture::$news, 'about', null);
Fixture::linkField(Fixture::$news, 'anything', new CmsContent, true);
Fixture::linkField($types['city'], 'region', $types['region']);
Fixture::linkField($types['region'], 'country', $types['country']);
$make = fn (string $key, string $type, string $name, array $props = [], array $more = []) => Fixture::element($key, $more + ['name' => $name, 'content_id' => $types[$type]->id, 'tree_id' => null], $props);
$make('russia', 'country', 'Россия');
$make('mo', 'region', 'Московская', ['country' => Fixture::$ids['russia']]);
$make('khimki', 'city', 'Химки', ['region' => Fixture::$ids['mo']], ['description_short' => '<p>Город <b>у реки', 'image_id' => Fixture::$image]);
$make('klin', 'city', 'Клин', ['region' => Fixture::$ids['mo']]);
$make('hidden', 'city', 'НЕЛЬЗЯ выключен', [], ['active' => 'N']);
$make('later', 'city', 'НЕЛЬЗЯ позже', [], ['published_at' => time() + 9000]);
$make('alien', 'city', 'НЕЛЬЗЯ чужой', [], ['cms_site_id' => Fixture::$other->id]);
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$link = fn (string $key, array $props) => Fixture::element($key, ['name' => $key, 'tree_id' => $blog], $props);
$link('shop', ['place' => Fixture::$ids['khimki'], 'about' => $blog, 'places' => [Fixture::$ids['klin'], Fixture::$ids['hidden'], Fixture::$ids['later'], Fixture::$ids['alien'], Fixture::$ids['khimki'], 999999999]]);
foreach (['hidden', 'later', 'alien'] as $key) {
    $link("to-$key", ['place' => Fixture::$ids[$key]]);
}
$only = fn (string $view, string ...$keys) => block(news("view=\"$view\" ids=\"".implode(',', array_map(fn ($key) => Fixture::$ids[$key], $keys)).'"'));

view('link', 'content', '<i>{{ item.name }}{% if item.props.place %}: {{ item.props.place.name }}, {{ item.props.place.props.region.name }}{% endif %}</i>');
view('links', 'content', '{% for x in item.props.places %}<i>{{ x.name }}</i>{% endfor %}{{ item.props.places.size }}');

test('links.fields', function () use ($only) {
    view('full', 'content', '{{ item.props.place.intro | raw }}|<a href="{{ item.props.place.url }}"></a>|<img src="{{ item.props.place.image | thumb: 60, 60 }}">|{{ item.props.about.name }}|{{ item.props.about.url }}|{{ item.section.name }}|{{ item.section.id }}');
    $parts = explode('|', show($only('full', 'shop')));
    same('<p>Город <b>у реки</b></p>', $parts[0], 'текст связанной записи тоже чистится');
    ok(str_ends_with($parts[1], '/e-khimki-'.Fixture::$ids['khimki'].'"></a>') && str_contains($parts[2], 'w=60'), $parts[1].$parts[2]);
    same(['Блог', 'Блог', (string) Fixture::$trees[Fixture::$site->id.'/blog']->id], [$parts[3], $parts[5], $parts[6]]);
    same('<i>shop: Химки, Московская</i>', show($only('link', 'shop')), 'две связи');
});
test('links.depth', function () {
    $check = fn (string $path) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', ['item' => "{{ $path }}"], ['content' => Fixture::$news->code]));
    same([], $check('item.props.place.props.region.name'));
    same(['field.depth'], $check('item.props.place.props.region.props.country.name'), 'третья связь');
    same(['field.unknown'], $check('item.props.place.props.nope'));
    same(['field.unknown'], $check('item.props.place.cms_site_id'));
    same(['output.type'], $check('item.props.place'));
});
test('links.access', function () use ($only) {
    foreach (['to-hidden', 'to-later', 'to-alien'] as $key) {
        same("<i>$key</i>", show($only('link', $key)), 'недоступная связанная запись — пустое значение');
    }
    same('<i>Клин</i><i>Химки</i>2', show($only('links', 'shop')), 'в списке их нет, порядок — как в записи');
});
test('links.permission', function () use ($only, $types, $db) {
    $name = 'cms/cms-content-element__'.Fixture::$ids['khimki'];
    $db->createCommand()->insert('{{%auth_item}}', ['name' => $name, 'type' => 2])->execute();
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => $types['city']->id])->execute();
    foreach ([1, 2] as $try) {
        Yii::$app->cache->flush();
        $page = Fixture::page();
        same('<i>shop</i>', show($only('link', 'shop'), $page), 'доступ к связанной не выдан');
        show($only('link', 'shop'), $page = Fixture::page());
        same(false, $page->results()[0]->cached, 'связанная запись с доступом — кеша нет');
    }
    show($only('plain', 'shop')); // шаблон, который связь не называет, кешируется
    view('plain', 'content', '{{ item.name }}');
    show($only('plain', 'shop'));
    show($only('plain', 'shop'), $page = Fixture::page());
    same(true, $page->results()[0]->cached);
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 0], ['id' => $types['city']->id])->execute();
    $db->createCommand()->delete('{{%auth_item}}', ['name' => $name])->execute();
    Yii::$app->cache->flush();
});
test('links.any', function () use ($only, $db) {
    // поле без указанного вида содержимого
    foreach (['mo', 'khimki'] as $key) {
        $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => Fixture::$ids['shop'], 'property_id' => Fixture::$ids['prop.anything'], 'value' => Fixture::$ids[$key], 'value_enum' => Fixture::$ids[$key]])->execute();
    }
    view('any', 'content', '{% for x in item.props.anything %}<i>{{ x.name }}</i>{% endfor %}');
    same('<i>Московская</i><i>Химки</i>', show($only('any', 'shop')));
    withoutForeignAccess();
    // вид неизвестен и ключу кеша: сбросить обязана правка записи любого вида, как самой записи, так и её поля
    foreach (['mo' => 'Московская', 'khimki' => 'Химки'] as $key => $name) {
        show($only('any', 'shop'));
        show($only('any', 'shop'), $page = Fixture::page());
        same(true, $page->results()[0]->cached);
        $item = CmsContentElement::findOne(Fixture::$ids[$key]);
        $item->name = "$name!";
        Fixture::saved($item);
        ok(str_contains(show($only('any', 'shop')), "$name!"), "изменилась запись $key");
        $item->name = $name;
        Fixture::saved($item);
    }
    view('anyprops', 'content', '{% for x in item.props.anything %}{{ x.props.region.name }}{% endfor %}');
    same('Московская', show($only('anyprops', 'shop')));
    show($only('anyprops', 'shop'), $page = Fixture::page());
    same(true, $page->results()[0]->cached);
    skeeks\cms\models\CmsContentElementProperty::find()->andWhere(['element_id' => Fixture::$ids['khimki'], 'property_id' => Fixture::$ids['prop.region']])->one()->delete();
    same('', show($only('anyprops', 'shop')), 'изменилось поле связанной записи');
    $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => Fixture::$ids['khimki'], 'property_id' => Fixture::$ids['prop.region'], 'value' => Fixture::$ids['mo'], 'value_enum' => Fixture::$ids['mo']])->execute();
    Yii::$app->cache->flush();
});
test('links.cache', function () use ($only) {
    $look = function () use ($only) {
        $page = Fixture::page();

        return [show($only('link', 'shop'), $page), $page->results()[0]->cached];
    };
    foreach (['khimki' => 'Химки', 'mo' => 'Московская'] as $key => $name) {
        $look();
        same(true, $look()[1]);
        $item = CmsContentElement::findOne(Fixture::$ids[$key]);
        $item->name = "$name!";
        Fixture::saved($item);
        [$text, $cached] = $look();
        ok(!$cached && str_contains($text, "$name!"), "изменилась связанная запись: $text");
        $item->name = $name;
        Fixture::saved($item);
    }
    // срок публикации связанной
    $id = Fixture::element('soon', ['name' => 'Скоро', 'content_id' => CmsContentElement::findOne(Fixture::$ids['klin'])->content_id, 'tree_id' => null, 'published_at' => time() + 2]);
    Fixture::element('waits', ['name' => 'ждёт'], ['place' => $id]);
    Yii::$app->cache->flush();
    same('<i>ждёт</i>', show($only('link', 'waits')));
    sleep(3);
    same('<i>ждёт: Скоро,</i>', str_replace(', <', ',<', show($only('link', 'waits'))));
});
test('links.limits', function () use ($only, $types, $link) {
    $ids = [];
    for ($i = 0; $i < 30; $i++) {
        $ids[] = Fixture::element("c$i", ['name' => "Город $i", 'content_id' => $types['city']->id, 'tree_id' => null], ['region' => Fixture::$ids['mo']]);
    }
    $link('many', ['places' => $ids]);
    $link('more', ['places' => array_reverse($ids)]);
    $page = Fixture::page();
    ok(str_ends_with(show($only('links', 'many'), $page), '20'), 'двадцать в одном поле');
    same('limit.links', $page->results()[0]->notices[0][0]);
    // предел блока действует до загрузки
    $page = Fixture::page(['maxLinks' => 5]);
    Yii::$app->cache->flush();
    $list = queries(fn () => show($only('links', 'many', 'more'), $page));
    $loaded = preg_grep('~FROM `cms_content_element` WHERE .*`cms_content_element`.`id` IN \(([^)]*)\)~', $list);
    same(5, substr_count(preg_replace('~.*`cms_content_element`.`id` IN \(([^)]*)\).*~s', '$1', end($loaded)), ',') + 1, end($loaded));
    // предел страницы: неполный блок другим страницам не достаётся
    Yii::$app->cache->flush();
    $page = Fixture::page(['maxPageLinks' => 22]);
    $page->prepare($only('links', 'many').$only('links', 'more'));
    same([20, 2], array_map(fn ($html) => preg_match_all('~<i>~', $html), array_map(fn ($result) => $result->html, $page->results())));
    same(20, preg_match_all('~<i>~', Fixture::page()->prepare($only('links', 'more'))), 'на своей странице блок целый');
    same([500, 2000, 20], [$page = (new skeeks\siteblocks\SiteBlocks)->maxLinks, (new skeeks\siteblocks\SiteBlocks)->maxPageLinks, (new skeeks\siteblocks\SiteBlocks)->maxLinksInField]);
});
test('links.queries', function () use ($types) {
    // 60 записей, у каждой свой город со своей областью: запросов столько же, сколько у двух
    for ($i = 0; $i < 60; $i++) {
        $region = Fixture::element("r$i", ['name' => "Область $i", 'content_id' => $types['region']->id, 'tree_id' => null]);
        $city = Fixture::element("t$i", ['name' => "Город $i", 'content_id' => $types['city']->id, 'tree_id' => null, 'image_id' => Fixture::$image], ['region' => $region]);
        Fixture::element("n$i", ['name' => "Запись $i", 'priority' => 1], ['place' => $city, 'places' => [$city], 'about' => Fixture::$trees[Fixture::$site->id.'/blog']->id]);
    }
    view('heavy', 'content', '<a href="{{ item.props.place.url }}">{{ item.props.place.name }}</a>{{ item.props.place.props.region.name }}<img src="{{ item.props.place.image | thumb: 50, 50 }}">{% for x in item.props.places %}{{ x.props.region.name }}{% endfor %}<a href="{{ item.props.about.url }}">{{ item.props.about.name }}</a>');
    $count = [];
    foreach ([2, 60] as $limit) {
        $html = block(news("view=\"heavy\" limit=\"$limit\""));
        show($html);
        Yii::$app->cache->flush();
        $page = Fixture::page();
        $list = queries(fn () => $page->prepare($html));
        same('ok', $page->results()[0]->status, $page->results()[0]->message);
        $count[$limit] = count($list);
    }
    $warm = count(queries(fn () => Fixture::page()->prepare($html)));
    echo "  | связи (город, область, список городов, раздел): 2 записи — {$count[2]}, 60 — {$count[60]}, из кеша — $warm\n";
    same($count[2], $count[60], implode("\n", $list));
    same(1, $warm);
});
test('links.filter', function () {
    view('n', 'content', '<i>{{ item.name }}</i>');
    $khimki = Fixture::$ids['khimki'];
    foreach (["$khimki", 'e-khimki', 'net|e-khimki'] as $value) {
        same('<i>shop</i>', show(block(news("view=\"n\" filter-place=\"$value\""))), $value);
    }
    same('', show(block(news('view="n" filter-place="e-russia"'))), 'код записи другого вида');
    ok(str_contains(show(block(news('view="n" sort="name" limit="60" filter-about="blog"'))), '<i>shop</i>'), 'по разделу');
    same('error:section.unknown', reason(block(news('view="n" filter-about="net"'))));
});
