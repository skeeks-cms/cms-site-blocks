<?php
// Источники brand, collection, stats и число товаров у раздела. Сами источники — в skeeks/cms-shop, поле раздела от другого пакета (FieldSource) — здесь.
// Числа сверяются с независимым перебором: truth() читает таблицы построчно и решает за каждый товар сама, без запроса магазина.
use skeeks\cms\shop\blocks\ShownProducts;
use skeeks\cms\shop\helpers\ProductCounts;
use skeeks\siteblocks\cache\{BlockCache, DataTags};
use skeeks\siteblocks\mcp\Examples;
use skeeks\siteblocks\source\{CurrentPage, FieldSource, SourceContext};
use skeeks\siteblocks\template\Type;

$db = Yii::$app->db;
$shop = Yii::$app->shop;
$key = Fixture::$key;
$content = (int) $shop->contentProducts->id;
$sites = [(int) Fixture::$site->id, (int) Fixture::$other->id];
$wasSite = Yii::$app->cms->cmsSite;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
/** Новый показ на сайте: память магазина и настроек сброшена, кеш остаётся. */
$enter = function (int $n = 0) use ($sites, $shop): void {
    $site = skeeks\cms\shop\models\CmsSite::findOne($sites[$n]);
    Yii::$app->cms->cmsSite = $site;
    Fixture::enter($site);
    unset($site->shopSite);
    (function () { $this->_shopUser = $this->_stores = $this->_supplierStores = $this->_supplierStoreIds = $this->_supplierStoreIdsSiteId = null; })->call($shop);
};
$setting = function (array $values) use ($db, $sites): void { $db->createCommand()->update('{{%shop_site}}', $values, ['id' => $sites])->execute(); };
$sql = fn (string $text) => $db->createCommand($text)->execute();
$context = fn (?array $uses = []) => new SourceContext(Yii::$app->skeeks->site, new BlockCache(Yii::$app->cache, 86400), $uses, CurrentPage::none());
$stores = $prices = $catalogs = $trees = [];
foreach ($sites as $n => $site) {
    $root = Fixture::$trees["$site/"];
    $fixture = $n ? Fixture::$other : Fixture::$site;
    $catalogs[$n] = $catalog = Fixture::tree($fixture, $root, 'catalog', 'Каталог');
    $a = Fixture::tree($fixture, $catalog, 'stoly', 'Столы');
    $b = Fixture::tree($fixture, $a, 'obed', 'Обеденные');
    $c = Fixture::tree($fixture, $catalog, 'stulya', 'Стулья');
    $off = Fixture::tree($fixture, $catalog, 'off', 'НЕЛЬЗЯ выключен', ['active' => 'N']);
    $under = Fixture::tree($fixture, $off, 'under', 'Под выключенным');
    $trees[$n] = ['root' => $root, 'catalog' => $catalog, 'stoly' => $a, 'obed' => $b, 'stulya' => $c, 'off' => $off, 'under' => $under];
    $add('shop_site', ['id' => $site, 'catalog_cms_tree_id' => $catalog->id]);
    $stores[$n] = ['own' => $add('shop_store', ['cms_site_id' => $site, 'name' => 'Свой', 'is_supplier' => 0]), 'supplier' => $add('shop_store', ['cms_site_id' => $site, 'name' => 'Поставщик', 'is_supplier' => 1])];
    $prices[$n] = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
}
$brand = fn (string $name, array $more = []) => $add('shop_brand', $more + ['name' => $name, 'code' => "$key-".mb_strtolower($name), 'is_active' => 1, 'logo_image_id' => null]);
$collection = fn (string $name, ?int $brand, array $more = []) => $add('shop_collection', $more + ['name' => $name, 'code' => "$key-c".mb_strtolower($name), 'is_active' => 1, 'shop_brand_id' => $brand]);
/** Товар: x — поля записи, p — поля товара, stock — [склад => остаток], in — дополнительные разделы, sets — коллекции. */
$make = function (int $n, array $x = [], array $p = [], ?float $price = 1000, array $stock = ['own' => 5], array $in = [], array $sets = []) use ($add, $content, $sites, $trees, $prices, $stores): int {
    static $i = 0;
    $i++;
    $id = $add('cms_content_element', $x + ['content_id' => $content, 'cms_site_id' => $sites[$n], 'tree_id' => $trees[$n]['stoly']->id, 'code' => "rf-$i", 'name' => "Товар $i", 'active' => 'Y', 'priority' => 500, 'published_at' => time() - 1000, 'show_counter' => $i, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', $p + ['id' => $id, 'quantity' => array_sum($stock), 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => null]);
    $price === null || $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $prices[$n], 'price' => $price, 'currency_code' => 'RUB']);
    foreach ($stock as $store => $quantity) { $add('shop_store_product', ['shop_store_id' => $stores[$n][$store] ?? $store, 'shop_product_id' => $id, 'quantity' => $quantity, 'name' => "Товар $i", 'external_id' => "$id-$store"]); }
    foreach ($in as $tree) { $add('cms_content_element_tree', ['element_id' => $id, 'tree_id' => $tree]); }
    foreach ($sets as $set) { $add('shop_product2collection', ['shop_product_id' => $id, 'shop_collection_id' => $set]); }

    return $id;
};
/** Независимый ответ: каждый товар сайта по очереди, по строкам таблиц. */
$truth = function (int $n) use ($db, $sites, $content): array {
    $site = $sites[$n];
    $all = fn (string $q) => $db->createCommand($q)->queryAll();
    $own = "(SELECT id FROM cms_content_element WHERE cms_site_id IN (".implode(',', $sites).')) e';
    $settings = $all("SELECT * FROM shop_site WHERE id=$site")[0];
    $trees = array_column($all("SELECT * FROM cms_tree WHERE cms_site_id=$site"), null, 'id');
    $storeOk = [];
    foreach ($all("SELECT * FROM shop_store WHERE cms_site_id=$site") as $s) { $storeOk[$s['id']] = !$s['is_supplier'] || (int) $settings['is_show_product_only_quantity'] === 2; }
    $stock = $price = $variants = $places = $sets = [];
    foreach ($all("SELECT t.* FROM shop_store_product t JOIN $own ON e.id=t.shop_product_id") as $r) { if ($r['quantity'] > 0 && ($storeOk[$r['shop_store_id']] ?? false)) { $stock[$r['shop_product_id']] = true; } }
    foreach ($all("SELECT t.* FROM shop_product_price t JOIN $own ON e.id=t.product_id") as $r) { if ($r['price'] > 0) { $price[$r['product_id']] = true; } }
    // У товара с вариантами своей цены может не быть: карточка пишет цену включённого варианта.
    foreach ($all("SELECT v.offers_pid, x.active, t.price, w.product_type FROM shop_product v JOIN $own ON e.id=v.id JOIN cms_content_element x ON x.id=v.id JOIN shop_product_price t ON t.product_id=v.id JOIN shop_product w ON w.id=v.offers_pid") as $r) { if ($r['product_type'] === 'offers' && $r['active'] === 'Y' && $r['price'] > 0) { $price[$r['offers_pid']] = true; } }
    foreach ($all("SELECT t.id, t.offers_pid FROM shop_product t JOIN $own ON e.id=t.id WHERE t.offers_pid IS NOT NULL") as $r) { $variants[$r['offers_pid']][] = $r['id']; }
    foreach ($all("SELECT t.* FROM cms_content_element_tree t JOIN $own ON e.id=t.element_id") as $r) { $places[$r['element_id']][] = $r['tree_id']; }
    foreach ($all("SELECT t.* FROM shop_product2collection t JOIN $own ON e.id=t.shop_product_id") as $r) { $sets[$r['shop_product_id']][] = $r['shop_collection_id']; }
    $result = ['total' => 0, 'brands' => [], 'collections' => [], 'sections' => [], 'in' => []];
    foreach ($all("SELECT e.*, p.product_type, p.brand_id FROM cms_content_element e JOIN shop_product p ON p.id=e.id WHERE e.content_id=$content AND e.cms_site_id IN (".implode(',', $sites).')') as $row) {
        $hasStock = isset($stock[$row['id']]);
        foreach ($variants[$row['id']] ?? [] as $variant) { $hasStock = $hasStock || isset($stock[$variant]); }
        if ((int) $row['cms_site_id'] !== $site || $row['active'] !== 'Y' || $row['product_type'] === 'offer' || ($row['published_at'] && $row['published_at'] > time()) || ($row['published_to'] && $row['published_to'] < time())
            || (!$settings['is_show_product_no_price'] && !isset($price[$row['id']])) || ($settings['is_show_product_only_quantity'] && !$hasStock)) { continue; }
        $result['total']++;
        $row['brand_id'] && $result['brands'][$row['brand_id']] = ($result['brands'][$row['brand_id']] ?? 0) + 1;
        foreach ($sets[$row['id']] ?? [] as $set) { $result['collections'][$set] = ($result['collections'][$set] ?? 0) + 1; }
        $in = [];
        foreach ([$row['tree_id'], ...($places[$row['id']] ?? [])] as $tree) {
            for (; $tree && isset($trees[$tree]) && $trees[$tree]['active'] === 'Y'; $tree = $trees[$tree]['pid']) { $in[$tree] = true; }
        }
        foreach (array_keys($in) as $tree) {
            $result['sections'][$tree] = ($result['sections'][$tree] ?? 0) + 1;
            $row['brand_id'] && $result['in'][$tree]["b{$row['brand_id']}"] = true;
            foreach ($sets[$row['id']] ?? [] as $set) { $result['in'][$tree]["c$set"] = true; }
        }
    }
    foreach (['brands', 'collections', 'sections', 'in'] as $part) { ksort($result[$part]); }
    array_walk($result['in'], fn (&$list) => ksort($list));

    return $result;
};
$counted = function (ProductCounts $counts): array {
    $result = ['total' => $counts->total(), 'brands' => $counts->brands(), 'collections' => $counts->collections(), 'sections' => $counts->sections(), 'in' => []];
    foreach (array_keys($result['sections']) as $tree) {
        foreach (['b' => $counts->brandsIn($tree), 'c' => $counts->collectionsIn($tree)] as $mark => $list) { foreach ($list as $id) { $result['in'][$tree]["$mark$id"] = true; } }
    }
    foreach (['brands', 'collections', 'sections', 'in'] as $part) { ksort($result[$part]); }
    array_walk($result['in'], fn (&$list) => ksort($list));

    return $result;
};
$run = function (string $type, string $attributes, string $view, bool $fresh = true) use (&$last, $enter): string {
    $fresh and Yii::$app->cache->flush();
    $enter();
    $page = Fixture::page();
    $html = trim(preg_replace(['~ data-sx-(block|list|item)(="[^"]*")?~', '~</?(div|span)[^>]*>~', '~\s+~'], ['', '', ' '], $page->prepare("<sx-block type=\"$type\" view=\"$view\" $attributes>ЗАПАСНОЙ</sx-block>")));
    $last = $page->results()[count($page->results()) - 1];
    $last->status === 'error' and print("  $last->code $last->message\n");

    return $html;
};
$clean = function () use ($sql, $sites): void {
    $in = implode(',', $sites);
    $sql('SET FOREIGN_KEY_CHECKS=0');
    foreach (['shop_product' => 'id', 'shop_product_price' => 'product_id', 'shop_store_product' => 'shop_product_id', 'cms_content_element_tree' => 'element_id', 'shop_product2collection' => 'shop_product_id'] as $table => $column) {
        $sql("DELETE t FROM $table t JOIN cms_content_element e ON e.id=t.$column WHERE e.cms_site_id IN ($in)");
    }
    $sql("DELETE FROM cms_content_element WHERE cms_site_id IN ($in) AND content_id=".(int) Yii::$app->shop->contentProducts->id);
    $sql('SET FOREIGN_KEY_CHECKS=1');
};

