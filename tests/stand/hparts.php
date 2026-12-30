<?php
// Части шапки и подвала от другого пакета (PartSource) и корзина, избранное, сравнение магазина (skeeks/cms-shop, blocks\HeaderParts).
use skeeks\cms\shop\models\{ShopOrder, ShopUser};
use skeeks\siteblocks\mcp\Examples;
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace};
use skeeks\siteblocks\page\{MoreParts, PartSource};
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\liquid\element\PartTag;

require_once __DIR__.'/key.php';
$db = Yii::$app->db;
$shop = Yii::$app->shop;
$site = (int) Fixture::$site->id;
$content = (int) $shop->contentProducts->id;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
$add('shop_site', ['id' => $site]);
$store = $add('shop_store', ['cms_site_id' => $site, 'name' => 'Склад']);
$price = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$wasSite = Yii::$app->cms->cmsSite;
/** Новый показ: память магазина о прежнем посетителе сброшена, кеш остаётся. */
$enter = function (?ShopUser $who = null, ?skeeks\cms\models\CmsUser $login = null) use ($site, $shop): void {
    $model = skeeks\cms\shop\models\CmsSite::findOne($site);
    unset($model->shopSite);
    Fixture::$site = Yii::$app->cms->cmsSite = $model;
    Fixture::enter($model);
    Yii::$app->user->setIdentity($login);
    (function () use ($who) { $this->_shopUser = $who; $this->_stores = $this->_supplierStores = $this->_shopTypePrices = $this->_baseTypePrice = null; })->call($shop);
    (function () { self::$_shopDiscounts = false; })->bindTo(null, skeeks\cms\shop\helpers\ProductPriceHelper::class)();
    Yii::$app->set('view', ['class' => yii\web\View::class]);
};
$setting = function (array $values) use ($db, $site): void { $db->createCommand()->update('{{%shop_site}}', $values, ['id' => $site])->execute(); Yii::$app->cache->flush(); };
$enter();
$goods = [];
foreach (range(1, 5) as $i) {
    $goods[] = $id = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $site, 'code' => "hp-$i", 'name' => "Товар $i", 'active' => 'Y', 'priority' => 500, 'published_at' => 1000, 'meta_title' => '', 'seo_h1' => '']);
    $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple']);
}
/** Покупатель: товары — [номер по порядку => количество], цена позиции — 1000 за номер. */
$buyer = function (array $items = [], int $favorites = 0, int $compare = 0, array $row = [], array $order = []) use ($add, $site, $goods): ShopUser {
    $number = $items || $order ? $add('shop_order', $order + ['cms_site_id' => $site, 'currency_code' => 'RUB', 'created_at' => 1, 'status_at' => 1, 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => uniqid('hp')]) : null;
    foreach ($items as $i => $quantity) { $add('shop_order_item', ['shop_order_id' => $number, 'shop_product_id' => $goods[$i], 'amount' => 1000 * ($i + 1), 'currency_code' => 'RUB', 'quantity' => $quantity, 'name' => "Товар $i"]); }
    $id = $add('shop_user', $row + ['cms_site_id' => $site, 'shop_order_id' => $number]);
    for ($i = 0; $i < $favorites; $i++) { $add('shop_favorite_product', ['shop_user_id' => $id, 'shop_product_id' => $goods[$i]]); }
    for ($i = 0; $i < $compare; $i++) { $add('cms_compare_element', ['shop_user_id' => $id, 'cms_content_element_id' => $goods[$i]]); }

    return ShopUser::findOne($id);
};
$headView = function (string $code, string $text, string $purpose = 'header'): CmsSiteView {
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, $code, '', $purpose);
    $store->publish($view, $store->addVersion($view, ['item' => $text]));

    return $view;
};
$put = function (string $text, string $area = 'header') use ($headView): void { $view = $headView("hp-$area", $text, $area); Fixture::page()->views()->setAreaPlace($view); };
$area = function (string $area = 'header', array $config = []) use (&$result): string {
    Fixture::page($config);
    $html = (string) Yii::$app->skeeks->siteArea($area);
    $result = Yii::$app->siteBlocks->areaResult($area);

    return $html;
};
/** Число и сумма части: [класс есть, число, скрыто ли, сумма, имя ссылки]. */
$read = function (string $html, string $name): ?array {
    if (!preg_match('~<a class="sx-part-'.$name.'([^"]*)"[^>]*aria-label="([^"]*)".*?</a>~s', $html, $a)) { return null; }
    preg_match('~__count"( hidden)?>([^<]*)<~', $a[0], $count);
    preg_match('~__total"( hidden)?>([^<]*)<~', $a[0], $total);

    return [str_contains($a[1], 'is-filled'), (int) $count[2], $count[1] !== '', isset($total[2]) ? html_entity_decode($total[2]) : null, html_entity_decode($a[2])];
};
$three = '<header>{% part "cart", total: true, class: "big x" %}{% part "favorites", label: "Моё & \' [sx]" %}{% part "compare" %}</header>';

