<?php
// Место list у брендов, коллекций и разделов: карточка та же, что из блока, до байта; готовый HTML темы о ней не помнит; у бренда раздела нет.
use skeeks\cms\models\CmsTree;
use skeeks\cms\shop\helpers\ListCards;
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
$add('shop_site', ['id' => $site, 'is_show_product_only_quantity' => 0]);
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
Fixture::enter(Fixture::$site);
$wasSite = Yii::$app->cms->cmsSite;
Yii::$app->cms->cmsSite = Fixture::$site;
$add('cms_theme', ['cms_site_id' => $site, 'code' => 'unify_shop', 'is_active' => 1, 'priority' => 1]);
$retail = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$store = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Склад']);
$catalog = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'catalog', 'Каталог', ['view_file' => 'main-catalog']);
$db->createCommand()->update('{{%shop_site}}', ['catalog_cms_tree_id' => $catalog->id], ['id' => $site])->execute();
$tiles = Fixture::tree(Fixture::$site, $catalog, 'plitka', 'Плитка', ['view_file' => 'sub-catalog', 'image_id' => Fixture::$image, 'shop_has_collections' => 1]);
$wall = Fixture::tree(Fixture::$site, $tiles, 'stena', 'Стена', ['priority' => 20]);
$floor = Fixture::tree(Fixture::$site, $tiles, 'pol', 'Пол <i>', ['priority' => 10, 'image_id' => Fixture::$image]);
$off = Fixture::tree(Fixture::$site, $tiles, 'off', 'НЕЛЬЗЯ', ['active' => 'N']);
$light = Fixture::tree(Fixture::$site, $catalog, 'svet', 'Свет');
Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'brands', 'Бренды', ['view_file' => 'brands']);
$brands = $sets = $ids = [];
foreach (['Альфа' => ['logo_image_id' => Fixture::$image, 'country_alpha2' => 'IT'], 'Бета' => [], 'Вега' => ['is_active' => 0], 'Гамма' => []] as $name => $more) {
    $brands[$name] = $add('shop_brand', $more + ['name' => $name, 'code' => Fixture::$key.'-'.count($brands), 'is_active' => 1]);
    $sets[$name] = $add('shop_collection', ['name' => "Серия $name", 'code' => Fixture::$key.'-c'.count($sets), 'is_active' => 1, 'shop_brand_id' => $brands[$name], 'cms_image_id' => $name === 'Бета' ? null : Fixture::$image]);
}
foreach (['Альфа', 'Альфа', 'Бета', 'Вега'] as $i => $name) { // у «Гаммы» товаров нет
    $id = $ids[] = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $wall->id, 'code' => "rc-$i", 'name' => "Товар $i", 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 1, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brands[$name]]);
    $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $retail, 'price' => 1000, 'currency_code' => 'RUB']);
    $add('shop_store_product', ['shop_store_id' => $store, 'shop_product_id' => $id, 'quantity' => 5, 'name' => "Товар $i", 'external_id' => "$id"]);
    $add('shop_product2collection', ['shop_product_id' => $id, 'shop_collection_id' => $sets[$name]]);
}
view('rc-brand', 'brand', ['item' => '<article class="rc">{{ loop.index }}|{{ item.name }}|{{ item.url }}|{{ item.country }}|{{ item.products_count }}|{{ item.collections_count }}|{% if item.logo %}<img src="{{ item.logo | thumb: 90, 90 }}">{% endif %}</article>', 'css' => '.rc { color: red }']);
view('rc-collection', 'collection', ['item' => '<article class="rc">{{ item.name }}|{{ item.brand.name }}|{{ item.products_count }}|{% if item.image %}<img src="{{ item.image | thumb: 90, 90 }}">{% endif %}</article>']);
view('rc-section', 'section', ['item' => '<article class="rc">{{ item.name }}|{{ item.products_count }}|{% if item.image %}<img src="{{ item.image | thumb: 90, 90 }}">{% endif %}{% for sub in item.items %}[{{ sub.name }}]{% endfor %}</article>', 'css' => '.rc { color: green }']);
view('rc-other', 'section', ['item' => '<p class="other">{{ item.name }}</p>']);
$classes = ['brand' => ShopBrand::class, 'collection' => ShopCollection::class, 'section' => CmsTree::class];
/** Записи списка, как их прочитала тема. */
$models = function (string $source, array $list) use ($classes): array {
    $found = $classes[$source]::find()->andWhere([$classes[$source]::tableName().'.id' => $list])->indexBy('id')->all();

    return array_map(fn ($id) => $found[$id], $list);
};
/** Новый показ: память магазина о прежнем сброшена, кеш остаётся. */
$fresh = function (array $config = []) use ($shop): SiteBlocks {
    (function () { $this->_shopUser = $this->_stores = $this->_supplierStores = null; })->call($shop);
    unset(Yii::$app->skeeks->site->shopSite);

    return Fixture::page($config);
};
$cards = function (string $source, array $list, bool $kept = false, array $config = []) use ($fresh, $models): ?array {
    $fresh($config);

    return SiteBlocks::listCards($source, $models($source, $list), $kept);
};
$places = fn (): PlaceStore => Fixture::page()->views()->places();
$set = function (string $source, ?string $code, ?string $section = null) use ($places): bool {
    $store = $places();

    return $store->set($store->listKey($source, $section), $code === null ? null : Yii::$app->get('siteBlocks')->views()->find($code));
};
$lists = ['brand' => [$brands['Бета'], $brands['Альфа']], 'collection' => [$sets['Бета'], $sets['Альфа']], 'section' => [(int) $light->id, (int) $tiles->id]];
$stored = fn () => array_values(array_filter((function () { return $this->_cache; })->call(Yii::$app->cache), fn ($row) => str_contains(serialize($row), 's:5:"cards";')));