test('refs.truth', function () use ($make, $brand, $collection, $truth, $counted, $enter, $setting, $context, $trees, $clean, $stores, $sites) {
    $brands = array_map(fn ($i) => $brand("З$i", ['is_active' => (int) ($i !== 2)]), range(0, 5));
    $sets = array_map(fn ($i) => $collection("З$i", $brands[$i], ['is_active' => (int) ($i !== 1)]), range(0, 5));
    $sums = [];
    for ($seed = 1; $seed <= 6; $seed++) {
        mt_srand($seed);
        $pick = fn (array $list) => $list[mt_rand(0, count($list) - 1)];
        $clean();
        $first = null;
        foreach ([0, 1] as $n) {
            $own = [];
            for ($i = 0; $i < 45; $i++) {
                $type = $pick(['simple', 'simple', 'offers', 'offer']);
                $x = ['active' => $pick(['Y', 'Y', 'Y', 'N']), 'published_at' => $pick([null, time() - 500, time() - 500, time() + 5000]), 'published_to' => $pick([null, null, time() + 5000, time() - 500]),
                    'tree_id' => $pick([null, ...array_map(fn ($tree) => $tree->id, array_values($trees[$n]))])];
                // Главный товар — на другом сайте и с другим брендом: считается свой бренд, а не его.
                $own && $n && mt_rand(0, 3) === 0 and $x['main_cce_id'] = $first;
                $stock = array_filter(['own' => $pick([null, 0, 5]), 'supplier' => $pick([null, 0, 5]), $stores[1 - $n]['own'] => $pick([null, 5])], fn ($quantity) => $quantity !== null);
                $in = array_values(array_unique(array_map(fn () => $pick(array_values($trees[$n]))->id, range(1, $pick([1, 2, 3])))));
                $own[] = $id = $make($n, $x, ['product_type' => $type, 'offers_pid' => $type === 'offer' && $own ? $pick($own) : null, 'brand_id' => $pick([null, ...$n ? array_slice($brands, 0, 4) : array_slice($brands, 1)])],
                    $pick([null, 0, 10, 10]), $stock, mt_rand(0, 1) ? $in : [], array_values(array_unique([$pick($sets), $pick($sets)])));
                $first ??= $id;
            }
        }
        foreach ([0, 1, 2] as $only) {
            foreach ([0, 1] as $noPrice) {
                $setting(['is_show_product_only_quantity' => $only, 'is_show_product_no_price' => $noPrice]);
                Yii::$app->cache->flush();
                foreach ([0, 1] as $n) {
                    $enter($n);
                    $right = $truth($n);
                    same(json_encode($right), json_encode($counted(ShownProducts::counts($context()))), "набор $seed, в наличии $only, без цены $noPrice, сайт $n");
                    // Второй раз — уже из кеша, другим объектом.
                    same(json_encode($right), json_encode($counted(ShownProducts::counts($context()))), 'из кеша');
                    // И столько же выводит блок товаров.
                    view('rf-total', 'product', ['item' => '{{ item.id }}', 'wrapper' => '<div>{{ total }};{{ items }}</div>']);
                    $page = Fixture::page();
                    $html = strip_tags($page->prepare('<sx-block type="product" view="rf-total" limit="1">0;</sx-block>'));
                    same($right['total'], (int) explode(';', trim($html))[0], 'блок товаров');
                    $sums[] = $right['total'];
                }
            }
        }
    }
    ok(min($sums) >= 0 && max($sums) > 10 && count(array_unique($sums)) > 8, 'данные разные: '.implode(' ', $sums));
    $clean();
});

