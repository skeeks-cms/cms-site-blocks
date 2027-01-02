<?php
// Вставки в штатные страницы: место и шаблон, порядок, условия, сроки по времени сайта, кеш, чужая цена, скрипт раз за страницу, рекламная карточка, API и набор.
use skeeks\cms\shop\helpers\PageInserts;
use skeeks\cms\shop\models\ShopCmsContentElement;
use skeeks\siteblocks\js\PageScript;
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace, CmsSiteViewPlaceVersion};
use skeeks\siteblocks\{SiteBlocks, SiteTime};
require_once __DIR__.'/key.php';

$db = Yii::$app->db;
$shop = Yii::$app->shop;
$site = (int) Fixture::$site->id;
$content = (int) $shop->contentProducts->id;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
$sql = fn (string $text) => $db->createCommand($text)->execute();
$add('shop_site', ['id' => $site, 'is_show_product_only_quantity' => 0]);
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
Fixture::enter(Fixture::$site);
Yii::$app->cms->cmsSite = Fixture::$site;
$add('cms_theme', ['cms_site_id' => $site, 'code' => 'unify_shop', 'is_active' => 1, 'priority' => 1]);
$retail = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$store = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Склад']);
$catalog = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'catalog', 'Каталог');
$tiles = Fixture::tree(Fixture::$site, $catalog, 'plitka', 'Плитка');
$wall = Fixture::tree(Fixture::$site, $tiles, 'stena', 'Стена');
$light = Fixture::tree(Fixture::$site, $catalog, 'svet', 'Свет');
$brands = [];
foreach (['alfa', 'beta'] as $name) { $brands[$name] = $add('shop_brand', ['name' => ucfirst($name), 'code' => Fixture::$key."-$name", 'is_active' => 1]); }
$prop = $add('cms_content_property', ['name' => 'Цвет', 'code' => 'tone'.Fixture::$key, 'property_type' => 'L', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeList', 'cms_site_id' => $site]);
$add('cms_content_property2content', ['cms_content_property_id' => $prop, 'cms_content_id' => $content]);
$white = $add('cms_content_property_enum', ['property_id' => $prop, 'code' => 'white', 'value' => 'Белый']);
$add('cms_content_property_enum', ['property_id' => $prop, 'code' => 'black', 'value' => 'Чёрный']);
$color = 'filter-tone'.Fixture::$key;
$ids = [];
foreach (['a' => [$wall, 'alfa', 5, 1000], 'b' => [$light, 'beta', 0, 2000], 'c' => [$tiles, null, 3, 0]] as $name => [$tree, $brand, $stock, $price]) {
    $id = $ids[$name] = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $tree->id, 'code' => "in-$name", 'name' => "Товар $name <i>", 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 1, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $id, 'quantity' => $stock, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brand ? $brands[$brand] : null]);
    $price && $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $retail, 'price' => $price, 'currency_code' => 'RUB']);
    $add('shop_store_product', ['shop_store_id' => $store, 'shop_product_id' => $id, 'quantity' => $stock, 'name' => "Товар $name", 'external_id' => "$id"]);
}
$add('cms_content_element_property', ['element_id' => $ids['a'], 'property_id' => $prop, 'value' => (string) $white, 'value_enum' => $white]);
/** Новый показ: память магазина сброшена, общий кеш остаётся. */
$fresh = function (array $config = []) use ($shop): SiteBlocks {
    (function () { $this->_shopUser = $this->_stores = $this->_supplierStores = null; })->call($shop);
    (function () { self::$_shopDiscounts = false; })->bindTo(null, skeeks\cms\shop\helpers\ProductPriceHelper::class)();
    unset(Yii::$app->skeeks->site->shopSite, Yii::$app->cms->cmsSite->shopSite);

    return Fixture::page($config);
};
$product = fn (string $name) => ShopCmsContentElement::findOne($ids[$name]);
/** Вставки места так, как их выведет страница. */
$seen = function (string $place = 'product-price', ?string $name = 'a', bool $filter = false, array $config = []) use ($fresh, $product): string {
    $fresh($config);

    return strip_tags(implode('/', array_column(SiteBlocks::inserts($place, $name === null ? null : $product($name), $filter), 'html')));
};
$raw = function (string $place = 'product-price', ?string $name = 'a') use ($fresh, $product): string {
    $fresh();

    return implode('', array_column(SiteBlocks::inserts($place, $name === null ? null : $product($name)), 'html'));
};
$save = function (string $code, string|array $parts, string $source = '', ?TestKey $key = null): array {
    $latest = CmsSiteView::findOne(['code' => $code, 'cms_site_id' => Fixture::$site->id])?->getVersions()->max('version');
    $saved = call('cms_view_draft_save', ['code' => $code, 'purpose' => 'insert', 'parts' => is_array($parts) ? $parts : ['item' => $parts]] + ($source ? ['source' => $source] : []) + ($latest ? ['version' => (int) $latest] : []), $key);
    ok($saved['valid'], json_encode($saved['issues'], JSON_UNESCAPED_UNICODE));
    call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => $saved['published_version']], $key);

    return $saved;
};
$revision = function (string $place, string $view, ?int $set = null): string {
    foreach (call('cms_view_place_list', $set ? ['change_set_id' => $set] : [])['items'] as $row) {
        if ($row['place'] === $place && ($row['view'] ?? '') === $view) { return $row['revision']; }
    }

    return '';
};
$put = function (string $place, string $view, array $more = [], ?int $set = null, ?TestKey $key = null) use ($revision): array {
    return call('cms_view_place_set', ['place' => $place, 'view' => $view, 'revision' => $revision($place, $view, $set)] + $more + ($set ? ['change_set_id' => $set] : []), $key);
};
$row = function (string $view): array {
    return array_values(array_filter(call('cms_view_place_list')['items'], fn ($row) => ($row['view'] ?? '') === $view))[0];
};
Yii::$app->cache->flush();
test('inserts.none', function () use ($fresh, $product) {
    foreach (['product-price', 'catalog-ad', 'not-found'] as $place) {
        $fresh();
        SiteBlocks::inserts($place, null);
        $record = $product('a');
        $fresh();
        same([[], []], [queries(function () use ($place, $record, &$got) { $got = SiteBlocks::inserts($place, $record); }), $got], "$place: сайту без вставок — ни одного запроса");
    }
});
// У каждого испытания одно начало: пустой кеш, гость, вставок нет.
$GLOBALS['sxBefore'] = function () use ($sql, $site) {
    $sql("UPDATE {{%cms_site_view_place}} SET is_active = 0, current_version_id = NULL WHERE cms_site_id = $site AND place LIKE 'insert.%'");
    Yii::$app->user->setIdentity(null);
    Yii::$app->controller = null;
    Yii::$app->cache->flush();
    Yii::$app->request->headers->remove('X-Pjax');
    visit(null);
    enter(null);
};
$anna = person('Анна');
$before = $GLOBALS['sxBefore'];
$GLOBALS['sxBefore'] = function () use ($before, $anna) { $before(); enter($anna); };
test('inserts.item', function () use ($save, $put, $seen, $raw) {
    $save('ask', '<p>{{ item.name }}|{{ item.price }}|{{ item.availability_code }}|{{ page.name }}|{{ site.name }}</p>', 'product');
    $done = $put('product-price', 'ask');
    same(['published', true, 'product-price', 100, null], [$done['state'], $done['changed'], $done['inserts'][0]['place'], $done['order'], $done['section']]);
    ok(str_contains($seen(), 'Товар a &lt;i&gt;|') && str_contains($seen(), '|in_stock|'), $seen());
    ok(str_contains($seen('product-price', 'b'), 'Товар b'), 'у другого товара — его поля: '.$seen('product-price', 'b'));
    same('', $seen('product-text'), 'другое место пустое');
    $html = $raw();
    ok(str_contains($html, 'data-sx-block="insert:ask"') && !str_contains($html, 'data-sx-item') && !str_contains($html, 'sx-product-card'), $html);
    same('', $seen('product-price', null), 'без товара — пусто, страница цела');
});
test('inserts.order', function () use ($save, $put, $seen, $db, $site) {
    foreach (['one', 'two', 'three'] as $code) { $save($code, "<b>$code</b>"); }
    $put('product-price', 'one'); $put('product-price', 'two'); $put('product-price', 'three', ['order' => 5]);
    same('three/one/two', $seen(), 'меньше — раньше, равные — по времени создания');
    $put('product-price', 'three', ['order' => 500]);
    same('one/two/three', $seen());
    same(false, $put('product-price', 'three', ['order' => 500])['changed'], 'повтор');
    $put('product-price', 'one', ['is_active' => false]);
    same('two/three', $seen(), 'выключение одной не трогает соседей');
});
test('inserts.when', function () use ($save, $put, $seen, $color, $brands) {
    $save('w', '<b>да</b>');
    $shown = fn () => implode(',', array_filter(['a', 'b', 'c'], fn ($name) => $seen('product-price', $name) !== ''));
    foreach ([[['section' => 'catalog/plitka'], 'a,c'], [['section' => 'stena|svet'], 'a,b'], [['when' => ['brand' => Fixture::$key.'-alfa']], 'a'], [['section' => '', 'when' => ['stock' => 'in_stock']], 'a,c'], [['when' => ['stock' => 'on_order|out_of_stock']], 'b'],
        [['when' => [$color => 'Белый']], 'a'], [['when' => [$color => 'black']], ''], [['section' => 'catalog', 'when' => ['stock' => 'in_stock', 'brand' => $brands['alfa'].'|'.$brands['beta']]], 'a'], [['section' => 'svet'], ''], [['section' => '', 'when' => []], 'a,b,c']] as $i => [$more, $expect]) {
        $put('product-price', 'w', $more);
        same($expect, $shown(), "условие $i");
    }
});
test('inserts.partial', function () use ($save, $put, $row) {
    $save('p', '<b>да</b>');
    $said = $put('catalog-ad', 'p', ['after' => 4, 'section' => 'svet', 'when' => ['until' => '2099-01-01']])['message'];
    ok(str_contains($said, 'на подборках') && str_contains($said, 'with_filter=true'), "о фильтре и подборках сказано сразу: $said");
    ok(!str_contains($put('catalog-ad', 'p', ['with_filter' => true])['message'], 'подборках'), 'включено — говорить не о чем');
    $put('catalog-ad', 'p', ['with_filter' => false]);
    $put('catalog-ad', 'p', ['order' => 7]);
    $now = $row('p');
    same([7, 4, false, 'catalog/svet', '2099-01-01 00:00'], [$now['order'], $now['after'], $now['with_filter'], $now['section'], ((array) $now['when'])['until'] ?? null], 'чего нет в вызове, остаётся');
    $put('catalog-ad', 'p', ['is_active' => false]);
    $put('catalog-ad', 'p', ['after' => 2]);
    $now = $row('p');
    same([100, 2, null], [$now['order'], $now['after'], $now['section']], 'у выключенной прежнее не вспоминается');
});
test('inserts.dates', function () use ($save, $put, $seen) {
    $save('d', '<b>да</b>');
    $zones = [Yii::$app->timeZone, Yii::$app->formatter->timeZone];
    try {
        Yii::$app->timeZone = 'UTC'; // так в заготовках проектов: приложение живёт в UTC, сайт — по Москве
        Yii::$app->formatter->timeZone = 'Europe/Moscow';
        $put('product-price', 'd', ['when' => ['from' => '2026-10-01 12:00', 'until' => '2026-10-02']]);
        $at = fn (string $utc) => ['at' => strtotime("$utc UTC")];
        same(['', 'да', 'да', ''], [$seen(config: $at('2026-10-01 08:59')), $seen(config: $at('2026-10-01 09:00')), $seen(config: $at('2026-10-01 20:59')), $seen(config: $at('2026-10-01 21:00'))], 'минута открытия и закрытия — по часам сайта');
    } finally {
        [Yii::$app->timeZone, Yii::$app->formatter->timeZone] = $zones;
    }
});
test('inserts.gone', function () use ($save, $put, $seen, $row, $sql, $light, $brands, $prop, $color) {
    foreach (['g1' => ['section' => 'svet'], 'g2' => ['when' => ['brand' => (string) $brands['alfa']]], 'g3' => ['order' => 1, 'when' => [$color => 'Белый']]] as $code => $more) { $save($code, "<b>$code</b>"); $put('product-price', $code, $more); }
    same('g3/g2', $seen());
    $sql("UPDATE {{%cms_content_property}} SET is_active = 0 WHERE id = $prop"); $sql("UPDATE {{%shop_brand}} SET is_active = 0 WHERE id = {$brands['alfa']}"); $sql("UPDATE {{%cms_site_view_place}} SET options = REPLACE(options, '{$light->id}', '2000000000') WHERE place LIKE 'insert.%' AND cms_site_id = ".Fixture::$site->id); // раздел удалили
    try {
        Yii::$app->cache->flush();
        $seen('product-price', 'b');
        same('g2', $seen(), 'поле удалено — вставка молчит, соседняя на месте');
        foreach (['g1' => 'раздела #', 'g2' => 'бренд выключен', 'g3' => 'Поля '] as $code => $says) { ok($row($code)['works'] === false && str_contains($row($code)['warning'], $says), json_encode($row($code), JSON_UNESCAPED_UNICODE)); }
    } finally {
        $sql("UPDATE {{%cms_content_property}} SET is_active = 1 WHERE id = $prop"); $sql("UPDATE {{%shop_brand}} SET is_active = 1 WHERE id = {$brands['alfa']}");
    }
});
test('inserts.cache', function () use ($save, $put, $seen, $sql, $ids, $retail, $fresh, $product) {
    $save('price', '<b>{{ item.price }}</b>', 'product'); $save('plain', '<i>{{ site.name }}</i>'); $save('name', '<u>{{ item.name }}</u>', 'product');
    foreach (['price', 'plain', 'name'] as $code) { $put('product-price', $code); }
    $first = $seen();
    ok(str_contains($first, '1') && str_contains($first, '000'), $first);
    same($first, $seen(), 'из кеша то же');
    $record = $product('a'); $fresh(); $record->shopProduct;
    $list = queries(fn () => SiteBlocks::inserts('product-price', $record)); $count = count($list);
    $sql("UPDATE {{%shop_product_price}} SET price = 7777 WHERE product_id = {$ids['a']}");
    ok(str_contains($seen(), '777'), 'цена, изменённая мимо моделей, видна сразу: '.$seen());
    $sql("UPDATE {{%shop_product_price}} SET price = 1000 WHERE product_id = {$ids['a']}");
    ok($count <= 14, "запросов с готовым кешем: $count ".implode("\n", $list));
});
test('inserts.cold', function () use ($save, $put, $fresh, $product) {
    // Шаблоны страницы прочитаны раньше, чем стало известно о вставках: о них базу тогда не спрашивают, а сами вставки всё равно видны.
    $save('cold', '<b>да</b>');
    $put('product-price', 'cold');
    $record = $product('a');
    $blocks = $fresh();
    Yii::$app->cache->flush();
    $read = queries(fn () => $blocks->views()->state('cold'));
    same([], array_values(preg_grep('~insert\\.~', $read)), 'чтение шаблонов о вставках не спрашивает');
    same(1, count(SiteBlocks::inserts('product-price', $record)), 'вставка на месте');
});
test('inserts.plain', function () use ($save, $put, $fresh, $product) {
    // Шаблону без полей товара товар не нужен: одна готовая вставка на все страницы, магазин не спрошен.
    $save('adv', '<b>{{ site.name }}</b>', 'product'); $put('product-text', 'adv');
    $fresh(); SiteBlocks::inserts('product-text', $product('a'));
    $record = $product('b'); $fresh();
    $list = queries(function () use ($record, &$got) { $got = SiteBlocks::inserts('product-text', $record); });
    ok(count($got) === 1 && count($list) === 1 && str_contains($list[0], 'cms_site_view'), implode("\n", $list));
});
test('inserts.price', function () use ($save, $put, $seen, $add, $sql, $site, $retail, $ids, $anna) {
    // Оптовик видит свою цену, гость — свою, в каком бы порядке они ни пришли.
    $save('whole', '<b>{{ item.price }}|{{ item.discount }}</b>', 'product'); $put('product-price', 'whole');
    $sql("UPDATE {{%shop_site}} SET is_show_prices = 1 WHERE id = $site");
    $plain = $seen();
    // Скидка только гостям: вошедший покупатель её видеть не должен, в каком бы порядке они ни открыли страницу.
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Гостям', 'is_active' => 1, 'value' => 50, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 1, 'is_last' => 0, 'max_discount' => 0]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $discount, 'auth_item_name' => 'guest']);
    $as = function ($who) use ($seen): string { Yii::$app->user->setIdentity($who); return $seen(); }; // кеш общий: enter() его сбросил бы
    try {
        foreach ([1, 2] as $round) {
            ok(str_contains($as(null), '-50%'), "гость, показ $round: ".$seen());
            same($plain, $as($anna), "вошедший, показ $round");
        }
    } finally {
        $sql("DELETE FROM {{%shop_discount2auth_item}} WHERE shop_discount_id = $discount"); $sql("DELETE FROM {{%shop_discount}} WHERE id = $discount");
    }
    same($plain, $as(null), 'скидки нет — и следа её нет');
    $sql("UPDATE {{%shop_site}} SET is_show_prices = 0 WHERE id = $site");
    Yii::$app->cache->flush(); // настройки магазина ядро помнит само, как и вся страница
    try { same('|', $seen(), 'цены скрыты — во вставке их тоже нет'); } finally { $sql("UPDATE {{%shop_site}} SET is_show_prices = 1 WHERE id = $site"); }
});
test('inserts.broken', function () use ($save, $put, $seen, $raw, $sql, $fresh, $product) {
    $save('good', '<b>цел</b>'); $put('product-price', 'good');
    $save('bad', ['item' => '<div>{{ site.name }}</div>', 'css' => '.bad { color: red }']); $put('product-price', 'bad', ['order' => 1]);
    $id = CmsSiteView::findOne(['code' => 'bad', 'cms_site_id' => Fixture::$site->id])->current_version_id;
    $sql("UPDATE {{%cms_site_view_version}} SET item_html = '<div><p>открыт' WHERE id = $id");
    Yii::$app->cache->flush();
    same('цел', $seen(), 'незакрытый тег до страницы не доходит, соседняя вставка на месте');
    same('<span data-sx-block="insert:good" data-sx-list style="display:contents"><b>цел</b></span>', $raw());
    $page = $fresh(['isolated' => true]);
    SiteBlocks::inserts('product-price', $product('a'));
    same('', $page->takeCss(), 'и стилей от неё нет');
    $save('blank', '{% if item.price == "нет такой" %}<b>пусто</b>{% endif %}', 'product'); $put('product-end', 'blank');
    $fresh();
    same([], SiteBlocks::inserts('product-end', $product('a')), 'шаблон ничего не вывел — вставки нет');
});
test('inserts.blocks', function () use ($save, $put, $seen, $product) {
    view('in-news', 'content', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<div>{{ items }}</div>']);
    $save('news', '<section><h3>{{ item.name }}</h3><sx-block type="content" content="'.Fixture::$news->code.'" limit="1" view="in-news">НЕТ</sx-block></section>', 'product');
    $put('product-price', 'news');
    ok(str_contains($seen(), 'Третья') && !str_contains($seen(), 'НЕТ'), $seen());
    // Блок в обёртке блока: так устроено окно с формой.
    view('in-deep', 'content', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<div><sx-block type="content" content="'.Fixture::$news->code.'" limit="1" view="in-news">ГЛУБОКО</sx-block>{{ items }}</div>']);
    $save('deep', '<sx-block type="content" content="'.Fixture::$news->code.'" limit="1" view="in-deep">НЕТ</sx-block>'); $put('product-end', 'deep');
    ok(!str_contains($seen('product-end'), 'ГЛУБОКО') && !str_contains($seen('product-end'), 'НЕТ'), 'блок внутри блока: '.$seen('product-end'));
    // Длинный текст страницы вставок не отменяет, и они его тоже.
    $page = Fixture::page(['maxBlocks' => 1]);
    $block = '<sx-block type="content" content="'.Fixture::$news->code.'" limit="1" view="in-news">НЕТ</sx-block>';
    $page->prepare($block);
    ok(str_contains(implode(array_column(SiteBlocks::inserts('product-price', $product('a')), 'html')), 'Третья'), 'у вставок свой счёт блоков');
});
test('inserts.pjax', function () use ($save, $put, $fresh, $product, $raw) {
    $save('link', ['item' => '<p><a href="/dostavka">Доставка</a> <a href="#zayavka" data-pjax="1">Окно</a></p>', 'js' => 'window.hits = (window.hits || 0) + 1;'], '', scripter());
    $put('product-price', 'link', [], null, scripter());
    $put('product-end', 'link', ['order' => 3], null, scripter());
    $html = $raw();
    ok(str_contains($html, '<a data-pjax="0" href="/dostavka">') && str_contains($html, '<a href="#zayavka" data-pjax="1">'), $html);
    ok(str_contains($raw('product-end'), '<a href="/dostavka">'), 'вне колонки ссылки как есть');
    $js = fn () => implode('', Yii::$app->view->js[yii\web\View::POS_READY] ?? []);
    Yii::$app->view->js = [];
    $raw();
    ok(!str_contains($js(), 'sx:block:update'), 'обычной странице событие не нужно');
    Yii::$app->request->headers->set('X-Pjax', 'true');
    $raw();
    ok(str_contains($js(), 'sx:block:update') && str_contains($js(), 'insert:link'), $js());
    $once = PageScript::compose(['a' => 'x()'], ['a' => 5]);
    ok(str_contains($once, 'if(done["a-5"]){return}') && PageScript::compose(['a' => 'x()']) === "/* a */\ntry{(function(){\nx()\n})()}catch(e){setTimeout(function(){throw e})}\n", $once);
});
test('inserts.catalog', function () use ($save, $put, $light, $tiles, $fresh) {
    $save('ad', '<b>Реклама</b>'); $save('top', '<b>{{ section.name }}</b>');
    $put('catalog-ad', 'ad', ['after' => 2, 'section' => 'catalog/plitka']); $put('catalog-top', 'top');
    $list = function (?string $dir, int $total, array $get = [], string $route = 'tree/view', bool $ajax = false) use ($fresh): array {
        $fresh(); visit($dir);
        Yii::$app->view->params = [];
        Yii::$app->controller = new class(strtok($route, '/'), Yii::$app->getModule('cms')) extends yii\web\Controller {};
        Yii::$app->controller->action = new yii\base\InlineAction(substr($route, strlen(strtok($route, '/')) + 1), Yii::$app->controller, 'actions');
        Yii::$app->request->setQueryParams($get);
        $ajax ? Yii::$app->request->headers->set('X-Requested-With', 'XMLHttpRequest') : Yii::$app->request->headers->remove('X-Requested-With');
        $data = new yii\data\ArrayDataProvider(['allModels' => $total ? range(1, $total) : [], 'pagination' => ['pageSize' => 3]]);
        $around = PageInserts::around(Yii::$app->view, $data, 'col-4');
        $at = null;
        foreach (array_values($data->getModels()) as $i => $model) { $around['after'] && ($around['after'])($model, $i, $i, null) !== null and $at = $i + 1; }
        $second = PageInserts::around(Yii::$app->view, $data, 'col-4');
        Yii::$app->request->setQueryParams([]); Yii::$app->controller = null; Yii::$app->request->headers->remove('X-Requested-With');

        return [strip_tags($around['top']), $at, $second['after'] === null && $second['top'] === ''];
    };
    same(['Плитка', 2, true], $list('catalog/plitka', 9), 'после второй карточки, один раз на страницу');
    same(['Стена', 2, true], $list('catalog/plitka/stena', 9), 'и в подразделе');
    same(['Свет', null, true], $list('catalog/svet', 9), 'в чужом разделе рекламы нет');
    same(['Плитка', 1, true], $list('catalog/plitka', 1), 'карточек меньше — последней');
    same(['', null, true], $list('catalog/plitka', 0), 'список пуст — вокруг него пусто');
    same(['Плитка', null, true], $list('catalog/plitka', 9, ['page' => 2]), 'только первая порция');
    same(['', null, true], $list('catalog/plitka', 9, ['page' => 2], 'tree/view', true), 'подгрузке вставки не нужны');
    $filter = fn (array $data) => ['f' => base64_encode(json_encode($data))];
    same(['Плитка', null, true], $list('catalog/plitka', 9, $filter(['p' => ['f' => '100', 't' => '']])), 'выбран фильтр — рекламы нет');
    same(['Плитка', 2, true], $list('catalog/plitka', 9, $filter(['p' => ['f' => '', 't' => ''], 's' => ['value' => 'price'], 'a' => ['value' => 1]])), 'порядок и наличие — не фильтр');
    same(['', null, true], $list('catalog/plitka', 9, [], 'result/index'), 'поиск — не каталог');
    $put('catalog-ad', 'ad', ['with_filter' => true]);
    same(['Плитка', 2, true], $list('catalog/plitka', 9, $filter(['p' => ['f' => '100']])), 'показ при фильтре включён');
});
test('inserts.refuse', function () use ($save, $put, $color) {
    $save('r', '<b>да</b>'); $save('ri', '<b>{{ item.name }}</b>', 'product');
    denied('Нужен after', fn () => $put('catalog-ad', 'r'));
    denied('бывают только у карточки', fn () => $put('product-price', 'r', ['after' => 2]));
    denied('такой записи нет', fn () => $put('catalog-top', 'ri'));
    denied('Условия «stock»', fn () => $put('catalog-top', 'r', ['when' => ['stock' => 'in_stock']]));
    denied('такого наличия нет', fn () => $put('product-price', 'r', ['when' => ['stock' => 'yes']]));
    denied('«Зелёный» у поля нет, есть: Белый, Чёрный', fn () => $put('product-price', 'r', ['when' => [$color => 'Зелёный']]));
    denied('Поля net', fn () => $put('product-price', 'r', ['when' => ['filter-net' => '1']]));
    denied('Раздел называют параметром section', fn () => $put('product-price', 'r', ['when' => ['section' => 'svet']]));
    denied('from не раньше until', fn () => $put('product-price', 'r', ['when' => ['from' => '2027-02-01', 'until' => '2027-01-01']]));
    denied('Нужен view', fn () => call('cms_view_place_set', ['place' => 'product-price', 'is_active' => false]));
    denied('только у вставок', fn () => call('cms_view_place_set', ['place' => 'header', 'view' => 'r', 'when' => ['brand' => 'x']]));
    denied('Вставки: product-price', fn () => call('cms_view_place_set', ['place' => 'under-price', 'view' => 'r']));
    view('r-card', 'product', ['item' => '<b>{{ item.name }}</b>']);
    denied('сделан как card', fn () => $put('product-price', 'r-card'));
});
test('inserts.update', function () use ($save, $put, $db, $fresh) {
    $save('u', '<b>да</b>');
    $schema = $db->getTableSchema('{{%cms_site_view_place}}');
    $columns = $schema->columns;
    try {
        unset($schema->columns['options']); // код уже новый, миграция ещё не применена
        denied('Примените миграции', fn () => $put('product-price', 'u'));
        Yii::$app->cache->flush();
        $asked = queries(fn () => $fresh()->views()->places()->idle()); // список мест и проверка набора
        ok((bool) preg_grep('~cms_site_view_place~', $asked), 'места прочитаны');
        same([], array_values(preg_grep('~[`.]options`~', $asked)), 'столбца, которого ещё нет, не читает никто');
    } finally {
        $schema->columns = $columns;
    }
    same('published', $put('product-price', 'u')['state']);
});
test('inserts.disabled', function () use ($save, $put, $db, $site, $ids) {
    $save('dis', '<b>да</b>');
    $set = newSet('Выключенное');
    $put('catalog-top', 'dis', [], $set);
    $tree = (int) $db->createCommand("SELECT id FROM {{%cms_tree}} WHERE cms_site_id = $site AND dir = 'catalog/svet'")->queryScalar();
    $said = fn (string $object, int $id) => call('cms_change_set_preview', ['change_set_id' => $set, 'object' => $object, 'id' => $id])['links'][0]['warning'] ?? '';
    same('', $said('cms_tree', $tree));
    try {
        $db->createCommand("UPDATE {{%cms_tree}} SET active = 'N' WHERE id = $tree")->execute();
        $db->createCommand("UPDATE {{%cms_content_element}} SET active = 'N' WHERE id = {$ids['a']}")->execute();
        ok(str_contains($said('cms_tree', $tree), 'по прямому адресу он открывается'), 'раздел: '.$said('cms_tree', $tree));
        ok(str_contains($said('cms_content_element', (int) $ids['a']), 'не открывается'), 'запись: '.$said('cms_content_element', (int) $ids['a']));
    } finally {
        $db->createCommand("UPDATE {{%cms_tree}} SET active = 'Y' WHERE id = $tree")->execute();
        $db->createCommand("UPDATE {{%cms_content_element}} SET active = 'Y' WHERE id = {$ids['a']}")->execute();
    }
});
test('inserts.set', function () use ($save, $put, $seen, $revision, $row, $db, $site) {
    $save('s1', '<b>было</b>'); $put('product-price', 's1', ['order' => 3, 'when' => ['stock' => 'in_stock']]);
    $state = fn () => $db->createCommand("SELECT place, scope_id, is_active, options FROM {{%cms_site_view_place}} WHERE cms_site_id = $site AND place LIKE 'insert.%' AND is_active = 1 ORDER BY id")->queryAll();
    $was = [$state(), $seen()];
    $set = newSet('Вставки');
    $draft = call('cms_view_draft_save', ['code' => 's2', 'purpose' => 'insert', 'parts' => ['item' => '<b>стало</b>'], 'change_set_id' => $set]);
    $put('product-price', 's2', ['order' => 1], $set);
    $changed = $put('product-price', 's1', ['when' => ['stock' => 'on_order']], $set);
    same([3, 'on_order'], [$changed['order'], ((array) $changed['when'])['stock']], 'порядок остался с сайта');
    same([['s1', 'изменится', 'on_order']], array_values(array_map(fn ($row) => [$row['view'], $row['change'], ((array) $row['when'])['stock'] ?? null], array_filter($changed['inserts'], fn ($row) => $row['view'] === 's1'))), 'набор говорит, какой вставка станет');
    same($was, [$state(), $seen()], 'черновик сайта не меняет');
    $draftRow = array_values(array_filter(call('cms_view_place_list', ['change_set_id' => $set])['items'], fn ($row) => $row['view'] === 's1'))[0];
    same('on_order', ((array) $draftRow['when'])['stock']);
    publishSet($set);
    same(['стало', 'стало/было'], [$seen(), $seen('product-price', 'b')]);
    call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    same($was, [$state(), $seen()], 'один вызов вернул и шаблоны, и порядок, и условия');
    $history = call('cms_view_place_list', ['place_id' => $row('s1')['id']])['items'];
    same(['on_order', 'in_stock'], array_map(fn ($item) => ((array) $item['when'])['stock'], array_slice($history, 0, 2)), 'условия видны в истории');
});
test('inserts.scripts', function () use ($save, $put) {
    call('cms_view_draft_save', ['code' => 'js', 'purpose' => 'insert', 'parts' => ['item' => '<b>да</b>', 'js' => 'go();']], scripter());
    call('cms_view_publish', ['code' => 'js', 'version' => 1, 'current_version' => 0], scripter());
    barred('cms.view.script', fn () => $put('product-price', 'js', [], null, keyOf(['cms.view.script'])));
    same('published', $put('product-price', 'js', [], null, scripter())['state']);
});
test('inserts.check', function () use ($save, $put) {
    $bad = fn (array $arguments) => implode(',', array_column(call('cms_view_validate', ['purpose' => 'insert'] + $arguments)['issues'], 'code'));
    ok(str_contains($bad(['parts' => ['item' => '<b>{{ item.name }}</b>']]), 'insert.item'), 'item без source');
    ok(str_contains($bad(['parts' => ['item' => '<div><b>x</b>']]), 'html.'), 'незакрытый тег');
    same('', $bad(['source' => 'product', 'parts' => ['item' => '<div>{{ item.name }}{% cart_button item %}</div>']]));
    denied('один текст — item', fn () => call('cms_view_validate', ['purpose' => 'insert', 'parts' => ['item' => '<b>x</b>', 'wrapper' => '<i>{{ items }}</i>']]));
    denied('нет source=menu', fn () => call('cms_view_draft_save', ['code' => 'zz', 'purpose' => 'insert', 'source' => 'menu', 'parts' => ['item' => '<b>x</b>']]));
});
test('inserts.preview', function () use ($save, $ids, $db) {
    $save('pv', ['item' => '<b>{{ item.name }}|{{ item.price }}</b>{% cart_button item %}', 'css' => '.pv { color: red }'], 'product');
    $count = fn () => array_map(fn ($table) => (int) $db->createCommand("SELECT COUNT(*) FROM {{%$table}}")->queryScalar(), ['shop_user', 'shop_order', 'cms_saved_filter', 'cms_content_element']);
    $was = $count();
    $shown = call('cms_view_preview', ['code' => 'pv', 'page' => ['object' => 'cms_content_element', 'id' => $ids['a']]]);
    same('ok', $shown['status'], json_encode($shown, JSON_UNESCAPED_UNICODE));
    ok(str_contains($shown['html']['text'], 'Товар a') && str_contains($shown['css']['text'], 'color: red'), $shown['html']['text']);
    same($was, $count(), 'просмотр в базе ничего не создал');
    denied('нужна его страница', fn () => call('cms_view_preview', ['code' => 'pv']));
});
test('inserts.examples', function () use ($put, $seen) {
    $source = call('cms_view_source_list');
    same(['product-note', 'catalog-ad'], array_keys($source['inserts']['examples']));
    same(8, count($source['inserts']['places']));
    foreach (array_keys($source['inserts']['examples']) as $code) {
        $example = call('cms_view_source_get', ['source' => 'insert', 'example' => $code]);
        $one = $example['example'];
        $saved = call('cms_view_draft_save', ['code' => $code, 'purpose' => $one['purpose'], 'parts' => $one['parts']] + array_intersect_key($one, ['source' => 1]));
        ok($saved['valid'] && empty($saved['advice']), json_encode($saved, JSON_UNESCAPED_UNICODE));
        call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => 0]);
        same('published', call('cms_view_place_set', (isset($example['place_set']['section']) ? ['section' => 'catalog'] : []) + $example['place_set'])['state'], $code);
    }
    ok(str_contains($seen(), 'Уточнить наличие'), $seen());
});
// Файлы проекта — раньше файлов темы, как в настоящем проекте.
$wasThemes = [Yii::$app->view->themes, Yii::$app->view->theme];
$enterTheme = function (array $files = []): void {
    static $n = 0;
    $view = Yii::$app->view;
    $root = sys_get_temp_dir().'/inserts-'.getmypid().'/'.++$n;
    foreach ($files as $file => $text) { is_dir(dirname("$root/$file.php")) || mkdir(dirname("$root/$file.php"), 0777, true); file_put_contents("$root/$file.php", $text); }
    $config = $view->themes['unify_shop'];
    $config = is_array($config) ? $config : ['class' => $config];
    $config['pathMap'] = ['@app/views' => [$root, '@skeeks/cms/themes/unifyshop/views', '@skeeks/cms/themes/unify/views']];
    $view->themes = ['unify_shop' => $config] + $view->themes;
    $view->theme = Yii::createObject($config);
};
test('inserts.theme', function () use ($enterTheme, $save, $put, $fresh, $product, $ids) {
    $enterTheme();
    $code = fn (string $view) => php_strip_whitespace(Yii::$app->view->theme->applyTo(Yii::getAlias("@app/views/$view.php")));
    foreach (PageInserts::FILES as $place => $views) {
        foreach ($views as $view) { ok(str_contains($code($view), str_starts_with($place, 'catalog-') ? 'PageInserts::around(' : "('$place'"), "$place: точка в $view"); }
    }
    $save('t', '<b>Т</b>'); $put('catalog-ad', 't', ['after' => 2]); $put('catalog-bottom', 't'); $put('catalog-top', 't');
    $fresh(); visit('catalog');
    Yii::$app->controller = new class('tree', Yii::$app->getModule('cms')) extends yii\web\Controller {};
    Yii::$app->controller->action = new yii\base\InlineAction('view', Yii::$app->controller, 'actions');
    Yii::$app->view->params = ['sxCatalogLdItems' => []];
    $data = new yii\data\ActiveDataProvider(['query' => ShopCmsContentElement::find()->andWhere([ShopCmsContentElement::tableName().'.id' => array_values($ids)])->innerJoinWith('shopProduct')]);
    $html = Yii::$app->view->render('@app/views/products/product-list', ['dataProvider' => $data]);
    same([3, 1, 3, 3], [preg_match_all('~class="[^"]*sx-product-card-wrapper[^"]*"~', $html), preg_match_all('~class="[^"]*\bsx-insert-card\b[^"]*"~', $html), preg_match_all('~data-sx-block="insert:t"~', $html), count(Yii::$app->view->params['sxCatalogLdItems'])], 'три карточки, одна реклама, в ItemList — только товары');
    $at = fn (string $what, int $from = 0) => strpos($html, $what, $from);
    ok($at('insert:t') < $at('sx-product-list"') && $at('sx-insert-card') > $at('data-key="1"') && strrpos($html, 'insert:t') > strrpos($html, 'data-key='), 'сверху, внутри и снизу');
});
test('inserts.project', function () use ($enterTheme, $save, $put) {
    $save('pr', '<b>П</b>'); $save('pr2', '<b>П</b>');
    $warn = fn (string $place, string $view = 'pr', array $more = []) => implode(' ', $put($place, $view, $more)['warnings'] ?? []);
    $enterTheme();
    same(['', ''], [$warn('product-price'), $warn('catalog-top')], 'своих файлов нет — и говорить не о чем');
    $enterTheme(['modules/cms/content-element/product/mobile' => '<?php // PageInserts', 'products/product-list' => '<?php echo 1;']);
    ok(str_contains($text = $warn('product-price', 'pr2'), 'На телефоне вставки не будет') && str_contains($text, 'mobile.php'), $text);
    ok(str_contains($text = $warn('catalog-top', 'pr2'), 'В списке товаров вставки не будет'), $text);
    $enterTheme(['modules/cms/content-element/product/default' => '<?php echo 1;', 'modules/cms/content-element/product/minimal' => '<?php echo 1;', 'modules/cms/content-element/product/mobile' => '<?php echo 1;']);
    $off = $put('product-end', 'pr');
    ok(str_contains(implode($off['warnings']), 'Вставка не покажется') && str_contains(implode($off['warnings']), 'default.php'), json_encode($off, JSON_UNESCAPED_UNICODE));
    $row = array_values(array_filter(call('cms_view_place_list')['items'], fn ($row) => $row['place'] === 'product-end'))[0];
    same(false, $row['works'], 'и в списке мест');
    $enterTheme(['modules/shop/brand/view' => '<?php echo 1;']);
    ok(str_contains($text = $warn('catalog-bottom'), 'Страницу бренда целиком выводит файл проекта'), $text);
    $enterTheme(['modules/shop/brand/view' => '<?php echo $this->render("@app/views/products/product-list");']);
    same('', $warn('catalog-ad', 'pr', ['after' => 3]), 'свой вид зовёт общий список — вставка там есть');
});
[Yii::$app->view->themes, Yii::$app->view->theme] = $wasThemes;
test('inserts.off', function () use ($save, $put, $seen) {
    $save('o', '<b>да</b>'); $put('product-price', 'o');
    $params = Yii::$app->params;
    try {
        Yii::$app->params['siteBlocks']['inserts'] = false;
        same('', $seen(), 'выключено настройкой');
        unset(Yii::$app->params['siteBlocks']['inserts'], Yii::$app->params['siteBlocks']['insertPlaces']);
        same('', $seen(), 'магазин без мест');
        same(false, isset(call('cms_view_source_list')['inserts']));
        denied('place: page', fn () => call('cms_view_place_set', ['place' => 'product-price', 'view' => 'o']));
    } finally { Yii::$app->params = $params; }
});