final class OtherParts implements PartSource
{
    public static ?string $problem = null;
    public static bool $isBroken = false;
    public static array $shown = [];
    public static function parts(): array { return ['hello' => ['about' => 'Привет', 'args' => ['label' => PartTag::TEXT, 'loud' => PartTag::FLAG, 'kind' => ['one', 'two']], 'sample' => '<b>x</b>'], 'search' => ['about' => 'Чужой поиск', 'args' => [], 'sample' => '<b>x</b>']]; }
    public function problem(string $name, array $args, SourceContext $context): ?string { return self::$problem; }
    public function html(string $name, array $args, SourceContext $context, bool $isPreview): string { self::$shown[] = [$name, $args, $isPreview]; return self::$isBroken ? throw new RuntimeException('сломалось') : '<b>привет '.count(self::$shown).'</b>'; }
}
$with = function (array $parts, callable $do): void {
    $was = Yii::$app->params['siteBlocks']['parts'] ?? [];
    Yii::$app->params['siteBlocks']['parts'] = $parts;
    try { $do(); } finally { Yii::$app->params['siteBlocks']['parts'] = $was; }
};
$codes = fn (string $text, string $area = 'header') => array_map(fn ($issue) => $issue->code, Fixture::page()->checkArea($area, ['item' => $text]));
$says = fn (string $text, string $area = 'header') => implode('; ', array_map('strval', Fixture::page()->checkArea($area, ['item' => $text])));