/** Товары без цены скрыты: товар с вариантами виден ровно тогда, когда цену пишет его карточка. */
test('refs.variants', function () use ($make, $enter, $setting, $clean) {
    $clean();
    $setting(['is_show_product_only_quantity' => 0, 'is_show_product_no_price' => 0]);
    $family = function (string $name, ?float $own, array $variants) use ($make): void {
        $id = $make(0, ['name' => $name], ['product_type' => 'offers'], $own, []);
        foreach ($variants as [$price, $active]) { $make(0, ['active' => $active], ['product_type' => 'offer', 'offers_pid' => $id], $price); }
    };
    $family('включённый', null, [[700, 'Y'], [null, 'Y']]);
    $family('выключенный', null, [[300, 'N'], [null, 'Y']]);
    $family('только своя', 900, [[null, 'Y'], [0, 'Y']]);
    $family('ни у кого', null, [[null, 'Y'], [0, 'Y']]);
    $family('своя нулевая', 0, [[800, 'Y']]);
    Yii::$app->cache->flush();
    $enter();
    view('rf-variants', 'product', ['item' => '{{ item.name }}={% if item.price %}цена{% else %}ПУСТО{% endif %};', 'wrapper' => '<div>{{ items }}</div>']);
    $shown = array_filter(explode(';', trim(strip_tags(Fixture::page()->prepare('<sx-block type="product" view="rf-variants" sort="name">ничего</sx-block>')))));
    same(['включённый=цена', 'своя нулевая=цена', 'только своя=цена'], array_values(array_map('trim', $shown)));
    $clean();
});

// Постоянные данные остальных испытаний.
Yii::$app->cache->flush();
$enter();
$setting(['is_show_product_only_quantity' => 0, 'is_show_product_no_price' => 0]);
[$n0, $s, $image] = [$trees[0], $sites[0], Fixture::$image];
// Своя страна: справочник стран общий, а рядом идут другие процессы.
for ($land = null; !$land;) {
    try {
        $code = random_int(0, 9).base_convert((string) random_int(0, 35), 10, 36);
        $add('cms_country', ['name' => "Страна $key", 'alpha2' => $code, 'alpha3' => $code, 'iso' => $code]);
        $land = $code;
    } catch (yii\db\IntegrityException) { // занята соседом
    }
}
$B = ['Альфа' => $brand('Альфа', ['priority' => 2, 'logo_image_id' => $image, 'country_alpha2' => $land, 'website_url' => 'https://alfa.example', 'description_short' => '<p>О марке</p><script>hit()</script>']),
    'Бета' => $brand('Бета', ['priority' => 1]), 'Вега' => $brand('Вега', ['priority' => 2, 'country_alpha2' => 'ES', 'logo_image_id' => $image]),
    'НЕЛЬЗЯвыкл' => $brand('НЕЛЬЗЯвыкл', ['is_active' => 0]), 'НЕЛЬЗЯчужой' => $brand('НЕЛЬЗЯчужой'), 'НЕЛЬЗЯпуст' => $brand('НЕЛЬЗЯпуст'), 'НЕЛЬЗЯскрыт' => $brand('НЕЛЬЗЯскрыт')];
$C = ['Осло' => $collection('Осло', $B['Альфа'], ['priority' => 2, 'show_counter' => 5, 'created_at' => 100, 'cms_image_id' => $image, 'description_short' => '<b>Кратко</b>']),
    'Берген' => $collection('Берген', $B['Бета'], ['priority' => 1, 'show_counter' => 50, 'created_at' => 300]), 'Лунд' => $collection('Лунд', $B['НЕЛЬЗЯчужой'], ['priority' => 3, 'show_counter' => 5, 'created_at' => 200, 'cms_image_id' => $image]),
    'Рига' => $collection('Рига', $B['НЕЛЬЗЯвыкл'], ['priority' => 4, 'show_counter' => 1, 'created_at' => 50]),
    'НЕЛЬЗЯвыкл' => $collection('НЕЛЬЗЯвыкл', $B['Альфа'], ['is_active' => 0]), 'НЕЛЬЗЯчужая' => $collection('НЕЛЬЗЯчужая', $B['Альфа']), 'НЕЛЬЗЯпуста' => $collection('НЕЛЬЗЯпуста', $B['Альфа'])];
$sticker = [$add('shop_collection_sticker', ['name' => 'Хит <i>', 'color' => 'red', 'priority' => 2]), $add('shop_collection_sticker', ['name' => 'Новинка', 'color' => '#0f0', 'priority' => 1])];
foreach ($sticker as $id) { $add('shop_collection2sticker', ['shop_collection_id' => $C['Осло'], 'shop_collection_sticker_id' => $id]); }
$extraImage = (int) $db->createCommand("SELECT id FROM {{%cms_storage_file}} WHERE cluster_id='local' AND id<>$image AND extension IN ('jpg','png','webp') ORDER BY id LIMIT 1")->queryScalar();
$add('shop_collection2image', ['shop_collection_id' => $C['Осло'], 'storage_file_id' => $extraImage]);
$P = [];
$P['a1'] = $make(0, ['tree_id' => $n0['obed']->id], ['brand_id' => $B['Альфа']], 100, ['own' => 5], [$n0['stulya']->id], [$C['Осло'], $C['НЕЛЬЗЯвыкл']]);
$P['a2'] = $make(0, ['tree_id' => $n0['stoly']->id], ['brand_id' => $B['Альфа']], 100, ['own' => 0], [], [$C['Осло']]);
$P['a3'] = $make(0, ['tree_id' => $n0['under']->id], ['brand_id' => $B['Альфа'], 'product_type' => 'offers'], 100, []);
$P['a4'] = $make(0, [], ['brand_id' => null, 'product_type' => 'offer', 'offers_pid' => $P['a3']], 100);
$P['b1'] = $make(0, ['tree_id' => $n0['stulya']->id], ['brand_id' => $B['Бета']], 100, ['own' => 5], [], [$C['Берген'], $C['Лунд'], $C['Рига']]);
$P['v1'] = $make(0, ['tree_id' => $n0['stulya']->id], ['brand_id' => $B['Вега']], 100, ['supplier' => 5], [], [$C['Лунд']]);
$P['off'] = $make(0, ['tree_id' => $n0['stulya']->id], ['brand_id' => $B['НЕЛЬЗЯвыкл']]);
$P['hidden'] = $make(0, ['active' => 'N'], ['brand_id' => $B['НЕЛЬЗЯскрыт']]);
$P['foreign'] = $make(1, [], ['brand_id' => $B['НЕЛЬЗЯчужой']], 100, ['own' => 5], [], [$C['НЕЛЬЗЯчужая'], $C['Осло']]);
$P['foreign2'] = $make(1, [], ['brand_id' => $B['Альфа']], 100);
view('rf-b', 'brand', ['item' => '{{ item.name }}={{ item.products_count }} ', 'wrapper' => '<div>{{ items }}</div>', 'empty' => 'пусто']);
view('rf-c', 'collection', ['item' => '{{ item.name }}={{ item.products_count }} ', 'wrapper' => '<div>{{ items }}</div>', 'empty' => 'пусто']);
view('rf-f', 'brand', ['item' => '{{ item.name }}/{{ item.country }}/{{ item.logo.src }}/{{ item.intro | strip_html }} ', 'wrapper' => '<div>{{ items }}</div>']);
view('rf-g', 'collection', ['item' => '{{ item.name }}/{{ item.image.src }}/{{ item.images.size }}/{{ item.brand.name }}.{{ item.brand.country }}/{% for label in item.labels %}{{ label.text }}{{ label.color }}{% endfor %} ', 'wrapper' => '<div>{{ items }}</div>']);
$brands = fn (string $attributes = '', bool $fresh = true) => $run('brand', $attributes, 'rf-b', $fresh);
$sets = fn (string $attributes = '', bool $fresh = true) => $run('collection', $attributes, 'rf-c', $fresh);

