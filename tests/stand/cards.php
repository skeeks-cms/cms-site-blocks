<?php
// Место list: своя карточка товара в списках темы. Главное испытание — cards.same: карточка из списка та же, что из блока, до байта, у каждого посетителя.
use skeeks\cms\shop\models\{ShopCmsContentElement, ShopUser};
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
$add('shop_site', ['id' => $site, 'is_show_product_only_quantity' => 0]);
$add('shop_site', ['id' => (int) Fixture::$other->id, 'is_show_product_only_quantity' => 0]);
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
Fixture::enter(Fixture::$site);
$wasSite = Yii::$app->cms->cmsSite;
Yii::$app->cms->cmsSite = Fixture::$site;
$guest = function (?ShopUser $who = null) use ($shop): void {
    (function () use ($who) { $this->_shopUser = $who; $this->_stores = $this->_supplierStores = $this->_shopTypePrices = $this->_baseTypePrice = null; $this->_cms_content_sticker_property = false; })->call($shop);
    (function () { self::$_shopDiscounts = false; })->bindTo(null, skeeks\cms\shop\helpers\ProductPriceHelper::class)();
    unset(Yii::$app->skeeks->site->shopSite);
};
$store = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Склад']);
$retail = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$guest();
$add('cms_theme', ['cms_site_id' => $site, 'code' => 'unify_shop', 'is_active' => 1, 'priority' => 1]);
$catalog = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'catalog', 'Каталог');
$chairs = Fixture::tree(Fixture::$site, $catalog, 'chairs', 'Кресла');
$soft = Fixture::tree(Fixture::$site, $chairs, 'soft', 'Мягкие');
$brand = $add('shop_brand', ['name' => 'Марка', 'code' => Fixture::$key.'-m', 'is_active' => 1]);
$ids = [];
foreach (['А' => [], 'Б' => ['image_id' => null], 'В' => [], 'Г' => ['is_adult' => 1], 'Д' => ['active' => 'N'], 'Е' => []] as $name => $x) {
    $n = count($ids) + 1;
    $id = $ids[$name] = $add('cms_content_element', $x + ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $chairs->id, 'image_id' => Fixture::$image, 'code' => "cd-$n", 'name' => "$name <i>", 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 100 - $n, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $brand]);
    $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $retail, 'price' => $n * 1000, 'currency_code' => 'RUB']);
    $add('shop_store_product', ['shop_store_id' => $store, 'shop_product_id' => $id, 'quantity' => 5, 'name' => $name, 'external_id' => "$id"]);
}
$plain = [$ids['А'], $ids['Б'], $ids['В'], $ids['Е']];
/** Товары списка, как их прочитал каталог. */
$models = function (array $list): array {
    $found = ShopCmsContentElement::find()->andWhere([ShopCmsContentElement::tableName().'.id' => $list])->with(['image', 'images', 'shopProduct'])->indexBy('id')->all();

    return array_map(fn ($id) => $found[$id], $list);
};
$cards = function (array $list, bool $kept = false, ?ShopUser $who = null, array $config = []) use ($guest, $models): ?array {
    $guest($who);
    Fixture::page($config);

    return SiteBlocks::listCards('product', $models($list), $kept);
};
$places = fn (): PlaceStore => Fixture::page()->views()->places();
$set = fn (?string $code, ?string $section = null, ?callable $guard = null) => (function () use ($places, $code, $section, $guard) {
    $store = $places();

    return $store->set($store->listKey('product', $section), $code === null ? null : Yii::$app->get('siteBlocks')->views()->find($code), null, $guard);
})();
$buyer = function (array $favorite = [], ?int $coupon = null) use ($add, $site): ShopUser {
    $order = $add('shop_order', ['cms_site_id' => $site, 'currency_code' => 'RUB', 'created_at' => 1, 'status_at' => 1, 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => uniqid('cd')]);
    $coupon and $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $coupon]);
    $id = $add('shop_user', ['cms_site_id' => $site, 'shop_order_id' => $order]);
    foreach ($favorite as $product) { $add('shop_favorite_product', ['shop_user_id' => $id, 'shop_product_id' => $product]); }

    return ShopUser::findOne($id);
};
/** Сколько записей готовых карточек лежит в кеше. */
$stored = fn () => count(array_filter((function () { return $this->_cache; })->call(Yii::$app->cache), fn ($row) => str_contains(serialize($row), '"cards"') || str_contains(serialize($row), '"signature"')));

