<?php
// Своя страница бренда и коллекции: какой шаблон действует, что отвергается, готовые части, поломка без следов, личная цена, соседний сайт, набор изменений и API.
use skeeks\cms\models\CmsTree;
use skeeks\cms\shop\helpers\OwnPages;
use skeeks\cms\shop\models\{ShopBrand, ShopCollection};
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\SiteBlocks;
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
$prices = [];
foreach ([$site, (int) Fixture::$other->id] as $id) {
    $add('shop_site', ['id' => $id, 'is_show_product_only_quantity' => 0]);
    $add('cms_theme', ['cms_site_id' => $id, 'code' => 'unify_shop', 'is_active' => 1, 'priority' => 1]);
    $prices[$id] = $add('shop_type_price', ['cms_site_id' => $id, 'name' => 'Розничная', 'is_default' => 1]);
}
$sites = [$site => skeeks\cms\shop\models\CmsSite::findOne($site), (int) Fixture::$other->id => skeeks\cms\shop\models\CmsSite::findOne((int) Fixture::$other->id)];
[Fixture::$site, Fixture::$other] = array_values($sites);
$enterSite = function (int $id) use ($sites): void {
    Fixture::enter($sites[$id]);
    Yii::$app->cms->cmsSite = $sites[$id];
};
$wasSite = Yii::$app->cms->cmsSite;
$enterSite($site);
$goods = [];
foreach (array_keys($sites) as $id) {
    $catalog = Fixture::tree($sites[$id], Fixture::$trees["$id/"], 'catalog', 'Каталог', ['view_file' => 'main-catalog']);
    $db->createCommand()->update('{{%shop_site}}', ['catalog_cms_tree_id' => $catalog->id], ['id' => $id])->execute();
    $goods[$id] = Fixture::tree($sites[$id], $catalog, 'plitka', 'Плитка', ['view_file' => 'catalog']);
    Fixture::tree($sites[$id], Fixture::$trees["$id/"], 'brands', 'Бренды', ['view_file' => 'brands']);
}
$brands = $sets = [];
foreach (['Альфа' => ['logo_image_id' => Fixture::$image, 'country_alpha2' => 'IT', 'description_short' => '<p>Кратко</p>', 'description_full' => '<p>Полный <button onclick="x()">текст</button></p>'], 'Бета' => [], 'Вега' => ['is_active' => 0], 'Гамма' => []] as $name => $more) {
    $brands[$name] = $add('shop_brand', $more + ['name' => $name, 'code' => Fixture::$key.'-'.count($brands), 'is_active' => 1]);
    $sets[$name] = $add('shop_collection', ['name' => "Серия $name", 'code' => Fixture::$key.'-c'.count($sets), 'is_active' => $more['is_active'] ?? 1, 'shop_brand_id' => $brands[$name], 'cms_image_id' => $name === 'Бета' ? null : Fixture::$image]);
}
$product = function (int $id, string $name, string $brand, float $price) use ($add, $content, $goods, $brands, $sets, $prices): int {
    $row = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $id, 'tree_id' => $goods[$id]->id, 'code' => 'op-'.md5($id.$name), 'name' => $name, 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 1, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $row, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brands[$brand]]);
    $add('shop_product_price', ['product_id' => $row, 'type_price_id' => $prices[$id], 'price' => $price, 'currency_code' => 'RUB']);
    $add('shop_product2collection', ['shop_product_id' => $row, 'shop_collection_id' => $sets[$brand]]);

    return $row;
};
$items = [$product($site, 'Товар один', 'Альфа', 1000), $product($site, 'Товар два', 'Альфа', 2000), $product($site, 'Товар три', 'Бета', 3000)];
$foreign = $product((int) Fixture::$other->id, 'ЧУЖОЙ товар', 'Альфа', 777);

$enterTheme = function (array $files = []): void { // файлы проекта — раньше файлов темы
    static $n = 0;
    $view = Yii::$app->view;
    $root = sys_get_temp_dir().'/opages-'.getmypid().'/'.++$n;
    foreach ($files as $file => $text) { is_dir(dirname("$root/$file.php")) || mkdir(dirname("$root/$file.php"), 0777, true); file_put_contents("$root/$file.php", $text); }
    $config = $view->themes['unify_shop'];
    $config = is_array($config) ? $config : ['class' => $config];
    $config['pathMap'] = ['@app/views' => [$root, '@skeeks/cms/themes/unifyshop/views', '@skeeks/cms/themes/unify/views']];
    $view->themes = ['unify_shop' => $config] + $view->themes;
    $view->theme = Yii::createObject($config);
};
$wasThemes = [Yii::$app->view->themes, Yii::$app->view->theme];
$classes = ['brand' => ShopBrand::class, 'collection' => ShopCollection::class];
/** Страница, как её спрашивает контроллер: заголовок уже поставлен, память магазина о прежнем посетителе сброшена. */
$open = function (string $source, int $id, array $config = []) use ($shop, $classes): ?string {
    (function () { $this->_shopUser = $this->_stores = $this->_supplierStores = null; })->call($shop);
    unset(Yii::$app->skeeks->site->shopSite);
    ($GLOBALS['opVisitor'] ?? null) && $GLOBALS['opVisitor']();
    Fixture::page($config);
    $view = Yii::$app->view;
    $view->clear();
    $view->params = [];
    $view->title = 'Заголовок контроллера';
    $view->registerMetaTag(['name' => 'description', 'content' => 'Описание контроллера'], 'description');
    Yii::$app->breadcrumbs->parts = [];
    $controller = Yii::$app->createController("shop/$source/view")[0];
    $controller->action = $controller->createAction('view');
    $controller->_model = $classes[$source]::findOne($id);
    Yii::$app->controller = $controller;

    return OwnPages::of($source, $controller->_model);
};
$why = fn () => ($r = Yii::$app->siteBlocks->recordPageResult()) ? trim("$r->status $r->code") : 'нет места';
$pageView = function (string $code, string $source, string $item, bool $publish = true) {
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, "Страница $code", $source, 'page');
    $version = $store->addVersion($view, ['item' => $item]);
    $publish and $store->publish($view, $version);

    return $view;
};
$places = fn (): PlaceStore => Fixture::page()->views()->places();
$set = function (string $source, ?string $code, string|int|null $record = null) use ($places): bool {
    $store = $places();

    return $store->set($store->recordKey($source, $record), $code === null ? null : Yii::$app->get('siteBlocks')->views()->find($code));
};
$offAll = function () use ($db, $site): void {
    $db->createCommand()->delete('{{%cms_site_view_place}}', ['cms_site_id' => $site])->execute();
    Yii::$app->cache->flush();
};
$enterTheme();
$wasSeo = Yii::$app->seo->canUrl;
Yii::$app->seo->canUrl = new skeeks\siteblocks\preview\SilentCanUrl; // на сайте канонический адрес — объект: списки с отборами называют ему свои параметры
$pageView('op-brand', 'brand', '<h1>ОБЩАЯ {{ item.name }}</h1>');
$pageView('op-own', 'brand', '<h1>СВОЯ {{ item.name }}</h1>');
$pageView('op-coll', 'collection', '<h1>СЕРИЯ {{ item.name }}|{{ item.brand.name }}</h1>');