test('refs.brand', function () use ($brands, $run, $B, $setting, $key, $make, $db) {
    same('Бета=1 Альфа=3 Вега=1', $brands(), '«Сортировка», затем название');
    same('Альфа=3 Бета=1 Вега=1', $brands('sort="name"'));
    same('Альфа=3 Бета=1 Вега=1', $brands('sort="products"'), 'при равных числах — номер');
    $extra = array_map(fn () => $make(0, [], ['brand_id' => $B['Вега']]), range(1, 3));
    same('Вега=4 Альфа=3 Бета=1', $brands('sort="products"'));
    $db->createCommand()->delete('{{%shop_product}}', ['id' => $extra])->execute();
    $db->createCommand()->delete('{{%cms_content_element}}', ['id' => $extra])->execute();
    same('Альфа=3', $brands('min-products="2"'));
    same('Альфа=3 Вега=1', $brands('has="logo"'));
    same('Вега=1', $brands('country="es"'));
    same('Бета=1 Альфа=3 Вега=1', $brands('section="stulya"'), 'дополнительный раздел считается, число — по всему сайту');
    same('Альфа=3', $brands('section="stoly"'), 'вместе с подразделами');
    same('Бета=1 Альфа=3 Вега=1', $brands('section="catalog"'));
    same('Вега=1 Бета=1', $brands("ids=\"{$B['Вега']},{$B['НЕЛЬЗЯчужой']},{$B['НЕЛЬЗЯвыкл']},{$B['НЕЛЬЗЯпуст']},{$B['НЕЛЬЗЯскрыт']},{$B['Бета']}\""), 'НЕЛЬЗЯ по номеру; порядок перечня');
    same('Бета=1 Вега=1', $brands("ids=\"{$B['Вега']},{$B['Бета']}\" sort=\"name\""));
    same('Бета=1 Вега=1', $brands("exclude=\"{$B['Альфа']}\""));
    same('Альфа=3', $brands('limit="1" skip="1"'));
    same('пусто', $brands("ids=\"{$B['НЕЛЬЗЯчужой']}\""), 'НЕЛЬЗЯ');
    $setting(['is_show_product_only_quantity' => 1]);
    same('Бета=1 Альфа=2', $brands(), 'своих складов мало');
    $setting(['is_show_product_only_quantity' => 2]);
    same('Бета=1 Альфа=2 Вега=1', $brands(), 'и склад поставщика');
    $setting(['is_show_product_only_quantity' => 0]);
    view('rf-all', 'brand', ['item' => '<div>{{ item.id }};{{ item.code }};{{ item.url }};{{ item.country }};{{ item.site_url }};{{ item.intro | raw }};{{ item.collections_count }};{% if item.logo %}{{ item.logo.alt }} {{ item.logo | thumb: 100, 50 }}{% endif %}</div>', 'wrapper' => '<div>{{ total }}/{{ count }} {{ items }}</div>']);
    $got = $run('brand', 'limit="2"', 'rf-all');
    ok(preg_match("~^3/2 {$B['Бета']};$key-бета;/$key-[^;]+-b{$B['Бета']}[^;]*;;;;1; {$B['Альфа']};$key-альфа;/[^;]+;Страна $key;https://alfa\\.example;<p>О марке</p>;1;Альфа \\S+$~u", $got) === 1, $got);
    ok(!str_contains($got, 'hit()'), $got);
});
test('refs.collection', function () use ($sets, $run, $C, $B, $key, $setting) {
    same('Берген=1 Осло=2 Лунд=2 Рига=1', $sets());
    same('Берген=1 Лунд=2 Осло=2 Рига=1', $sets('sort="popular"'), 'при равных просмотрах — номер');
    same('Берген=1 Лунд=2 Осло=2 Рига=1', $sets('sort="new"'));
    same('Берген=1 Лунд=2 Осло=2 Рига=1', $sets('sort="name"'));
    same('Осло=2 Лунд=2 Берген=1 Рига=1', $sets('sort="products"'));
    same('Осло=2', $sets("brand=\"$key-альфа\""));
    same('Осло=2 Лунд=2', $sets('has="image"'));
    same('Осло=2', $sets('section="stoly"'));
    same('Берген=1 Осло=2 Лунд=2 Рига=1', $sets('section="stulya"'));
    same('пусто', $sets("ids=\"{$C['НЕЛЬЗЯчужая']},{$C['НЕЛЬЗЯпуста']},{$C['НЕЛЬЗЯвыкл']}\""), 'НЕЛЬЗЯ');
    view('rf-more', 'collection', ['item' => '<div>{{ item.name }};{{ item.url }};{{ item.intro | raw }};{{ item.images.size }};{{ item.images[0].alt }};{% for label in item.labels %}{{ label.id }}.{{ label.text }}.{{ label.color }} {% endfor %};{{ item.brand.name }};{{ item.brand.country }};{{ item.brand.url }};{% if item.brand.image %}логотип{% endif %}</div>', 'wrapper' => '<div>{{ items }}</div>']);
    $got = $run('collection', 'sort="own"', 'rf-more');
    ok(preg_match("~Берген;[^;]+;;0;;;Бета;;/[^;]+;\\s*Осло;/$key-[^;]+-c{$C['Осло']}[^;]*;<b>Кратко</b>;2;Осло;\\d+\\.Новинка\\.\\#0f0 \\d+\\.Хит &lt;i&gt;\\.red ;Альфа;Страна $key;/[^;]+;логотип\\s*Лунд;[^;]+;;1;Лунд;;;;;\\s*Рига;[^;]+;;0;;;;;;$~u", $got) === 1, $got);
    $setting(['is_show_product_only_quantity' => 1]);
    same('Берген=1 Осло=1 Лунд=1 Рига=1', $sets());
    $setting(['is_show_product_only_quantity' => 0]);
});
test('refs.stats', function () use ($run, $setting, $db, $sites, $P, $make) {
    view('rf-s', 'stats', ['item' => '<div>{{ item.products }};{{ item.brands }};{{ item.collections }};{{ item.sections }}</div>', 'empty' => 'пусто']);
    // Товары: a1, a2, a3, b1, v1, off. Разделы: Столы, Обеденные, Стулья — без каталога, главной и того, что под выключенным.
    same('6;3;4;3', $run('stats', '', 'rf-s'));
    $setting(['is_show_product_only_quantity' => 1]);
    same('4;2;4;3', $run('stats', '', 'rf-s'));
    $setting(['is_show_product_only_quantity' => 0]);
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'N'], ['cms_site_id' => $sites[0], 'id' => $P])->execute();
    same('пусто', $run('stats', '', 'rf-s'), 'товаров нет — нет и чисел');
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'Y'], ['cms_site_id' => $sites[0], 'id' => array_diff_key($P, ['hidden' => 1])])->execute();
});
test('refs.section', function () use ($context, $run, $n0, $db, $setting, &$last, $enter, $P) {
    view('rf-t', 'section', ['item' => '<div>{{ item.name }}={{ item.products_count }}{% for sub in item.items %} [{{ sub.name }}={{ sub.products_count }}]{% endfor %} </div>', 'wrapper' => '<div>{{ items }}</div>']);
    same('Столы=2 [Обеденные=1] Стулья=4', $run('section', 'parent="catalog"', 'rf-t'));
    view('rf-m', 'menu', ['item' => '<div>{{ item.name }}={{ item.products_count }}{% for sub in item.items %} [{{ sub.name }}={{ sub.products_count }}{% for x in sub.items %} ({{ x.name }}={{ x.products_count }}){% endfor %}]{% endfor %} </div>', 'wrapper' => '<div>{{ items }}</div>']);
    same('Каталог=5 [Столы=2 (Обеденные=1)] [Стулья=4]', $run('menu', 'items="catalog"', 'rf-m'));
    same('ok', $last->status);
    ok(str_starts_with($run('section', 'ids="'.Fixture::$trees["{$n0['root']->cms_site_id}/blog"]->id.'"', 'rf-t'), 'Блог=0'), 'пустой раздел — ноль');
    $run('menu', 'items="catalog"', 'rf-m');
    same('Каталог=5 [Столы=2 (Обеденные=1)] [Стулья=4]', $run('menu', 'items="catalog"', 'rf-m', false));
    ok($last->cached, 'меню с числами хранится');
    $setting(['is_show_product_only_quantity' => 1]);
    same('Столы=1 [Обеденные=1] Стулья=3', $run('section', 'parent="catalog"', 'rf-t'));
    $setting(['is_show_product_only_quantity' => 0]);
    // Модель сайта без магазина (консоль, ядро): поля нет, а остальные шаблоны работают.
    $bare = skeeks\cms\models\CmsSite::findOne($n0['root']->cms_site_id);
    if (!method_exists($bare, 'getShopSite')) {
        Fixture::enter($bare);
        same([], (new skeeks\cms\shop\blocks\SectionCounts)->fields($context()));
        $enter();
    }
    // Поле не названо — о числах никто не спрашивает.
    view('rf-plain', 'section', ['item' => '{{ item.name }} ']);
    $enter();
    Yii::$app->cache->flush();
    $log = Yii::getLogger();
    $log->flushInterval = PHP_INT_MAX;
    $from = count($log->messages);
    $run('section', 'parent="catalog"', 'rf-plain');
    $asked = array_filter(array_slice($log->messages, $from), fn ($m) => is_string($m[0]) && str_starts_with((string) $m[2], 'yii\db\Command::') && preg_match('~shop_product|shop_store|shop_type|GET_LOCK~', $m[0]) && !preg_match('~SHOW|information_schema~', $m[0]));
    same([], array_column($asked, 0));
    // Раздел записи — то же поле.
    Fixture::element('in-catalog', ['name' => 'Статья', 'tree_id' => $n0['stoly']->id]);
    view('rf-e', 'content', ['item' => '{{ item.section.name }}={{ item.section.products_count }}']);
    same('Столы=2', $run('content', 'content="'.Fixture::$news->code.'" section="stoly"', 'rf-e'));
});