fragment('cd-card', '<article class="cd">{{ item.name }}|{{ item.price }}|{{ item.old_price }}|{{ item.availability_code }}|{{ item.brand.name }}|{% if item.image %}<img src="{{ item.image | thumb: 90, 90 }}">{% endif %}{% cart_button item %}{% favorite_button item %}{% compare_button item %}</article>', ['item' => 'product'], '.cd { color: red }');
view('cd-grid', 'product', ['item' => '{% render "cd-card", item: item %}', 'wrapper' => '<div class="cd-grid">{{ items }}</div>', 'css' => '.cd-grid { display: grid }']);

test('cards.none', function () use ($cards, $plain, $db) {
    Yii::$app->cache->flush();
    same(null, $cards($plain), 'места нет — карточку выводит тема');
    Fixture::page();
    $list = queries(fn () => SiteBlocks::listCards('product', [new ShopCmsContentElement], true));
    same([], $list, 'и это не стоит ни запроса');
    same(null, SiteBlocks::listCards('product', []));
});
test('cards.same', function () use ($cards, $plain, $ids, $set, $guest, $buyer, $add, $site) {
    // Образец — блок с теми же товарами: в нём цена, наличие, кнопки и отметки уже проверены.
    ok($set('cd-grid'), 'назначено');
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1]);
    $coupon = $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'CD'.$site, 'is_active' => 1, 'max_use' => 9]);
    $people = ['гость' => null, 'с отметками' => $buyer([$ids['А'], $ids['Е']]), 'с купоном' => $buyer([], $coupon), 'с другими отметками' => $buyer([$ids['Б']]), 'с купоном и отметками' => $buyer([$ids['В']], $coupon), 'снова гость' => null];
    $block = function (?ShopUser $who) use ($guest, $plain): array {
        $guest($who);
        $html = Fixture::page()->prepare('<sx-block type="product" view="cd-grid" ids="'.implode(',', $plain).'"></sx-block>');
        preg_match_all('~<article.*?</article>~s', $html, $m);

        return $m[0];
    };
    $seen = [];
    foreach ([false, true] as $kept) {
        foreach ($people as $name => $who) {
            foreach ([1, 2] as $try) {
                $got = $cards($plain, $kept, $who);
                same($plain, array_keys($got ?? []), "$name: номера по порядку");
                same($block($who), array_values($got), "$name, показ $try, ".($kept ? 'хранится' : 'сразу'));
                $seen[$name] = implode($got);
            }
        }
    }
    same(5, count(array_unique($seen)), 'посетители и правда разные');
    ok(str_contains($seen['с купоном'], '500') && $seen['гость'] === $seen['снова гость'] && !str_contains($seen['гость'], 'is-active') && substr_count($seen['с отметками'], 'is-active') === 2, 'купон и отметки видны только своему');
    // Дальше посетителю мешала бы эта скидка.
    Yii::$app->db->createCommand()->update('{{%shop_discount}}', ['is_active' => 0], ['id' => $discount])->execute();
});
// Дальше у каждого испытания одно начало: пустой кеш, гость, открытой страницы нет, карточка назначена всему сайту.
fragment('cd-rare', '<em class="rare">редкий</em>', [], '.rare { color: blue }');
view('cd-late', 'product', ['item' => "<div>{% if item.id == {$ids['Е']} %}{% render \"cd-rare\" %}{% endif %}{{ item.name }}</div>", 'wrapper' => '<div class="late">{{ items }}</div>', 'css' => '.late { color: green }', 'js' => 'window.wrapperScript = 1']);
view('cd-other', 'product', ['item' => '<b>другая {{ item.id }}</b>']);
fragment('cd-js', '<i>x</i>', []);
$store = Fixture::page()->views();
$store->publish($store->find('cd-js'), $store->addVersion($store->find('cd-js'), ['item' => '<i>x</i>', 'js' => 'window.hit = 1']));
view('cd-with-js', 'product', ['item' => '<div>{% render "cd-js" %}</div>']);
$GLOBALS['sxBefore'] = function () use ($set) {
    Yii::$app->user->setIdentity(null);
    Yii::$app->cache->flush();
    visit(null);
    $set(null, 'chairs');
    $set('cd-grid');
};
test('cards.kept', function () use ($cards, $plain, $ids, $db, $stored) {
    Yii::$app->cache->flush();
    $cards($plain, false);
    same(0, $stored(), 'поиск и фильтр в кеш не кладутся');
    $first = $cards($plain, true);
    same(1, $stored(), 'раздел кладётся');
    $models = null;
    $list = queries(function () use ($cards, $plain, &$again) { $again = $cards($plain, true); });
    same($first, $again);
    ok(!array_filter($list, fn ($sql) => str_contains($sql, '{{%cms_site_view_version}}') || str_contains($sql, 'cms_site_view_version')), 'готовое текстов шаблонов не читает');
    // Правки мимо моделей, как у обменов: цена, остаток, и назад.
    $db->createCommand()->update('{{%shop_product_price}}', ['price' => 7777], ['product_id' => $ids['В']])->execute();
    ok(str_contains(preg_replace('~[^\d|]~u', '', $cards($plain, true)[$ids['В']]), '7777'), 'новая цена сразу');
    $db->createCommand()->update('{{%shop_product_price}}', ['price' => 3000], ['product_id' => $ids['В']])->execute();
    same($first, $cards($plain, true), 'прежняя цена вернулась');
    $db->createCommand()->update('{{%shop_store_product}}', ['quantity' => 0], ['shop_product_id' => $ids['А']])->execute();
    ok(!str_contains($cards($plain, true)[$ids['А']], '|in_stock|'), 'остаток');
    $db->createCommand()->update('{{%shop_store_product}}', ['quantity' => 5], ['shop_product_id' => $ids['А']])->execute();
    ok($cards(array_reverse($plain), true) !== null && array_keys($cards(array_reverse($plain), true)) === array_reverse($plain), 'другой порядок — другой список');
    ok(!preg_match('~is-active|sx-favorite-button~', serialize((function () { return $this->_cache; })->call(Yii::$app->cache))), 'кнопок в кеше нет');
});
test('cards.variant', function () use ($stored, $cards, $plain, $add, $site, $db, $buyer) {
    // Своя скидка у сотрудника: хранятся обе карточки, каждый видит свою, в любом порядке.
    Yii::$app->cache->flush();
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Своим', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1]);
    $add('shop_discount2auth_item', ['shop_discount_id' => $discount, 'auth_item_name' => 'root']);
    $anna = person('Анна');
    Yii::$app->user->setIdentity(null);
    $own = $buyer();
    $db->createCommand()->update('{{%shop_order}}', ['cms_user_id' => $anna->id], ['id' => $own->shop_order_id])->execute();
    $own = ShopUser::findOne($own->id);
    $price = function (?ShopUser $who = null) use ($cards, $plain, $anna): string { Yii::$app->user->setIdentity($who ? $anna : null); $got = preg_replace('~\D~u', '', explode('|', strip_tags(current($cards($plain, true, $who))))[1]); Yii::$app->user->setIdentity(null); return $got; };
    same('1000', $price());
    same(['500', '500'], [$price($own), $price($own)], 'сотрудник');
    same('1000', $price(), 'гость после сотрудника');
    same(2, $stored(), 'лежат обе: посетители друг друга не вытесняют');
    $db->createCommand()->delete('{{%shop_discount}}', ['id' => $discount])->execute();
});
test('cards.snapshot', function () use ($cards, $plain, $ids, $models, $db, $guest) {
    // Товар прочитан каталогом до правки, а карточка кладётся в кеш после неё: под новой подписью старому названию не место.
    Yii::$app->cache->flush();
    $guest();
    $old = $models($plain);
    $db->createCommand()->update('{{%cms_content_element}}', ['name' => 'Новое имя'], ['id' => $ids['А']])->execute();
    Fixture::page();
    SiteBlocks::listCards('product', $old, true);
    ok(str_contains($cards($plain, true)[$ids['А']], 'Новое имя'), 'в кеше новое название');
    $db->createCommand()->update('{{%cms_content_element}}', ['name' => 'А <i>'], ['id' => $ids['А']])->execute();
});
test('cards.records', function () use ($cards, $ids) {
    // Что показать, решил список: выключенный товар в избранном покупатель видит и сейчас.
    same([$ids['Д'], $ids['А']], array_keys($cards([$ids['Д'], $ids['А']]) ?? []));
});
test('cards.content', function () use ($cards, $plain, $ids, $set, $db, $content) {
    // «Связанные» на странице товара показывают и товары другого вида содержимого: их свойств источник не знает.
    $db->createCommand()->update('{{%cms_content_element}}', ['content_id' => Fixture::$news->id], ['id' => $ids['Б']])->execute();
    ok($cards($plain) !== null, 'карточке без свойств это не мешает');
    $prop = (int) (new yii\db\Query)->select('p.id')->from(['p' => '{{%cms_content_property}}'])->innerJoin(['l' => '{{%cms_content_property2content}}'], 'l.cms_content_property_id = p.id')->where(['l.cms_content_id' => $content, 'p.cms_site_id' => Fixture::$site->id])->scalar();
    if (!$prop) {
        $db->createCommand()->insert('{{%cms_content_property}}', ['cms_site_id' => Fixture::$site->id, 'name' => 'Цвет', 'code' => 'cdColor', 'property_type' => 'S', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText'])->execute();
        $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => (int) $db->lastInsertID, 'cms_content_id' => $content])->execute();
        Yii::$app->cache->flush();
    }
    view('cd-color', 'product', ['item' => '<div>{{ item.name }}{{ item.props.cdColor }}</div>']);
    $set('cd-color');
    same(null, $cards($plain), 'список со свойствами — штатный');
    same(null, $cards($plain, true), 'и когда хранится');
    ok($cards([$ids['А']]) !== null, 'обычный список со свойствами — свой');
    $db->createCommand()->update('{{%cms_content_element}}', ['content_id' => $content], ['id' => $ids['Б']])->execute();
    $set('cd-grid');
    Yii::$app->cache->flush();
});
test('cards.place', function () use ($cards, $plain, $set, $places, $soft, $chairs) {
    $has = function (?string $dir) use ($cards, $plain): string { visit($dir); return str_contains((string) current($cards($plain) ?? ['тема']), 'другая') ? 'другая' : ($cards($plain) === null ? 'тема' : 'общая'); };
    $set('cd-other', 'chairs');
    same(['общая', 'другая', 'другая', 'общая'], array_map($has, ['catalog', 'catalog/chairs', 'catalog/chairs/soft', null]), 'раздел вместе с подразделами');
    $view = Fixture::page()->views()->find('cd-other');
    Fixture::page()->views()->setActive($view, false);
    same('тема', $has('catalog/chairs'), 'шаблон раздела выключен — общий его не заменяет');
    ok(str_contains(implode($places()->idle()), 'в списках карточка темы, а не шаблон всего сайта'), implode($places()->idle()));
    Fixture::page()->views()->setActive($view, true);
    $set(null, 'chairs');
    same('общая', $has('catalog/chairs'), 'место снято');
    visit(null);
    // Места блоков и списков друг о друге не знают: у обновления нет способа поменять каталог молча.
    $places()->set($places()->blockKey('product'), Yii::$app->get('siteBlocks')->views()->find('cd-other'));
    ok(str_contains(current($cards($plain)), '<article'), 'место блоков списка не меняет');
    ok(str_contains(Fixture::page()->prepare('<sx-block type="product" limit="2"></sx-block>'), 'другая'), 'место списка блока не меняет');
    $set('cd-grid', 'chairs');
    $set(null);
    same(null, $cards($plain), 'и одного его списку мало');
    $set('cd-grid');
    $set(null, 'chairs');
    $places()->set($places()->blockKey('product'), null);
    same('НЕТ', Fixture::page()->prepare('<sx-block type="product" limit="2">НЕТ</sx-block>'), 'блоку без view место списка не поможет');
    $was = Fixture::$site;
    Fixture::enter(skeeks\cms\shop\models\CmsSite::findOne(Fixture::$other->id));
    same(null, $cards($plain), 'чужой сайт');
    Fixture::enter($was);
});
test('cards.whole', function () use ($cards, $plain, $ids, $set) {
    // Одна карточка не вышла — весь список штатный, и следов на странице нет.
    view('cd-loop', 'product', ['item' => "{% if item.id == {$ids['Е']} %}{% for a in item.images %}{% for b in item.images %}{% for c in item.images %}{{ a.src }}{% endfor %}{% endfor %}{% endfor %}{% endif %}<i>{{ item.name | upcase }}</i>"]);
    $set('cd-loop');
    ok($cards($plain) !== null, 'обычные пределы');
    $config = ['limits' => ['outputBytes' => 60]];
    $list = [...$plain, $ids['Г']]; // закрытый 18+ подключает свой скрипт раньше, чем шаблон упрётся в предел
    foreach ([false, true] as $kept) {
        Yii::$app->cache->flush();
        $view = Yii::$app->view;
        $view->assetBundles = [];
        Yii::$app->set('adult', Yii::$app->getComponents()['adult']); // новая страница: скрипт закрытия ещё не подключён
        $spent = [];
        foreach ([1, 2] as $try) { $spent[] = (bool) array_filter(queries(function () use ($cards, $list, $kept, $config) { same(null, $cards($list, $kept, null, $config)); }), fn ($sql) => str_contains($sql, 'cms_site_view_version')); }
        same([], array_filter(array_keys($view->assetBundles), fn ($name) => str_contains((string) $name, 'ProductButtons')), 'следов нет');
        ok((bool) preg_grep('~[Aa]dult~', array_keys($view->assetBundles)), 'скрипт закрытия остался: он нужен штатной карточке');
        ok(!Yii::$app->get('siteBlocks')->isUsed(), 'палитра не нужна');
        same([true, false], $spent, 'ошибка помнится: второй раз шаблон не читают');
    }
    Yii::$app->cache->flush();
    ok($cards([$ids['А']], false) !== null, 'другой список не страдает');
    $set('cd-grid');
});
test('cards.files', function () use ($cards, $plain, $ids, $set) {
    // Фрагмент, который понадобится товару со второй страницы: подгрузка берёт оттуда одни карточки, стили нужны с первой.
    $set('cd-late');
    foreach ([false, true, true] as $kept) {
        $html = implode($cards([$ids['А'], $ids['В']], $kept));
        $css = implode(' ', array_keys(array_merge(...array_values((function () { return $this->files; })->call((new ReflectionProperty(SiteBlocks::class, 'stylesheets'))->getValue(Yii::$app->get('siteBlocks')))))));
        ok(!str_contains($html, 'редкий') && str_contains($css, 'cd-rare') && str_contains($css, 'cd-late'), "стили: $css");
        same([], (new ReflectionProperty(SiteBlocks::class, 'script'))->getValue(Yii::$app->get('siteBlocks'))->pieces(), 'скрипт обёртки каталогу не нужен');
    }
    // Скрипт фрагмента — нужен: он обслуживает саму карточку.
    $store = Fixture::page()->views();
    $rare = $store->find('cd-rare');
    $store->publish($rare, $store->addVersion($rare, ['js' => 'window.rare = 1'] + $rare->currentVersion->parts()));
    $cards([$ids['А']]);
    same(['cd-rare'], array_column((new ReflectionProperty(SiteBlocks::class, 'script'))->getValue(Yii::$app->get('siteBlocks'))->pieces(), 0));
    $store = Fixture::page()->views();
    $store->publish($store->find('cd-rare'), $store->addVersion($store->find('cd-rare'), ['js' => ''] + $rare->currentVersion->parts()));
    $set('cd-grid');
});
test('cards.check', function () use ($set, $places) {
    view('cd-bare', 'product', ['item' => '', 'wrapper' => '<b>{{ total }}</b>']);
    view('cd-open', 'product', ['item' => '<div>{{ item.name }}']);
    view('cd-news', 'content', ['item' => '{{ item.name }}']);
    ok(str_contains(refusal(fn () => $set('cd-bare')), 'вид одного элемента'), 'нет item');
    ok(str_contains(refusal(fn () => $set('cd-open')), 'закр'), refusal(fn () => $set('cd-open')));
    ok(str_contains(refusal(fn () => $set('cd-news')), 'для источника content'), 'чужой источник');
    same(['list.block'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkCard('product', ['item' => '<div>{{ item.name }}<sx-block type="contacts" view="none"></sx-block></div>'])), 'блок в карточке');
    ok(str_contains(refusal(fn () => $places()->listKey('menu')), 'пока не поддерживается'), refusal(fn () => $places()->listKey('menu')));
    ok(str_contains(refusal(fn () => $places()->listKey('content')), 'пока не поддерживается'), 'content');
    // Назначенный шаблон новой редакцией не испортить, а тот же текст блоку не мешает.
    $store = Fixture::page()->views();
    $grid = $store->find('cd-grid');
    $broken = $store->addVersion($grid, ['item' => '<div>{{ item.name }}'] + $grid->currentVersion->parts());
    ok(str_contains(refusal(fn () => $store->publish($grid, $broken)), 'не опубликована'), 'незакрытый тег');
    $store = Fixture::page()->views();
    $free = $store->find('cd-other');
    ok($store->publish($free, $store->addVersion($free, ['item' => '<div>{{ item.name }}'] + $free->currentVersion->parts())), 'никуда не назначен');
});
test('cards.scripts', function () use ($set, $places) {
    $asked = [];
    $guard = function (string $js) use (&$asked) { $asked[] = $js; throw new skeeks\siteblocks\BlockError('no', 'нет права на скрипт'); };
    ok(str_contains(refusal(fn () => $set('cd-with-js', null, $guard)), 'нет права'), 'скрипт фрагмента');
    same(['window.hit = 1'], $asked);
    ok(str_contains(refusal(fn () => $set('cd-with-js', 'chairs', $guard)), 'нет права'), 'и у раздела');
    $asked = [];
    ok($set('cd-late', null, $guard), 'скрипт одной обёртки в список не попадает, и права на него не нужно');
    same([], $asked);
    $set('cd-with-js');
    ok(str_contains(refusal(fn () => $set('cd-grid', 'chairs', $guard) && $set(null, 'chairs', $guard)), 'нет права'), 'снятое место раздела открыло бы скрипт общего');
    foreach (['chairs', null] as $section) { $set('cd-grid', $section); }
    $set(null, 'chairs');
});
test('cards.api', function () use ($cards, $plain, $db) {
    person('Анна');
    $places = fn () => array_values(array_filter(call('cms_view_place_list')['items'], fn ($row) => $row['place'] === 'list'));
    $now = $places()[0];
    same(['list', 'product', 'cd-grid', null, true], [$now['place'], $now['source'], $now['view'], $now['section'], $now['works']]);
    $key = ['place' => 'list', 'source' => 'product'];
    $off = call('cms_view_place_set', $key + ['is_active' => false, 'revision' => $now['revision']]);
    same(null, $cards($plain));
    // Одним вызовом, без единого лишнего параметра.
    call('cms_view_place_set', $key + ['view' => 'cd-grid', 'revision' => $off['revision']]);
    ok($cards($plain) !== null, 'назначено');
    $check = call('cms_view_place_set', $key + ['view' => 'cd-late', 'revision' => $places()[0]['revision'], 'check' => true]);
    same([['list' => 'product', 'where' => 'все списки сайта', 'section' => null, 'except' => [], 'view' => 'cd-late', 'published_view' => 'cd-grid']], $check['lists']);
    $part = call('cms_view_place_set', $key + ['view' => 'cd-late', 'section' => 'catalog/chairs/soft', 'check' => true]);
    same(['раздел «Мягкие» с подразделами и страницы его товаров: «похожие», «просмотренные»'], array_column($part['lists'], 'where'), 'у раздела — и страницы его товаров');
    ok(count($check['look']) >= 2 && $check['look'][0]['why'] === 'раздел с товарами', json_encode($check['look'], JSON_UNESCAPED_UNICODE));
    ok(str_contains(current($cards($plain)), 'class="cd"'), 'проверка ничего не меняет');
    denied('Нужен source', fn () => call('cms_view_place_set', ['place' => 'list', 'view' => 'cd-grid']));
    denied('нет content', fn () => call('cms_view_place_set', $key + ['content' => 'news', 'view' => 'cd-grid']));
    denied('пока не поддерживается', fn () => call('cms_view_place_set', ['place' => 'list', 'source' => 'content', 'view' => 'cd-grid']));
    denied('cms.view.script', fn () => call('cms_view_place_set', $key + ['view' => 'cd-with-js', 'revision' => $places()[0]['revision']]));
    // Набором: шаблон ещё не опубликован, назначение и он выходят и возвращаются вместе.
    $setId = newSet();
    call('cms_view_draft_save', ['code' => 'cd-draft', 'name' => 'Черновик', 'source' => 'product', 'parts' => ['item' => '<p>набор {{ item.name }}</p>'], 'change_set_id' => $setId]);
    $before = siteState();
    call('cms_view_place_set', $key + ['view' => 'cd-draft', 'change_set_id' => $setId, 'revision' => $places()[0]['revision']]);
    same($before, siteState(), 'до публикации сайт прежний');
    $valid = call('cms_change_set_validate', ['change_set_id' => $setId]);
    ok($valid['valid'] && $valid['lists'][0]['view'] === 'cd-draft', json_encode($valid, JSON_UNESCAPED_UNICODE));
    ok(!array_filter($valid['look'], fn ($page) => !isset($page['preview'])), 'страницы сразу ссылками просмотра');
    publishSet($setId);
    ok(str_contains(current($cards($plain)), '<p>набор') || str_contains(current($cards($plain)), 'набор'), 'опубликовано');
    call('cms_change_set_publish', ['change_set_id' => $setId, 'change_set_state' => setState($setId), 'revert' => true]);
    ok(str_contains(current($cards($plain)), 'class="cd"'), 'возвращено');
    // Незакрытый тег находит проверка набора, а не посетитель.
    $setId = newSet();
    call('cms_view_draft_save', ['code' => 'cd-grid', 'parts' => ['item' => '<div>{{ item.name }}'], 'version' => (int) Fixture::page()->views()->find('cd-grid')->currentVersion->version, 'change_set_id' => $setId]);
    ok(!call('cms_change_set_validate', ['change_set_id' => $setId])['valid'], 'незакрытый тег в назначенном шаблоне');
    Yii::$app->user->setIdentity(null);
});
test('cards.preview', function () use ($cards, $plain, $places, $stored) {
    // Черновик места видно только в просмотре: ни кеш, ни посетитель о нём не знают.
    $store = $places();
    $view = Yii::$app->get('siteBlocks')->views()->find('cd-late');
    [$place, $version] = $store->draft($store->listKey('product'), (int) $view->id, true);
    same(false, str_contains(implode($cards($plain, true)), '<div data-sx-item'));
    same(1, $stored());
    $config = ['placeDrafts' => [(int) $place->id => (int) $version->id], 'isolated' => true];
    ok(!str_contains(implode($cards($plain, true, null, $config)), 'class="cd"'), 'в просмотре — новый');
    same(1, $stored(), 'и в общий кеш он не ложится');
    ok(str_contains(implode($cards($plain, true)), 'class="cd"'), 'на сайте — прежний');
});
test('cards.project', function () use ($places, $models, $plain, $guest) {
    // Файл проекта главнее места: каталог остаётся его, а API называет, где карточка не подействует.
    $dir = sys_get_temp_dir().'/cards-'.getmypid();
    $view = Yii::$app->view;
    [$themes, $theme] = [$view->themes, $view->theme];
    $use = function (array $files) use ($dir, $view, $themes): void {
        static $n = 0;
        $root = $dir.'/'.++$n;
        foreach ($files as $file => $text) { is_dir(dirname("$root/$file.php")) || mkdir(dirname("$root/$file.php"), 0777, true); file_put_contents("$root/$file.php", $text); }
        $config = $themes['unify_shop'];
        $config = is_array($config) ? $config : ['class' => $config];
        $config['pathMap'] = ['@app/views' => [$root, '@skeeks/cms/themes/unifyshop/views', '@skeeks/cms/themes/unify/views']];
        $view->themes = ['unify_shop' => $config] + $themes;
        $view->theme = Yii::createObject($config);
    };
    $card = Yii::getAlias('@skeeks/cms/themes/unifyshop/views/products/product-list-item.php');
    $shown = function () use ($models, $plain, $guest, $card): bool { $guest(); Fixture::page(); return skeeks\cms\shop\helpers\ListCards::of('product', $models($plain), $card) !== null; };
    $said = fn () => implode(' ', $places()->listWarnings('product'));
    try {
        $use([]);
        same([true, ''], [$shown(), $said()], 'тема без правок');
        $use(['products/product-list-item' => '<b>своя</b>']);
        ok(!$shown() && str_contains($said(), 'не подействует') && str_contains($said(), 'products/product-list-item.php'), $said());
        ok(str_contains(implode($places()->idle()), 'он главнее'), 'и в списке мест');
        $use(['products/product-list' => '<?php // ListCards ?>свой', 'widgets/ContentElementsCmsWidget/products-stick' => 'свой']);
        ok($shown() && str_contains($said(), 'Каталог, бренды') && str_contains($said(), 'Слайдеры товаров'), 'комментарий — не вызов: '.$said());
        $use(['modules/shop/brand/view' => 'без списка', 'modules/shop/favorite/index' => '<?= $this->render("@app/views/products/product-list"); ?>', 'widgets/ContentElementsCmsWidget/my-rail' => '<?php $v = "@app/views/products/product-list-item";', 'widgets/ContentElementsCmsWidget/news-rail' => 'новости']);
        $got = $said();
        ok(str_contains($got, 'страницу бренда') && !str_contains($got, 'избранное') && str_contains($got, 'my-rail.php') && !str_contains($got, 'news-rail'), $got);
    } finally {
        [$view->themes, $view->theme] = [$themes, $theme];
        exec('find '.escapeshellarg($dir).' -type f -delete');
    }
});
test('cards.budget', function () use ($cards, $plain, $models) {
    // Расход списка — свой: блоки в тексте раздела получают свои пределы целиком.
    $config = ['listLimits' => ['steps' => 200000, 'outputBytes' => 900000, 'seconds' => 3.0], 'maxBlocks' => 1];
    ok($cards($plain, false, null, $config) !== null, 'показан');
    $page = Yii::$app->get('siteBlocks');
    $spent = (new ReflectionProperty(SiteBlocks::class, 'page'))->getValue($page);
    same([0, 0], [$spent->steps, $spent->bytes]);
    ok(str_contains($page->prepare('<sx-block type="product" view="cd-grid" limit="1">НЕТ</sx-block>'), '<article'), 'единственный блок страницы вышел');
    same(null, $cards($plain, false, null, ['listLimits' => ['steps' => 5]]), 'свой предел у списков есть');
    Yii::$app->cache->flush();
});
test('cards.adult', function () use ($cards, $ids) {
    $was = Yii::$app->get('adult');
    Yii::$app->set('adult', new class extends skeeks\cms\components\Adult { public static bool $isAllowed = false; public function getIsAllowAdult() { return self::$isAllowed; } });
    $closed = $cards([$ids['А'], $ids['Г']], true);
    ok(str_contains($closed[$ids['Г']], 'data-sx-closed') && !str_contains($closed[$ids['Г']], '<img') && str_contains($closed[$ids['А']], '<img'), $closed[$ids['Г']]);
    (get_class(Yii::$app->adult))::$isAllowed = true;
    $open = $cards([$ids['А'], $ids['Г']], true);
    ok(!str_contains($open[$ids['Г']], 'data-sx-closed') && str_contains($open[$ids['Г']], '<img'), 'после подтверждения — сразу');
    Yii::$app->set('adult', $was);
});
test('cards.queries', function () use ($cards, $ids, $plain) {
    foreach ([false, true] as $kept) {
        $count = [];
        foreach ([[$ids['А'], $ids['Б']], $plain] as $list) {
            Yii::$app->cache->flush();
            $cards($list, $kept);
            $count[] = queries(fn () => $cards($list, $kept));
        }
        same(count($count[0]), count($count[1]), 'два товара и четыре: '.implode("\n", array_map(fn ($sql) => mb_substr($sql, 0, 200), $count[count($count[0]) > count($count[1]) ? 0 : 1])));
    }
});
test('cards.off', function () use ($cards, $plain, $set) {
    // Быстрые сайты: до отдельного решения место списка там выключено.
    Yii::$app->params['siteBlocks']['lists'] = false;
    same(null, $cards($plain));
    ok(str_contains(refusal(fn () => $set('cd-late')), 'не включена'), 'назначить нельзя');
    unset(Yii::$app->params['siteBlocks']['lists']);
    ok($cards($plain) !== null, 'снова включено');
});
Yii::$app->cms->cmsSite = $wasSite;
$GLOBALS['sxBefore'] = null;