test('hparts.point', function () use ($with, $put, $area, $codes, $says, &$result, $enter) {
    $with(['x' => OtherParts::class, 'off' => null, 'wrong' => stdClass::class], function () use ($put, $area, $codes, $says, &$result, $enter) {
        same(['hello'], array_keys(MoreParts::all()), 'своё имя занять нельзя');
        $enter();
        Yii::$app->cache->flush();
        $put('<header>{% part "hello", loud: true, label: "Эй" %}|{% part "hello" %}{% part "search" %}</header>');
        OtherParts::$shown = [];
        $html = $area();
        ok(str_contains($html, '<b>привет 1</b>|<b>привет 2</b>') && str_contains($html, 'sx-part-search'), $html);
        same([['hello', ['loud' => true, 'label' => 'Эй', 'kind' => 'one'], false], ['hello', ['kind' => 'one'], false]], OtherParts::$shown, 'дважды, у каждого места свои параметры');
        // Готовая шапка хранится без части: вывод каждый раз новый.
        ok(str_contains($html = $area(), '<b>привет 3</b>|<b>привет 4</b>') && $result->cached, $html);
        // Сбой чужого пакета: часть пустая, шапка на месте, причина названа.
        OtherParts::$isBroken = true;
        $html = $area();
        ok(!str_contains($html, 'привет') && str_contains($html, 'sx-part-search') && $result->status === 'ok' && str_contains(json_encode($result->notices, JSON_UNESCAPED_UNICODE), 'сломалось'), json_encode($result->notices, JSON_UNESCAPED_UNICODE));
        OtherParts::$isBroken = false;
        same(['part.twice'], $codes('<header>{% part "login" %}{% part "login" %}</header>'), 'свои части — по одной');
        ok(in_array('part.twice', $codes('<header>{% for x in section.name %}{% part "hello" %}{% endfor %}</header>'), true), 'в цикле нельзя');
        same(['part.argument'], $codes('<header>{% part "hello", loud: "true" %}</header>'));
        ok(str_contains($says('<header>{% part "hello", loud: "true" %}</header>'), 'true или false, без кавычек'), 'подсказка');
        same(['part.argument'], $codes('<header>{% part "hello", kind: "x" %}</header>'));
        same(['part.argument'], $codes('<header>{% part "hello", nope: "x" %}</header>'));
        ok(str_contains($says('<header>{% part "net" %}</header>'), 'hello'), 'в перечне есть и чужая');
        // В карточке, обёртке и на странице записи её место называют.
        foreach (['страница' => fn () => Fixture::page()->checkPage(['item' => '<div>{% part "hello" %}</div>'], [null]), 'обёртка' => fn () => Fixture::page()->checkParts('content', ['item' => '<b>x</b>', 'wrapper' => '<div>{% part "map", point: "x" %}{% part "hello" %}{{ items }}</div>', 'empty' => ''])] as $where => $check) {
            ok(str_contains(implode('; ', array_map('strval', $check())), 'только в шаблоне шапки или подвала'), "$where: ".implode('; ', array_map('strval', $check())));
        }
        OtherParts::$problem = 'сегодня выходной';
        $advice = array_map('strval', Fixture::page()->areaAdvice('header', ['item' => '<header><a href="/">x</a>{% part "hello" %}</header>']));
        ok(str_contains(implode($advice), 'сейчас ничего не выведет: сегодня выходной'), implode($advice));
        OtherParts::$problem = null;
        $put('<header>{% part "hello" %}x</header>');
    });
    // Пакета не стало, а шаблон остался: шапка темы не нужна, шаблон с такой частью называет причину.
    $with([], function () use ($says) {
        ok(str_contains($says('<header>{% part "cart" %}</header>'), 'даёт магазин'), $says('<header>{% part "cart" %}</header>'));
        ok(str_contains($says('<header>{% part "hello" %}</header>'), 'Готовой части «hello» нет'), 'нет такой');
    });
    ok(str_contains($says('<header>{% part "favorite" %}</header>'), 'называется «favorites»'), $says('<header>{% part "favorite" %}</header>'));
});
test('hparts.html', function () use ($put, $three, $area, $enter, $buyer, $read) {
    Yii::$app->cache->flush();
    $put($three);
    $enter($buyer([0 => 2, 1 => 1], 3, 1));
    $html = $area();
    ok(preg_match('~<a class="sx-part-cart is-filled big x" href="[^"]*(cart|shop)[^"]*" aria-label="Корзина: 3, 4\s000[^"]*" data-pjax="0" data-sx-part="cart" data-label="Корзина"><svg class="sx-part-cart__icon" aria-hidden="true".*?</svg><span class="sx-part-cart__label">Корзина</span><span class="sx-part-cart__count">3</span><span class="sx-part-cart__total">4\s000[^<]*</span></a>~u', $html) === 1, $html);
    ok(str_contains($html, 'aria-label="Моё &amp; &#039; &#91;sx]: 3"') && str_contains($html, '__label">Моё &amp; &#039; &#91;sx]</span>') && !preg_match('~ id="~', $html), $html);
    same([true, 1, false, null, 'Сравнение: 1'], $read($html, 'compare'));
    $enter();
    same([[false, 0, true, '', 'Корзина'], [false, 0, true, null, 'Сравнение']], [$read($area(), 'cart'), $read($area(), 'compare')], 'ноль скрыт, ссылка остаётся');
    $language = Yii::$app->language;
    Yii::$app->language = 'en-US';
    same('Cart', $read($area(), 'cart')[4]);
    Yii::$app->language = $language;
});
test('hparts.same', function () use ($put, $area, $enter, $buyer, $read, $db, $add, $site, $goods, $shop) {
    Yii::$app->cache->flush();
    $put('<header>{% part "cart", total: true %}{% part "favorites" %}{% part "compare" %}</header>');
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'value_type' => 'P', 'value' => 50, 'currency_code' => 'RUB', 'is_active' => 1, 'assignment_type' => 'cart']);
    $coupon = $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'HP'.$site, 'is_active' => 1, 'max_use' => 9]);
    $who = ['гость без записи' => null, 'с товарами' => $buyer([0 => 2, 3 => 1]), 'половина метра' => $buyer([2 => 0.5]), 'полтора метра' => $buyer([2 => 1.5]), 'много' => $buyer([0 => 1200, 1 => 34]), 'только избранное' => $buyer([], 2), 'только сравнение' => $buyer([], 0, 4),
        'корзина опустела' => $buyer([], 1, 1, [], ['code' => 'hp-empty'.$site]), 'купон' => $buyer([0 => 3]), 'доставка' => $buyer([0 => 1], 0, 0, [], ['delivery_amount' => 300]), 'товар снят' => $buyer([4 => 2, 0 => 1])];
    $add('shop_order2discount_coupon', ['order_id' => $who['купон']->shop_order_id, 'discount_coupon_id' => $coupon]);
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'N'], ['id' => $goods[4]])->execute();
    $sums = [];
    foreach ($who as $name => $user) {
        $enter($user ? ShopUser::findOne($user->id) : null);
        $html = $area();
        $mine = [$read($html, 'cart')[1], preg_replace('~\s+~u', ' ', (string) $read($html, 'cart')[3]), $read($html, 'favorites')[1], $read($html, 'compare')[1]];
        // Штатная шапка: headers/_header_shop.php темы магазина, теми же выражениями.
        $enter($user ? ShopUser::findOne($user->id) : null);
        $quantity = $shop->cart->quantity;
        $right = [$quantity ? (int) $quantity : 0, preg_replace('~\s+~u', ' ', (float) $shop->cart->money->amount > 0 ? html_entity_decode(strip_tags((string) $shop->cart->money)) : ''), (int) $shop->shopUser->getShopFavoriteProducts()->count(), (int) $shop->shopUser->getCmsCompareElements()->count()];
        $name === 'половина метра' and $right[0] = 1; // штатная пишет ноль рядом с суммой
        same($right, $mine, $name);
        $sums[] = $mine[1];
    }
    // Вошедший со своей корзиной: покупателя находит вход, а не сеанс.
    $login = person('Покупатель');
    $mine = $buyer([1 => 3], 2, 1, ['cms_user_id' => $login->id]);
    foreach ([1, 2] as $show) {
        $enter(null, $login);
        $html = $area();
        same([3, '6 000', 2, 1], [$read($html, 'cart')[1], substr(preg_replace('~\s+~u', ' ', $read($html, 'cart')[3]), 0, 5), $read($html, 'favorites')[1], $read($html, 'compare')[1]], "вошедший, показ $show");
    }
    $enter();
    same(0, $read($area(), 'cart')[1], 'вышел — чужого нет');
    ok(count(array_unique($sums)) >= 7, 'суммы разные: '.implode(' / ', $sums));
    ok($sums[8] === '1 500 ₽' || str_starts_with($sums[8], '1 500'), 'купон: '.$sums[8]);
});
test('hparts.nobody', function () use ($put, $three, $area, $enter, $db, $buyer, $read) {
    // Показ никого не создаёт: ни гостю, ни вошедшему, у которого записи покупателя ещё нет, ни покупателю без корзины.
    $put($three);
    $count = fn () => array_map(fn ($table) => (int) $db->createCommand("SELECT COUNT(*) FROM {{%$table}} WHERE cms_site_id=".Fixture::$site->id)->queryScalar(), ['shop_user', 'shop_order']);
    $login = person('Покупатель');
    $marks = $buyer([], 2);
    foreach (['гость' => [null, null], 'вошедший без записи' => [null, $login], 'без корзины' => [$marks, null]] as $name => [$who, $user]) {
        $enter($who, $user);
        $before = $count();
        $html = $area();
        same($before, $count(), $name);
        same([false, 0, true, '', 'Корзина'], $read($html, 'cart'), $name);
        ok(!Yii::$app->session->getIsActive(), "$name: сеанс не открыт");
    }
    same(2, $read($html, 'favorites')[1]);
    $enter();
});
test('hparts.foreign', function () use ($put, $three, $area, $enter, $buyer, $read, &$result) {
    // Посетители по очереди на одной готовой шапке: каждому — своё, в общем кеше ничьих чисел нет.
    Yii::$app->cache->flush();
    $put($three);
    $who = ['А' => $buyer([0 => 7, 1 => 6], 5, 0), 'Б' => $buyer([4 => 11], 0, 3), 'гость' => null];
    $right = ['А' => [13, 5, 0], 'Б' => [11, 0, 3], 'гость' => [0, 0, 0]];
    foreach (['А', 'Б', 'гость', 'Б', 'А', 'гость', 'А'] as $i => $name) {
        $enter($who[$name] ? ShopUser::findOne($who[$name]->id) : null);
        $html = $area();
        same($right[$name], [$read($html, 'cart')[1], $read($html, 'favorites')[1], $read($html, 'compare')[1]], "$i $name");
        same($i > 0, $result->cached, "$i: шапка ".($i ? 'из кеша' : 'собрана'));
    }
    $walk = function (mixed $value) use (&$walk): string {
        if (is_string($value) && preg_match('~^[aOs]:\d+:~', $value) && ($inner = @unserialize($value)) !== false) { return $walk($inner); }

        return is_array($value) || is_object($value) ? implode("\n", array_map($walk, (array) $value)) : (string) $value;
    };
    $all = implode("\n", array_filter(array_map($walk, (fn () => $this->_cache)->call(Yii::$app->cache)), fn ($text) => str_contains($text, 'PagePart') || str_contains($text, '<header>') || str_contains($text, 'cart')));
    ok(str_contains($all, '<header>'), 'готовая шапка в кеше');
    foreach (['is-filled', '__count', '__total', '₽', 'sx-part-cart'] as $mine) { ok(!str_contains($all, $mine), "в общем кеше есть «{$mine}»"); }
});
test('hparts.settings', function () use ($put, $three, $area, $enter, $buyer, $read, $setting, &$result, $db, $site) {
    $put($three);
    $user = $buyer([0 => 2], 1, 1);
    $setting(['is_show_cart' => 0]);
    $enter($user);
    $html = $area();
    same([null, 1, 1], [$read($html, 'cart'), $read($html, 'favorites')[1], $read($html, 'compare')[1]], 'корзина скрыта');
    ok(str_contains(json_encode($result->notices, JSON_UNESCAPED_UNICODE), 'корзина выключена'), 'причина');
    ok(str_contains(implode(array_map('strval', Fixture::page()->areaAdvice('header', ['item' => '<header><a href="/">x</a>{% part "cart" %}</header>']))), 'корзина выключена'), 'и до публикации');
    $setting(['is_show_cart' => 1, 'is_show_prices' => 0]);
    $enter(ShopUser::findOne($user->id));
    $html = $area();
    same([2, null], [$read($html, 'cart')[1], $read($html, 'cart')[3]], 'цены скрыты — суммы нет и места для неё');
    ok(!preg_match('~₽|руб~u', $html), $html);
    $setting(['is_show_prices' => 1]);
    // Модель сайта без магазина: частей нет, шапка на месте.
    $enter();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne($site));
    $html = $area();
    ok($result->status === 'ok' && !str_contains($html, 'sx-part-cart'), 'без магазина: '.$html);
    ok(str_contains(json_encode($result->notices, JSON_UNESCAPED_UNICODE), 'на этом сайте нет магазина'), 'причина названа');
    $enter();
});
test('hparts.preview', function () use ($headView, $enter, $buyer, $read) {
    // Просмотр черновика: чужих чисел нет, действий тоже.
    $enter($buyer([0 => 9], 4, 4));
    $page = Fixture::page(['isolated' => true]);
    $view = $headView('hp-draft', '<header>{% part "cart", total: true %}{% part "favorites" %}</header>');
    $row = $page->views()->places();
    $data = ['id' => (int) $view->id, 'code' => 'hp-draft', 'source' => '', 'purpose' => 'header', 'version' => (int) $view->current_version_id, 'active' => true];
    $html = $page->areaPreview('header', $data)->html;
    same([[false, 0, true, '', 'Корзина'], 0], [$read($html, 'cart'), $read($html, 'favorites')[1]], $html);
    ok(!str_contains($html, 'data-sx-part'), 'скрипту нечего менять');
});
test('hparts.queries', function () use ($put, $three, $area, $enter, $buyer, $site) {
    $put($three);
    $enter();
    $area();
    $count = function (?ShopUser $who) use ($area, $enter): array {
        $enter($who);
        Yii::$app->skeeks->site->shopSite;
        $log = Yii::getLogger();
        $log->flushInterval = PHP_INT_MAX;
        $from = count($log->messages);
        $area();

        return array_values(array_map(fn ($m) => $m[0], array_filter(array_slice($log->messages, $from), fn ($m) => is_string($m[0]) && $m[1] === yii\log\Logger::LEVEL_INFO && str_starts_with((string) $m[2], 'yii\db\Command::') && preg_match('~shop_|compare|money_~', $m[0]) && !preg_match('~SHOW|information_schema~', $m[0]))));
    };
    same([], $count(null), 'гость без корзины — без запросов');
    $asked = $count($buyer([0 => 1, 1 => 1, 2 => 1, 3 => 1, 4 => 1], 2, 2));
    same(1, count(preg_grep('~favorite|compare~', $asked)), 'избранное и сравнение — одним запросом');
    // Подвал с теми же частями — без новых запросов.
    $foot = $three;
    $put(str_replace('header', 'footer', $foot), 'footer');
    $count(null);
    $user = $buyer([0 => 1], 1, 1);
    $one = count($count($user));
    $enter(ShopUser::findOne($user->id));
    Yii::$app->skeeks->site->shopSite;
    $area();
    $log = Yii::getLogger();
    $from = count($log->messages);
    $area('footer');
    same([], array_values(array_map(fn ($m) => $m[0], array_filter(array_slice($log->messages, $from), fn ($m) => is_string($m[0]) && str_starts_with((string) $m[2], 'yii\db\Command::') && preg_match('~FROM .shop_(user|order|favorite)|compare~', $m[0])))), 'вторая копия — без запросов');
    // Корзина для скрипта: связи позиций разом, а содержимое прежнее.
    $lazy = ShopOrder::findOne($user->shop_order_id);
    foreach ($lazy->shopOrderItems as $item) { $item->shopProduct; $item->shopBasketProps; }
    $enter(ShopUser::findOne($user->id));
    same(json_encode($lazy->jsonSerialize()), json_encode(ShopOrder::findOne($user->shop_order_id)->jsonSerialize()), 'корзина для скрипта');
    ok(count($asked) <= 7, count($asked)."\n".implode("\n", array_map(fn ($q) => substr($q, 0, 140), $asked)));
});
test('hparts.examples', function () use ($enter, $area, $buyer, $read, &$result, $with) {
    $enter();
    person('Анна');
    $list = call('cms_view_source_list')['areas'];
    same(['shop-header', 'shop-footer'], array_keys($list['examples']));
    ok(isset($list['parts']['cart']['total'], $list['about']['cart']), 'части названы');
    $answer = call('cms_view_source_get', ['source' => 'header', 'example' => 'shop-header'])['example'];
    same(['header', 'footer', ['shop-menu', 'shop-phone']], [$answer['purpose'], $answer['also']['shop-footer']['purpose'], array_keys($answer['views'])], 'всё одним ответом');
    foreach ($answer['views'] as $code => $view) {
        same([], array_map('strval', Fixture::page()->checkParts($view['source'], $view['parts'])), $code);
        view($code, $view['source'], $view['parts']);
    }
    foreach (['shop-header' => $answer, 'shop-footer' => $answer['also']['shop-footer']] as $code => $one) {
        same([], array_map('strval', Fixture::page()->checkArea($one['purpose'], $one['parts'])), $code);
        same([], array_values(array_filter(array_map(fn ($issue) => $issue->code, Fixture::page()->areaAdvice($one['purpose'], $one['parts'])), fn ($issue) => $issue !== 'part.search' && $issue !== 'area.logo')), "$code: советы");
        $store = Fixture::page()->views();
        $view = $store->create("ex-$code", $code, '', $one['purpose']);
        $store->publish($view, $store->addVersion($view, $one['parts']));
        $store->setAreaPlace($view);
        $enter($buyer([0 => 2], 1));
        $html = $area($one['purpose']);
        same(['ok', 2, 1], [$result->status, $read($html, 'cart')[1], $read($html, 'favorites')[1]], $code.$result->message);
    }
    // Место панели — один класс: у каждого варианта есть свои правила для телефона и компьютера.
    $css = $answer['also']['shop-footer']['parts']['css'];
    foreach (['phone', 'desktop'] as $device) { foreach (['bottom', 'left', 'right', 'none'] as $place) { ok(str_contains($css, ".shop-panel--$device-$place"), "$device-$place"); } }
    CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]);
    $enter(null, person('Анна'));
    denied('образец', fn () => call('cms_view_source_get', ['source' => 'header']));
    $with([], function () { same([], Examples::areas()); denied('нужен магазин', fn () => call('cms_view_source_get', ['source' => 'footer', 'example' => 'shop-footer'])); });
});
Yii::$app->user->setIdentity(null);
Yii::$app->cms->cmsSite = $wasSite;