final class RefsField implements FieldSource
{
    public static ?array $tags = [];
    public static array $asked = [];
    public static int $told = 0;
    public static int $until = 0;
    public static function names(): array { return ['size', 'color', 'name']; }
    public function fields(SourceContext $context): array { self::$told++; return ['size' => Type::int()->about('Размер'), 'color' => Type::string(), 'name' => Type::string()]; }
    public function values(array $ids, array $fields, SourceContext $context): array { self::$asked[] = [count($ids), $fields]; self::$until and $context->expire(self::$until); return array_map(fn ($id) => ['size' => 7, 'color' => 'x', 'name' => 'НЕЛЬЗЯ'], array_combine($ids, $ids)); }
    public function tags(array $fields, SourceContext $context): ?array { return self::$tags ?? $context->live('сосед не даёт хранить'); }
}
test('refs.fields', function () use ($run, &$last, $enter) {
    $was = Yii::$app->params['siteBlocks']['fields'];
    Yii::$app->params['siteBlocks']['fields'] = ['section' => ['x' => RefsField::class, 'off' => null]];
    try {
        view('rf-plain', 'section', ['item' => '{{ item.id }}{{ item.code }} ']);
        view('rf-x', 'section', ['item' => '{{ item.name }}{{ item.size }}{% for sub in item.items %}[{{ sub.size }}]{% endfor %} ']);
        same('Столы7[7] Стулья7', $run('section', 'parent="catalog"', 'rf-x'), 'своё название — у раздела');
        same([[3, ['size']]], RefsField::$asked, 'один вопрос на блок и только названное');
        ok(!$last->cached, 'собран');
        $run('section', 'parent="catalog"', 'rf-x', false);
        ok($last->cached, 'из кеша');
        $run('section', 'parent="catalog"', 'rf-plain');
        [RefsField::$told, RefsField::$asked] = [0, []];
        $run('section', 'parent="catalog"', 'rf-plain', false);
        same([0, []], [RefsField::$told, RefsField::$asked], 'поле не названо — показ из кеша соседа не спрашивает');
        // Метка соседа сбрасывает, срок — кончается.
        RefsField::$tags = ['refs-x'];
        $run('section', 'parent="catalog"', 'rf-x');
        yii\caching\TagDependency::invalidate(Yii::$app->cache, 'refs-x');
        $run('section', 'parent="catalog"', 'rf-x', false);
        ok(!$last->cached, 'метка соседа');
        RefsField::$until = time() + 1;
        $run('section', 'parent="catalog"', 'rf-x');
        sleep(2);
        $run('section', 'parent="catalog"', 'rf-x', false);
        ok(!$last->cached, 'срок соседа');
        RefsField::$until = 0;
        RefsField::$tags = null;
        $run('section', 'parent="catalog"', 'rf-x');
        $run('section', 'parent="catalog"', 'rf-x', false);
        same([false, 'источник не хранится'], [$last->cached, str_contains($last->live, 'сосед') ? 'источник не хранится' : $last->live]);
        // Меню для телефона в своей шапке чужого поля не выводит — и о нём не спрашивает.
        $store = Fixture::page()->views();
        $head = $store->create('rf-head', 'Шапка', '', 'header');
        $store->publish($head, $store->addVersion($head, ['item' => '<header>{% part "mobile-menu", root: "catalog" %}</header>']));
        $store->setAreaPlace($head);
        foreach ([1, 2] as $show) {
            [RefsField::$told, RefsField::$asked] = [0, []];
            $enter();
            Fixture::page();
            ok(str_contains($html = (string) Yii::$app->skeeks->siteArea('header'), 'Стулья'), 'меню на месте: '.$html.json_encode(Yii::$app->siteBlocks->areaResult('header'), JSON_UNESCAPED_UNICODE));
            same([0, []], [RefsField::$told, RefsField::$asked], "показ $show");
        }
        skeeks\siteblocks\models\CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]);
        view('rf-xm', 'menu', ['item' => '{{ item.name }}{{ item.size }} ']);
        $run('menu', 'items="stoly"', 'rf-xm');
        $run('menu', 'items="stoly"', 'rf-xm', false);
        ok(!$last->cached, 'меню тоже');
    } finally {
        Yii::$app->params['siteBlocks']['fields'] = $was;
        [RefsField::$tags, RefsField::$until] = [[], 0];
    }
});

