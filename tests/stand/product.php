<?php
// Источник product: товары магазина. Сам источник и расчёт карточки — в skeeks/cms-shop. Здесь же skip — у всех списков.
use skeeks\cms\shop\models\{ShopCmsContentElement, ShopUser};
use skeeks\siteblocks\mcp\Examples;
$db = Yii::$app->db;
$shop = Yii::$app->shop;
$site = (int) Fixture::$site->id;
$content = (int) $shop->contentProducts->id;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
foreach ([$site, (int) Fixture::$other->id] as $id) { $add('shop_site', ['id' => $id, 'is_show_product_only_quantity' => 0]); }
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
Fixture::enter(Fixture::$site);
$wasSite = Yii::$app->cms->cmsSite;
Yii::$app->cms->cmsSite = Fixture::$site; // карточка читает настройки магазина и отсюда
$settings = $shop->module ?? null;
$setting = function (array $values) use ($db, $site): void { // как после сохранения настроек в админке
    $db->createCommand()->update('{{%shop_site}}', $values, ['id' => $site])->execute();
    Yii::$app->cache->flush();
    Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
    Fixture::enter(Fixture::$site);
    Yii::$app->cms->cmsSite = Fixture::$site;
};
$guest = function (?ShopUser $who = null) use ($shop): void { // новый посетитель: память магазина о прежнем сброшена
    (function () use ($who) { $this->_shopUser = $who; $this->_stores = $this->_supplierStores = null; $this->_cms_content_sticker_property = false; })->call($shop);
};
$store = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Склад']);
$retail = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$purchase = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Закупочная', 'is_purchase' => 1]);
$foreignPrice = $add('shop_type_price', ['cms_site_id' => Fixture::$other->id, 'name' => 'Розничная', 'is_default' => 1]);
$guest();
$catalog = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'catalog', 'Каталог');
$chairs = Fixture::tree(Fixture::$site, $catalog, 'chairs', 'Кресла');
$key = Fixture::$key;
$brand = $add('shop_brand', ['name' => 'Марка <b>', 'code' => "$key-m", 'is_active' => 1, 'logo_image_id' => Fixture::$image]);
$brandOff = $add('shop_brand', ['name' => 'НЕЛЬЗЯ', 'code' => "$key-off", 'is_active' => 0]);
$twin = [$add('shop_brand', ['name' => 'Близнец', 'code' => "$key-twin", 'is_active' => 1]), $add('shop_brand', ['name' => 'Близнец', 'code' => "$key-twin", 'is_active' => 1])];
$set = $add('shop_collection', ['name' => 'Набор', 'code' => "$key-set", 'is_active' => 1, 'priority' => 2, 'cms_image_id' => Fixture::$image]);
$setFirst = $add('shop_collection', ['name' => 'Первый набор', 'code' => "$key-set1", 'is_active' => 1, 'priority' => 1]);
$setOff = $add('shop_collection', ['name' => 'НЕЛЬЗЯ набор', 'code' => "$key-set2", 'is_active' => 0, 'priority' => 0]);
$prop = $add('cms_content_property', ['cms_site_id' => $site, 'name' => 'Цвет', 'code' => 'pbColor', 'property_type' => 'S', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText']);
$add('cms_content_property2content', ['cms_content_property_id' => $prop, 'cms_content_id' => $content]);
$ids = [];
/** Товар: x — поля записи, p — поля товара, price, stock, color. */
$make = function (string $name, array $x = [], array $p = [], ?float $price = 1000, ?int $stock = 5, string $color = '') use (&$ids, $add, $content, $site, $catalog, $retail, $store, $brand, $prop): int {
    static $n = 0;
    $n++;
    $id = $add('cms_content_element', $x + ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $catalog->id, 'image_id' => Fixture::$image, 'code' => "pb-$n", 'name' => $name, 'active' => 'Y', 'priority' => 500, 'published_at' => time() - 10000 + $n, 'show_counter' => 100 - $n, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', $p + ['id' => $id, 'quantity' => (int) $stock, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brand]);
    $price === null || $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $retail, 'price' => $price, 'currency_code' => 'RUB']);
    $stock === null || $add('shop_store_product', ['shop_store_id' => $store, 'shop_product_id' => $id, 'quantity' => $stock, 'name' => $name, 'external_id' => "$id"]);
    $color === '' || $add('cms_content_element_property', ['element_id' => $id, 'property_id' => $prop, 'value' => $color, 'value_string' => $color]);

    return $ids[$name] = $id;
};
// Порядок popular — как созданы; new — наоборот.
$make('А', ['tree_id' => $chairs->id], [], 1000, 5, 'красный');
$make('Б', ['priority' => 1, 'image_id' => null], ['brand_id' => null], 2000, 0, '<script>hit()</script>');
$make('В', [], ['brand_id' => $brandOff], 3000, 5, 'красный');
$make('Г', ['is_adult' => 1], [], 4000, 5, 'синий');
$make('Д "><script>hit()</script>{{ 1 }}[sx]w=form[/sx]', ['show_counter' => 95], [], 5000);
$add('shop_product_price', ['product_id' => $ids['А'], 'type_price_id' => $purchase, 'price' => 333, 'currency_code' => 'RUB']);
$parent = $make('С вариантами', [], ['product_type' => 'offers'], null, null);
foreach ([700, 600] as $i => $price) { $make("НЕЛЬЗЯ вариант $i", [], ['product_type' => 'offer', 'offers_pid' => $parent, 'brand_id' => null], $price); }
$make('НЕЛЬЗЯ выключен', ['active' => 'N']);
$make('НЕЛЬЗЯ завтра', ['published_at' => time() + 9999]);
$make('НЕЛЬЗЯ чужой', ['cms_site_id' => Fixture::$other->id, 'tree_id' => null]);
$add('shop_product_price', ['product_id' => $ids['НЕЛЬЗЯ чужой'], 'type_price_id' => $foreignPrice, 'price' => 1, 'currency_code' => 'RUB']);
foreach ([[$ids['А'], $set], [$ids['А'], $setFirst], [$ids['А'], $setOff], [$ids['В'], $set]] as [$product, $collection]) { $add('shop_product2collection', ['shop_product_id' => $product, 'shop_collection_id' => $collection]); }
$names = ['А', 'Б', 'В', 'Г', 'Д', 'С вариантами'];
$run = function (string $attributes = '', string $view = 'pb', array $config = []) use (&$last, $guest): string {
    $guest();
    $page = Fixture::page($config);
    $html = trim(preg_replace(['~ data-sx-(block|list|item)(="[^"]*")?~', '~</?(div|span)[^>]*>~', '~\s+~'], ['', '', ' '], $page->prepare("<sx-block type=\"product\" view=\"$view\" $attributes>ЗАПАСНОЙ</sx-block>")));
    $results = $page->results();
    $last = end($results);

    return $html;
};
/** Чьи карточки показаны, по порядку: первое слово названия. */
$list = function (string $attributes = '') use ($run, &$ids): array {
    return array_values(array_map(fn ($id) => ctype_digit($id) ? explode(' ', (string) array_search((int) $id, $ids, true))[0] : $id, array_filter(array_map('trim', explode('|', $run($attributes, 'pb-list'))), fn ($id) => $id !== '')));
};
view('pb-list', 'product', ['item' => '{{ item.id }}|', 'wrapper' => '<div>{{ items }}</div>']);
view('pb', 'product', ['item' => '<div>{{ item.name }}={{ item.price }};</div>', 'wrapper' => '<div>{{ items }}</div>']);
$short = fn (array $names) => array_map(fn ($name) => explode(' ', $name)[0], $names);

test('product.list', function () use ($list, $short, $names, $ids, $key) {
    same($short($names), $list('sort="popular"'));
    same(array_reverse($short($names)), $list('sort="new"'));
    same($short(['А', 'Б', 'В', 'Г', 'Д', 'С вариантами']), $list('sort="name"'));
    same($short(['Б', 'А', 'В', 'Г', 'Д', 'С вариантами']), $list(), 'own: «Сортировка», затем популярность');
    same(['А'], $list('section="chairs"'));
    same(['Б', 'В', 'Г', 'Д', 'С'], $list('section="catalog" subsections="no"'));
    same($short(['Б', 'А', 'В', 'Г', 'Д', 'С вариантами']), $list('section="catalog"'));
    same(['А', 'Г', 'Д', 'С'], $list("brand=\"$key-m\" sort=\"popular\""));
    same(['А', 'В'], $list("collection=\"$key-set\" sort=\"popular\""));
    same(['А', 'В'], $list('filter-pbcolor="красный" sort="popular"'));
    same(['Г', 'А'], $list("ids=\"{$ids['Г']},{$ids['А']}\""), 'порядок перечня');
    same(['А', 'Г'], $list("ids=\"{$ids['Г']},{$ids['А']}\" sort=\"popular\""));
    same(['А', 'В', 'Г', 'Д', 'С'], $list('has="image" sort="popular"'));
    same(['Б', 'В', 'Г', 'Д', 'С'], $list("exclude=\"{$ids['А']}\" sort=\"popular\""));
    // Что магазин не показывает, перечнем не вывести: вариант, выключенный, будущий, чужой.
    same(['А'], $list('ids="'.implode(',', array_map(fn ($name) => $ids[$name], ['НЕЛЬЗЯ вариант 0', 'НЕЛЬЗЯ выключен', 'НЕЛЬЗЯ завтра', 'НЕЛЬЗЯ чужой', 'А'])).'"'), 'НЕЛЬЗЯ');
});
test('product.ties', function () use ($list, $db, $ids) {
    $all = array_values(array_filter($ids, fn ($name) => !str_starts_with($name, 'НЕЛЬЗЯ'), ARRAY_FILTER_USE_KEY));
    $was = $db->createCommand('SELECT id, show_counter, published_at, name FROM {{%cms_content_element}} WHERE id IN ('.implode(',', $all).')')->queryAll();
    $db->createCommand()->update('{{%cms_content_element}}', ['show_counter' => 7, 'published_at' => 1000], ['id' => $all])->execute();
    foreach (['popular', 'new'] as $sort) { same(['С', 'Д', 'Г', 'В', 'Б', 'А'], $list("sort=\"$sort\""), "равные значения: $sort"); }
    $db->createCommand()->update('{{%cms_content_element}}', ['name' => 'Имя'], ['id' => $all])->execute();
    same(['А', 'Б', 'В', 'Г', 'Д', 'С'], $list('sort="name"'), 'равные названия');
    foreach ($was as $row) { $db->createCommand()->update('{{%cms_content_element}}', array_diff_key($row, ['id' => 1]), ['id' => $row['id']])->execute(); }
});
test('product.stock', function () use ($list, $setting, $add, $db, $site, $ids, $short, $names) {
    $supplier = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Поставщик', 'is_supplier' => 1]);
    $add('shop_store_product', ['shop_store_id' => $supplier, 'shop_product_id' => $ids['Б'], 'quantity' => 3, 'name' => 'Б', 'external_id' => 'sup']);
    $setting(['is_show_product_only_quantity' => 1]);
    same(['А', 'В', 'Г', 'Д', 'С'], $list('sort="popular"'), 'только свои склады');
    same(['А', 'В', 'Г', 'Д', 'С'], $list("ids=\"{$ids['А']},{$ids['Б']},{$ids['В']},{$ids['Г']},{$ids[array_keys($ids)[4]]},{$ids['С вариантами']}\""), 'перечень правило не обходит');
    $setting(['is_show_product_only_quantity' => 2]);
    same($short($names), $list('sort="popular"'), 'и склады поставщиков');
    $setting(['is_show_product_only_quantity' => 0, 'is_show_product_no_price' => 0]);
    same(['А', 'Б', 'В', 'Г', 'Д'], array_slice($list('sort="popular"'), 0, 5), 'без цены — настройка магазина');
    $setting(['is_show_product_no_price' => 1]);
    $db->createCommand()->delete('{{%shop_store_product}}', ['shop_store_id' => $supplier])->execute();
});
test('product.price', function () use ($run, $db, $ids, $setting, &$last) {
    view('pb-price', 'product', ['item' => '<div>{{ item.price }};{{ item.old_price }};{{ item.discount }};{% if item.price_from %}от{% endif %};{{ item.unit }};{{ item.availability_code }};{{ item.action }}</div>', 'wrapper' => '<div>{{ items }}</div>']);
    $plain = fn (string $attributes) => preg_replace('~[\s\x{a0}]+~u', '', $run($attributes, 'pb-price'));
    ok(preg_match('~^1000\D+;;;;шт;in_stock;\w+$~u', $got = $plain("ids=\"{$ids['А']}\"")) === 1, $got);
    ok(preg_match('~^от600\D+;;;от;~u', $got = $plain("ids=\"{$ids['С вариантами']}\"")) === 1, $got);
    // Цена сменилась запросом мимо моделей, как делают обмены: следующий показ уже новый.
    $db->createCommand()->update('{{%shop_product_price}}', ['price' => 1555], ['product_id' => $ids['А'], 'price' => 1000])->execute();
    $db->createCommand()->update('{{%shop_store_product}}', ['quantity' => 0], ['shop_product_id' => $ids['А']])->execute();
    ok(preg_match('~^1555\D+;;;;шт;(on_order|out_of_stock);~u', $got = $plain("ids=\"{$ids['А']}\"")) === 1 && !$last->cached, $got);
    $db->createCommand()->update('{{%shop_store_product}}', ['quantity' => 5], ['shop_product_id' => $ids['А']])->execute();
    $setting(['is_show_prices' => 0]);
    ok(preg_match('~^;;;;шт;in_stock;\w+$~u', $got = $plain("ids=\"{$ids['А']}\"")) === 1, "цена скрыта: $got");
    $setting(['is_show_prices' => 1]);
    ok(!str_contains(serialize((function () { return $this->_cache; })->call(Yii::$app->cache)), '1555'), 'цены в кеше нет');
});
test('product.visitor', function () use ($add, $site, $retail, $ids, $guest, $db) {
    // Цена покупателя с купоном, а сразу за ним — гостя.
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1]);
    $coupon = $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'PB'.$site, 'is_active' => 1, 'max_use' => 9]);
    $order = $add('shop_order', ['cms_site_id' => $site, 'currency_code' => 'RUB', 'created_at' => 1, 'status_at' => 1, 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => "pb$site"]);
    $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $coupon]);
    $who = $add('shop_user', ['cms_site_id' => $site, 'shop_order_id' => $order]);
    $show = function (?int $id) use ($guest, $ids): string {
        $guest($id ? ShopUser::findOne($id) : null);

        return preg_replace('~[^\d;%-]~u', '', strip_tags(Fixture::page()->prepare("<sx-block type=\"product\" view=\"pb-price\" ids=\"{$ids['В']}\">НЕТ</sx-block>")));
    };
    $plain = $show(null);
    ok(str_starts_with($plain, '3000;;;'), $plain);
    ok(str_starts_with($got = $show($who), '1500;3000;-50%'), $got);
    same($plain, $show(null), 'гость после покупателя с купоном');
    $guest();
});
test('product.preview', function () use ($add, $site, $ids, $guest, $db) {
    // Просмотр через API — глазами гостя, хотя у сотрудника с ключом своя скидка и корзина.
    require_once __DIR__.'/key.php';
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Сотрудникам', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $discount, 'auth_item_name' => 'root']);
    (new ReflectionProperty(skeeks\cms\shop\helpers\ProductPriceHelper::class, '_shopDiscounts'))->setValue(null, false);
    $anna = person('Анна');
    $guest();
    $buyers = fn () => (int) $db->createCommand('SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.$site)->queryScalar();
    $before = $buyers();
    $shown = call('cms_view_preview', ['code' => 'pb-price', 'with' => ['ids' => (string) $ids['В']]]);
    ok($shown['status'] === 'ok' && preg_match('~>3000\D+;;;~', $got = preg_replace('~[\s\x{a0}]+~u', '', $shown['html']['text'])) === 1, $got ?? json_encode($shown, JSON_UNESCAPED_UNICODE));
    same([$before, $anna->id], [$buyers(), Yii::$app->user->id], 'корзина не заведена, сотрудник прежний');
    Yii::$app->user->setIdentity(null);
    $db->createCommand()->delete('{{%shop_discount}}', ['id' => $discount])->execute();
    (new ReflectionProperty(skeeks\cms\shop\helpers\ProductPriceHelper::class, '_shopDiscounts'))->setValue(null, false);
    $guest();
});
test('product.links', function () use ($run, $ids, $db, $key) {
    view('pb-links', 'product', ['item' => '<div>{{ item.brand.name }};{{ item.brand.url }};{% if item.brand.image %}логотип{% endif %};{{ item.collection.name }};{{ item.collection.url }};{{ item.props.pbColor }}</div>', 'wrapper' => '<div>{{ items }}</div>']);
    $got = $run("ids=\"{$ids['А']}\"", 'pb-links');
    ok(preg_match("~^Марка &lt;b&gt;;/$key-m-b\\d+[^;]*;логотип;Первый набор;/$key-set1-[^;]+;красный$~", $got) === 1, $got);
    same(';;;;;&lt;script&gt;hit()&lt;/script&gt;', $run("ids=\"{$ids['Б']}\"", 'pb-links'));
    ok(str_starts_with($got = $run("ids=\"{$ids['В']}\"", 'pb-links'), ';;;Набор;'), "выключенный бренд: $got");
});
test('product.main', function () use ($run, $make, $ids, $db, $list, $add, $prop) {
    // Привязанный к главному: название, фото и свойства — главного, цена и адрес — свои.
    $id = $make('Своё', ['main_cce_id' => $ids['А'], 'image_id' => null, 'code' => 'svoe'], [], 4321);
    view('pb-main', 'product', ['item' => '<div>{{ item.name }};{{ item.price }};{{ item.url }};{% if item.image %}фото{% endif %};{{ item.props.pbColor }}</div>', 'wrapper' => '<div>{{ items }}</div>']);
    $got = preg_replace('~[\s\x{a0}]+~u', '', $run("ids=\"$id\"", 'pb-main'));
    ok(preg_match('~^А;4321\D+;[^;]*svoe[^;]*;фото;красный$~u', $got) === 1, $got);
    same(['Своё'], $list("ids=\"$id\" has=\"image\""));
    $db->createCommand()->update('{{%cms_content_element}}', ['main_cce_id' => $ids['Б']], ['id' => $id])->execute();
    same([], $list("ids=\"$id\" has=\"image\""), 'у главного фото нет');
    $db->createCommand()->update('{{%cms_content_element}}', ['main_cce_id' => $ids['НЕЛЬЗЯ вариант 0']], ['id' => $id])->execute();
    same(['Своё'], $list("ids=\"$id\" has=\"image\""), 'главный — вариант: фото его товара');
    $db->createCommand()->delete('{{%cms_content_element}}', ['id' => $id])->execute();
    $db->createCommand()->delete('{{%shop_product}}', ['id' => $id])->execute();
});
test('product.adult', function () use ($run, $ids, $guest) {
    view('pb-adult', 'product', ['item' => '<div>{{ item.name }};{% if item.price %}цена{% endif %};{{ item.image.src }};{% for i in item.images %}{{ i.src }}{% endfor %};{{ item.props.pbColor }}</div>', 'wrapper' => '<div>{{ items }}</div>']);
    Yii::$app->set('adult', new class extends skeeks\cms\components\Adult { public static bool $isAllowed = false; public function getIsAllowAdult() { return self::$isAllowed; } });
    same('Г;цена;;;', $run("ids=\"{$ids['Г']}\"", 'pb-adult'), 'до подтверждения возраста — без фото и свойств');
    ok(str_contains($run("ids=\"{$ids['А']}\"", 'pb-adult'), '/uploads/'), 'обычный товар прежний');
    (get_class(Yii::$app->adult))::$isAllowed = true;
    ok(preg_match('~^Г;цена;[^;]+;[^;]+;синий$~', $got = $run("ids=\"{$ids['Г']}\"", 'pb-adult')) === 1, "после подтверждения: $got");
});
test('product.escape', function () use ($run, $ids) {
    $id = $ids['Д "><script>hit()</script>{{ 1 }}[sx]w=form[/sx]'];
    view('pb-escape', 'product', ['item' => '<a title="{{ item.name }}" href="{{ item.url }}">{{ item.name }}</a>', 'wrapper' => '<div>{{ items }}</div>']);
    $html = $run("ids=\"$id\"", 'pb-escape');
    ok(!str_contains($html, '<script>') && substr_count($html, '&lt;script&gt;') === 2 && str_contains($html, '{{ 1 }}'), $html);
});
test('product.access', function () use ($list, $db, $content, $ids, $short) {
    // Вид содержимого с доступом по записям: закрытой гость не видит, в общий кеш блок и так не попадает.
    $row = $db->createCommand('SELECT is_access_check_element FROM {{%cms_content}} WHERE id='.$content)->queryScalar();
    $tx = $db->beginTransaction();
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => $content])->execute();
    $db->createCommand()->insert('{{%auth_item}}', ['name' => 'cms/cms-content-element__'.$ids['А'], 'type' => 2])->execute();
    Yii::$app->cache->flush();
    try { same(['Б', 'В', 'Г', 'Д', 'С'], $list('sort="popular"')); } finally { $tx->rollBack(); Yii::$app->cache->flush(); }
});
test('product.refusals', function () use ($key, $ids, $twin, $setOff, $list, $db, $site) {
    $check = fn (string $attributes) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkText("<sx-block type=\"product\" view=\"pb\" $attributes></sx-block>", 'text'));
    foreach (['' => [], "brand=\"$key-m\"" => [], 'section="chairs" collection="'.$key.'-set"' => [], 'section="current" exclude="current"' => [], 'section="nope"' => ['section.unknown'], 'brand="nope"' => ['brand.unknown'], "brand=\"$key-off\"" => ['brand.unknown'],
        "brand=\"$key-twin\"" => ['brand.ambiguous'], "brand=\"{$twin[1]}\"" => [], 'collection="nope"' => ['collection.unknown'], "collection=\"$setOff\"" => ['collection.unknown'], 'filter-nope="1"' => ['param.filter'], 'sort="price"' => ['param.value'], 'limit="61"' => ['limit.items'],
        'ids="4294967000"' => ['product.unknown'], "ids=\"{$ids['НЕЛЬЗЯ чужой']}\"" => ['product.unknown'], 'except="current"' => ['param.unknown'], 'only-stock="no"' => ['param.unknown'], 'skip="-1"' => ['param.value'], 'skip="1001"' => ['limit.items']] as $attributes => $codes) {
        same($codes, $check((string) $attributes), (string) $attributes);
    }
    $advice = Fixture::page()->blockAdvice(['wrapper' => "<div>{{ items }}<sx-block type=\"product\" view=\"pb\" ids=\"{$ids['А']},{$ids['НЕЛЬЗЯ выключен']},{$ids['НЕЛЬЗЯ вариант 0']}\"></sx-block></div>"]);
    same(['product.hidden'], array_values(array_unique(array_map(fn ($issue) => $issue->code, $advice))));
    ok(str_contains((string) $advice[0], "{$ids['НЕЛЬЗЯ выключен']}, {$ids['НЕЛЬЗЯ вариант 0']}") && !str_contains((string) $advice[0], (string) $ids['А'].','), (string) $advice[0]);
    // На странице неизвестный бренд — запасной текст, а не весь каталог.
    same(['ЗАПАСНОЙ'], $list('brand="nope"'));
    $was = Fixture::$site;
    Fixture::enter(Fixture::$other);
    $db->createCommand()->delete('{{%shop_site}}', ['id' => Fixture::$other->id])->execute();
    Fixture::enter(skeeks\cms\shop\models\CmsSite::findOne(Fixture::$other->id));
    try { same(['product.shop'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkText('<sx-block type="product" view="pb"></sx-block>', 'text'))); } finally { Fixture::enter($was); }
});
test('product.hints', function () {
    $issue = function (string $item): string { $issues = Fixture::page()->checkParts('product', ['item' => $item]); return $issues ? $issues[0]->code.' '.$issues[0] : 'нет'; };
    foreach (['{{ item.price | times: 0.9 }}' => ['filter.unknown', 'item.old_price'], '{{ item.old_price | minus: 100 }}' => ['filter.type', 'item.discount'], '{% if item.price > 1000 %}1{% endif %}' => ['condition.type', 'считать их в шаблоне не нужно'], '{{ item.sale_price }}' => ['field.unknown', 'item.price'], '{{ item.quantity }}' => ['field.unknown', 'item.availability'],
        '{{ item.purchase_price }}' => ['field.unknown', 'есть: id, name'], '{{ item.title }}' => ['field.unknown', 'item.name'], '{{ item.stores }}' => ['field.unknown', '']] as $item => [$code, $text]) {
        $got = $issue($item);
        ok(str_starts_with($got, $code) && ($text === '' || str_contains($got, $text)), "$item: $got");
    }
    // Подсказка — только у своего поля: у записей прежний текст.
    ok(!str_contains((string) Fixture::page()->checkParts('content', ['item' => '{{ item.title }}'])[0], 'Название —'), 'записи');
});
test('product.need', function () use ($ids, $guest) {
    // Чего шаблон не назвал, того источник не читает: ни цен, ни складов, ни отметок, ни фото.
    $sql = function (string $item) use ($ids, $guest): string {
        view('pb-need', 'product', ['item' => $item]);
        Fixture::page()->prepare('<sx-block type="product" view="pb-need" sort="popular"></sx-block>'); $guest();
        $page = Fixture::page();

        return implode("\n", array_filter(queries(fn () => $page->prepare('<sx-block type="product" view="pb-need" sort="popular"></sx-block>')), fn ($sql) => !str_contains($sql, '`shopProduct`.`product_type`')));
    };
    $name = $sql('{{ item.name }}');
    foreach (['shop_product_price', 'shop_store_product', 'shop_favorite', 'cms_compare', 'cms_storage_file', 'shop_brand', 'shop_product2collection', 'cms_content_element_property'] as $table) { ok(!str_contains($name, $table), "название: $table"); }
    $price = $sql('{{ item.price }}');
    ok(str_contains($price, 'shop_product_price') && !str_contains($price, 'shop_favorite') && !str_contains($price, 'cms_compare') && !str_contains($price, 'cms_storage_file'), 'цена');
    ok(str_contains($sql('{{ item.brand.name }}'), 'shop_brand'), 'бренд');
});
test('skip.lists', function () use ($run, $list, $names, $short, &$last) {
    view('sk', 'content', ['item' => '{{ item.name }}|', 'wrapper' => '<div>{{ total }}/{{ count }}:{{ items }}</div>', 'empty' => 'пусто']);
    view('sk-section', 'section', ['item' => '{{ item.name }}|', 'wrapper' => '<div>{{ total }}/{{ count }}:{{ items }}</div>', 'empty' => 'пусто']);
    view('sk-product', 'product', ['item' => '{{ item.name | truncate: 2, "" }}|', 'wrapper' => '<div>{{ total }}/{{ count }}:{{ items }}</div>', 'empty' => 'пусто']);
    view('sk-bare', 'product', ['item' => '', 'wrapper' => '<div>{{ total }}/{{ count }}</div>']);
    $see = fn (string $html) => preg_replace('~</?div>|\s~', '', show($html));
    $all = $see(block(news('view="sk"')));
    same('3/3:Третья|Вторая|Первая|', $all);
    same($all, $see(block(news('view="sk" skip="0"'))));
    foreach (['skip="1"' => '3/2:Вторая|Первая|', 'skip="1" limit="1"' => '3/1:Вторая|', 'skip="2" limit="5"' => '3/1:Первая|', 'skip="1" sort="name"' => '3/2:Первая|Третья|', 'skip="1" filter-city="Химки"' => '2/1:Первая|', 'skip="3"' => '3/0:пусто', 'skip="9"' => '3/0:пусто',
        'skip="1" min-items="2"' => '3/2:Вторая|Первая|', 'skip="2" min-items="2"' => '3/0:пусто', 'skip="1" ids="'.Fixture::$ids['first'].','.Fixture::$ids['third'].'"' => '2/1:Третья|'] as $more => $expected) {
        same($expected, $see(block(news("view=\"sk\" $more"))), $more);
    }
    // «Первая крупно, остальные сеткой»: вместе — весь список, без повтора.
    same('Третья|Вторая|Первая|', preg_replace('~\d/\d:~', '', $see(block(news('view="sk" limit="1"'))).$see(block(news('view="sk" skip="1"')))));
    $sections = $see(block('type="section" view="sk-section" parent="uslugi"'));
    same('2/2:Ссылка|Дизайн|', $sections);
    same('2/1:Дизайн|', $see(block('type="section" view="sk-section" parent="uslugi" skip="1"')));
    $products = $short($names);
    foreach ([0, 1, 4, 6, 50] as $skip) { same(array_slice($products, $skip, 2), $list("sort=\"popular\" skip=\"$skip\" limit=\"2\""), "товары, skip $skip"); }
    same('6/2', preg_replace('~\s~', '', $run('skip="4" limit="5"', 'sk-bare')), 'одно число');
    same('6/0', preg_replace('~\s~', '', $run('skip="6" min-items="1"', 'sk-bare')) ?: '6/0');
    ok(!in_array('skip', array_keys(skeeks\siteblocks\source\Param::int('', 1, 1)->values), true) && (new skeeks\siteblocks\source\ContentSource)->params()['skip']->default === null, 'без skip в ключе кеша его нет');
});
test('product.examples', function () use (&$last, $ids) {
    foreach (Examples::of('product') as $code => $_) {
        $example = Examples::get('product', $code);
        ok(!isset($example['parts']['js']) && !isset($example['fragments']['product-card']['parts']['js']), "$code: права на скрипты не нужно");
        $card = $example['fragments']['product-card'];
        same([], Fixture::page()->checkFragment('product-card', $card['parts'], $card['params']));
        $store = Fixture::page()->views();
        $fragment = $store->find('product-card') ?? $store->create('product-card', 'Карточка', '', 'fragment');
        $store->publish($fragment, $store->addVersion($fragment, $card['parts'], '', $card['params']));
        same([], array_map('strval', Fixture::page()->checkParts('product', $example['parts'])), $code);
        view($code, 'product', $example['parts']);
        $page = Fixture::page();
        $html = $page->prepare("<sx-block type=\"product\" view=\"$code\" sort=\"popular\">НЕТ</sx-block>");
        same([6, 'ok', []], [substr_count($html, 'class="product-card"'), $page->results()[0]->status, $page->results()[0]->notices], $code);
    }
    $about = Fixture::page()->describe('product');
    ok(str_contains($about['fields']['item.price'], 'например: ') && isset($about['fields']['item.labels[].code'], $about['fields']['item.props.pbColor'], $about['params']['skip'], $about['params']['brand']), json_encode($about['fields'], JSON_UNESCAPED_UNICODE));
});
Yii::$app->cms->cmsSite = $wasSite;
