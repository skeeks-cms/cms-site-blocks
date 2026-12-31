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
    (function () use ($who) { $this->_shopUser = $who; $this->_stores = $this->_supplierStores = $this->_shopTypePrices = $this->_baseTypePrice = null; $this->_cms_content_sticker_property = false; })->call($shop);
    (function () { self::$_shopDiscounts = false; })->bindTo(null, skeeks\cms\shop\helpers\ProductPriceHelper::class)();
    (function () { self::$models = []; })->bindTo(null, skeeks\cms\money\models\MoneyCurrency::class)();
    unset(Yii::$app->skeeks->site->shopSite);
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
    Yii::$app->cache->flush(); // состав списка живёт до пяти минут; кеш проверяет product.kept
    $page = Fixture::page($config);
    $html = trim(preg_replace(['~ data-sx-(block|list|item)(="[^"]*")?~', '~</?(div|span)[^>]*>~', '~\s+~'], ['', '', ' '], $page->prepare("<sx-block type=\"product\" view=\"$view\" $attributes>ЗАПАСНОЙ</sx-block>")));
    $results = $page->results();
    $last = end($results);

    return $html;
};
/** Чьи карточки показаны, по порядку: первое слово названия. */
$list = function (string $attributes = '') use ($run, &$ids): array {
    return array_values(array_map(fn ($id) => ctype_digit($id) ? explode(' ', (string) array_search((int) $id, $ids, true))[0] : $id, array_filter(array_map('trim', explode('|', preg_replace('~<i class="far.+?18\+~su', '', $run($attributes, 'pb-list')))), fn ($id) => $id !== '')));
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
    $closed = $run("ids=\"{$ids['Г']}\"", 'pb-adult');
    ok(str_ends_with($closed, 'Г;цена;;;') && !str_contains($closed, '/uploads/') && str_contains($closed, 'Товар для взрослых'), "до подтверждения возраста — без фото и свойств, со штатным закрытием: $closed");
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
        Fixture::page()->prepare('<sx-block type="product" view="pb-need" sort="popular"></sx-block>'); $guest(); Yii::$app->cache->flush();
        $page = Fixture::page();

        return implode("\n", array_filter(queries(fn () => $page->prepare('<sx-block type="product" view="pb-need" sort="popular"></sx-block>')), fn ($sql) => !str_contains($sql, '`shopProduct`.`product_type`') && !preg_match('~^SELECT (product_id|shop_product_id), ~', $sql))); // кроме отбора магазина и подписи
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
/** Блок как есть, со служебными признаками; страница начинает с чистых ресурсов. */
$raw = function (string $attributes, string $view, ?ShopUser $who = null, array $config = []) use ($guest, &$last, &$site): string {
    $guest($who);
    $page = Fixture::page($config);
    $html = $page->prepare("<sx-block type=\"product\" view=\"$view\" $attributes>ЗАПАСНОЙ</sx-block>");
    $results = $page->results();
    $last = end($results);

    return $html;
};
/** Покупатель с отметками: избранное и сравнение — номера товаров. */
$buyer = function (array $favorite = [], array $compare = [], array $row = []) use ($add, $site): ShopUser {
    $order = $add('shop_order', ['cms_site_id' => $site, 'currency_code' => 'RUB', 'created_at' => 1, 'status_at' => 1, 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => uniqid('pb')]);
    $id = $add('shop_user', $row + ['cms_site_id' => $site, 'shop_order_id' => $order]);
    foreach ($favorite as $product) { $add('shop_favorite_product', ['shop_user_id' => $id, 'shop_product_id' => $product]); }
    foreach ($compare as $product) { $add('cms_compare_element', ['shop_user_id' => $id, 'cms_content_element_id' => $product]); }

    return ShopUser::findOne($id);
};
view('pb-buttons', 'product', ['item' => '<div>{% cart_button item, class: "buy big", label: "Купить" %}{% favorite_button item %}{% compare_button item, label: "Сравнить", label_on: "В сравнении" %}</div>', 'wrapper' => '<div>{{ items }}</div>']);
$on = fn (string $html, string $kind) => preg_match_all('~class="sx-'.$kind.'-button is-active"[^>]*data-id="(\\d+)"~', $html, $m) ? array_map('intval', $m[1]) : [];

test('buttons.html', function () use ($raw, $ids, $setting, &$last) {
    $html = $raw("ids=\"{$ids['А']}\"", 'pb-buttons');
    $id = $ids['А'];
    same('ok', $last->status, $last->message);
    ok(preg_match("~<a class=\"sx-cart-button buy big\" href=\"/[^\"]+$id\" aria-label=\"Купить: А\" data-sx-element=\"cart\" data-id=\"$id\">Купить</a>~", $html) === 1, $html);
    ok(preg_match("~<button class=\"sx-favorite-button\" type=\"button\" aria-pressed=\"false\" aria-label=\"В избранное: А\" data-sx-element=\"favorite\" data-id=\"$id\"><svg [^>]+>.+?</svg></button>~", $html) === 1, $html);
    ok(str_contains($html, "aria-label=\"Сравнить: А\" data-label=\"Сравнить\" data-label-on=\"В сравнении\" data-sx-element=\"compare\" data-id=\"$id\"") && str_contains($html, '<span class="sx-button-label">Сравнить</span>'), $html);
    ok(strpos($html, 'sx-cart-button') < strpos($html, 'sx-favorite-button') && strpos($html, 'sx-favorite-button') < strpos($html, 'sx-compare-button'), 'каждая на своём месте');
    // Товар с вариантами: ссылка на страницу, корзины и своей подписи «Купить» нет.
    $html = $raw("ids=\"{$ids['С вариантами']}\"", 'pb-buttons');
    ok(str_contains($html, '<a class="sx-cart-button sx-cart-button--more buy big"') && str_contains($html, '>Подробнее</a>') && !str_contains($html, 'data-sx-element="cart"'), $html);
    $setting(['is_show_cart' => 0]);
    ok(!str_contains($raw("ids=\"$id\"", 'pb-buttons'), 'data-sx-element="cart"'), 'корзина в магазине выключена');
    $setting(['is_show_cart' => 1]);
});
test('buttons.escape', function () use ($raw, $ids) {
    view('pb-hostile', 'product', ['item' => '<div>{% cart_button item, label: item.name %}{% favorite_button item, label: item.props.pbColor, label_on: item.name %}</div>']);
    foreach (['Д "><script>hit()</script>{{ 1 }}[sx]w=form[/sx]', 'Б'] as $name) {
        $html = $raw("ids=\"{$ids[$name]}\"", 'pb-hostile');
        ok(!str_contains($html, '<script') && !str_contains($html, '[sx]') && substr_count($html, 'data-sx-element') === ($name === 'Б' && !str_contains($html, '"cart"') ? 1 : 2), $html);
    }
    // Настоящую кнопку в шаблоне и тексте страницы не написать: признак снимает платформа, номер берётся из показанной записи.
    view('pb-forged', 'product', ['item' => '<div><button type="button" data-sx-element="favorite" data-id="{{ item.id }}" data-own>x</button></div>']);
    ok(!str_contains($html = $raw("ids=\"{$ids['А']}\"", 'pb-forged'), 'data-sx-element') && str_contains($html, 'data-own'), $html);
    same('<a  data-id="5">x</a>', str_replace('<a data-id', '<a  data-id', Fixture::page()->prepare('<a data-sx-element="cart" data-id="5">x</a>')));
});
test('buttons.marks', function () use ($raw, $on, $buyer, $ids, $guest, $db, $site) {
    $one = $buyer([$ids['А'], $ids['В']], [$ids['Б']]);
    $two = $buyer([$ids['Б']], []);
    $count = fn () => (int) $db->createCommand('SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.(int) Fixture::$site->id)->queryScalar();
    $before = $count();
    foreach ([[null, [], []], [$one, [$ids['А'], $ids['В']], [$ids['Б']]], [null, [], []], [$two, [$ids['Б']], []], [$one, [$ids['А'], $ids['В']], [$ids['Б']]], [null, [], []]] as $i => [$who, $favorite, $compare]) {
        $html = $raw('sort="popular"', 'pb-buttons', $who ? ShopUser::findOne($who->id) : null);
        same([$favorite, $compare], [$on($html, 'favorite'), $on($html, 'compare')], "посетитель $i");
        same(substr_count($html, 'is-active'), substr_count($html, 'aria-pressed="true"'));
        same(count($compare), substr_count($html, '>В сравнении</span>'), 'подпись включённой');
    }
    same($before, $count(), 'покупатели не заведены');
});
test('buttons.kept', function () use ($guest, $on, $buyer, $ids) {
    // Часть 3 положит блок в кеш. Здесь его хранит испытательный источник: собранное у всех одно и то же до байта, а отметки каждого — свои.
    eval('final class KeptProducts implements skeeks\\siteblocks\\source\\SourceInterface, skeeks\\siteblocks\\source\\ElementSource {
        private $real; public function __construct() { $this->real = new skeeks\\cms\\shop\\blocks\\ProductSource; }
        public function title(): string { return "x"; } public function params(): array { return $this->real->params(); }
        public function type(?array $p, skeeks\\siteblocks\\source\\SourceContext $c): skeeks\\siteblocks\\template\\Type { return $this->real->type($p, $c); }
        public function load(array $p, skeeks\\siteblocks\\source\\SourceContext $c): skeeks\\siteblocks\\source\\ItemList { return $this->real->load($p, $c); }
        public function cache(array $p, skeeks\\siteblocks\\source\\SourceContext $c): ?skeeks\\siteblocks\\source\\CacheRule { return new skeeks\\siteblocks\\source\\CacheRule(["kept"]); }
        public function placeScopes(array $p, skeeks\\siteblocks\\source\\SourceContext $c): array { return []; }
        public static function elements(): array { return skeeks\\cms\\shop\\blocks\\ProductSource::elements(); }
        public function fill(array $x, skeeks\\siteblocks\\source\\SourceContext $c, ?string $v): array { return $this->real->fill($x, $c, $v); } }');
    $one = $buyer([$ids['А']], [$ids['В']]);
    $two = $buyer([$ids['Б']], [$ids['А']]);
    $tag = '<sx-block type="product" view="pb-buttons" sort="popular">НЕТ</sx-block>';
    $show = function (?ShopUser $who) use ($guest, $tag, &$result): string {
        $guest($who ? ShopUser::findOne($who->id) : null);
        $page = Fixture::page(['sources' => ['product' => 'KeptProducts']]);
        $html = $page->prepare($tag);
        $result = $page->results()[0];

        return $html;
    };
    $entry = function (): array { // собранный блок в кеше, до подстановки; случайного числа запроса в нём быть не должно
        $found = [];
        $walk = function ($value) use (&$walk, &$found): void {
            $value = is_string($value) && str_contains($value, 'questions') ? unserialize($value) : $value;
            if (is_array($value) && isset($value['parts'], $value['questions'])) { $found[] = serialize($value['parts']); } elseif (is_array($value)) { array_map($walk, $value); }
        };
        $walk((function () { return $this->_cache; })->call(Yii::$app->cache));

        return $found;
    };
    $kept = [];
    foreach ([null, $one, $two] as $who) {
        Yii::$app->cache->flush();
        $show($who);
        same([false, 1], [$result->cached, count($entry())]);
        $kept[] = $entry()[0];
    }
    same(1, count(array_unique($kept)), 'готовый блок зависит от посетителя');
    ok(!str_contains($kept[0], 'aria-pressed') && !str_contains($kept[0], 'is-active') && str_contains($kept[0], 'ElementPlace'), 'в хранимом — места, а не кнопки');
    foreach ([[$one, [$ids['А']], [$ids['В']]], [null, [], []], [$two, [$ids['Б']], [$ids['А']]]] as [$who, $favorite, $compare]) {
        $html = $show($who);
        same([true, $favorite, $compare], [$result->cached, $on($html, 'favorite'), $on($html, 'compare')], 'из кеша — свои отметки');
        ok(isset(Yii::$app->view->assetBundles[skeeks\cms\shop\assets\ProductButtonsAsset::class]), 'скрипт и из кеша');
        Yii::$app->view->assetBundles = [];
    }
});
test('product.kept', function () use ($guest, $buyer, $add, $db, $ids, $site, $content, $retail, $store, $catalog, $chairs, $setting, $brand) {
    view('pk', 'product', ['item' => '{{ item.name | truncate: 6, "" }}={{ item.price }};{{ item.old_price }};{{ item.availability_code }};{{ item.action }}|', 'wrapper' => '<div>{{ items }}</div>', 'empty' => 'пусто']);
    $show = function (?ShopUser $who = null, string $more = 'sort="popular"', string $view = 'pk') use ($guest, &$result): string {
        $guest($who ? ShopUser::findOne($who->id) : null);
        $page = Fixture::page();
        $html = preg_replace(['~<div class="sx-adult-cover.+?</div></div></div>~s', '~</?(div|span)[^>]*>|[\s\x{a0}]+~u'], '', $page->prepare("<sx-block type=\"product\" view=\"$view\" $more>НЕТ</sx-block>"));
        $result = $page->results()[0];

        return $html;
    };
    $sql = fn (string $text) => $db->createCommand($text)->execute();
    $live = "ids=\"{$ids['А']},{$ids['Б']},{$ids['С вариантами']}\""; // без товара 18+
    Yii::$app->cache->flush();
    $before = $db->createCommand('SELECT (SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.(int) Fixture::$site->id.') + (SELECT COUNT(*) FROM {{%shop_order}} WHERE cms_site_id='.(int) Fixture::$site->id.')')->queryScalar();
    $first = $show(null, $live);
    same([false, ''], [$result->cached, $result->live]);
    same([$first, true], [$show(null, $live), $result->cached], 'гость — из кеша, до байта');
    // Прямые запросы мимо моделей: первый же показ новый, следующий — снова из кеша.
    foreach ([
        'цена' => ["UPDATE {{%shop_product_price}} SET price=1777 WHERE product_id={$ids['А']} AND type_price_id=$retail", '1777'],
        'цена варианта' => ["UPDATE {{%shop_product_price}} SET price=555 WHERE product_id={$ids['НЕЛЬЗЯ вариант 1']}", 'от555'],
        'остаток' => ["UPDATE {{%shop_store_product}} SET quantity=0 WHERE shop_product_id={$ids['А']}", 'on_order'],
        'название' => ["UPDATE {{%cms_content_element}} SET name='Новое' WHERE id={$ids['А']}", 'Новое='],
        'настройка' => ["UPDATE {{%shop_site}} SET is_show_prices=0 WHERE id=$site", 'Новое=;;'],
    ] as $what => [$change, $text]) {
        $sql($change);
        ok(str_contains($got = $show(null, $live), $text) && !$result->cached, "$what: $got");
        same([$got, true], [$show(null, $live), $result->cached], $what);
    }
    $sql("UPDATE {{%shop_site}} SET is_show_prices=1 WHERE id=$site");
    $sql("UPDATE {{%cms_content_element}} SET name='А' WHERE id={$ids['А']}");
    // Товар выключили, перенесли в другой раздел, «только в наличии» — в списке его уже нет.
    $where = 'section="chairs"';
    ok(str_contains($got = $show(null, $where), 'А='), $got);
    $show(null, $where);
    $sql("UPDATE {{%cms_content_element}} SET tree_id={$catalog->id} WHERE id={$ids['А']}");
    same(['пусто', false], [$show(null, $where), $result->cached], 'перенесён');
    $sql("UPDATE {{%shop_site}} SET is_show_cart=0 WHERE id=$site");
    same(['пусто', 'empty', ''], [$show(null, $where), $result->status, $result->live], 'пустой список ищется заново');
    $sql("UPDATE {{%shop_site}} SET is_show_cart=1 WHERE id=$site");
    $sql("UPDATE {{%cms_content_element}} SET tree_id={$chairs->id} WHERE id={$ids['А']}");
    $sql("UPDATE {{%cms_content_element}} SET active='N' WHERE id={$ids['Б']}");
    ok(!str_contains($show(null, $live), 'Б=') && !$result->cached, 'выключен');
    $sql("UPDATE {{%cms_content_element}} SET active='Y' WHERE id={$ids['Б']}");
    $sql("UPDATE {{%shop_site}} SET is_show_product_only_quantity=1 WHERE id=$site");
    ok(!str_contains($got = $show(null, $live), 'Б=') && !str_contains($got, 'А='), "только в наличии: $got");
    // И в списке, который ищется по каталогу: настройка сменила состав — он новый сразу, а не через пять минут.
    $wide = "sort=\"popular\" exclude=\"{$ids['Г']}\"";
    $sql("UPDATE {{%shop_site}} SET is_show_product_only_quantity=0 WHERE id=$site");
    ok(str_contains($got = $show(null, $wide), 'Б='), $got);
    $sql("UPDATE {{%shop_site}} SET is_show_product_only_quantity=1 WHERE id=$site");
    ok(!str_contains($got = $show(null, $wide), 'Б=') && !str_contains($show(null, $wide), 'Б=') && $result->cached, $got);
    $sql("DELETE FROM {{%shop_store_product}} WHERE shop_product_id={$ids['Б']}");
    $sql("INSERT INTO {{%shop_store_product}} (shop_store_id, shop_product_id, quantity, name, external_id) VALUES ($store, {$ids['Б']}, 0, 'Б', '{$ids['Б']}')");
    $sql("UPDATE {{%shop_site}} SET is_show_product_only_quantity=0 WHERE id=$site");
    ok(str_contains($got = $show(null, $wide), 'Б='), "настройка и поиск по каталогу: $got");
    ok(str_contains($got = $show(null, $live), 'Б=') && str_contains($got, 'А='), "настройку вернули — вернулись и товары: $got");
    $sql("UPDATE {{%shop_store_product}} SET quantity=5 WHERE shop_product_id={$ids['А']}");
    same($before, $db->createCommand('SELECT (SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.(int) Fixture::$site->id.') + (SELECT COUNT(*) FROM {{%shop_order}} WHERE cms_site_id='.(int) Fixture::$site->id.')')->queryScalar(), 'показ покупателя и заказ не создаёт');

    // Скидка по роли: у каждого своё, и оба — из кеша.
    require_once __DIR__.'/key.php';
    $anna = person('Анна');
    Yii::$app->user->setIdentity(null);
    $sale = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Своим', 'is_active' => 1, 'value' => 10, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 1, 'is_last' => 0, 'max_discount' => 0]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $sale, 'auth_item_name' => 'guest']);
    ok(str_contains($got = $show(null, $live), '₽;1777₽') && !$result->cached, "скидка появилась: $got");
    $order = $add('shop_order', ['cms_site_id' => $site, 'status_at' => time(), 'currency_code' => 'RUB', 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => Yii::$app->security->generateRandomString()]);
    $one = $buyer([], [], ['shop_order_id' => $order]);
    same([$got, true], [$show($one, $live), $result->cached], 'гость с пустой корзиной видит то же');
    $draft = fn () => ['currency_code' => 'RUB', 'status_at' => time(), 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => Yii::$app->security->generateRandomString()];
    // Своя цена по роли: два посетителя по очереди, у каждого своё и оба из кеша.
    $whole = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Оптовая']);
    $add('shop_type_price2auth_item', ['shop_type_price_id' => $whole, 'auth_item_name' => 'root']);
    $add('shop_product_price', ['product_id' => $ids['А'], 'type_price_id' => $whole, 'price' => 400, 'currency_code' => 'RUB']);
    $hers = $buyer([], [], ['cms_user_id' => $anna->id, 'shop_order_id' => $add('shop_order', ['cms_site_id' => $site, 'cms_user_id' => $anna->id] + $draft())]);
    $turn = function (bool $isHer) use ($show, $anna, $hers, $live): string { Yii::$app->user->setIdentity($isHer ? $anna : null); try { return $show($isHer ? $hers : null, $live); } finally { Yii::$app->user->setIdentity(null); } };
    [$whole, $retailed] = [$turn(true), $turn(false)];
    ok(str_contains($whole, 'А=400₽') && !str_contains($retailed, '400'), "$whole | $retailed");
    foreach ([true, false, false, true] as $isHer) { same([$isHer ? $whole : $retailed, true], [$turn($isHer), $result->cached], 'по очереди'); }
    $got = $retailed;
    // Купон — личное: блок посчитан, не сохранён, а чужой не взят.
    $coupon = $add('shop_discount_coupon', ['shop_discount_id' => $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'is_active' => 1, 'value' => 50, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 2, 'is_last' => 0, 'max_discount' => 0]), 'coupon' => Fixture::$key, 'is_active' => 1]);
    $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $coupon]);
    foreach ([1, 2] as $_) {
        $mine = $show($one, $live);
        same([false, 'у посетителя введён купон', false], [$result->cached, $result->live, $mine === $got]);
        same([$got, true], [$show(null, $live), $result->cached], 'а у гостя прежнее');
    }
    $db->createCommand()->delete('{{%shop_order2discount_coupon}}', ['order_id' => $order])->execute();
    same([$got, true], [$show($one, $live), $result->cached], 'купон убран');
    // Условие, которое подпись не покрывает, — без хранения; по полю записи и товара — с хранением.
    foreach (['element.show_counter' => false, 'element.cmsTree' => false, 'element.tree_id' => true, 'shop.brand_id' => true, 'element.treeIds' => true] as $field => $isKept) {
        $db->createCommand()->update('{{%shop_discount}}', ['conditions' => json_encode(['type' => 'group', 'condition' => 'equal', 'rules_type' => 'and', 'rules' => [['type' => 'rule', 'condition' => 'equal', 'field' => $field, 'value' => ['1']]]])], ['id' => $sale])->execute();
        $field === 'element.cmsTree' || $show(null, $live);
        $field === 'element.cmsTree' ? $show(null, "ids=\"{$ids['А']}\"") : $show(null, $live);
        same([$isKept, $isKept ? '' : 'условие скидки смотрит на то, чего нет в подписи'], [$result->cached, $result->live], $field);
    }
    $db->createCommand()->delete('{{%shop_discount}}', ['cms_site_id' => $site])->execute();

    // 18+: пока такой товар в списке, блок не хранится; признак сняли — хранится.
    $adult = "ids=\"{$ids['А']},{$ids['Г']}\"";
    $show(null, $adult); $show(null, $adult);
    same([false, 'в списке товар 18+'], [$result->cached, $result->live]);
    $sql("UPDATE {{%cms_content_element}} SET is_adult=0 WHERE id={$ids['Г']}");
    $show(null, $adult); $show(null, $adult);
    same(true, $result->cached);
    $sql("UPDATE {{%cms_content_element}} SET is_adult=1 WHERE id={$ids['Г']}");
    $show(null, $adult);
    same(false, $result->cached, 'стал 18+');

    // Блок с товаром 18+ не мешает соседнему ни храниться, ни прийти из кеша.
    $show(null, $live);
    $guest();
    $page = Fixture::page();
    $page->prepare("<sx-block type=\"product\" view=\"pk\" $adult>НЕТ</sx-block><sx-block type=\"product\" view=\"pk\" $live>НЕТ</sx-block>");
    same(['в списке товар 18+', ''], array_map(fn ($one) => $one->live, $page->results()));
    same(true, $page->results()[1]->cached);

    // Расчёт в проекте свой: доказать набор цен нельзя.
    Yii::$container->set(skeeks\cms\shop\helpers\ProductPriceHelper::class, skeeks\cms\shop\helpers\ProductPriceHelper::class);
    $show(null, $live);
    same([false, 'расчёт цены в проекте свой'], [$result->cached, $result->live]);
    Yii::$container->clear(skeeks\cms\shop\helpers\ProductPriceHelper::class);
    $own = fn () => null;
    foreach ([skeeks\cms\shop\models\ShopProductPrice::class, yii\db\BaseActiveRecord::class] as $class) {
        yii\base\Event::on($class, 'afterFind', $own);
        $show(null, $live);
        same('расчёт цены в проекте свой', $result->live, $class);
        yii\base\Event::off($class, 'afterFind', $own);
    }
    $shop = Yii::$app->shop;
    Yii::$app->set('shop', new class extends skeeks\cms\shop\components\ShopComponent {});
    $page = Fixture::page(); $page->prepare("<sx-block type=\"product\" view=\"pk\" $live>НЕТ</sx-block>");
    Yii::$app->set('shop', $shop);
    same(['ok', 'расчёт цены в проекте свой'], [$page->results()[0]->status, $page->results()[0]->live]);
    // Доступ к записям выдаётся отдельно: что видно, зависит от человека. Вид «Товары» один на всю базу: правка не завершается, иначе соседнее испытание,
    // сбросившее в этот миг свой кеш, тоже перестало бы хранить карточки.
    $tx = $db->beginTransaction();
    $sql("UPDATE {{%cms_content}} SET is_access_check_element=1 WHERE id=$content");
    Yii::$app->cache->flush();
    $show(null, $live);
    $said = $result->live;
    $tx->rollBack();
    Yii::$app->cache->flush();
    same('доступ к записям выдаётся отдельно', $said);

    // Метки и бренд, изменённые мимо моделей; валюта магазина.
    view('pk-brand', 'product', ['item' => '{{ item.brand.name }}|', 'wrapper' => '<div>{{ items }}</div>']);
    $show(null, $live, 'pk-brand'); $show(null, $live, 'pk-brand');
    same(true, $result->cached);
    $sql("UPDATE {{%shop_brand}} SET name='Переименован' WHERE id=$brand");
    ok(str_contains($got = $show(null, $live, 'pk-brand'), 'Переименован'), $got);
    $sql("UPDATE {{%shop_brand}} SET name='Марка <b>' WHERE id=$brand");
    $show(null, $live); $show(null, $live);
    $was = Yii::$app->formatter->currencyCode;
    Yii::$app->formatter->currencyCode = 'USD';
    $got = $show(null, $live);
    $isKept = $result->cached;
    Yii::$app->formatter->currencyCode = $was;
    ok(!$isKept && str_contains($got, '$'), "другая валюта сайта: $got");
    // Подпись читает базу при каждом показе и в пределах одной страницы: изменение посреди сборки прежней не останется.
    $guest();
    $source = Fixture::page()->source('product');
    $context = new skeeks\siteblocks\source\SourceContext(Fixture::$site, new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 60));
    $signature = fn () => $source->signature([$ids['А']], [], $context);
    $old = $signature();
    same($old, $signature());
    $sql("UPDATE {{%shop_product_price}} SET price=1888 WHERE product_id={$ids['А']}");
    ok($old !== null && $old !== $signature(), 'подпись из памяти');
    $sql("UPDATE {{%shop_product_price}} SET price=1555 WHERE product_id={$ids['А']} AND type_price_id=$retail");
    foreach ([$one] as $user) { $db->createCommand()->delete('{{%shop_user}}', ['id' => $user->id])->execute(); }
    $db->createCommand()->delete('{{%shop_order}}', ['id' => $order])->execute();
});
final class SnapshotCommand extends yii\db\Command { public static ?Closure $hook = null; protected function queryInternal($method, $mode = null) { $result = parent::queryInternal($method, $mode); self::$hook && (self::$hook)($this->getRawSql()); return $result; } }
test('product.snapshot', function () use ($guest, $db, $ids, $retail) {
    // Обмен обнулил и вернул, пока блок собирался: подпись потом совпадёт, а карточка обязана быть верной. Правки — другим соединением, как в жизни.
    $was = $db->commandMap;
    $db->commandMap['mysql'] = SnapshotCommand::class;
    $other = new PDO($db->dsn, $db->username, $db->password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $tag = "<sx-block type=\"product\" view=\"pk\" ids=\"{$ids['А']}\">НЕТ</sx-block>";
    $show = function () use ($guest, $tag, &$result): string { $guest(); $page = Fixture::page(); $html = preg_replace('~</?(div|span)[^>]*>|[\s\x{a0}]+~u', '', $page->prepare($tag)); $result = $page->results()[0]; return $html; };
    foreach ([["shop_store_product", 'quantity', 'shop_product_id', 0, 'shop_product_id, shop_store_id'], ['shop_product_price', 'price', 'product_id', 77, 'product_id, type_price_id']] as [$table, $field, $by, $value, $signature]) {
        Yii::$app->cache->flush();
        $right = $show();
        Yii::$app->cache->flush();
        $old = $other->query("SELECT id, $field FROM $table WHERE $by={$ids['А']}")->fetchAll(PDO::FETCH_KEY_PAIR);
        $back = function () use ($other, $table, $field, $old) { foreach ($old as $id => $x) { $other->exec("UPDATE $table SET $field=$x WHERE id=$id"); } };
        $stage = 0;
        SnapshotCommand::$hook = function (string $sql) use (&$stage, $other, $table, $field, $by, $value, $signature, $ids, $back) {
            if ($stage === 0 && str_starts_with($sql, "SELECT $signature")) { $stage = 1; $other->exec("UPDATE $table SET $field=$value WHERE $by={$ids['А']}"); }
            elseif ($stage === 1 && preg_match("~^SELECT .*\\* .*FROM .$table.~", $sql)) { $stage = 2; $back(); }
        };
        try { $during = $show(); } finally { SnapshotCommand::$hook = null; $back(); }
        same([2, $right, ''], [$stage, $during, $result->live], $table);
        same([$right, true], [$show(), $result->cached], "$table: следующий показ");
    }
    $db->commandMap = $was;
    // Описания полей, прочитанные раньше другим блоком, на снимке перечитываются.
    ShopCmsContentElement::$_relatedProperties = ['прежнее' => []];
    $guest();
    Yii::$app->cache->flush();
    $show();
    ok(!isset(ShopCmsContentElement::$_relatedProperties['прежнее']), 'описания полей из памяти');
});
test('buttons.queries', function () use ($guest, $buyer, $ids, $db) {
    view('pb-plain', 'product', ['item' => '<div>{{ item.price }}{{ item.name }}{{ item.url }}{{ item.action }}</div>']);
    view('pb-three', 'product', ['item' => '<div>{{ item.price }}{% cart_button item %}{% favorite_button item %}{% compare_button item %}</div>']);
    $who = $buyer([$ids['А']], [$ids['Б']]);
    $count = function (string $view, int $blocks, ?ShopUser $user) use ($guest): array {
        $sql = [];
        foreach ([1, 2] as $_) { // со второго раза: описания таблиц и шаблоны уже прочитаны
            $guest($user ? ShopUser::findOne($user->id) : null);
            $page = Fixture::page();
            $sql = queries(fn () => $page->prepare(str_repeat("<sx-block type=\"product\" view=\"$view\" sort=\"popular\"></sx-block>", $blocks)));
        }

        return [count($sql), count(array_filter($sql, fn ($q) => str_contains($q, 'shop_favorite_product') || str_contains($q, 'cms_compare_element')))];
    };
    foreach ([1, 5] as $blocks) {
        same($count('pb-plain', $blocks, null), $count('pb-three', $blocks, null), "гость без отметок, блоков $blocks: ни одного лишнего запроса");
        [$all, $marks] = $count('pb-three', $blocks, $who);
        same([$count('pb-plain', $blocks, $who)[0] + 2, 2], [$all, $marks], "с отметками, блоков $blocks: по одному на избранное и сравнение");
    }
    // Вошёл, а записи покупателя ещё нет: ради кнопок её не заводят.
    require_once __DIR__.'/key.php';
    $anna = person('Анна');
    $guest();
    $buyers = fn () => (int) $db->createCommand('SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_user_id='.$anna->id)->queryScalar();
    same(['favorite' => [], 'compare' => []], skeeks\cms\shop\helpers\ProductCardData::visitorMarks(Yii::$app->shop));
    same(0, $buyers());
    $db->createCommand()->insert('{{%shop_user}}', ['cms_site_id' => Fixture::$other->id, 'cms_user_id' => $anna->id])->execute();
    $db->createCommand()->insert('{{%shop_favorite_product}}', ['shop_user_id' => $db->lastInsertID, 'shop_product_id' => $ids['А']])->execute();
    same([], skeeks\cms\shop\helpers\ProductCardData::visitorMarks(Yii::$app->shop)['favorite'], 'отметки с другого сайта');
    $own = $buyer([$ids['В']], [], ['cms_user_id' => $anna->id]);
    same([$ids['В'] => true], skeeks\cms\shop\helpers\ProductCardData::visitorMarks(Yii::$app->shop)['favorite'], 'вошедший видит своё');
    Yii::$app->user->setIdentity(null);
    $guest();
    same([], skeeks\cms\shop\helpers\ProductCardData::visitorMarks(Yii::$app->shop)['favorite'], 'после выхода отметок нет');
});
test('buttons.preview', function () use ($raw, $buyer, $ids, $db) {
    $who = $buyer([$ids['А']], [$ids['А']]);
    $before = $db->createCommand('SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.(int) Fixture::$site->id)->queryScalar();
    Yii::$app->view->assetBundles = [];
    foreach ([['isolated' => true], []] as $config) {
        $config or Yii::$app->params['siteBlocks']['preview'] = 'просмотр';
        try { $html = $raw("ids=\"{$ids['А']}\"", 'pb-buttons', ShopUser::findOne($who->id), $config); } finally { unset(Yii::$app->params['siteBlocks']['preview']); }
        ok(!str_contains($html, 'data-sx-element') && !str_contains($html, 'aria-pressed="true"') && substr_count($html, 'aria-disabled="true"') === 3 && str_contains($html, 'title="Это просмотр черновика'), $html);
    }
    same([$before, []], [$db->createCommand('SELECT COUNT(*) FROM {{%shop_user}} WHERE cms_site_id='.(int) Fixture::$site->id)->queryScalar(), Yii::$app->view->assetBundles]);
});
test('buttons.script', function () use ($raw, $ids) {
    $view = Yii::$app->view;
    // Тема здесь не магазина, и вида строк корзины у неё нет: страница из-за этого не падает.
    $clean = function () use ($view) { $view->js = $view->jsFiles = $view->assetBundles = []; unset($view->params[skeeks\cms\shop\blocks\ProductButtons::class]); skeeks\cms\shop\widgets\ShopGlobalWidget::$isRegisteredAssets = false; $view->off(yii\web\View::EVENT_END_BODY); };
    $clean();
    $raw('sort="popular"', 'pb-buttons');
    $raw('sort="new"', 'pb-buttons');
    ok(isset($view->assetBundles[skeeks\cms\shop\assets\ProductButtonsAsset::class], $view->assetBundles[skeeks\cms\shop\assets\ShopAsset::class]), 'скрипты');
    $view->trigger(yii\web\View::EVENT_END_BODY);
    same(1, substr_count(serialize($view->js), 'new sx.classes.shop.App('), 'штатный магазин подключён один раз');
    // Показ отменили вместе с подключённым: штатный виджет не должен считать, что уже сработал.
    $clean();
    $page = Fixture::page();
    (function () use ($page) { $before = $this->remembered(); $this->prepare('<sx-block type="product" view="pb-buttons"></sx-block>'); $this->restore($before); })->call($page);
    $view->trigger(yii\web\View::EVENT_END_BODY);
    same([false, []], [skeeks\cms\shop\widgets\ShopGlobalWidget::$isRegisteredAssets, $view->assetBundles]);
    $clean();
});
test('buttons.closed', function () use ($raw, $ids, $guest) {
    $class = get_class(Yii::$app->adult);
    $class::$isAllowed = false;
    $card = "ids=\"{$ids['Г']},{$ids['А']}\"";
    $html = $raw($card, 'pb-buttons');
    ok(preg_match('~^<div[^>]*><div data-sx-item="[^"]+" data-sx-closed><div class="sx-adult-cover sx-adult"><div class="sx-adult-block">~', $html) === 1 && substr_count($html, 'sx-adult-cover') === 1 && substr_count($html, ' data-sx-closed') === 1, $html);
    ok(str_contains($html, "data-sx-element=\"cart\" data-id=\"{$ids['Г']}\""), 'корзина — как у штатной карточки');
    // Что бы ни вывел шаблон, закрытие на месте: текст, несколько тегов, картинка, ссылка целиком, свой признак.
    foreach (['{{ item.name }}' => 1, '<b>1</b><i>2</i>' => 1, '<img src="/x.png" alt="">' => 1, '<a href="{{ item.url }}">x</a>' => 1, '<div class="sx-adult-cover" data-sx-closed>x</div>' => 2] as $item => $times) {
        view('pb-any', 'product', ['item' => $item]);
        $html = $raw("ids=\"{$ids['Г']}\"", 'pb-any');
        same([1, 1, $times], [substr_count($html, ' data-sx-closed'), substr_count($html, 'class="sx-adult-block"'), substr_count($html, 'sx-adult-cover')], $html);
        ok(!preg_match('~data-sx-item=[^>]*display:contents~', $html), 'закрытие лежит внутри карточки, а не рядом с ней: '.$html);
    }
    // Строку таблицы закрывать нечем: браузер вынес бы блок наружу. Фото в ней и так нет.
    view('pb-any', 'product', ['item' => '<tr><td>{{ item.name }}{{ item.image.src }}</td></tr>', 'wrapper' => '<table>{{ items }}</table>']);
    ok(!str_contains($html = $raw("ids=\"{$ids['Г']}\"", 'pb-any'), 'sx-adult') && !str_contains($html, '/uploads/'), $html);
    $class::$isAllowed = true;
    ok(!str_contains($raw($card, 'pb-buttons'), 'sx-adult'), 'после подтверждения — обычная карточка');
    $class::$isAllowed = false;
});
test('buttons.check', function () {
    $check = fn (array $parts, string $source = 'product') => array_map(fn ($issue) => "$issue->code $issue->message", Fixture::page()->checkParts($source, $parts));
    $tag = '{% cart_button item %}';
    same([], $check(['item' => "<div><a href=\"{{ item.url }}\">{{ item.name }}</a>$tag</div>"]));
    foreach (["<a onclick=\"sx.Shop.addProduct(1)\">x</a>" => ['html.handler', $tag], '<button class="buy">В корзину</button>' => ['element.button', $tag], '{% cart_button item.id %}' => ['element.record', $tag], '{% cart_button 5 %}' => ['element.record', 'item'], '{% favorite_button item.image %}' => ['element.record', $tag],
        '{% cart_button item, id: 5 %}' => ['element.argument', 'class, label'], '{% cart_button item, class: item %}' => ['element.argument', ''], "<a href=\"{{ item.url }}\"><b>{{ item.name }}</b>$tag</a>" => ['element.nested', '<a>'], "{% if item.price %}<a href=\"{{ item.url }}\">$tag</a>{% endif %}" => ['element.nested', ''],
        "<b title=\"$tag\">x</b>" => ['html.place', ''], '{% buy_button item %}' => ['tag.forbidden', 'cart_button, favorite_button, compare_button']] as $item => [$code, $text]) {
        $got = $check(['item' => $item]);
        ok($got && str_starts_with($got[0], "$code ") && ($text === '' || str_contains($got[0], $text)), "$item: ".implode(' | ', $got));
    }
    // Кнопка со своим скриптом, для общего скрипта сайта и та, что работает сама, — не ошибка.
    foreach ([['item' => '<button class="quick">Быстрый просмотр</button>', 'js' => 'console.log(1);'], ['item' => '<button data-quick>x</button>'], ['item' => '<button popovertarget="q">x</button>'], ['item' => '<button type="submit">x</button>']] as $parts) { same([], $check($parts), json_encode($parts)); }
    // У записей без рабочих элементов всё по-прежнему, а чужую запись тег не берёт.
    same([], $check(['item' => '<button>x</button>'], 'content'));
    ok(str_starts_with($got = $check(['item' => $tag], 'content')[0], 'element.record') && str_contains($got, '«product», здесь запись «content»'), $got);
    // Без источника с кнопками тега нет вовсе.
    $page = Fixture::page(['sources' => ['product' => false]]);
    ok(str_contains((string) $page->checkParts('content', ['item' => $tag])[0], 'приносит источник'), 'без магазина');
    // Во фрагменте — то же самое.
    same([], Fixture::page()->checkFragment('f', ['item' => $tag], ['item' => 'product']));
    same('element.button', Fixture::page()->checkFragment('f', ['item' => '<button>x</button>'], ['item' => 'product'])[0]->code);
    $about = Fixture::page()->describe('product')['elements'];
    same(['cart_button', 'favorite_button', 'compare_button'], array_keys($about));
    ok(str_contains($about['favorite_button']['tag'], 'label_on') && !isset(Fixture::page()->describe('content')['elements']), json_encode($about, JSON_UNESCAPED_UNICODE));
});
test('product.examples', function () use (&$last, $ids, $add, $site, $db, $guest) {
    $rule = ['type' => 'group', 'condition' => 'equal', 'rules_type' => 'and', 'rules' => [['type' => 'rule', 'condition' => 'equal', 'field' => 'element.id', 'value' => [$ids['А'], $ids['Б']]]]];
    $sale = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Всем', 'is_active' => 1, 'value' => 10, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 1, 'is_last' => 0, 'max_discount' => 0, 'conditions' => json_encode($rule)]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $sale, 'auth_item_name' => 'guest']);
    $guest();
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
        // Образец «со скидкой» выводит только их, и число совпадает с карточками, где старая цена есть.
        $cards = $code === 'products-sale' ? $sales : 6;
        same([$cards, $cards, 'ok', []], [substr_count($html, 'class="product-card"'), substr_count($html, 'data-sx-element="favorite"'), $page->results()[0]->status, $page->results()[0]->notices], $code);
        $code === 'products-slider' and $sales = substr_count($html, '<s>');
        ok($sales > 0 && $sales < 6, 'в выборке есть и со скидкой, и без неё');
    }
    $db->createCommand()->delete('{{%shop_discount}}', ['id' => $sale])->execute();
    $guest();
    $about = Fixture::page()->describe('product');
    ok(str_contains($about['fields']['item.price'], 'например: ') && isset($about['fields']['item.labels[].code'], $about['fields']['item.props.pbColor'], $about['params']['skip'], $about['params']['brand']), json_encode($about['fields'], JSON_UNESCAPED_UNICODE));
});
Yii::$app->cms->cmsSite = $wasSite;