test('refs.whole', function () use ($B, $C, $sql, $enter, $context) {
    // Блок без единого параметра всё равно отвечает за состав: правка того, кого в нём нет, меняет подпись. Список темы (параметров нет совсем) — не меняет.
    foreach (['brand' => ['shop_brand', $B['Альфа'], $B['Бета']], 'collection' => ['shop_collection', $C['Осло'], $C['Берген']]] as $type => [$table, $shown, $hidden]) {
        $enter();
        $page = Fixture::page();
        $params = (new ReflectionMethod($page, 'params'))->invoke($page, $page->source($type), ['type' => $type]);
        same(['limit' => 12, 'min-items' => 1], $params, "$type: что получает источник от блока без параметров");
        $sign = function (array $params) use ($type, $shown, $enter, $context): string {
            $enter();

            return (string) Fixture::page()->source($type)->signature([$shown], $params, $context(null));
        };
        $before = [$sign($params), $sign([])];
        same($before, [$sign($params), $sign([])], "$type: сама подпись не меняется");
        $sql("UPDATE $table SET priority=priority+7 WHERE id=$hidden");
        $after = [$sign($params), $sign([])];
        $sql("UPDATE $table SET priority=priority-7 WHERE id=$hidden");
        ok($after[0] !== $before[0], "$type: состав в подписи блока");
        same($before[1], $after[1], "$type: список темы справочник не сверяет");
    }
});
test('refs.fresh', function () use ($land, $key, $brands, $sets, $run, $sql, $B, $C, $extraImage, $image, $sticker, &$last, $add) {
    // Прямой запрос мимо моделей: следующий же показ — новый. Метки никто не сбрасывал.
    [$a, $o] = [$B['Альфа'], $C['Осло']];
    $changes = [
        'название бренда' => ['brand', '', "UPDATE shop_brand SET name='Омега' WHERE id=$a", "UPDATE shop_brand SET name='Альфа' WHERE id=$a"],
        'название страны' => ['brand', '', "UPDATE cms_country SET name='Иная $key' WHERE alpha2='$land'", "UPDATE cms_country SET name='Страна $key' WHERE alpha2='$land'"],
        'логотип' => ['brand', '', "UPDATE shop_brand SET logo_image_id=$extraImage WHERE id=$a", "UPDATE shop_brand SET logo_image_id=$image WHERE id=$a"],
        'страна' => ['brand', '', "UPDATE shop_brand SET country_alpha2='FR' WHERE id=$a", "UPDATE shop_brand SET country_alpha2='$land' WHERE id=$a"],
        'краткий текст' => ['brand', '', "UPDATE shop_brand SET description_short='Другое' WHERE id=$a", "UPDATE shop_brand SET description_short='<p>О марке</p>' WHERE id=$a"],
        'бренд выключен' => ['brand', '', "UPDATE shop_brand SET is_active=0 WHERE id=$a", "UPDATE shop_brand SET is_active=1 WHERE id=$a"],
        'порядок того, кого в блоке не было' => ['brand', 'limit="1"', "UPDATE shop_brand SET priority=0 WHERE id=$a", "UPDATE shop_brand SET priority=2 WHERE id=$a"],
        'название того, кого не было' => ['brand', 'limit="1" sort="name"', "UPDATE shop_brand SET name='Абба' WHERE id={$B['Вега']}", "UPDATE shop_brand SET name='Вега' WHERE id={$B['Вега']}"],
        'название коллекции' => ['collection', '', "UPDATE shop_collection SET name='Новое' WHERE id=$o", "UPDATE shop_collection SET name='Осло' WHERE id=$o"],
        'фото коллекции' => ['collection', '', "UPDATE shop_collection SET cms_image_id=$extraImage WHERE id=$o", "UPDATE shop_collection SET cms_image_id=$image WHERE id=$o"],
        'второе фото убрано' => ['collection', '', "DELETE FROM shop_collection2image WHERE shop_collection_id=$o", "INSERT INTO shop_collection2image (shop_collection_id, storage_file_id) VALUES ($o, $extraImage)"],
        'коллекция выключена' => ['collection', '', "UPDATE shop_collection SET is_active=0 WHERE id=$o", "UPDATE shop_collection SET is_active=1 WHERE id=$o"],
        'другой бренд' => ['collection', '', "UPDATE shop_collection SET shop_brand_id={$B['Вега']} WHERE id=$o", "UPDATE shop_collection SET shop_brand_id=$a WHERE id=$o"],
        'бренд коллекции переименован' => ['collection', '', "UPDATE shop_brand SET name='Омега' WHERE id=$a", "UPDATE shop_brand SET name='Альфа' WHERE id=$a"],
        'бренд коллекции выключен' => ['collection', '', "UPDATE shop_brand SET is_active=0 WHERE id=$a", "UPDATE shop_brand SET is_active=1 WHERE id=$a"],
        'страна бренда коллекции' => ['collection', '', "UPDATE shop_brand SET country_alpha2='FR' WHERE id=$a", "UPDATE shop_brand SET country_alpha2='$land' WHERE id=$a"],
        'метка снята' => ['collection', '', "DELETE FROM shop_collection2sticker WHERE shop_collection_id=$o AND shop_collection_sticker_id={$sticker[0]}", "INSERT INTO shop_collection2sticker (shop_collection_id, shop_collection_sticker_id) VALUES ($o, {$sticker[0]})"],
        'метка переименована' => ['collection', '', "UPDATE shop_collection_sticker SET name='Иначе' WHERE id={$sticker[0]}", "UPDATE shop_collection_sticker SET name='Хит <i>' WHERE id={$sticker[0]}"],
        'цвет метки' => ['collection', '', "UPDATE shop_collection_sticker SET color='blue' WHERE id={$sticker[0]}", "UPDATE shop_collection_sticker SET color='red' WHERE id={$sticker[0]}"],
        'непоказанный получил логотип' => ['brand', 'has="logo"', "UPDATE shop_brand SET logo_image_id=$image WHERE id={$B['Бета']}", "UPDATE shop_brand SET logo_image_id=NULL WHERE id={$B['Бета']}"],
        'непоказанный сменил страну' => ['brand', "country=\"$land\"", "UPDATE shop_brand SET country_alpha2='$land' WHERE id={$B['Бета']}", "UPDATE shop_brand SET country_alpha2=NULL WHERE id={$B['Бета']}"],
        'непоказанная получила фото' => ['collection', 'has="image"', "UPDATE shop_collection SET cms_image_id=$image WHERE id={$C['Берген']}", "UPDATE shop_collection SET cms_image_id=NULL WHERE id={$C['Берген']}"],
        'непоказанная перешла к бренду' => ['collection', "brand=\"$a\"", "UPDATE shop_collection SET shop_brand_id=$a WHERE id={$C['Берген']}", "UPDATE shop_collection SET shop_brand_id={$B['Бета']} WHERE id={$C['Берген']}"],
        'непоказанная включена' => ['collection', 'sort="popular"', "UPDATE shop_collection SET is_active=1 WHERE id={$C['НЕЛЬЗЯвыкл']}", "UPDATE shop_collection SET is_active=0 WHERE id={$C['НЕЛЬЗЯвыкл']}"],
        'двое поменялись местами' => ['brand', '', "UPDATE shop_brand SET priority=3-priority WHERE id IN ($a, {$B['Бета']})", "UPDATE shop_brand SET priority=3-priority WHERE id IN ($a, {$B['Бета']})"],
        'новее стала та, которой не было' => ['collection', 'limit="1" sort="new"', "UPDATE shop_collection SET created_at=999 WHERE id=$o", "UPDATE shop_collection SET created_at=100 WHERE id=$o"],
    ];
    foreach ($changes as $what => [$type, $attributes, $do, $undo]) {
        $view = $type === 'brand' ? 'rf-f' : 'rf-g';
        $was = $run($type, $attributes, $view);
        same($was, $run($type, $attributes, $view, false), $what);
        ok($last->cached, "$what: до правки — из кеша");
        $sql($do);
        $now = $run($type, $attributes, $view, false);
        ok($now !== $was, "$what: правка не видна: $now");
        same($run($type, $attributes, $view), $now, "$what: как на пустом кеше");
        $run($type, $attributes, $view, false);
        $sql($undo);
        same($was, $run($type, $attributes, $view, false), "$what: вернули");
    }
    // Просмотр страницы коллекции блок не пересобирает: иначе кеша у популярной страницы не было бы.
    $was = $sets('sort="popular"');
    $sql("UPDATE shop_collection SET show_counter=900 WHERE id={$C['Рига']}");
    same($was, $sets('sort="popular"', false));
    ok($last->cached, 'просмотры в подпись не входят');
    ok(str_starts_with($sets('sort="popular"'), 'Рига'), 'а после срока порядок новый');
    $sql("UPDATE shop_collection SET show_counter=1 WHERE id={$C['Рига']}");
});