test('opages.none', function () use ($open, $brands, $sets, $why) {
    Yii::$app->cache->flush();
    same([null, null], [$open('brand', $brands['Альфа']), $open('collection', $sets['Альфа'])], 'мест нет');
    $model = ShopBrand::findOne($brands['Альфа']);
    Yii::$app->clear('siteBlocks');
    Yii::$app->set('siteBlocks', ['class' => SiteBlocks::class]);
    same([], queries(fn () => SiteBlocks::sourcePage('brand', $model)), 'и это не стоит ни запроса');
    ok(!Yii::$app->has('siteBlocks', true), 'ни компонента');
});
test('opages.filter_address', function () use ($open, $brands, $sets, $enterTheme) {
    // Отбор коллекции приходит вторым запросом, но параметр адреса известен с первого: иначе адрес с отбором переводит на адрес без него.
    $enterTheme();
    $seo = Yii::$app->seo;
    $was = $seo->canUrl;
    try {
        foreach (['brand' => [$brands['Альфа'], true], 'collection' => [$sets['Альфа'], true], 'collection ' => [$sets['Пустая'] ?? null, false]] as $source => [$id, $isKnown]) {
            if (!$id) { continue; }
            $seo->canUrl = new skeeks\siteblocks\preview\SilentCanUrl;
            $open(trim($source), $id);
            Yii::$app->view->render('@app/views/modules/shop/'.trim($source).'/view', ['model' => Yii::$app->controller->model]);
            same($isKnown, array_key_exists('f', (array) $seo->canUrl->important_params), $source);
        }
        // Канонический адрес на сайте бывает выключен.
        $seo->canUrl = false;
        $open('collection', $sets['Альфа']);
        ok(str_contains((string) Yii::$app->view->render('@app/views/modules/shop/collection/view', ['model' => Yii::$app->controller->model]), 'Товар один'), 'без канонического адреса страница открывается');
    } finally {
        $seo->canUrl = $was;
    }
});
test('opages.choose', function () use ($open, $set, $brands, $sets, $why, $offAll) {
    $offAll();
    ok($set('brand', 'op-brand'), 'назначен');
    same(['<h1>ОБЩАЯ Альфа</h1>', '<h1>ОБЩАЯ Бета</h1>', null], [$open('brand', $brands['Альфа']), $open('brand', $brands['Бета']), $open('collection', $sets['Альфа'])], 'общий — всем брендам, коллекциям — нет');
    ok($set('brand', 'op-own', Fixture::$key.'-0'), 'по коду');
    same(['<h1>СВОЯ Альфа</h1>', '<h1>ОБЩАЯ Бета</h1>'], [$open('brand', $brands['Альфа']), $open('brand', $brands['Бета'])], 'сосед не изменился');
    same(false, $set('brand', 'op-own', $brands['Альфа']), 'номер — то же место');
    $one = queries(fn () => Fixture::page()->views()->places()->recordPageFor('brand', $brands['Альфа']));
    same(1, count($one), 'выбор — один запрос');
    ok($set('brand', null, $brands['Альфа']), 'выключено');
    same('<h1>ОБЩАЯ Альфа</h1>', $open('brand', $brands['Альфа']), 'своё место выключили — действует общее');
    $set('brand', 'op-own', $brands['Альфа']);
    $views = Fixture::page()->views();
    $views->setActive($views->find('op-own'), false);
    same([null, 'error view.off'], [$open('brand', $brands['Альфа']), $why()], 'шаблон записи снят — штатная, а не общая');
    same('<h1>ОБЩАЯ Бета</h1>', $open('brand', $brands['Бета']));
    $views = Fixture::page()->views();
    $views->setActive($views->find('op-own'), true);
    same('<h1>СВОЯ Альфа</h1>', $open('brand', $brands['Альфа']));
    $set('brand', null);
    same(['<h1>СВОЯ Альфа</h1>', null], [$open('brand', $brands['Альфа']), $open('brand', $brands['Бета'])], 'свой работает и без общего');
    $set('collection', 'op-coll', $sets['Бета']);
    same([null, '<h1>СЕРИЯ Серия Бета|Бета</h1>'], [$open('collection', $sets['Альфа']), $open('collection', $sets['Бета'])]);
    same('<h1>СВОЯ Альфа</h1>', $open('brand', $brands['Альфа']), 'номера брендов и коллекций не путаются');
});
test('opages.sites', function () use ($open, $set, $brands, $offAll, $enterSite, $site, $foreign, $pageView) {
    $offAll();
    $pageView('op-list', 'brand', '<h1>{{ item.name }} {{ item.products_count }}</h1>{% part "catalog" %}{% part "schema" %}');
    $set('brand', 'op-list');
    $html = (string) $open('brand', $brands['Альфа']);
    ok(str_contains($html, '<h1>Альфа 2</h1>') && !str_contains($html, 'ЧУЖОЙ') && str_contains($html, '"numberOfItems":2'), 'товары и числа своего сайта');
    try {
        $enterSite((int) Fixture::$other->id);
        same(null, $open('brand', $brands['Альфа']), 'шаблон соседнему сайту не виден');
        [Fixture::$site, Fixture::$other] = [Fixture::$other, Fixture::$site];
        $pageView('op-list', 'brand', '<h1>{{ item.name }} {{ item.products_count }}</h1>{% part "catalog" %}');
        $set('brand', 'op-list');
        $html = (string) $open('brand', $brands['Альфа']);
        ok(str_contains($html, '<h1>Альфа 1</h1>') && str_contains($html, 'ЧУЖОЙ') && !str_contains($html, 'Товар один'), 'у соседа — его товары');
        $set('brand', null);
    } finally {
        Fixture::$site->id === $site or [Fixture::$site, Fixture::$other] = [Fixture::$other, Fixture::$site];
        $enterSite($site);
    }
    ok(str_contains((string) $open('brand', $brands['Альфа']), 'Товар один'), 'и снова свой');
});
test('opages.refusals', function () use ($set, $offAll, $brands, $places, $pageView, $db) {
    $offAll();
    $code = fn (callable $call) => explode(' ', refusal($call))[0];
    same('record.unknown', $code(fn () => $set('brand', 'op-brand', 'net-takogo')));
    same('record.unknown', $code(fn () => $set('brand', 'op-brand', 999999999)));
    same('view.source', $code(fn () => $set('collection', 'op-brand')), 'шаблон бренда — коллекциям');
    view('op-card', 'brand', '<b>{{ item.name }}</b>');
    same('view.source', $code(fn () => $set('brand', 'op-card')), 'карточка — не страница');
    same('view.source', $code(fn () => Fixture::page()->views()->setPagePlace(Fixture::page()->views()->find('op-brand'), Fixture::$news->code)), 'шаблон бренда — записям');
    same('place.page', $code(fn () => $places()->recordKey('product')));
    same('view.source', $code(fn () => Fixture::page()->views()->create('op-menu', 'x', 'menu', 'page')));
    $db->createCommand()->update('{{%shop_brand}}', ['code' => Fixture::$key.'-0'], ['id' => $brands['Гамма']])->execute();
    ok(str_contains($said = refusal(fn () => $set('brand', 'op-brand', Fixture::$key.'-0')), 'record.ambiguous') && str_contains($said, (string) $brands['Гамма']), 'код не один: '.$said);
    $db->createCommand()->update('{{%shop_brand}}', ['code' => Fixture::$key.'-3'], ['id' => $brands['Гамма']])->execute();
    // Код, который выглядит чужим номером, — это код.
    $db->createCommand()->update('{{%shop_brand}}', ['code' => (string) $brands['Бета']], ['id' => $brands['Гамма']])->execute();
    same($brands['Гамма'], $places()->recordKey('brand', $brands['Бета'])['scope_id']);
    $db->createCommand()->update('{{%shop_brand}}', ['code' => Fixture::$key.'-3'], ['id' => $brands['Гамма']])->execute();
    // Магазин прежний: источник есть, а страниц нет.
    $was = Yii::$app->params['siteBlocks']['pageSources'];
    Yii::$app->params['siteBlocks']['pageSources'] = ['content' => $was['content']];
    ok(str_contains($said = refusal(fn () => $set('brand', 'op-brand')), 'обновите skeeks/cms-shop'), $said);
    Yii::$app->params['siteBlocks']['pageSources'] = $was;
    Yii::$app->params['siteBlocks']['pages'] = false;
    same('pages_off', $code(fn () => $set('brand', 'op-brand')), 'быстрый сайт');
    unset(Yii::$app->params['siteBlocks']['pages']);
    same(0, (int) $db->createCommand("SELECT COUNT(*) FROM {{%cms_site_view_place}} WHERE cms_site_id=".Fixture::$site->id)->queryScalar(), 'после отказов мест нет');
});
test('opages.switch', function () use ($set, $offAll, $open, $brands) {
    $offAll();
    $set('brand', 'op-brand');
    Yii::$app->params['siteBlocks']['pages'] = false;
    same([null, null], [$open('brand', $brands['Альфа']), SiteBlocks::sourcePage('brand', ShopBrand::findOne($brands['Альфа']))], 'выключатель');
    unset(Yii::$app->params['siteBlocks']['pages']);
    same('<h1>ОБЩАЯ Альфа</h1>', $open('brand', $brands['Альфа']));
});
test('opages.item', function () use ($set, $offAll, $open, $pageView, $brands, $sets) {
    $offAll();
    foreach (['brand' => ['{{ item.id }}|{{ item.code }}|{{ item.name }}|{{ item.url }}|{{ item.country }}|{{ item.intro | raw }}|{{ item.products_count }}|{{ item.collections_count }}|{{ item.logo | thumb: 90, 90 }}', $brands],
        'collection' => ['{{ item.id }}|{{ item.name }}|{{ item.url }}|{{ item.brand.name }}|{{ item.brand.country }}|{{ item.products_count }}|{{ item.image | thumb: 90, 90 }}|{{ item.images.size }}', $sets]] as $source => [$fields, $list]) {
        $pageView("op-fields-$source", $source, "<div>$fields</div>");
        view("op-card-$source", $source, "<div>$fields</div>");
        $set($source, "op-fields-$source");
        $card = preg_replace('~ data-sx-[a-z]+(="[^"]*")?~', '', show("<sx-block type=\"$source\" view=\"op-card-$source\" ids=\"{$list['Альфа']}\"></sx-block>"));
        same($card, trim((string) $open($source, $list['Альфа'])), "$source: поля — те же, что у карточки");
        ok(str_contains((string) $open($source, $list['Гамма']), 'Гамма'), 'у записи без товаров страница есть, хотя карточки нет');
    }
    $pageView('op-text', 'brand', '<h1>{{ item.name }}</h1><main>{% if item.text %}<h2>О бренде</h2>{% part "text" %}{% endif %}</main><aside>{{ item.text | raw }}</aside>');
    $set('brand', 'op-text');
    same('<h1>Альфа</h1><main><h2>О бренде</h2><p>Полный <button onclick="x()">текст</button></p></main><aside><p>Полный </p></aside>', $open('brand', $brands['Альфа']), 'часть — как на штатной, поле — очищенное');
    same('<h1>Бета</h1><main></main><aside></aside>', $open('brand', $brands['Бета']), 'описания нет — нет и заголовка над ним');
    $set('brand', 'op-brand');
    $open('brand', $brands['Альфа']);
    $few = queries(fn () => $open('brand', $brands['Альфа']));
    ok(!array_filter($few, fn ($q) => preg_match('~storage_file|cms_country~', $q)), 'не названное не загружается: '.implode("\n", $few));
});
test('opages.parts', function () use ($pageView, $enterTheme) {
    $code = fn (string $source, string $text) => array_values(array_unique(array_map(fn ($issue) => $issue->code, Fixture::page()->checkPage(['item' => $text], of: $source))));
    foreach (['brand', 'collection'] as $source) {
        same([], $code($source, '<h1>{{ item.name }}</h1>{% part "schema" %}{% part "breadcrumbs", class: "a" %}{% part "catalog" %}<div>{% part "text" %}</div>'), $source);
        same(['part.twice'], $code($source, '{% part "catalog" %}{% part "catalog" %}'), 'дважды');
        ok($code($source, '{% for i in item.images %}{% part "catalog" %}{% endfor %}{% for i in (1..3) %}{% part "catalog" %}{% endfor %}') !== [], 'в цикле');
        foreach (['<a href="/x">{% part "catalog" %}</a>', '<form>{% part "catalog" %}</form>', '<div>{% part "catalog" %}'] as $bad) { ok($code($source, $bad) !== [], $bad); }
        same(['part.argument'], $code($source, '{% part "schema", type: "article" %}'));
        ok($code($source, '{{ item.price }}') !== [], 'чужое поле');
    }
    same(['part.unknown'], $code('content', '<h1>{{ item.name }}</h1>{% part "catalog" %}'), 'на странице записи');
    foreach (['header', 'footer'] as $area) { ok(str_contains(implode(' ', Fixture::page()->checkArea($area, ['item' => '<div>{% part "catalog" %}</div>'])), 'бренда или коллекции'), $area); }
    ok(str_contains(implode(' ', Fixture::page()->checkParts('brand', ['item' => 'x', 'wrapper' => '{% part "catalog" %}{{ items }}', 'empty' => ''])), 'бренда или коллекции'), 'обёртка');
    ok(Fixture::page()->checkParts('brand', ['item' => '{% part "catalog" %}', 'wrapper' => '', 'empty' => '']) !== [], 'карточка');
    // Тема без каталога: сказано до назначения.
    $params = Yii::$app->params;
    Yii::$app->params['siteBlocks']['shopPages'] = [];
    $said = implode(' ', Fixture::page()->checkPage(['item' => '<h1>x</h1>{% part "catalog" %}'], of: 'brand'));
    ok(str_contains($said, 'обновите skeeks/theme-unify-shop'), $said);
    same([], $code('brand', '<h1>x</h1>'), 'без каталога и прежняя тема годится');
    Yii::$app->params = $params;
    $advice = fn (string $text) => array_map(fn ($issue) => $issue->code, Fixture::page()->pageAdvice(['item' => $text], 'brand'));
    same(['page.catalog', 'page.schema', 'page.h1', 'page.sections'], $advice('<h2>{{ item.name }}</h2>'));
    same(['page.features', 'page.min_price'], array_map(fn ($issue) => $issue->code, Fixture::page()->pageAdvice(['item' => '<h1>{{ item.name }}</h1>{% part "schema" %}{% part "catalog" %}'], 'collection')));
    same([], $advice('<h1>{{ item.name }}</h1>{% for s in item.sections %}{{ s.name }}{% endfor %}{% part "schema" %}{% part "catalog" %}'));
    fragment('op-title', '<h1>{{ text }}</h1>', ['text' => 'string']);
    same([], $advice('{% render "op-title", text: item.name %}{{ item.sections.size }}{% part "schema" %}{% part "catalog" %}'), 'заголовок во фрагменте');
});
test('opages.page', function () use ($set, $offAll, $open, $pageView, $brands, $sets, $items) {
    $offAll();
    $view = Yii::$app->view;
    $body = '{% part "schema" %}<div class="mine">{% part "breadcrumbs", class: "crumbs" %}<h1>{{ item.name }}</h1></div>{% part "catalog" %}';
    foreach (['brand' => [$brands, 'Бренды', 'sx-brand-catalog'], 'collection' => [$sets, 'Плитка', 'products-section']] as $source => [$list, $path, $class]) {
        $pageView("op-full-$source", $source, $body);
        $set($source, "op-full-$source");
        $html = (string) $open($source, $list['Альфа']);
        ok(str_contains($html, $path) && str_contains($html, 'class="crumbs"') && str_contains($html, "class=\"$class\"") && str_contains($html, 'id="sx-own-catalog"'), "$source: ".$why = Yii::$app->siteBlocks->recordPageResult()->message.mb_substr($html, 0, 300));
        same(2, preg_match_all('~class="[^"]*sx-product-card-wrapper[^"]*" data-key="('.$items[0].'|'.$items[1].')"~', $html), 'товары');
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        $data = json_decode($m[1] ?? '', true);
        same(['CollectionPage', 2, 2, 'Описание контроллера'], [$data['@type'] ?? null, $data['mainEntity']['numberOfItems'] ?? null, count($data['mainEntity']['itemListElement'] ?? []), $data['description'] ?? null], 'разметка стоит раньше каталога, а о товарах знает');
        ok(!isset($view->metaTags['robots']), 'индексируется');
        ok(!str_contains($html, "sx-".substr((fn () => $this->mark)->call(Yii::$app->siteBlocks), 0, 12)), 'меток на странице нет');
        $html = (string) $open($source, $list['Гамма']);
        ok(str_contains($html, '<h1>') && !str_contains($html, 'ld+json') && !str_contains($html, 'data-key'), 'без товаров — без разметки');
        same($source === 'brand', isset($view->metaTags['robots']), 'robots — как у штатной');
    }
    ok(str_contains($view->title, 'Серия Гамма') && str_contains($view->title, 'в магазине'), 'заголовок окна коллекции: '.$view->title);
    // Каталога в шаблоне нет: пустой бренд всё равно не индексируется.
    $set('brand', 'op-brand');
    $open('brand', $brands['Гамма']);
    ok(isset($view->metaTags['robots']), 'noindex и без части catalog');
    $open('brand', $brands['Альфа']);
    ok(!isset($view->metaTags['robots']) && $view->title === 'Заголовок контроллера', 'а обычный — индексируется');
});
test('opages.clean', function () use ($set, $offAll, $open, $pageView, $brands, $why, $enterTheme) {
    $offAll();
    $view = Yii::$app->view;
    $state = function () use ($view): array {
        return [$view->title, $view->metaTags, $view->css, $view->js, array_keys($view->assetBundles), $view->params, Yii::$app->breadcrumbs->parts];
    };
    $open('brand', $brands['Гамма']);
    $before = $state();
    // Каталог уже собран, крошки, robots и стили поставлены, а страница не вышла.
    view('op-broken', 'brand', '<div><b>{{ item.name }}</b>');
    $pageView('op-bad', 'brand', '<h1>{{ item.name }}</h1>{% part "catalog" %}{% part "text" %}');
    $set('brand', 'op-bad');
    Yii::$app->db->createCommand()->update('{{%shop_brand}}', ['description_full' => '<div><button>x</button>'], ['id' => $brands['Гамма']])->execute();
    Yii::$app->cache->flush();
    same([null, 'error page.text'], [$open('brand', $brands['Гамма']), $why()]);
    same($before, $state(), 'следов нет');
    Yii::$app->db->createCommand()->update('{{%shop_brand}}', ['description_full' => null], ['id' => $brands['Гамма']])->execute();
    Yii::$app->cache->flush();
    ok(is_string($open('brand', $brands['Гамма'])), 'исправили — вышла');
    // Каталог упал: не пустое место, а штатная страница.
    $enterTheme(['modules/shop/brand/_catalog' => '<?php throw new Exception("сломан"); ?>']);
    same([null, 'error internal'], [$open('brand', $brands['Альфа']), $why()]);
    ok(str_contains(Yii::$app->siteBlocks->recordPageResult()->message, 'сломан'), 'причина названа');
    $enterTheme();
    // Тему сменили на прежнюю уже после назначения.
    $params = Yii::$app->params;
    Yii::$app->params['siteBlocks']['shopPages'] = [];
    same([null, 'error part.catalog'], [$open('brand', $brands['Альфа']), $why()]);
    Yii::$app->params = $params;
    Yii::$app->cache->flush();
    ok(is_string($open('brand', $brands['Альфа'])), 'тему вернули');
});
test('opages.private', function () use ($set, $offAll, $open, $pageView, $brands, $add, $site, $shop) {
    $offAll();
    $pageView('op-price', 'brand', '<h1>{{ item.name }}</h1>{% part "catalog" %}');
    $set('brand', 'op-price');
    $draft = ['cms_site_id' => $site, 'currency_code' => 'RUB', 'status_at' => time(), 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => Yii::$app->security->generateRandomString()];
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'is_active' => 1, 'value' => 50, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 2, 'is_last' => 0, 'max_discount' => 0]);
    $order = $add('shop_order', $draft);
    $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'OP'.Fixture::$key, 'is_active' => 1])]);
    $buyer = $add('shop_user', ['cms_site_id' => $site, 'shop_order_id' => $order]);
    $show = function (bool $isBuyer) use ($open, $brands, $shop, $buyer): array {
        $GLOBALS['opVisitor'] = $isBuyer ? fn () => $shop->setCart(skeeks\cms\shop\models\ShopUser::findOne($buyer)) : null;
        (new ReflectionProperty(skeeks\cms\shop\helpers\ProductPriceHelper::class, '_shopDiscounts'))->setValue(null, false);
        $html = strip_tags((string) $open('brand', $brands['Альфа']));
        $GLOBALS['opVisitor'] = null;

        return [(bool) preg_match('~\b500\s*₽~u', $html), (bool) preg_match('~2\s000\s*₽~u', $html)];
    };
    foreach ([[false, true], [true, false], [false, true, false]] as $visitors) {
        Yii::$app->cache->flush();
        foreach ($visitors as $isBuyer) { same($isBuyer, $show($isBuyer)[0], ($isBuyer ? 'покупатель с купоном: половина' : 'гость: без скидки').' в порядке '.json_encode($visitors)); }
    }
    ok(!array_filter((function () { return $this->_cache; })->call(Yii::$app->cache), fn ($row) => str_contains(serialize($row), 'sx-brand-catalog')), 'каталога в общем кеше нет');
});
test('opages.warnings', function () use ($places, $enterTheme, $brands, $sets, $db) {
    $said = fn (string $source, ?int $record = null) => implode(' ', $places()->recordWarnings($places()->recordKey($source, $record)));
    $enterTheme();
    same(['', ''], [$said('brand'), $said('collection', $sets['Альфа'])], 'всё в порядке');
    ok(str_contains($said('brand', $brands['Вега']), '404'), 'выключенный: '.$said('brand', $brands['Вега']));
    ok(str_contains($said('brand', $brands['Гамма']), 'нет показанных товаров'), $said('brand', $brands['Гамма']));
    $enterTheme(['modules/shop/brand/view' => 'страница проекта']);
    ok(str_contains($said('brand'), 'modules/shop/brand/view.php') && $said('collection') === '', $said('brand'));
    $enterTheme(['modules/shop/collection/_catalog' => 'каталог проекта']);
    ok(str_contains($said('collection'), 'Часть «catalog» выводит файл проекта') && str_contains($said('collection'), 'modules/shop/collection/_catalog.php') && $said('brand') === '', $said('collection'));
    $enterTheme(['modules/shop/brand/view' => 'страница проекта']);
    $module = Yii::$app->getModule('shop');
    $map = $module->controllerMap;
    $own = new class('brand', $module) extends skeeks\cms\shop\controllers\BrandController { public function actionView() {} };
    $module->controllerMap = ['brand' => $own::class] + $map;
    ok(str_contains($said('brand'), 'свой код проекта'), $said('brand'));
    $module->controllerMap = $map;
    $enterTheme();
    $params = Yii::$app->params;
    Yii::$app->params['siteBlocks']['shopPages'] = [];
    ok(str_contains($said('brand'), 'обновите skeeks/theme-unify-shop'), 'прежняя тема');
    Yii::$app->params = $params;
});
test('opages.api', function () use ($offAll, $open, $brands, $sets, $site, $enterTheme, $db) {
    $offAll();
    $enterTheme();
    person();
    $sourceInfo = call('cms_view_source_get', ['source' => 'brand']);
    ok(isset($sourceInfo['page']['parts']['catalog'], $sourceInfo['page']['fields']['text']) && !isset($sourceInfo['page']['fields']['name']), 'описание страницы');
    call('cms_view_draft_save', ['code' => 'api-brand', 'purpose' => 'page', 'source' => 'brand', 'parts' => ['item' => $sourceInfo['page']['example']['item'], 'css' => '.x { color: red }']]);
    $valid = call('cms_view_validate', ['code' => 'api-brand']);
    ok($valid['valid'] && !isset($valid['advice']), 'пример годится без замечаний: '.json_encode($valid, 256));
    $valid = call('cms_view_validate', ['purpose' => 'page', 'source' => 'collection', 'parts' => ['item' => call('cms_view_source_get', ['source' => 'collection'])['page']['example']['item']]]);
    ok($valid['valid'] && !isset($valid['advice']), 'и коллекции: '.json_encode($valid, 256));
    $shown = call('cms_view_preview', ['code' => 'api-brand', 'page' => ['object' => 'shop_brand', 'id' => $brands['Альфа']]]);
    ok($shown['status'] === 'ok' && str_contains(json_encode($shown['html'], 256), 'Альфа') && in_array('part.preview', array_column($shown['notices'], 'code'), true) && str_contains(json_encode($shown['html'], 256), 'Бренды'), json_encode($shown, 256));
    denied('shop_brand', fn () => call('cms_view_preview', ['code' => 'api-brand']));
    denied('shop_brand', fn () => call('cms_view_preview', ['code' => 'api-brand', 'page' => ['object' => 'shop_collection', 'id' => $sets['Альфа']]]));
    denied('выключена', fn () => call('cms_view_preview', ['code' => 'api-brand', 'page' => ['object' => 'shop_brand', 'id' => $brands['Вега']]]));
    call('cms_view_publish', ['code' => 'api-brand', 'version' => 1, 'current_version' => 0]);
    denied('record', fn () => call('cms_view_place_set', ['content' => Fixture::$news->code, 'record' => '1', 'view' => 'api-brand']));
    denied('section', fn () => call('cms_view_place_set', ['source' => 'brand', 'section' => 'blog', 'view' => 'api-brand']));
    denied('в магазине нет', fn () => call('cms_view_place_set', ['source' => 'brand', 'record' => 'net', 'view' => 'api-brand']));
    denied('у источника menu её нет', fn () => call('cms_view_place_set', ['source' => 'menu', 'view' => 'api-brand']));
    $check = call('cms_view_place_set', ['source' => 'brand', 'view' => 'api-brand', 'check' => true]);
    same([2, 'brand', 2, [], ['api-brand']], [$check['pages']['records'], $check['pages']['sources'][0]['source'], $check['pages']['sources'][0]['records'], $check['pages']['sources'][0]['own'], $check['pages']['sources'][0]['views']], 'сменятся Альфа и Бета');
    ok(count($check['look']) >= 2 && str_contains($check['look'][0]['url'], '-b'), json_encode($check['look'], 256));
    same(null, $open('brand', $brands['Альфа']), 'проверка ничего не меняет');
    $one = call('cms_view_place_set', ['source' => 'brand', 'record' => Fixture::$key.'-1', 'view' => 'api-brand']);
    same([1, "страницы брендов, только бренд «Бета»"], [$one['pages']['records'], $one['title']]);
    $all = call('cms_view_place_set', ['source' => 'brand', 'view' => 'api-brand', 'check' => true]);
    same([1, ['Бета']], [$all['pages']['records'], array_column($all['pages']['sources'][0]['own'], 'name')], 'общий не подействует у того, у кого свой');
    $row = call('cms_view_place_list')['items'][0];
    same(['page', 'brand', $brands['Бета'], 'Бета', 'api-brand', true], [$row['place'], $row['source'], $row['record']['id'], $row['record']['name'], $row['view'], $row['works']]);
    ok(is_string($open('brand', $brands['Бета'])), 'видна');
    // Запись удалили: место ничего не ломает.
    $db->createCommand()->update('{{%cms_site_view_place}}', ['scope_id' => 987654321], ['cms_site_id' => $site, 'scope_type' => 'record'])->execute();
    $row = call('cms_view_place_list')['items'][0];
    ok(str_contains($row['title'], '#987654321 (удалён)') && $row['record']['name'] === null, $row['title']);
    call('cms_view_place_set', ['source' => 'brand', 'view' => 'api-brand']);
    ok(is_string($open('brand', $brands['Бета'])), 'общий действует');
    Yii::$app->user->setIdentity(null);
});
test('opages.examples', function () use ($offAll, $open, $brands, $sets, $site, $enterTheme) {
    // Как помощник: образец из ответа API сохраняется по порядку, ничего в нём не меняя, и публикуется набором.
    $offAll();
    $enterTheme();
    person();
    $set = newSet();
    foreach (['brand' => 'brand-page', 'collection' => 'collection-page'] as $source => $code) {
        $about = call('cms_view_source_get', ['source' => $source])['page'];
        same([$code], array_keys($about['examples']), 'образец назван там же, где поля страницы');
        $example = call('cms_view_source_get', ['source' => $source, 'example' => $code])['example'];
        ok(!str_contains(json_encode($example), '"js"'), 'права на скрипты не нужно');
        foreach ([...array_map(fn ($one) => $one, $example['fragments']), ...$example['views'], ...[$code => ['purpose' => 'page', 'source' => $source, 'parts' => $example['parts']]]] as $name => $one) {
            $saved = call('cms_view_draft_save', ['code' => $name, 'change_set_id' => $set] + $one);
            ok($saved['valid'] && !isset($saved['advice']), "$code, $name: ".json_encode($saved, 256));
        }
        call('cms_view_place_set', ['place' => 'page', 'source' => $source, 'view' => $code, 'change_set_id' => $set]);
    }
    $checked = call('cms_change_set_validate', ['change_set_id' => $set]);
    ok($checked['valid'] && !$checked['warnings'], json_encode($checked, 256));
    call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)]);
    Yii::$app->user->setIdentity(null);
    $html = (string) $open('brand', $brands['Альфа']);
    ok(str_contains($html, 'class="brand-page__crumbs"') && str_contains($html, 'Коллекции бренда') && str_contains($html, 'Популярные товары') && str_contains($html, 'Товар один') && str_contains($html, 'id="sx-own-catalog"') && str_contains($html, 'О бренде'), $html);
    ok(!str_contains($html, '<sx-block'), 'блоки собраны');
    $html = (string) $open('collection', $sets['Альфа']);
    ok(str_contains($html, 'class="collection-page__crumbs"') && str_contains($html, '1 000') || str_contains(str_replace("\u{a0}", ' ', $html), 'от 1 000'), $html);
    ok(!str_contains($html, 'Коллекции бренда'), 'других коллекций у бренда нет — нет и заголовка');
    $offAll();
});
test('opages.sets', function () use ($offAll, $open, $brands, $sets, $enterTheme) {
    $offAll();
    $enterTheme();
    person();
    foreach (['brand' => $brands, 'collection' => $sets] as $source => $list) {
        call('cms_view_place_set', ['source' => $source, 'view' => $source === 'brand' ? 'op-brand' : 'op-coll']);
        $was = [$open($source, $list['Альфа']), $open($source, $list['Бета'])];
        $id = newSet();
        call('cms_view_draft_save', ['code' => "set-$source", 'purpose' => 'page', 'source' => $source, 'change_set_id' => $id, 'parts' => ['item' => '<h1>НАБОР {{ item.name }}</h1>{% part "catalog" %}{% part "schema" %}']]);
        $draft = call('cms_view_place_set', ['source' => $source, 'record' => (string) $list['Альфа'], 'view' => "set-$source", 'change_set_id' => $id]);
        ok(str_contains($draft['look'][0]['preview'] ?? '', 'sx-preview='), 'ссылка просмотра: '.json_encode($draft, 256));
        same($was, [$open($source, $list['Альфа']), $open($source, $list['Бета'])], 'посетитель видит прежнее');
        $set = Fixture::page();
        $drafts = (new skeeks\siteblocks\changes\ChangeSets($set, (int) Fixture::$site->id, skeeks\siteblocks\changes\Access::full()));
        $shown = new skeeks\siteblocks\preview\Drafts;
        foreach (skeeks\siteblocks\models\CmsSiteChangeSet::findOne($id)->items as $item) { $drafts->kind($item)->show($item, $shown); }
        $config = ['isolated' => true, 'drafts' => $shown->views, 'placeDrafts' => $shown->places];
        ok(str_contains((string) $open($source, $list['Альфа'], $config), 'НАБОР'), 'черновик в просмотре');
        same($was[1], $open($source, $list['Бета'], $config), 'сосед в просмотре прежний');
        $valid = call('cms_change_set_validate', ['change_set_id' => $id]);
        ok($valid['valid'], json_encode($valid, 256));
        publishSet($id);
        ok(str_contains((string) $open($source, $list['Альфа']), 'НАБОР'), 'опубликован');
        same($was[1], $open($source, $list['Бета']));
        call('cms_change_set_publish', ['change_set_id' => $id, 'change_set_state' => setState($id), 'revert' => true]);
        same($was, [$open($source, $list['Альфа']), $open($source, $list['Бета'])], 'возврат');
    }
    // Скрипт по месту — отдельное право, и у страницы бренда тоже.
    $store = Fixture::page()->views();
    $view = $store->create('js-brand', 'x', 'brand', 'page');
    $store->publish($view, $store->addVersion($view, ['item' => '<h1>x</h1>', 'js' => 'var a = 1;']));
    barred('cms.view.script', fn () => call('cms_view_place_set', ['source' => 'brand', 'record' => (string) $brands['Бета'], 'view' => 'js-brand']));
    ok(call('cms_view_place_set', ['source' => 'brand', 'record' => (string) $brands['Бета'], 'view' => 'js-brand'], scripter())['changed'], 'с правом — можно');
    Yii::$app->user->setIdentity(null);
});
/** Отдельный бренд с товарами в трёх разделах, чтобы не менять числа соседних испытаний. */
$seedMore = function () use ($add, $brands, $sets, $goods, $site, $content, $prices, $db): array {
    static $made;
    if ($made) { return $made; }
    $brand = $add('shop_brand', ['name' => 'Дельта', 'code' => Fixture::$key.'-d', 'is_active' => 1]);
    $other = $add('shop_brand', ['name' => 'Эхо', 'code' => Fixture::$key.'-e', 'is_active' => 1]);
    $off = $add('shop_brand', ['name' => 'Выключенный', 'code' => Fixture::$key.'-off', 'is_active' => 0]);
    $set = fn (string $name, ?int $of) => $add('shop_collection', ['name' => $name, 'code' => Fixture::$key.'-'.md5($name), 'is_active' => 1, 'shop_brand_id' => $of]);
    $c = ['Осло' => $set('Осло', $brand), 'Рига' => $set('Рига', $brand), 'Эхо-1' => $set('Эхо-1', $other), 'Ничья' => $set('Ничья', null), 'Скрытого' => $set('Скрытого', $off)];
    $parent = $goods[$site];
    $trees = [];
    foreach (['mozaika' => 'Мозаика <b>', 'zatirka' => 'Затирка'] as $code => $name) { $trees[$code] = Fixture::tree(Fixture::$site, $parent, $code, $name, ['view_file' => 'catalog', 'image_id' => $code === 'mozaika' ? Fixture::$image : null]); }
    $product = function (int $tree, string $name, int $brand, int $set, float $price) use ($add, $content, $site, $prices): int {
        $id = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $tree, 'code' => 'om-'.md5($name), 'name' => $name, 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 1, 'meta_title' => '', 'seo_h1' => '']);
        $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brand]);
        $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $prices[$site], 'price' => $price, 'currency_code' => 'RUB']);
        $add('shop_product2collection', ['shop_product_id' => $id, 'shop_collection_id' => $set]);

        return $id;
    };
    $p = ['Д1' => $product($parent->id, 'Д1', $brand, $c['Осло'], 1500), 'Д2' => $product($trees['mozaika']->id, 'Д2', $brand, $c['Осло'], 900), 'Д3' => $product($trees['zatirka']->id, 'Д3', $brand, $c['Рига'], 400), 'Э1' => $product($parent->id, 'Э1', $other, $c['Эхо-1'], 700),
        'Н1' => $product($parent->id, 'Н1', $other, $c['Ничья'], 800), 'С1' => $product($parent->id, 'С1', $other, $c['Скрытого'], 850)];
    Yii::$app->cache->flush();

    return $made = ['brand' => $brand, 'other' => $other, 'c' => $c, 'trees' => $trees, 'plitka' => $parent, 'p' => $p];
};
test('opages.sections', function () use ($seedMore, $set, $offAll, $open, $pageView, $db, $site, $why) {
    $offAll();
    $d = $seedMore();
    $pageView('op-links', 'brand', '<h1>{{ item.name }}</h1>{% for link in item.sections %}<a href="{{ link.url }}" title="{{ link.title }}">{{ link.name }}|{{ link.code }}|{{ link.id }}{% if link.image %}|{{ link.image | thumb: 50, 50 }}{% endif %}</a>{% endfor %}');
    $filters = fn () => $db->createCommand("SELECT cms_tree_id, id, code FROM cms_saved_filter WHERE shop_brand_id={$d['brand']} AND cms_site_id=$site ORDER BY id")->queryAll();
    // Просмотр через API ничего не создаёт, но список виден: ссылки ведут в сами разделы.
    person();
    $shown = json_encode(call('cms_view_preview', ['code' => 'op-links', 'page' => ['object' => 'shop_brand', 'id' => $d['brand']]]), 256 | 64);
    Yii::$app->user->setIdentity(null);
    ok(str_contains($shown, 'Затирка|zatirka') && str_contains($shown, '/catalog/plitka/zatirka'), $shown);
    same([], $filters(), 'просмотр не пишет');
    $set('brand', 'op-links');
    $html = (string) $open('brand', $d['brand']);
    $rows = $filters();
    same(3, count($rows), 'на странице созданы недостающие: '.$why().' '.$html);
    same(3, preg_match_all('~<a href="([^"]*)" title="([^"]*)">([^|]*)\|([^|]*)\|(\d+)(\|[^<]+)?</a>~', $html, $m, PREG_SET_ORDER));
    $trees = skeeks\cms\models\CmsTree::find()->cmsSite()->andWhere(['id' => array_column($rows, 'cms_tree_id')])->all();
    same(array_map(fn ($tree) => (string) $tree->id, $trees), array_column($m, 5), 'порядок — как у штатной');
    foreach ($m as $link) {
        $filter = skeeks\cms\models\CmsSavedFilter::find()->andWhere(['cms_tree_id' => $link[5], 'shop_brand_id' => $d['brand']])->one();
        same([$filter->url, htmlspecialchars($filter->seoName), htmlspecialchars($filter->cmsTree->name)], [$link[1], $link[2], $link[3]]);
        same((int) $link[5] === (int) $d['trees']['mozaika']->id, isset($link[6]), 'картинка раздела');
    }
    $few = queries(fn () => $html2 = $open('brand', $d['brand']));
    same($html, $open('brand', $d['brand']), 'второй показ — тот же');
    same($rows, $filters(), 'и ничего не создаёт');
    ok(count(array_filter($few, fn ($q) => str_contains($q, 'cms_saved_filter'))) === 1, 'фильтры читаются одним запросом: '.implode("\n", array_filter($few, fn ($q) => str_contains($q, 'cms_saved_filter'))));
    // Название и картинка самого фильтра главнее.
    $db->createCommand()->update('{{%cms_saved_filter}}', ['seo_h1' => 'Свой заголовок', 'cms_image_id' => Fixture::$image], ['id' => $rows[0]['id']])->execute();
    ok(str_contains($html = (string) $open('brand', $d['brand']), 'title="Свой заголовок"') && substr_count($html, 'w=50') === 2, $html);
    // Пока страница собиралась, такой же фильтр создал другой посетитель: ссылка есть.
    $db->createCommand()->delete('{{%cms_saved_filter}}', ['id' => $rows[1]['id']])->execute();
    $race = function ($event) use ($db, $d, $site, $rows) { $db->createCommand()->insert('{{%cms_saved_filter}}', $rows[1] + ['shop_brand_id' => $d['brand'], 'cms_site_id' => $site])->execute(); };
    yii\base\Event::on(skeeks\cms\models\CmsSavedFilter::class, 'beforeInsert', $race);
    $same = $open('brand', $d['brand']);
    yii\base\Event::off(skeeks\cms\models\CmsSavedFilter::class, 'beforeInsert', $race);
    same($html, $same, 'созданный рядом');
    // Одна ссылка не сохранилась — страница и остальные на месте.
    $db->createCommand()->delete('{{%cms_saved_filter}}', ['shop_brand_id' => $d['brand'], 'cms_tree_id' => $d['trees']['zatirka']->id])->execute();
    $fail = function ($event) use ($d) { if ((int) $event->sender->cms_tree_id === (int) $d['trees']['zatirka']->id) { throw new yii\db\Exception('сломано'); } };
    yii\base\Event::on(skeeks\cms\models\CmsSavedFilter::class, 'beforeInsert', $fail);
    $html = $open('brand', $d['brand']);
    yii\base\Event::off(skeeks\cms\models\CmsSavedFilter::class, 'beforeInsert', $fail);
    ok(is_string($html) && !str_contains($html, 'Затирка') && str_contains($html, 'Плитка'), $why().$html);
    ok(str_contains((string) $open('brand', $d['brand']), 'Затирка'), 'в следующий раз создан');
    // Поле не названо — ни запроса.
    $set('brand', 'op-brand');
    ok(!array_filter(queries(fn () => $open('brand', $d['brand'])), fn ($q) => str_contains($q, 'cms_saved_filter')), 'не названо — не читается');
    ok(str_contains((string) $open('brand', $d['other']), 'Эхо'), 'сосед');
});
test('opages.features', function () use ($seedMore, $set, $offAll, $open, $pageView, $add, $site, $db, $sets) {
    $offAll();
    $d = $seedMore();
    $p = $d['p'];
    $n = 0;
    $prop = function (string $code, string $name, string $type, array $more = []) use ($add, $site, &$n): int { return $add('cms_content_property', $more + ['name' => $name, 'code' => $code, 'property_type' => $type, 'cms_site_id' => $site, 'priority' => ++$n, 'component' => 'skeeks\\cms\\relatedProperties\\propertyTypes\\PropertyTypeText', 'component_settings' => '']); };
    $value = fn (int $product, int $property, string $value, ?int $enum = null) => $add('cms_content_element_property', ['element_id' => $product, 'property_id' => $property, 'value' => $value, 'value_enum' => $enum]);
    $color = $prop('omcolor', 'Цвет', 'L');
    $size = $prop('omsize', 'Длина', 'N', ['cms_measure_code' => '796']);
    $text = $prop('omtext', 'Поверхность <i>', 'S');
    $link = $prop('omlink', 'Серия', 'E');
    $flag = $prop('omflag', 'Влагостойкая', 'B');
    $sku = $prop('sku', 'Артикул', 'S');
    $enum = fn (string $name) => $add('cms_content_property_enum', ['property_id' => $color, 'value' => $name, 'code' => 'x'.substr(md5($name), 0, 12)]);
    [$white, $grey] = [$enum('белый'), $enum('серый')];
    foreach (['Д1' => [$grey, '20', 'мато&shy;вая <b>гладкая</b>'], 'Д2' => [$white, '10', 'глянец']] as $name => [$e, $s, $t]) { $value($p[$name], $color, (string) $e, $e); $value($p[$name], $size, $s); $value($p[$name], $text, $t); $value($p[$name], $sku, 'A-'.$name); }
    $value($p['Д1'], $link, (string) Fixture::$ids['first'], Fixture::$ids['first']);
    $value($p['Д1'], $flag, '1');
    $value($p['Д3'], $text, 'ЧУЖАЯ коллекция');
    $pageView('op-feat', 'collection', '<h1>{{ item.name }}</h1>{% for f in item.features %}<p>{{ f.name }}: {{ f.value }}{% for v in f.values %}[{{ v }}]{% endfor %}{{ f.unit }}</p>{% endfor %}');
    $set('collection', 'op-feat');
    $symbol = (string) $db->createCommand("SELECT symbol FROM {{%cms_measure}} WHERE code='796'")->queryScalar();
    $unit = $symbol === '' ? '' : " $symbol";
    same("<h1>Осло</h1><p>Цвет: белый, серый[белый][серый]</p><p>Длина: 10, 20{$unit}[10][20]$symbol</p><p>Поверхность: глянец, мато\u{AD}вая гладкая[глянец][мато\u{AD}вая гладкая]</p><p>Серия: Первая[Первая]</p>", $open('collection', $d['c']['Осло']), 'без артикула, пустых и чужих');
    same('<h1>Серия Гамма</h1>', $open('collection', $sets['Гамма']), 'без товаров — пусто');
    $set('collection', 'op-coll');
    ok(!array_filter(queries(fn () => $open('collection', $d['c']['Осло'])), fn ($q) => str_contains($q, 'content_element_property')), 'не названо — не читается');
});
test('opages.min_price', function () use ($seedMore, $set, $offAll, $open, $pageView, $add, $site, $shop, $sets, $db, $why) {
    $offAll();
    $d = $seedMore();
    $pageView('op-from', 'collection', '<h1>{{ item.name }}</h1>{% if item.min_price %}<b>от {{ item.min_price }}</b>{% endif %}');
    $set('collection', 'op-from');
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'is_active' => 1, 'value' => 50, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 2, 'is_last' => 0, 'max_discount' => 0]);
    $order = $add('shop_order', ['cms_site_id' => $site, 'currency_code' => 'RUB', 'status_at' => time(), 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => Yii::$app->security->generateRandomString()]);
    $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'OM'.Fixture::$key, 'is_active' => 1])]);
    $buyer = $add('shop_user', ['cms_site_id' => $site, 'shop_order_id' => $order]);
    $price = function (string $name, bool $isBuyer = false) use ($open, $d, $shop, $buyer, $why): string {
        $GLOBALS['opVisitor'] = $isBuyer ? fn () => $shop->setCart(skeeks\cms\shop\models\ShopUser::findOne($buyer)) : null;
        (new ReflectionProperty(skeeks\cms\shop\helpers\ProductPriceHelper::class, '_shopDiscounts'))->setValue(null, false);
        $html = $open('collection', $d['c'][$name]);
        $GLOBALS['opVisitor'] = null;

        return is_string($html) ? preg_replace('~\s+~u', ' ', trim(strip_tags(strstr($html, '</h1>')))) : $why();
    };
    foreach ([[false, true, false], [true, false]] as $visitors) {
        Yii::$app->cache->flush();
        foreach ($visitors as $isBuyer) { same($isBuyer ? 'от 450 ₽' : 'от 900 ₽', $price('Осло', $isBuyer), 'наименьшая, у каждого своя, в порядке '.json_encode($visitors)); }
    }
    $db->createCommand()->update('{{%shop_site}}', ['is_show_prices' => 0], ['id' => $site])->execute();
    Yii::$app->cache->flush();
    unset(Yii::$app->cms->cmsSite->shopSite);
    try {
        same('', $price('Осло'), 'цены скрыты');
    } finally {
        $db->createCommand()->update('{{%shop_site}}', ['is_show_prices' => 1], ['id' => $site])->execute();
        Yii::$app->cache->flush();
        unset(Yii::$app->cms->cmsSite->shopSite);
    }
    same('<h1>Серия Гамма</h1>', $open('collection', $sets['Гамма']), 'товаров нет');
    $set('collection', 'op-coll');
    ok(!array_filter(queries(fn () => $open('collection', $d['c']['Осло'])), fn ($q) => str_contains($q, 'shop_product_price')), 'не названо — не считается');
});
test('opages.current', function () use ($seedMore, $offAll, $open, $set, $pageView, $brands, $sets, $db, $add, $site, $enterSite, $foreign, $wasSite) {
    $offAll();
    $d = $seedMore();
    foreach (['product', 'collection', 'brand'] as $source) { view("oc-$source", $source, ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<h2>Есть</h2>{{ items }}']); }
    $news = [];
    foreach (['ocbrand' => skeeks\cms\shop\properties\BrandPropertyType::class, 'ocset' => skeeks\cms\shop\properties\CollectionPropertyType::class] as $code => $class) {
        $id = $add('cms_content_property', ['name' => $code, 'code' => $code, 'property_type' => 'S', 'cms_site_id' => $site, 'component' => $class, 'component_settings' => '']);
        $add('cms_content_property2content', ['cms_content_property_id' => $id, 'cms_content_id' => Fixture::$news->id]);
        $news[$code] = $id;
    }
    foreach (['first' => ['ocbrand', $d['brand']], 'second' => ['ocset', $d['c']['Осло']], 'third' => ['ocbrand', $d['other']]] as $key => [$code, $id]) { $add('cms_content_element_property', ['element_id' => Fixture::$ids[$key], 'property_id' => $news[$code], 'value' => (string) $id, 'value_enum' => $id]); }
    Yii::$app->cache->flush();
    view('oc-news', 'content', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<h2>Есть</h2>{{ items }}']);
    view('oc-page', 'contacts', '<b>{{ page.kind }}|{{ page.name }}|{{ page.url }}</b>');
    $at = function (string $source, int $id, string $attributes) use ($open): string { $open($source, $id); $page = Fixture::page(); $html = show("<sx-block $attributes>ЗАПАСНОЙ</sx-block>", $page); $r = $page->results(); $r = end($r); return $r->status === 'error' ? $r->code : strip_tags($html, '<h2>'); };
    $own = 'type="collection" view="oc-collection" sort="name"';
    $cases = [ // блок => [страница бренда, страница его коллекции «Осло»]
        'type="product" view="oc-product" sort="name" brand="current"' => ['<h2>Есть</h2>Д1 Д2 Д3', '<h2>Есть</h2>Д1 Д2 Д3'],
        'type="product" view="oc-product" sort="name" collection="current"' => ['current.missing', '<h2>Есть</h2>Д1 Д2'],
        "$own brand=\"current\"" => ['<h2>Есть</h2>Осло Рига', '<h2>Есть</h2>Осло Рига'],
        "$own brand=\"current\" exclude=\"current\"" => ['<h2>Есть</h2>Осло Рига', '<h2>Есть</h2>Рига'],
        "type=\"brand\" view=\"oc-brand\" sort=\"name\" ids=\"{$d['brand']},{$d['other']}\" exclude=\"current\"" => ['<h2>Есть</h2>Эхо', '<h2>Есть</h2>Эхо'],
        news('view="oc-news" filter-ocbrand="current"') => ['<h2>Есть</h2>Первая', '<h2>Есть</h2>Первая'],
        news('view="oc-news" filter-ocset="current"') => ['current.missing', '<h2>Есть</h2>Вторая'],
    ];
    foreach (['первый показ', 'из кеша'] as $try) {
        foreach ($cases as $block => $expected) { same($expected, [$at('brand', $d['brand'], $block), $at('collection', $d['c']['Осло'], $block)], "$try: $block"); }
        // Те же блоки у соседей: своё, а нет записей — ни блока, ни заголовка.
        $product = 'type="product" view="oc-product" sort="name" brand="current"';
        same(['<h2>Есть</h2>Н1 С1 Э1', '<h2>Есть</h2>Третья', '', ''], [$at('brand', $d['other'], $product), $at('brand', $d['other'], news('view="oc-news" filter-ocbrand="current"')), $at('brand', $brands['Гамма'], $product), $at('brand', $brands['Гамма'], news('view="oc-news" filter-ocbrand="current"'))], $try);
        foreach (['Ничья', 'Скрытого'] as $name) { same(['', '', ''], [$at('collection', $d['c'][$name], $product), $at('collection', $d['c'][$name], "$own brand=\"current\""), $at('collection', $d['c'][$name], news('view="oc-news" filter-ocbrand="current"'))], "$try: бренда у коллекции нет или он выключен — пусто, а не чужое"); }
    }
    foreach (['brand' => $d['brand'], 'collection' => $d['c']['Осло']] as $source => $id) { $model = $source === 'brand' ? ShopBrand::findOne($id) : ShopCollection::findOne($id); same("$source|{$model->name}|{$model->url}", $at($source, $id, 'type="contacts" view="oc-page"')); }
    $key = function (string $source, int $id) use ($open): string { $open($source, $id); return skeeks\siteblocks\source\CurrentPage::detect((int) Fixture::$site->id)->key(); };
    same(3, count(array_unique([$key('brand', $d['brand']), $key('brand', $d['other']), $key('collection', $d['c']['Осло'])])), 'ошибка шапки помнится по этому ключу');
    // Не та страница — понятный отказ; «кроме открытой» отбором не считается.
    visit('blog');
    foreach (['type="product" view="oc-product" brand="current"', 'type="product" view="oc-product" collection="current"', "$own brand=\"current\""] as $block) { same('error:current.missing', reason("<sx-block $block></sx-block>"), $block); }
    ok(str_contains(show("<sx-block $own ids=\"{$d['c']['Осло']}\" exclude=\"current\"></sx-block>"), 'Осло'), 'исключать нечего');
    // Одинаковое — общий кусок кеша: бренд и его коллекция.
    Yii::$app->cache->flush();
    $cached = function (string $source, int $id) use ($open): bool { $open($source, $id); $page = Fixture::page(); $page->prepare('<sx-block type="collection" view="oc-collection" brand="current"></sx-block>'); return $page->results()[0]->cached; };
    same([false, true, false], [$cached('brand', $d['brand']), $cached('collection', $d['c']['Рига']), $cached('brand', $d['other'])]);
    // Бренд сменили у товара — блок обновился, хотя запись шла мимо моделей.
    $product = 'type="product" view="oc-product" sort="name" brand="current"';
    $db->createCommand()->update('{{%shop_product}}', ['brand_id' => $d['other']], ['id' => $d['p']['Д3']])->execute();
    same('<h2>Есть</h2>Д1 Д2', $at('brand', $d['brand'], $product), 'ушёл');
    $db->createCommand()->update('{{%shop_product}}', ['brand_id' => $d['brand']], ['id' => $d['p']['Д3']])->execute();
    // Соседний сайт: тот же бренд, другие товары.
    same('<h2>Есть</h2>Товар два Товар один', $at('brand', $brands['Альфа'], $product));
    try {
        $enterSite((int) Fixture::$other->id);
        [Fixture::$site, Fixture::$other] = [Fixture::$other, Fixture::$site];
        view('oc-product', 'product', ['item' => '<i>{{ item.name }}</i>', 'wrapper' => '<h2>Есть</h2>{{ items }}']);
        same('<h2>Есть</h2>ЧУЖОЙ товар', $at('brand', $brands['Альфа'], $product));
    } finally {
        Fixture::$site->id === $site or [Fixture::$site, Fixture::$other] = [Fixture::$other, Fixture::$site];
        $enterSite($site);
    }
    same('<h2>Есть</h2>Товар два Товар один', $at('brand', $brands['Альфа'], $product));
});
test('opages.current.places', function () use ($seedMore, $offAll, $open, $set, $pageView, $db) {
    $offAll();
    $d = $seedMore();
    view('oc-list', 'product', '<i>{{ item.name }}</i>');
    $block = '<sx-block type="product" view="oc-list" sort="name" brand="current">нет</sx-block>';
    // Шаблон страницы, текст записи и шапка.
    $pageView('op-cur', 'brand', "<h1>{{ item.name }}</h1><main>$block</main>{% part \"text\" %}");
    $set('brand', 'op-cur');
    $db->createCommand()->update('{{%shop_brand}}', ['description_full' => "<p>Текст $block</p>"], ['id' => $d['brand']])->execute();
    $plain = fn (string $html) => preg_replace(['~<sx-[^>]*>|</sx-[^>]*>~', '~\s+~'], ['', ' '], strip_tags($html));
    same('ДельтаД1 Д2 Д3Текст Д1 Д2 Д3', $plain((string) $open('brand', $d['brand'])));
    $db->createCommand()->update('{{%shop_brand}}', ['description_full' => null], ['id' => $d['brand']])->execute();
    $store = Fixture::page()->views();
    $head = $store->create('oc-head', 'Шапка', '', 'header');
    $store->publish($head, $store->addVersion($head, ['item' => "<header>{{ page.kind }}:{{ page.name }} $block</header>"]));
    $store->setAreaPlace($head);
    $area = function (string $source, int $id) use ($open, $plain): string { $open($source, $id); Fixture::page(); return trim($plain((string) SiteBlocks::siteArea('header'))); };
    foreach (['первый показ', 'из кеша'] as $try) { same(['brand:Дельта Д1 Д2 Д3', 'brand:Эхо Н1 С1 Э1', 'collection:Осло Д1 Д2 Д3'], [$area('brand', $d['brand']), $area('brand', $d['other']), $area('collection', $d['c']['Осло'])], $try); }
    // Просмотр через API: открытую страницу называет вызов.
    person();
    $shown = fn (string $code, string $object, int $id, array $more = []) => $plain(call('cms_view_preview', $more + ['code' => $code, 'page' => ['object' => $object, 'id' => $id]])['html']['text']);
    ok(str_contains($shown('op-cur', 'shop_brand', $d['brand']), 'Д1 Д2 Д3'), $shown('op-cur', 'shop_brand', $d['brand']));
    ok(str_contains($shown('oc-list', 'shop_collection', $d['c']['Рига'], ['with' => ['brand' => 'current', 'sort' => 'name']]), 'Д1 Д2 Д3'), 'блок на странице коллекции — её бренд');
    ok(str_contains($shown('oc-list', 'shop_collection', $d['c']['Рига'], ['with' => ['collection' => 'current']]), 'Д3') && !str_contains($shown('oc-list', 'shop_collection', $d['c']['Рига'], ['with' => ['collection' => 'current']]), 'Д1'), 'сама коллекция');
    ok(str_contains($shown('oc-head', 'shop_brand', $d['brand']), 'brand:Дельта'), 'шапка');
    Yii::$app->user->setIdentity(null);
    // Никогда не сработает — сказано до публикации.
    $code = fn (string $text, string $of) => array_values(array_unique(array_map(fn ($issue) => $issue->code, Fixture::page()->checkPage(['item' => "<h1>x</h1>$text"], $of === 'content' ? [(int) Fixture::$news->id] : [null], of: $of))));
    $set2 = str_replace('brand=', 'collection=', $block);
    same([[], ['current.missing'], [], [], ['current.missing']], [$code($block, 'brand'), $code($set2, 'brand'), $code($block, 'collection'), $code($set2, 'collection'), $code($block, 'content')]);
    same([], array_map('strval', Fixture::page()->checkArea('header', ['item' => "<header>$block</header>"])), 'шапка стоит на любых страницах');
});
[Yii::$app->view->themes, Yii::$app->view->theme] = $wasThemes;
Yii::$app->seo->canUrl = $wasSeo;
Yii::$app->cms->cmsSite = $wasSite;
Yii::$app->controller = null;