$theme = Yii::getAlias('@skeeks/cms/themes/unifyshop/views');
$enterTheme = function (array $files = []) use ($theme): void { // файлы проекта — раньше файлов темы
    static $n = 0;
    $view = Yii::$app->view;
    $root = sys_get_temp_dir().'/rcards-'.getmypid().'/'.++$n;
    foreach ($files as $file => $text) { is_dir(dirname("$root/$file.php")) || mkdir(dirname("$root/$file.php"), 0777, true); file_put_contents("$root/$file.php", $text); }
    $config = $view->themes['unify_shop'];
    $config = is_array($config) ? $config : ['class' => $config];
    $config['pathMap'] = ['@app/views' => [$root, '@skeeks/cms/themes/unifyshop/views', '@skeeks/cms/themes/unify/views']];
    $view->themes = ['unify_shop' => $config] + $view->themes;
    $view->theme = Yii::createObject($config);
};
$wasThemes = [Yii::$app->view->themes, Yii::$app->view->theme];
/** Вид темы на открытом разделе, как его выводит страница: [HTML, подключены ли стили своей карточки]. */
$render = function (string $view, array $params = []) use ($fresh): array {
    $fresh();
    Yii::$app->view->cssFiles = Yii::$app->view->css = [];
    Yii::$app->controller && Yii::$app->controller->module = Yii::$app->getModule('cms');
    // Готовое из кеша тема отдаёт без пустой строки в конце.
    $html = trim(Yii::$app->view->render("@app/views/$view", $params));

    return [$html, isset(Yii::$app->view->css['sx-own-cards'])];
};
test('rcards.none', function () use ($cards, $lists, $fresh, $models) {
    Yii::$app->cache->flush();
    foreach ($lists as $source => $list) {
        same(null, $cards($source, $list), "$source: места нет");
        $fresh();
        same([[], false], [queries(function () use ($source, &$has) { $has = SiteBlocks::hasListCard($source); }), $has], 'и это не стоит ни запроса');
    }
});
test('rcards.same', function () use ($cards, $lists, $set, $fresh) {
    foreach (array_keys($lists) as $source) { ok($set($source, "rc-$source"), $source); }
    foreach ($lists as $source => $list) {
        $fresh();
        preg_match_all('~<article.*?</article>~s', Yii::$app->get('siteBlocks')->prepare("<sx-block type=\"$source\" view=\"rc-$source\" ids=\"".implode(',', $list).'"></sx-block>'), $m);
        same(2, count($m[0]), "$source: образец — блок");
        foreach ([false, true, true] as $n => $kept) {
            $got = $cards($source, $list, $kept);
            same($list, array_keys($got ?? []), "$source: номера по порядку");
            same($m[0], array_values($got), "$source, показ $n");
        }
    }
    $brand = implode($cards('brand', $lists['brand']));
    ok(str_contains($brand, 'data-sx-item="shop_brand:') && preg_match('~1\|Бета\|[^|]+\|\|1\|1\|~', $brand) && preg_match('~2\|Альфа\|[^|]+\|[^|]+\|2\|1\|<img~u', $brand), $brand);
    ok(str_contains(implode($cards('section', $lists['section'])), 'Плитка|4|') && str_contains(implode($cards('section', $lists['section'])), '[Пол &lt;i&gt;][Стена]</article>'), 'число товаров и вложенные разделы: '.implode($cards('section', $lists['section'])));
});
// Дальше у каждого испытания одно начало: пустой кеш, гость, открытой страницы нет, тема без правок, назначены все три карточки.
$GLOBALS['sxBefore'] = function () use ($set, $lists, &$enterTheme) {
    Yii::$app->user->setIdentity(null);
    Yii::$app->cache->flush();
    visit(null);
    $enterTheme();
    $set('section', null, 'catalog/plitka');
    foreach (array_keys($lists) as $source) { $set($source, "rc-$source"); }
};
test('rcards.records', function () use ($cards, $brands, $sets, $off) {
    // Что показать, решил список темы: выключенное и пустое не выпадает, а число — честное.
    $got = $cards('brand', [$brands['Гамма'], $brands['Вега'], $brands['Альфа']]);
    same([$brands['Гамма'], $brands['Вега'], $brands['Альфа']], array_keys($got ?? []));
    ok(str_contains($got[$brands['Гамма']], '|0|'), $got[$brands['Гамма']]);
    same(2, count($cards('collection', [$sets['Гамма'], $sets['Вега']]) ?? []));
    same(1, count($cards('section', [(int) $off->id], true) ?? []), 'раздел тоже');
});
test('rcards.fresh', function () use ($cards, $lists, $brands, $sets, $floor, $sql, $stored, $tiles, $catalog) {
    foreach ($lists as $source => $list) {
        Yii::$app->cache->flush();
        $cards($source, $list, false);
        same([], $stored(), "$source: с фильтром в кеш не кладётся");
        $cards($source, $list, true);
        same(1, count($stored()), "$source: без фильтра кладётся");
        same(array_reverse($list), array_keys($cards($source, array_reverse($list), true)));
        same($cards($source, [$list[1]], false)[$list[1]], $cards($source, [$list[1]], true)[$list[1]], "$source: другой список — другие карточки");
    }
    // Правки мимо моделей, как у обменов.
    $cards('brand', $lists['brand'], true);
    $sql("UPDATE {{%shop_brand}} SET name = 'Альфа-2' WHERE id = {$brands['Альфа']}");
    ok(str_contains(implode($cards('brand', $lists['brand'], true)), 'Альфа-2'), 'бренд');
    ok(str_contains(implode($cards('collection', $lists['collection'], true)), '|Альфа-2|'), 'бренд коллекции');
    $cards('collection', $lists['collection'], true);
    $sql("UPDATE {{%shop_collection}} SET name = 'Серия-2' WHERE id = {$sets['Альфа']}");
    ok(str_contains(implode($cards('collection', $lists['collection'], true)), 'Серия-2'), 'коллекция');
    $sql("UPDATE {{%shop_brand}} SET name = 'Альфа' WHERE id = {$brands['Альфа']}");
    // Раздел правят моделью: подпись ему не нужна, хватает меток. Тема при этом прочитала записи ещё до правки.
    $cards('section', $lists['section'], true);
    $old = CmsTree::find()->andWhere(['id' => $lists['section']])->indexBy('id')->all();
    $record = CmsTree::findOne($floor->id);
    $record->name = 'Пол-2';
    ok($record->save(true, ['name']), implode($record->getFirstErrors()));
    ok(str_contains(implode($cards('section', $lists['section'], true)), '[Пол-2]'), 'вложенный раздел');
    $record = CmsTree::findOne($tiles->id);
    $record->name = 'Плитка-2';
    $record->save(true, ['name']);
    Fixture::page();
    ok(str_contains(implode(SiteBlocks::listCards('section', array_map(fn ($id) => $old[$id], $lists['section']), true)), 'Плитка-2'), 'записи темы старее меток: читаются заново');
});
test('rcards.until', function () use ($cards, $lists, $stored, $set) {
    // Числа товаров считаются на срок: карточка с числом живёт не дольше него, а без числа — как обычно.
    $left = function (string $source) use ($cards, $lists, $stored): float {
        Yii::$app->cache->flush();
        $cards($source, $lists[$source], true, ['cacheDuration' => 86400]);

        return $stored()[0][1] - microtime(true);
    };
    foreach (array_keys($lists) as $source) { ok($left($source) > 0 && $left($source) <= 601, "$source: осталось ".$left($source).' с'); }
    $set('section', 'rc-other');
    ok($left('section') > 3600, 'без числа товаров: '.$left('section'));
    $set('section', 'rc-section');
});
test('rcards.scope', function () use ($places, $set, $cards, $lists) {
    ok(str_contains(refusal(fn () => $places()->listKey('brand', 'catalog')), 'place.list_section'), refusal(fn () => $places()->listKey('brand', 'catalog')));
    ok(str_contains(refusal(fn () => $places()->listKey('brand', 'catalog')), 'раздела каталога у неё нет'), 'понятно почему');
    ok($set('section', 'rc-other', 'catalog/plitka'), 'раздел');
    visit('catalog/plitka');
    ok(str_contains(implode($cards('section', $lists['section'], true)), 'class="other"'), 'в самом разделе — своя');
    visit('catalog');
    ok(str_contains(implode($cards('section', $lists['section'], true)), 'class="rc"'), 'выше — общая');
    visit();
    $set('section', null, 'catalog/plitka');
    ok(str_contains(refusal(fn () => $set('brand', 'rc-section')), 'для источника section'), 'чужой источник');
});
test('rcards.theme', function () use ($enterTheme, $render, $set, $theme) {
    // Готовый HTML темы лежит без срока: ни снятая карточка, ни правка шаблона, ни назначение в нём не застревают.
    foreach (['modules/cms/tree/_sub-catalog' => ['catalog/plitka', 'class="sx-item"'], 'modules/cms/tree/_main-catalog' => ['catalog', 'border-radius: 25%']] as $file => [$dir, $standard]) {
        Yii::$app->cache->flush();
        visit($dir);
        $set('section', null);
        [$html] = $render($file);
        ok(substr_count($html, $standard) === 2 && !str_contains($html, 'НЕЛЬЗЯ'), "$file: штатный");
        same($html, $render($file)[0], 'и из кеша');
        $set('section', 'rc-section');
        foreach ([1, 2] as $try) {
            [$own, $css] = $render($file);
            ok(substr_count($own, 'class="rc"') === 2 && !str_contains($own, $standard) && !str_contains($own, 'НЕЛЬЗЯ') && $css, "$file: своя сразу, показ $try");
            same(2, preg_match_all('~<div class="col-lg-3 col-md-6 col-(6|12) sx-own-card"><article~', $own), 'колонки темы');
        }
        view('rc-section', 'section', ['item' => '<article class="rc">НОВЫЙ {{ item.name }}{% for sub in item.items %}[{{ sub.name }}]{% endfor %}</article>', 'css' => '.rc { color: green }']);
        ok(substr_count($render($file)[0], 'НОВЫЙ') === 2, 'правка шаблона видна сразу');
        $set('section', null);
        same($html, $render($file)[0], 'снято — прежняя страница до байта');
        $set('section', 'rc-section');
        // Не вышло показать — штатная страница, а не пустая.
        view('rc-broken', 'section', ['item' => '{% for i in (1..100000) %}{{ item.name }}{% endfor %}']);
        $set('section', 'rc-broken');
        same($html, $render($file)[0], 'ошибка шаблона — штатный список');
        $set('section', 'rc-section');
    }
    visit();
});
test('rcards.order', function () use ($enterTheme, $render, $wall) {
    // Состав подразделов тоже помнится, и правка раздела его сбрасывает.
    view('rc-section', 'section', ['item' => '<article class="rc">НОВЫЙ {{ item.name }}</article>']);
    visit('catalog/plitka');
    $names = function () use ($render) { preg_match_all('~НОВЫЙ ([^<\[]+)~u', $render('modules/cms/tree/_sub-catalog')[0], $m); return $m[1]; };
    same(2, count($names()));
    $first = $names()[0];
    $record = CmsTree::findOne($wall->id);
    $record->priority = 1;
    $record->save(true, ['priority']);
    ok($names()[0] === 'Стена' && $first !== 'Стена', 'порядок: '.implode(', ', $names()));
    $record->active = 'N';
    $record->save(true, ['active']);
    same(1, count($names()), 'выключенный ушёл');
    $record->active = 'Y';
    $record->save(true, ['active']);
    visit();
});
test('rcards.collections', function () use ($enterTheme, $render, $sets, $set) {
    $enterTheme();
    $list = fn () => ['dataProvider' => new yii\data\ActiveDataProvider(['query' => ShopCollection::find()->andWhere(['id' => array_values($sets)])->orderBy(['id' => SORT_ASC]), 'pagination' => ['pageSize' => 3]])];
    visit('catalog/plitka');
    [$own] = $render('collections/collection-list', $list());
    same(3, preg_match_all('~class="[^"]*sx-collection-list-item-wrapper sx-own-card" data-key="\d+"><article~', $own), $own);
    view('rc-heavy', 'collection', ['item' => '{% for i in (1..100000) %}{{ item.name }}{% endfor %}']);
    $set('collection', 'rc-heavy');
    [$failed] = $render('collections/collection-list', $list());
    $set('collection', null);
    [$plain] = $render('collections/collection-list', $list());
    same(3, substr_count($plain, 'g-bg-white sx-collection-list-item"'));
    $id = fn (string $html) => preg_replace('~id="w\d+"~', '', $html);
    same($id($plain), $id($failed), 'ошибка шаблона — ровно штатный список');
    $set('collection', 'rc-collection');
    visit();
});
test('rcards.home', function () use ($enterTheme, $set, $fresh, $db) {
    $enterTheme();
    Yii::$app->cache->flush();
    $fresh();
    $home = skeeks\cms\themes\unifyshop\helpers\HomeCollections::cards();
    same([2, 1], array_keys($home), 'популярные, затем новые');
    // Образец — запрос самой темы (home.php): коллекции с фото и товарами. Записи с равными значениями она берёт в любом порядке, поэтому сверяются значения.
    foreach ([2 => 'show_counter', 1 => 'created_at'] as $number => $order) {
        $query = ShopCollection::find()->select([ShopCollection::tableName().'.*', 'totalProducts' => new yii\db\Expression('count(shopProducts.id)')])->joinWith('shopProducts as shopProducts', false)->andWhere(['is not', 'cms_image_id', null])
            ->andHaving(['>', 'totalProducts', 0])->orderBy([$order => SORT_DESC])->groupBy([ShopCollection::tableName().'.id'])->limit(4);
        $shown = $home[$number]['dataProvider']->getModels();
        same(array_map(fn ($model) => (int) $model->$order, $query->all()), array_map(fn ($model) => (int) $model->$order, $shown), $order);
        ok(!array_filter($shown, fn ($model) => !isset($home[$number]['cards'][$model->id])), 'карточка есть у каждой');
    }
    $id = (int) $home[2]['dataProvider']->getModels()[0]->id;
    $name = ShopCollection::findOne($id)->name;
    $db->createCommand()->update('{{%shop_collection}}', ['name' => 'Серия-3'], ['id' => $id])->execute();
    $fresh();
    ok(str_contains(skeeks\cms\themes\unifyshop\helpers\HomeCollections::cards()[2]['cards'][$id], 'Серия-3'), 'состав помнится, а карточки свежие');
    $db->createCommand()->update('{{%shop_collection}}', ['name' => $name], ['id' => $id])->execute();
    view('rc-heavy', 'collection', ['item' => '{% for i in (1..100000) %}{{ item.name }}{% endfor %}']);
    $set('collection', 'rc-heavy');
    $fresh();
    same(null, skeeks\cms\themes\unifyshop\helpers\HomeCollections::cards(), 'ошибка шаблона — блоки темы');
    $set('collection', null);
    $fresh();
    same(null, skeeks\cms\themes\unifyshop\helpers\HomeCollections::cards());
    $set('collection', 'rc-collection');
});
test('rcards.project', function () use ($enterTheme, $places, $theme, $models, $lists) {
    $said = fn (string $source) => implode(' ', $places()->listWarnings($source));
    $enterTheme();
    foreach (['brand', 'collection', 'section'] as $source) { same('', $said($source), "$source: тема без правок"); }
    $enterTheme(['brands/brand-item' => 'своя', 'collections/collection-list' => '<?php // ListCards ?>свой', 'modules/cms/tree/_sub-catalog' => 'свой', 'widgets/TreeCmsWidget/_one-home-catalog' => 'своя']);
    ok(str_contains($said('brand'), 'не подействует') && str_contains($said('brand'), 'brands/brand-item.php'), $said('brand'));
    ok(str_contains($said('collection'), 'collections/collection-list.php') && !str_contains($said('collection'), 'не подействует'), $said('collection'));
    ok(str_contains($said('section'), 'страница подразделов') && str_contains($said('section'), '_one-home-catalog.php') && !str_contains($said('section'), 'главная каталога'), $said('section'));
    Fixture::page();
    same([false, true, false], [ListCards::has('brand', "$theme/brands/brand-item.php"), ListCards::has('section', "$theme/modules/cms/tree/_main-catalog.php"), ListCards::has('section', "$theme/widgets/TreeCmsWidget/_one-home-catalog.php")], 'и показ согласен');
    same(null, ListCards::of('brand', $models('brand', $lists['brand']), "$theme/brands/brand-item.php"));
    $enterTheme(['modules/cms/tree/brands' => 'страница проекта', 'modules/shop/compare/index' => '<?= $this->render("@app/views/products/product-list-item"); ?>', 'modules/cms/tree/home' => 'главная проекта']);
    ok(str_contains($said('brand'), 'страницу всех брендов выводит файл проекта'), $said('brand'));
    ok(str_contains($said('product'), 'Сравнение выводит'), $said('product'));
    ok(str_contains($said('collection'), '«главная»') && str_contains($said('section'), '«главная»'), 'главная проекта: '.$said('section'));
    $enterTheme(['products/product-list-item' => 'x', 'modules/shop/brand/view' => '<?= $this->render("@app/views/products/product-list-item"); ?>']);
    ok(str_contains($said('product'), 'он главнее'), 'карточка');
    $enterTheme(['modules/shop/brand/view' => '<?= $this->render("@app/views/products/product-list-item"); ?>']);
    ok(str_contains($said('product'), 'страницу бренда'), 'карточка напрямую — не общий список: '.$said('product'));
    // Магазин новый, а тема прежняя: назначение не подействует нигде, и об этом сказано.
    $old = sys_get_temp_dir().'/rcards-'.getmypid().'/theme-unify-shop';
    foreach (['products/product-list-item' => 'прежняя', 'products/product-list' => '<?php // ListCards ?>прежний'] as $name => $text) { is_dir(dirname("$old/$name")) || mkdir(dirname("$old/$name"), 0777, true); file_put_contents("$old/$name.php", $text); }
    $enterTheme();
    $config = Yii::$app->view->themes['unify_shop'];
    $config['pathMap'] = ['@app/views' => [$old]];
    Yii::$app->view->themes = ['unify_shop' => $config] + Yii::$app->view->themes;
    Yii::$app->view->theme = Yii::createObject($config);
    foreach (['product', 'brand', 'collection', 'section'] as $source) { ok(str_contains($said($source), 'обновите skeeks/theme-unify-shop'), "$source, прежняя тема: ".$said($source)); }
    $enterTheme();
    // Без магазина разделы карточками никто не выводит.
    $was = Yii::$app->params['siteBlocks']['sectionLists'];
    Yii::$app->params['siteBlocks']['sectionLists'] = null;
    ok(str_contains($said('section'), 'разделы карточками не выводит'), $said('section'));
    Yii::$app->params['siteBlocks']['sectionLists'] = $was;
    $enterTheme();
});
test('rcards.queries', function () use ($models, $brands, $sets, $lists, $fresh, $tiles, $light) {
    foreach (['brand' => [array_values($brands)], 'collection' => [array_values($sets)], 'section' => [[(int) $tiles->id, (int) $light->id]]] as $source => [$many]) {
        $count = [];
        foreach ([array_slice($many, 0, 1), $many] as $list) {
            Yii::$app->cache->flush();
            $fresh();
            SiteBlocks::listCards($source, $models($source, $many)); // числа товаров посчитаны
            $records = $models($source, $list);
            $fresh();
            $count[] = queries(function () use ($source, $records) { SiteBlocks::listCards($source, $records); });
        }
        // Второй показ готовых: состав решила тема, поэтому весь справочник не сверяется.
        $all = $models($source, $many);
        SiteBlocks::listCards($source, $all, true);
        $fresh();
        $second = queries(function () use ($source, $all) { SiteBlocks::listCards($source, $all, true); });
        ok(count($second) <= 6 && !preg_grep('~SUM\(id|cms_site_view_version~', $second), "$source: ".implode("\n", $second));
        same(count($count[0]), count($count[1]), "$source: запросов поровну: ".implode("\n", $count[1]));
    }
});
test('rcards.api', function () use ($cards, $lists, $db, $wall) {
    person('Анна');
    $all = fn () => array_column(array_filter(call('cms_view_place_list')['items'], fn ($row) => $row['place'] === 'list' && $row['section'] === null), null, 'source');
    denied('Не указывайте section', fn () => call('cms_view_place_set', ['place' => 'list', 'source' => 'brand', 'section' => 'catalog', 'view' => 'rc-brand']));
    // Все четыре — одним набором: назначаются и возвращаются вместе.
    foreach ($all() as $source => $row) { call('cms_view_place_set', ['place' => 'list', 'source' => $source, 'is_active' => false, 'revision' => $row['revision']]); }
    foreach ($lists as $source => $list) { same(null, $cards($source, $list), "$source снята"); }
    $setId = newSet();
    call('cms_view_draft_save', ['code' => 'rc-product', 'name' => 'Товар', 'source' => 'product', 'parts' => ['item' => '<p>{{ item.name }}</p>'], 'change_set_id' => $setId]);
    $before = siteState();
    foreach ([...array_keys($lists), 'product'] as $source) {
        $answer = call('cms_view_place_set', ['place' => 'list', 'source' => $source, 'view' => "rc-$source", 'change_set_id' => $setId, 'revision' => $all()[$source]['revision'] ?? '']);
        ok(!isset($answer['warnings']), "$source: ".json_encode($answer['warnings'] ?? [], JSON_UNESCAPED_UNICODE));
    }
    same($before, siteState(), 'до публикации сайт прежний');
    $valid = call('cms_change_set_validate', ['change_set_id' => $setId]);
    $changed = array_column($valid['lists'], 'list');
    sort($changed);
    same(['brand', 'collection', 'product', 'section'], $changed);
    $why = implode('; ', array_column($valid['look'], 'why'));
    foreach (['страница всех брендов', 'раздел в режиме «Коллекции»', 'страница подразделов', 'главная страница каталога', 'раздел с товарами'] as $page) { ok(str_contains($why, $page), "посмотреть: $page — $why"); }
    // Товары лежат в «Стене», а режим «Коллекции» включён у «Плитки»: у их бренда его нет, и звать туда нечего.
    ok(!str_contains($why, 'страница бренда, режим'), $why);
    $db->createCommand()->update('{{%cms_tree}}', ['shop_has_collections' => 1], ['id' => $wall->id])->execute();
    ok(str_contains(implode('; ', array_column(call('cms_change_set_validate', ['change_set_id' => $setId])['look'], 'why')), 'страница бренда, режим'), 'включили у раздела товара — страница есть');
    $db->createCommand()->update('{{%cms_tree}}', ['shop_has_collections' => 0], ['id' => $wall->id])->execute();
    publishSet($setId);
    foreach ($lists as $source => $list) { same(2, count($cards($source, $list) ?? []), "$source опубликована"); }
    call('cms_change_set_publish', ['change_set_id' => $setId, 'change_set_state' => setState($setId), 'revert' => true]);
    same($before, siteState(), 'возвращено всё');
    foreach ($lists as $source => $list) { same(null, $cards($source, $list), "$source возвращена"); }
    Yii::$app->user->setIdentity(null);
});
[Yii::$app->view->themes, Yii::$app->view->theme] = $wasThemes;
Yii::$app->cms->cmsSite = $wasSite;
$GLOBALS['sxBefore'] = null;