$age = function (int $seconds) use ($context): void { // состарить числа: настоящий кеш, другое время расчёта
    foreach ((fn () => $this->_cache)->call(Yii::$app->cache) as $name => $entry) {
        $value = @unserialize($entry[0]);
        $data = is_array($value) ? $value[0] ?? null : null;
        if (is_array($data) && isset($data['at'], $data['mark'])) {
            $data['at'] -= $seconds;
            (function () use ($name, $data, $value) { $this->_cache[$name][0] = serialize([$data, $value[1] ?? null]); })->call(Yii::$app->cache);
        }
    }
};
test('refs.age', function () use ($brands, $sql, $P, $age, $context, $enter, &$last, $B, $db) {
    same('Бета=1 Альфа=3 Вега=1', $brands());
    $sql("UPDATE cms_content_element SET active='N' WHERE id={$P['b1']}");
    // Числа отстают: блок прежний и сам, и собранный заново.
    same('Бета=1 Альфа=3 Вега=1', $brands('', false));
    same('Альфа=3 Бета=1 Вега=1', $brands('sort="name"', false), 'другой блок берёт те же числа');
    $enter();
    $until = ShownProducts::counts($context())->until();
    ok($until <= time() + 600 && $until > time() + 590, 'срок '.($until - time()));
    // Свежее FRESH — прежние; старше — новые.
    $age(470);
    $log = Yii::getLogger();
    $log->flushInterval = PHP_INT_MAX;
    $from = count($log->messages);
    same(3, ShownProducts::counts($context())->brands()[$B['Альфа']]);
    same([], array_filter(array_slice($log->messages, $from), fn ($m) => is_string($m[0]) && str_contains($m[0], 'GET_LOCK')), 'свежие числа — без замка');
    ok(isset(ShownProducts::counts($context())->brands()[$B['Бета']]), 'до срока — прежние');
    $age(20);
    ok(!isset(ShownProducts::counts($context())->brands()[$B['Бета']]), 'после срока — новые');
    $sql("UPDATE cms_content_element SET active='Y' WHERE id={$P['b1']}");
    view('rf-t', 'section', ['item' => '{{ item.products_count }}']);
    view('rf-m', 'menu', ['item' => '{{ item.items[0].products_count }}']);
    view('rf-s', 'stats', ['item' => '{{ item.products }}']);
    // Готовый блок не переживает числа, по которым собран, — и список без записей, и одно число без записей.
    view('rf-n', 'brand', ['item' => '', 'wrapper' => '<div>всего {{ total }}</div>']);
    foreach (['rf-b' => 'type="brand"', 'rf-n' => 'type="brand"', 'rf-t' => 'type="section" parent="catalog"', 'rf-m' => 'type="menu" items="catalog"', 'rf-s' => 'type="stats"'] as $view => $what) {
        Yii::$app->cache->flush();
        $enter();
        ShownProducts::counts($context())->total();
        $age(460); // с запасом до FRESH: под нагрузкой до показа проходит и секунда, и две
        $page = Fixture::page();
        $page->prepare("<sx-block $what view=\"$view\"></sx-block>");
        same('ok', $page->results()[0]->status);
        $kept = null;
        foreach ((fn () => $this->_cache)->call(Yii::$app->cache) as $entry) {
            $value = @unserialize($entry[0]);
            is_array($value) && is_array($value[0] ?? null) && isset($value[0]['parts'], $value[0]['until']) and $kept = [$entry[1], $value[0]['until']];
        }
        ok($kept && $kept[0] <= time() + 141 && $kept[1] <= time() + 141, "$view: блок хранится ".json_encode([$kept[0] - microtime(true), $kept[1] - time()]));
    }
});
test('refs.hold', function () use ($context, $enter, $age, $sql, $P, $B, $db, $shop, $content) {
    $new = fn () => ShownProducts::counts($context());
    // Пока считает другой, остальные получают прежние числа, а не ждут; совсем старые — не получают.
    $enter();
    Yii::$app->cache->flush();
    $new()->total();
    $sql("UPDATE cms_content_element SET active='N' WHERE id={$P['b1']}");
    $other = new yii\db\Connection(['dsn' => $db->dsn, 'username' => $db->username, 'password' => $db->password]);
    $counts = $new();
    $name = (fn () => $this->lockName())->call($counts);
    same(1, (int) $other->createCommand('SELECT GET_LOCK(:n, 0)', [':n' => $name])->queryScalar());
    $age(500);
    $time = microtime(true);
    ok(isset($new()->brands()[$B['Бета']]), 'прежние числа');
    ok(microtime(true) - $time < 1, 'без ожидания');
    $other->createCommand('SELECT RELEASE_LOCK(:n)', [':n' => $name])->queryScalar();
    ok(!isset($new()->brands()[$B['Бета']]), 'замок свободен — новые');
    $age(601);
    $sql("UPDATE cms_content_element SET active='Y' WHERE id={$P['b1']}");
    ok(isset($new()->brands()[$B['Бета']]), 'старше срока — только новые');
    // Устаревших чисел не получает никто, даже когда их пересчитывает другой: ждём его. Замок отпускает сервер, когда молчащее соединение закрывается.
    $other->close();
    $other->createCommand('SET SESSION wait_timeout=1')->execute();
    $sql("UPDATE cms_content_element SET active='N' WHERE id={$P['b1']}");
    $other->createCommand('SELECT GET_LOCK(:n, 0)', [':n' => $name])->queryScalar();
    $age(601);
    ok(!isset($new()->brands()[$B['Бета']]), 'старые числа не отдаются');
    $sql("UPDATE cms_content_element SET active='Y' WHERE id={$P['b1']}");
    // Чужая незаконченная транзакция: видит своё, но в общий кеш это не кладёт.
    Yii::$app->cache->flush();
    $open = $db->beginTransaction();
    $sql("UPDATE cms_content_element SET active='N' WHERE id={$P['b1']}");
    ok(!isset($new()->brands()[$B['Бета']]), 'внутри транзакции');
    $open->rollBack();
    ok(isset($new()->brands()[$B['Бета']]), 'снаружи — как в базе');
    // Проект решает сам, что показывать: не храним.
    $enter();
    $own = new class extends skeeks\cms\shop\components\ShopComponent { public function filterByQuantityQuery($query) { $query->andWhere('1=0'); return $this; } };
    Yii::$app->set('shop', $own);
    try {
        same([null, 0], [ShownProducts::key($context()), $new()->total()], 'правила проекта');
    } finally {
        Yii::$app->set('shop', $shop);
    }
    same(6, $new()->total(), 'и чужих чисел не осталось');
    // Доступ к товарам по записям — тоже личное. Вид «Товары» один на всю базу: правка не завершается, иначе её увидели бы соседние испытания.
    $tx = $db->beginTransaction();
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => $content])->execute();
    Yii::$app->cache->flush();
    try {
        same(null, ShownProducts::key($context()));
    } finally {
        $tx->rollBack();
        Yii::$app->cache->flush();
    }
});
test('refs.key', function () use ($brands, $setting, $sql, $stores, &$last, $P, $sites) {
    // Складов у магазина нет: «только в наличии» и «все товары» — разные числа.
    $sql("UPDATE shop_store SET cms_site_id=$sites[1], name=CONCAT(name, id) WHERE id IN ({$stores[0]['own']}, {$stores[0]['supplier']})");
    same('Бета=1 Альфа=3 Вега=1', $brands());
    $setting(['is_show_product_only_quantity' => 1]);
    same('пусто', $brands('', false));
    $setting(['is_show_product_only_quantity' => 0]);
    $sql("UPDATE shop_store SET cms_site_id=$sites[0] WHERE id IN ({$stores[0]['own']}, {$stores[0]['supplier']})");
    // Настройка и склад — сразу, без ожидания десяти минут, в том числе мимо моделей.
    same('Бета=1 Альфа=3 Вега=1', $brands());
    $setting(['is_show_product_only_quantity' => 1]);
    same('Бета=1 Альфа=2', $brands('', false));
    $sql("UPDATE shop_store SET is_supplier=0 WHERE id={$stores[0]['supplier']}");
    same('Бета=1 Альфа=2 Вега=1', $brands('', false));
    $sql("UPDATE shop_store SET is_supplier=1 WHERE id={$stores[0]['supplier']}");
    $sql("UPDATE shop_product_price SET price=0 WHERE product_id={$P['v1']}");
    $setting(['is_show_product_only_quantity' => 0]);
    Yii::$app->cache->flush();
    same('Бета=1 Альфа=3', $brands('', false));
    $setting(['is_show_product_no_price' => 1]);
    same('Бета=1 Альфа=3 Вега=1', $brands('', false), 'и без цены');
    $sql("UPDATE shop_product_price SET price=100 WHERE product_id={$P['v1']}");
    Yii::$app->cache->flush();
    $setting(['is_show_product_no_price' => 1]);
    same('Бета=1 Альфа=3 Вега=1', $brands('', false));
    $setting(['is_show_product_no_price' => 0]);
    same('Бета=1 Альфа=3 Вега=1', $brands('', false));
    $setting(['is_show_product_no_price' => 1]);
    same('Бета=1 Альфа=3 Вега=1', $brands('', false));
    ok($last->cached, 'прежние настройки — прежний блок');
    $setting(['is_show_product_no_price' => 0]);
});
test('refs.queries', function () use ($run, $make, $B, $C, $brand, $collection, $sql, $enter) {
    $asked = [];
    $count = function (string $type, string $view, bool $fresh) use ($run, &$asked): int {
        $log = Yii::getLogger();
        $log->flushInterval = PHP_INT_MAX;
        $from = count($log->messages);
        $run($type, 'limit="60"', $view, $fresh);

        return count($asked = array_filter(array_slice(array_map(fn ($m) => is_array($m) ? $m : [], $log->messages), $from), fn ($m) => $m[1] === yii\log\Logger::LEVEL_INFO && str_starts_with((string) $m[2], 'yii\db\Command::') && !preg_match('~SHOW|information_schema~', $m[0])));
    };
    $run('brand', '', 'rf-f');
    $run('collection', '', 'rf-g');
    $few = [$count('brand', 'rf-f', true), $count('brand', 'rf-f', false), $count('collection', 'rf-g', true), $count('collection', 'rf-g', false)];
    $made = [];
    for ($i = 0; $i < 12; $i++) { $b = $brand("Я$i", ['country_alpha2' => ['RU', 'DE', 'FR'][$i % 3], 'logo_image_id' => Fixture::$image]); $c = $collection("Я$i", $b, ['cms_image_id' => Fixture::$image]); $made[] = [$b, $c, $make(0, [], ['brand_id' => $b], 10, ['own' => 1], [], [$c])]; }
    $many = [$count('brand', 'rf-f', true), $count('brand', 'rf-f', false), $count('collection', 'rf-g', true), $count('collection', 'rf-g', false)];
    same($few, $many, 'число запросов от числа записей не зависит');
    ok($few[1] <= 8 && $few[3] <= 10, 'из кеша: '.implode(' ', $few)."\n".implode("\n", array_map(fn ($m) => mb_substr($m[0], 0, 160), $asked)));
    foreach ($made as [$b, $c, $p]) { $sql("DELETE FROM shop_product2collection WHERE shop_product_id=$p"); $sql("DELETE FROM shop_product WHERE id=$p"); $sql("DELETE FROM cms_content_element WHERE id=$p"); $sql("DELETE FROM shop_collection WHERE id=$c"); $sql("DELETE FROM shop_brand WHERE id=$b"); }
});
test('refs.check', function () use ($B, $C, $enter, $db, $sites) {
    $enter();
    Yii::$app->cache->flush();
    $issues = function (string $type, array $attributes): string {
        try {
            $page = Fixture::page();
            $source = $page->anySource($type);
            $params = (fn () => $this->params($source, $attributes))->call($page);
            $context = (fn () => $this->plainContext())->call($page);

            return implode('; ', array_map(fn ($advice) => "$advice[0] $advice[1]", $source->check($params, $context)));
        } catch (skeeks\siteblocks\BlockError $error) {
            return 'отказ '.$error->issueCode.' '.$error->getMessage();
        }
    };
    same('', $issues('brand', ['ids' => (string) $B['Альфа']]));
    $got = $issues('brand', ['ids' => implode(',', [$B['Альфа'], $B['НЕЛЬЗЯчужой'], $B['НЕЛЬЗЯвыкл']])]);
    ok(str_starts_with($got, 'brand.hidden') && str_contains($got, (string) $B['НЕЛЬЗЯчужой']) && str_contains($got, (string) $B['НЕЛЬЗЯвыкл']) && !str_contains($got, (string) $B['Альфа']), $got);
    ok(str_starts_with($issues('brand', ['ids' => '999999999']), 'отказ brand.unknown'), 'нет такого');
    ok(str_starts_with($issues('collection', ['ids' => (string) $C['НЕЛЬЗЯпуста']]), 'collection.hidden'), 'пустая коллекция');
    ok(str_starts_with($issues('collection', ['brand' => 'net-takogo']), 'отказ brand.unknown'), 'бренд отбора');
    ok(str_starts_with($issues('brand', ['country' => 'zz']), 'отказ country.unknown'), 'страна');
    ok(str_starts_with($issues('brand', ['section' => 'net']), 'отказ section.unknown'), 'раздел');
    same('', $issues('brand', ['section' => 'current']), 'открытой страницы при проверке нет');
    ok(str_contains($issues('brand', ['sort' => 'popular']), 'param.value'), 'порядка popular у брендов нет');
    $errors = fn (string $type, string $item) => implode('; ', array_map('strval', Fixture::page()->checkParts($type, ['item' => $item, 'wrapper' => '', 'empty' => ''])));
    ok(str_contains($errors('brand', '{{ item.image }}'), 'item.logo'), $errors('brand', '{{ item.image }}'));
    ok(str_contains($errors('brand', '{{ item.count }}'), 'item.products_count'), 'число');
    ok(str_contains($errors('collection', '{{ item.price }}'), 'type="product"'), $errors('collection', '{{ item.price }}'));
    ok(str_contains($errors('stats', '{{ item.categories }}'), 'item.sections'), 'показатели');
    // Сайт без магазина: блок — отказ, поля у раздела нет.
    $db->createCommand('SET FOREIGN_KEY_CHECKS=0')->execute();
    $row = $db->createCommand('SELECT * FROM shop_site WHERE id='.$sites[0])->queryOne();
    $db->createCommand('DELETE FROM shop_site WHERE id='.$sites[0])->execute();
    Yii::$app->cache->flush();
    try {
        $enter();
        same('product.shop', explode(' ', refusal(fn () => ShownProducts::contentId((fn () => $this->plainContext())->call(Fixture::page()))))[0]);
        ok(str_contains($errors('section', '{{ item.products_count }}'), 'products_count'), 'поля нет');
    } finally {
        $db->createCommand()->insert('shop_site', $row)->execute();
        $db->createCommand('SET FOREIGN_KEY_CHECKS=1')->execute();
        Yii::$app->cache->flush();
        $enter();
    }
});
test('refs.examples', function () use ($run, &$last) {
    foreach (['collection' => ['collections-slider', 'collections-grid'], 'brand' => ['brand-logos'], 'stats' => ['shop-numbers']] as $source => $codes) {
        same($codes, array_keys(Examples::of($source)));
        foreach ($codes as $code) {
            $example = Examples::get($source, $code);
            foreach ($example['fragments'] as $name => $card) {
                same([], array_map('strval', Fixture::page()->checkFragment($name, $card['parts'], $card['params'])));
                fragment($name, $card['parts']['item'], $card['params'], $card['parts']['css']);
            }
            same([], array_map('strval', Fixture::page()->checkParts($source, $example['parts'])), $code);
            view($code, $source, $example['parts']);
            $html = $run($source, '', $code);
            same(['ok', []], [$last->status, $last->notices], $code.$last->message);
            ok(str_contains($html, ['collection' => '2 товара', 'brand' => 'Бета', 'stats' => '3</b> бренда</li>'][$source]), $html);
        }
    }
    foreach (['brand', 'collection', 'stats'] as $source) {
        $about = Fixture::page()->describe($source);
        ok(str_contains($about['title'], 'вручную не нужно'), $about['title']);
    }
    ok(isset(Fixture::page()->describe('section')['fields']['item.products_count'], Fixture::page()->describe('menu')['fields']['item.products_count']), 'поле раздела в описании');
});
Yii::$app->cms->cmsSite = $wasSite;
Fixture::enter(Fixture::$site);
$sql("UPDATE shop_brand SET country_alpha2=NULL WHERE country_alpha2='$land'");
$sql("DELETE FROM cms_country WHERE alpha2='$land'");
