<?php
// «Показать ещё»: ключ и точка входа, порции всех источников до конца, состав меняется посреди, личная цена, шаблон сменился, выбор и карта, хранение, просмотр черновика.
use skeeks\cms\shop\models\{ShopBrand, ShopUser};
use skeeks\siteblocks\more\MoreKey;
use skeeks\siteblocks\SiteBlocks;
require_once __DIR__.'/key.php';
// Часы ключа переводит испытание: свою time() в пространстве имён PHP берёт раньше общей.
function_exists('skeeks\siteblocks\more\time') || eval('namespace skeeks\siteblocks\more; function time() { return \time() + ($GLOBALS["moreClock"] ?? 0); }');

$db = Yii::$app->db;
$shop = Yii::$app->shop;
$site = (int) Fixture::$site->id;
$goodsType = (int) $shop->contentProducts->id;
$add = function (string $table, array $row) use ($db): int { $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute(); return (int) $db->lastInsertID; };
$add('shop_site', ['id' => $site, 'is_show_product_only_quantity' => 0]);
$price = $add('shop_type_price', ['cms_site_id' => $site, 'name' => 'Розничная', 'is_default' => 1]);
$wasSite = Yii::$app->cms->cmsSite;
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
Yii::$app->cms->cmsSite = Fixture::$site;
Fixture::enter(Fixture::$site);
// Записи с одинаковыми датой, сортировкой и названием: порядок решает номер.
foreach (range(1, 11) as $n) { Fixture::element("n$n", ['name' => $n % 3 ? "Запись $n" : 'Одинаковая', 'published_at' => time() - 500, 'priority' => $n % 2 ? 40 : 50, 'show_counter' => $n % 4, 'tree_id' => Fixture::$trees["$site/blog"]->id, 'image_id' => $n % 5 ? null : Fixture::$image], ['city' => ['Химки', 'Тверь', 'Рязань'][$n % 3]]); }
$catalog = Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], 'catalog', 'Каталог', ['view_file' => 'catalog']);
foreach (range(1, 7) as $n) { Fixture::tree(Fixture::$site, $catalog, "s$n", $n % 2 ? 'Раздел' : "Раздел $n", ['priority' => $n % 3]); }
$B = $C = $P = [];
foreach (range(1, 7) as $n) {
    $B[$n] = $add('shop_brand', ['name' => $n % 2 ? 'Бренд' : "Бренд $n", 'code' => Fixture::$key."-$n", 'is_active' => 1, 'priority' => $n % 2]);
    $C[$n] = $add('shop_collection', ['name' => $n % 2 ? 'Серия' : "Серия $n", 'code' => Fixture::$key."-c$n", 'is_active' => 1, 'shop_brand_id' => $B[1], 'show_counter' => $n % 3, 'created_at' => 1700000000 + $n % 2]);
}
$good = function (int $n, array $more = []) use ($add, $goodsType, $site, $catalog, $B, $C, $price): int {
    $id = $add('cms_content_element', $more + ['content_id' => $goodsType, 'cms_site_id' => $site, 'tree_id' => $catalog->id, 'code' => "more-$n", 'name' => $n % 3 ? "Товар $n" : 'Товар', 'active' => 'Y', 'priority' => $n % 2, 'published_at' => 1700000000 + $n % 4, 'show_counter' => $n % 3, 'meta_title' => '', 'seo_h1' => '', 'image_id' => $n % 4 ? null : Fixture::$image]);
    $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple', 'brand_id' => $B[$n % 7 + 1]]);
    $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $price, 'price' => 1000 + $n, 'currency_code' => 'RUB']);
    $add('shop_product2collection', ['shop_product_id' => $id, 'shop_collection_id' => $C[$n % 7 + 1]]);

    return $id;
};
foreach (range(1, 14) as $n) { $P[$n] = $good($n); }
$GLOBALS['moreGood'] = $P[1];
Yii::$app->cache->flush();

/** Новый запрос того же посетителя: память магазина о прежнем сброшена. */
$fresh = function (array $config = []) use ($shop): SiteBlocks {
    (function () { $this->_shopUser = $this->_stores = $this->_supplierStores = null; })->call($shop);
    (new ReflectionProperty(skeeks\cms\shop\helpers\ProductPriceHelper::class, '_shopDiscounts'))->setValue(null, false);
    unset(Yii::$app->skeeks->site->shopSite);
    ($GLOBALS['moreVisitor'] ?? null) && $GLOBALS['moreVisitor']();

    return Fixture::page($config);
};
/** Блок на странице; $last — чем кончился. */
$last = null;
$see = function (string $attributes, array $config = []) use ($fresh, &$last): string { $page = $fresh($config); $html = $page->prepare("<sx-block $attributes>ЗАПАСНОЙ</sx-block>"); $all = $page->results(); $GLOBALS['last'] = $last = end($all); return $html; };
$keyOf = fn (string $html): ?string => preg_match('~data-sx-more="([^"]*)"~', $html, $m) ? html_entity_decode($m[1]) : null;
$idsOf = function (string $html): array { preg_match_all('~data-sx-item="[a-z_]+:(\d+)"~', $html, $m); return array_map('intval', $m[1]); };
/** Запрос к точке входа, как его делает скрипт. @return array{0: int, 1: array} */
$ask = function (array $post, string $method = 'POST', array $config = []) use ($fresh): array {
    $fresh($config);
    $was = [$_SERVER['REQUEST_METHOD'] ?? null, Yii::$app->response, Yii::$app->controller];
    $_SERVER['REQUEST_METHOD'] = $method;
    Yii::$app->controller = null;
    Yii::$app->set('response', ['class' => yii\web\Response::class]);
    Yii::$app->request->setBodyParams($post);
    try {
        [$controller, $action] = Yii::$app->createController('cmsSiteBlocks/more');
        $answer = $controller->runAction($action);
        $GLOBALS['moreHeaders'] = $answer->headers->toArray();

        return [$answer->statusCode, (array) $answer->data];
    } finally {
        Yii::$app->request->setBodyParams([]);
        $_SERVER['REQUEST_METHOD'] = $was[0];
        Yii::$app->set('response', $was[1]);
        Yii::$app->controller = $was[2];
    }
};
$more = fn (string $key, array $shown, int $portions = 1, array $config = []) => $ask(['key' => $key, 'shown' => implode(',', $shown), 'portions' => (string) $portions], 'POST', $config);
/** До конца списка. @return list<int> */
$walk = function (string $html, ?callable $between = null) use ($keyOf, $idsOf, $more): array {
    $shown = $idsOf($html);
    for ($i = 0, $key = $keyOf($html); $key && $i < 50; $i++) {
        $between && $between($i, $shown);
        [$status, $data] = $more($key, $shown);
        same(200, $status);
        $new = $idsOf($data['html']);
        same([$data['count'], []], [count($new), array_values(array_intersect($new, $shown))], 'число верное, повторов нет');
        array_push($shown, ...$new);
        if (!$data['more']) { return $shown; }
        ok($new !== [], 'обещано ещё, а пусто');
    }

    return $shown;
};
$card = '<b>{{ loop.index }} {{ item.name }}</b>';
$wrap = '<div class="w"><div class="g">{{ items }}</div>{% part "more" %}</div>';
foreach (['content', 'section', 'product', 'brand', 'collection'] as $source) { view("m-$source", $source, ['item' => $card, 'wrapper' => $wrap]); view("f-$source", $source, ['item' => $card, 'wrapper' => '<div>{{ items }}</div>']); }
$news = Fixture::$news->code;
$content = "type=\"content\" content=\"$news\"";

test('more.button', function () use ($see, $content, $keyOf, $idsOf, &$last) {
    $html = $see("$content view=\"m-content\" limit=\"4\"");
    same([4, 'ok', 1], [count($idsOf($html)), $last->status, substr_count($html, '<button')], $last->message);
    ok(str_contains($html, '<div class="sx-part-more" data-sx-part="more" data-sx-more="') && str_contains($html, '>Показать ещё</button>') && str_contains($html, '<noscript><style>.sx-part-more{display:none}</style></noscript>') && str_contains($html, '/cmsSiteBlocks/more'), $html);
    ok(isset(Yii::$app->view->assetBundles[skeeks\siteblocks\assets\PartMoreAsset::class]), 'скрипт подключён');
    same([$keyOf($html), true], [$keyOf($see("$content view=\"m-content\" limit=\"4\"")), $last->cached], 'ключ прежний, блок из кеша');
    foreach (['limit="14"', 'limit="20"', 'filter-city="Нет такого"', 'limit="4" skip="11"'] as $all) { ok(!str_contains($see("$content view=\"m-content\" $all"), 'sx-part-more'), "дальше ничего нет: $all"); }
    same(null, $keyOf($see("$content view=\"m-content\" limit=\"4\" skip=\"10\"")), 'осталось ровно столько — кнопки нет');
    ok($keyOf($see("$content view=\"m-content\" limit=\"4\" skip=\"9\"")) !== null, 'одна запись дальше — есть');
    view('m-label', 'content', ['item' => '<li>{{ item.name }}</li>', 'wrapper' => '<section><ul>{{ items }}</ul>{% part "more", label: "Ещё & новости", class: "mine big" %}</section>']);
    ok(str_contains($html = $see("$content view=\"m-label\" limit=\"2\""), '<div class="sx-part-more mine big"') && str_contains($html, '>Ещё &amp; новости</button>'), $html);
    Yii::$app->language = 'en';
    ok(str_contains($see("$content view=\"m-content\" limit=\"3\""), '>Show more</button>'), 'язык сайта');
    Yii::$app->language = 'ru';
});
test('more.key', function () use ($see, $content, $keyOf, $more, $idsOf, $site) {
    $html = $see("$content view=\"m-content\" limit=\"4\"");
    $key = $keyOf($html);
    $shown = $idsOf($html);
    same(200, $more($key, $shown)[0]);
    $data = json_decode(base64_decode(strtr(explode('.', $key)[0], '-_', '+/')), true);
    same([1, ['type' => 'content', 'content' => Fixture::$news->code, 'view' => 'm-content', 'limit' => '4'], null], [$data[0], $data[2], $data[3]], 'в ключе — признаки блока и ничего о посетителе');
    // Любой изменённый знак, чужая подпись, другой сайт, срок.
    [$body, $sign] = explode('.', $key);
    foreach ([0, 7, (int) (strlen($body) / 2), strlen($body) - 1, strlen($body) + 1, strlen($key) - 20] as $at) { $bad = $key; $bad[$at] = $bad[$at] === 'A' ? 'B' : 'A'; same([410, []], $more($bad, $shown), "знак $at"); }
    $forged = rtrim(strtr(base64_encode(json_encode([1, $data[1], ['limit' => '60'] + $data[2], null, $data[4]])), '+/', '-_'), '=');
    foreach ([$forged.'.'.$sign, $forged, '', '.', $body.'.', ".$sign", $key.'=', $key."\n", str_repeat('A', 9000).'.'.$sign] as $bad) { same([410, []], $more($bad, $shown), mb_substr($bad, 0, 40)); }
    $own = new MoreKey($data[2], null, $data[4]);
    same([410, []], $more($own->sign((int) Fixture::$other->id), $shown), 'ключ другого сайта');
    same([410, []], $more($own->sign($site, time() - 3 * 86400), $shown), 'просрочен');
    same(200, $more($own->sign($site, time() - 86400), $shown)[0], 'вчерашняя страница ещё работает');
    $noon = 86400 * 20000 + 43200;
    same([true, false], [$own->sign($site, $noon) === $own->sign($site, $noon + 40000), $own->sign($site, $noon) === $own->sign($site, $noon + 50000)], 'раз в сутки');
    ok(MoreKey::verify($own->sign($site, $noon), $site, $noon + 86400) !== null && MoreKey::verify($own->sign($site, $noon), $site, $noon + 2 * 86400) === null, 'от одного до двух суток');
    // Готовый блок лежит в кеше, а на сайте прошло пять суток: ключ в нём сегодняшний.
    same([true, $key], [str_contains($see("$content view=\"m-content\" limit=\"4\""), $key), $key]);
    $GLOBALS['moreClock'] = 5 * 86400;
    try {
        $html = $see("$content view=\"m-content\" limit=\"4\"");
        same([true, 410, 200], [$GLOBALS['last']->cached ?? null, $more($key, $shown)[0], $more($keyOf($html), $shown)[0]], 'блок из кеша, прежний ключ просрочен, новый действует');
    } finally {
        $GLOBALS['moreClock'] = 0;
    }
    // Ключ приложения сменили; другая база с тем же ключом и номером сайта; ключа нет.
    $was = [Yii::$app->request->cookieValidationKey, Yii::$app->db->password];
    Yii::$app->request->cookieValidationKey = 'другой';
    same(410, $more($key, $shown)[0]);
    Yii::$app->request->cookieValidationKey = $was[0];
    Yii::$app->db->password = 'другая база';
    same(null, MoreKey::verify($key, $site), 'база другая');
    Yii::$app->db->password = $was[1];
    Yii::$app->request->enableCookieValidation = false;
    $html = $see("$content view=\"m-content\" limit=\"4\"", []);
    ok(!str_contains($html, 'sx-part-more') && count($idsOf($html)) === 4, 'секрета нет — список без кнопки');
    Yii::$app->request->enableCookieValidation = true;
    same(200, $more($key, $shown)[0]);
});
test('more.request', function () use ($see, $content, $keyOf, $more, $ask, $idsOf) {
    $html = $see("$content view=\"m-content\" limit=\"4\"");
    [$key, $shown] = [$keyOf($html), $idsOf($html)];
    $good = ['key' => $key, 'shown' => implode(',', $shown), 'portions' => '1'];
    foreach (['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'] as $method) { same([405, []], $ask($good, $method), $method); }
    same(['POST'], $GLOBALS['moreHeaders']['allow'] ?? null);
    same(200, $ask($good)[0]);
    $headers = $GLOBALS['moreHeaders'];
    ok(str_contains($headers['cache-control'][0], 'no-store') && str_contains($headers['cache-control'][0], 'private') && str_contains($headers['x-robots-tag'][0], 'noindex') && $headers['x-accel-expires'] === ['0'], json_encode($headers));
    // Отказ одинаковый и раньше базы.
    $many = implode(',', range(1, SiteBlocks::MORE_SHOWN + 1));
    foreach (['shown' => ['', '0', '-1', '1,', ',1', '1,1', '1 ,2', '1;2', "1\n", '01', 'x', '99999999999', $many, str_repeat('1', 14000), ['1']], 'portions' => ['', '0', '-1', '1.5', '1000', '99999999999', 'x', "1\n", ['1']], 'key' => [['x'], '', str_repeat('a', 9000)]] as $name => $values) {
        foreach ($values as $value) {
            $queries = queries(function () use ($ask, $good, $name, $value, &$answer) { $answer = $ask([$name => $value] + $good); });
            same([[410, []], []], [$answer, $queries], $name.' '.mb_substr(json_encode($value), 0, 30));
        }
    }
    same([410, []], $ask([]));
    // Посторонние параметры ничего не значат.
    same($ask($good), $ask($good + ['limit' => '60', 'type' => 'product', 'view' => 'x', 'cms_site_id' => (string) Fixture::$other->id, 'at' => '1']));
    // Номера только отсекают показанное: чужой, скрытый, выдуманный ответа не меняют, и по нему не узнать, есть ли такая запись.
    $ids = Fixture::$ids;
    $truth = $more($key, $shown);
    foreach (['выдуманный' => [999999999], 'выключенная' => [$ids['off']], 'будущая' => [$ids['future']], 'другого сайта' => [$ids['foreign']], 'товар' => [$GLOBALS['moreGood']], 'раздел' => [Fixture::$trees[Fixture::$site->id.'/blog']->id + 100000000], 'много' => range(500000000, 500000900)] as $what => $extra) {
        same($truth, $more($key, [...$shown, ...$extra]), $what);
        same($truth, $more($key, [...$extra, ...$shown]), "$what раньше");
    }
    same([$more($key, [999999999])[1]], [$more($key, [$ids['off']])[1]], 'и без единого настоящего');
    same([200, ['html' => '', 'count' => 0, 'more' => false]], $more($key, array_merge($shown, $idsOf($more($key, $shown, 999)[1]['html']))), 'всё показано');
    same([10, false], [($all = $more($key, $shown, 999)[1])['count'], $all['more']], 'остаток разом');
});
test('more.error', function () use ($see, $content, $keyOf, $more, $idsOf) {
    $html = $see("$content view=\"m-content\" limit=\"4\"");
    Yii::$app->cache->flush();
    same([503, []], $more($keyOf($html), $idsOf($html), 1, ['pageLimits' => ['steps' => 1]]), 'сбой: без подробностей, кнопка предложит повторить');
    same(200, $more($keyOf($html), $idsOf($html))[0], 'и повтор работает');
});
$sorts = ['content' => ['own', 'name', 'name-desc', 'date', 'date-asc', 'popular'], 'section' => ['own', 'name', 'name-desc'], 'product' => ['own', 'popular', 'new', 'name'], 'brand' => ['own', 'name', 'products'], 'collection' => ['own', 'popular', 'new', 'name', 'products']];
$tagOf = ['content' => $content, 'section' => 'type="section" parent="catalog"', 'product' => 'type="product"', 'brand' => 'type="brand" ids="'.implode(',', $B).'"', 'collection' => 'type="collection" ids="'.implode(',', $C).'"'];
test('more.walk', function () use ($see, $sorts, $tagOf, $idsOf, $walk, $keyOf, $more, $P) {
    foreach ($sorts as $source => $list) {
        foreach ($list as $sort) {
            $truth = $idsOf($see("{$tagOf[$source]} view=\"f-$source\" sort=\"$sort\" limit=\"60\""));
            ok(count($truth) >= 7, "$source: ".count($truth));
            foreach ([1, 3, count($truth) - 1] as $limit) {
                $html = $see("{$tagOf[$source]} view=\"m-$source\" sort=\"$sort\" limit=\"$limit\"");
                same($truth, $walk($html), "$source $sort по $limit");
            }
            same(array_slice($truth, 2), $walk($see("{$tagOf[$source]} view=\"m-$source\" sort=\"$sort\" limit=\"2\" skip=\"2\"")), "$source $sort после пропущенных");
            // «Назад»: те же порции одним запросом.
            $html = $see("{$tagOf[$source]} view=\"m-$source\" sort=\"$sort\" limit=\"2\"");
            same(array_slice($truth, 2, 4), $idsOf($more($keyOf($html), $idsOf($html), 2)[1]['html']), "$source $sort разом");
        }
    }
    $ids = implode(',', [$P[9], $P[2], $P[14], $P[1], $P[5]]);
    same([$P[9], $P[2], $P[14], $P[1], $P[5]], $walk($see("type=\"product\" view=\"m-product\" ids=\"$ids\" limit=\"2\"")), 'подобранные вручную — в своём порядке');
});
test('more.same', function () use ($see, $idsOf, $more, $keyOf, $tagOf) {
    // Карточка из порции — та же, что в длинном списке: картинки, цена, кнопки, номер по порядку.
    $item = ['product' => '<article><img src="{{ item.image | thumb: 90, 90 }}" alt="">{{ loop.index }} {{ item.name }} {{ item.price }} {% cart_button item %}{% favorite_button item %}{% if loop.first %}ПЕРВАЯ{% endif %}{% if loop.last %}ПОСЛЕДНЯЯ{% endif %}</article>', 'content' => '<p>{{ loop.index }} {{ item.name }} {{ item.props.city }} {{ item.image | thumb: 90, 90 }} {{ page.kind }}{% if loop.last %}ПОСЛЕДНЯЯ{% endif %}</p>', 'collection' => '<p>{{ loop.index }} {{ item.name }} {{ item.brand.name }} {{ item.products_count }}</p>'];
    $cards = function (string $html): array { preg_match_all('~<(article|p) data-sx-item.*?</\1>~s', $html, $m); return preg_replace('~/[\w-]+(\.\w+\?w=)~', '/имя$1', $m[0]); }; // имя файла — от последней записи, у которой стоит эта картинка
    foreach ($item as $source => $text) {
        view("s-$source", $source, ['item' => $text, 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
        view("l-$source", $source, ['item' => $text, 'wrapper' => '<div>{{ items }}</div>']);
        $long = $cards($see("{$tagOf[$source]} view=\"l-$source\" limit=\"60\""));
        $html = $see("{$tagOf[$source]} view=\"s-$source\" limit=\"3\"");
        foreach (['сборка', 'из кеша'] as $try) {
            [$status, $data] = $more($keyOf($html), $idsOf($html));
            same(array_slice($long, 3, 3), $cards($data['html']), "$source, $try");
        }
        $all = $more($keyOf($html), $idsOf($html), 20)[1]['html'];
        same(array_slice($long, 3), $cards($all), "$source до конца");
        ok($source === 'collection' || substr_count($all, 'ПОСЛЕДНЯЯ') === 1 && !str_contains($all, 'ПЕРВАЯ'), 'первая и последняя');
    }
    view('s-row', 'content', ['item' => '<tr><td>{{ item.name }}</td></tr>', 'wrapper' => '<section><table><tbody>{{ items }}</tbody></table>{% part "more" %}</section>']);
    $html = $see("{$tagOf['content']} view=\"s-row\" limit=\"3\"");
    ok(str_starts_with($more($keyOf($html), $idsOf($html))[1]['html'], '<tr data-sx-item='), 'строки таблицы');
});
test('more.change', function () use ($see, $walk, $tagOf, $db, $P, $good, $idsOf, $keyOf, $more) {
    // Новости: посреди показа добавили новую первой, одну удалили, одну выключили.
    $made = [];
    $start = $see("{$tagOf['content']} view=\"m-content\" sort=\"date\" limit=\"3\"");
    $truth = $idsOf($see("{$tagOf['content']} view=\"f-content\" sort=\"date\" limit=\"60\""));
    $shown = $walk($start, function (int $i, array $shown) use (&$made, $truth, $db) {
        if ($i === 1) { $made[] = Fixture::element('fresh', ['name' => 'Свежая', 'published_at' => time() - 1, 'tree_id' => null]); skeeks\siteblocks\cache\DataTags::invalidate([skeeks\siteblocks\cache\DataTags::content((int) Fixture::$site->id, (int) Fixture::$news->id)]); }
        if ($i === 2) { $made['off'] = $truth[10]; $model = skeeks\cms\models\CmsContentElement::findOne($truth[10]); $model->active = 'N'; $model->save(false); }
    });
    $expected = [...$truth, $made[0]];
    sort($expected); $got = $shown; sort($got);
    same(array_values(array_diff($expected, [$made['off']])), $got, 'новая показана, выключенная — нет, остальные все');
    // Товары: обмен пишет мимо моделей. Продали следующий, потом сменили порядок всего каталога.
    $tag = "type=\"product\" view=\"m-product\" sort=\"own\" limit=\"3\"";
    $truth = $idsOf($see("type=\"product\" view=\"f-product\" sort=\"own\" limit=\"60\""));
    $shown = $walk($see($tag), function (int $i, array $shown) use ($truth, $db) {
        if ($i === 1) { $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'N'], ['id' => $truth[6]])->execute(); }
        if ($i === 2) { $db->createCommand('UPDATE {{%cms_content_element}} SET priority = 9 - priority WHERE id IN ('.implode(',', $truth).')')->execute(); }
    });
    same(array_values(array_diff($truth, [$truth[6]])), array_values(array_intersect($truth, $shown)), 'никто не пропал');
    same(13, count($shown), 'проданного нет, на его место встал следующий');
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'Y'], ['id' => $truth[6]])->execute();
    // Первая порция из кеша, а товар с тех пор добавили: он придёт последним, а не потеряется.
    Yii::$app->cache->flush();
    $html = $see($tag);
    $new = $good(40, ['priority' => -5]);
    ok(in_array($new, $shown = $walk($html), true) && count($shown) === count(array_unique($shown)), 'добавленный');
    $db->createCommand()->delete('{{%cms_content_element}}', ['id' => $new])->execute();
    Yii::$app->cache->flush();
});
test('more.page', function () use ($see, $content, $keyOf, $more, $idsOf, $walk, $B, $P, $db, $site) {
    view('m-page', 'content', ['item' => '<b>{{ item.name }}|{{ page.name }}|{{ section.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    $blog = Fixture::$trees["$site/blog"]->id;
    visit('blog');
    $inBlog = $idsOf($see("$content view=\"f-content\" section=\"blog\" limit=\"60\""));
    $html = $see("$content view=\"m-content\" section=\"current\" limit=\"3\"");
    visit();
    same($inBlog, $walk($html), 'current — раздел той страницы');
    visit('blog', Fixture::$ids['first']);
    [$same, $exclude, $named] = [$see("$content view=\"m-content\" filter-city=\"same\" limit=\"1\""), $see("$content view=\"m-content\" exclude=\"current\" limit=\"9\""), $see("$content view=\"m-page\" limit=\"3\"")];
    visit();
    $city = $idsOf($see("$content view=\"f-content\" filter-city=\"Химки\" limit=\"60\""));
    same($city, $walk($same), 'same');
    ok(!in_array(Fixture::$ids['first'], $walk($exclude), true), 'кроме открытой');
    ok(substr_count($more($keyOf($named), $idsOf($named))[1]['html'], '|Первая|Блог</b>') === 3, 'данные страницы');
    // Запись закрыли — страницы больше нет, и отбора по ней тоже. Блок без таких параметров от страницы не зависит.
    $plain = $see("$content view=\"m-content\" limit=\"3\"");
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'N'], ['id' => Fixture::$ids['first']])->execute();
    same([410, 410, 410, 200], [$more($keyOf($same), $idsOf($same))[0], $more($keyOf($exclude), $idsOf($exclude))[0], $more($keyOf($named), $idsOf($named))[0], $more($keyOf($plain), $idsOf($plain))[0]]);
    $db->createCommand()->update('{{%cms_content_element}}', ['active' => 'Y'], ['id' => Fixture::$ids['first']])->execute();
    visit('blog');
    $html = $see("$content view=\"m-content\" section=\"current\" limit=\"3\"");
    visit();
    $db->createCommand()->update('{{%cms_tree}}', ['active' => 'N'], ['id' => $blog])->execute();
    Yii::$app->cache->flush();
    same(410, $more($keyOf($html), $idsOf($html))[0], 'раздел закрыт');
    $db->createCommand()->update('{{%cms_tree}}', ['active' => 'Y'], ['id' => $blog])->execute();
    // Страница бренда.
    $brand = function (int $id) { $c = Yii::$app->createController('shop/brand/view')[0]; $c->action = $c->createAction('view'); $c->_model = ShopBrand::findOne($id); Yii::$app->controller = $c; };
    Yii::$app->cache->flush();
    $brand($B[3]);
    $html = $see('type="product" view="m-product" brand="current" limit="1"');
    visit();
    same([$P[9], $P[2]], $walk($html), 'товары открытого бренда');
    $db->createCommand()->update('{{%shop_brand}}', ['is_active' => 0], ['id' => $B[3]])->execute();
    same(410, $more($keyOf($html), $idsOf($html))[0], 'бренд выключили');
    $db->createCommand()->update('{{%shop_brand}}', ['is_active' => 1], ['id' => $B[3]])->execute();
});
test('more.template', function () use ($see, $content, $keyOf, $more, $idsOf) {
    fragment('m-frag', '<i>{{ text }}</i>', ['text' => 'string'], '.m-frag { color: red }');
    view('m-ver', 'content', ['item' => '<b>{% if loop.index > 5 %}{% render "m-frag", text: item.name %}{% endif %}{{ item.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    $tag = "$content view=\"m-ver\" limit=\"3\"";
    $html = $see($tag);
    $files = implode(' ', array_merge(...array_map('array_keys', (fn () => $this->files)->call((fn () => $this->stylesheets)->call(Yii::$app->siteBlocks)))));
    ok(!str_contains($html, '<i>') && str_contains($files, 'm-frag-'), "стили фрагмента, который нужен только порции, уже на странице: $files");
    ok(str_contains($more($keyOf($html), $idsOf($html))[1]['html'], '<i>'), 'фрагмент в порции');
    fragment('m-frag', '<u>{{ text }}</u>', ['text' => 'string']);
    same([410, []], $more($keyOf($html), $idsOf($html)), 'фрагмент другой');
    $html = $see($tag);
    same(200, $more($keyOf($html), $idsOf($html))[0]);
    view('m-ver', 'content', ['item' => '<b>НОВЫЙ {{ item.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    same([410, []], $more($keyOf($html), $idsOf($html)), 'редакция другая');
    $html = $see($tag);
    $store = Fixture::page()->views();
    $store->setActive($store->find('m-ver'), false);
    same([410, []], $more($keyOf($html), $idsOf($html)), 'шаблон сняли');
    $store = Fixture::page()->views();
    $store->setActive($store->find('m-ver'), true);
    same(200, $more($keyOf($html), $idsOf($html))[0]);
    // Срок блока вышел, пока страница была открыта.
    $until = skeeks\siteblocks\SiteTime::format(time() + 86400, 'Y-m-d');
    $html = $see("$content view=\"m-content\" limit=\"3\" until=\"$until\"");
    same([200, 410], [$more($keyOf($html), $idsOf($html))[0], $more($keyOf($html), $idsOf($html), 1, ['at' => time() + 3 * 86400])[0]]);
});
test('more.private', function () use ($see, $keyOf, $more, $idsOf, $add, $site, $shop) {
    view('m-price', 'product', ['item' => '<b>{{ item.name }} {{ item.price }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    $discount = $add('shop_discount', ['cms_site_id' => $site, 'name' => 'Купон', 'is_active' => 1, 'value' => 50, 'value_type' => 'P', 'currency_code' => 'RUB', 'assignment_type' => 'product', 'priority' => 2, 'is_last' => 0, 'max_discount' => 0]);
    $order = $add('shop_order', ['cms_site_id' => $site, 'currency_code' => 'RUB', 'status_at' => time(), 'delivery_floor' => '', 'delivery_apartment_number' => '', 'delivery_comment' => '', 'code' => Yii::$app->security->generateRandomString()]);
    $add('shop_order2discount_coupon', ['order_id' => $order, 'discount_coupon_id' => $add('shop_discount_coupon', ['shop_discount_id' => $discount, 'coupon' => 'MO'.Fixture::$key, 'is_active' => 1])]);
    $buyer = $add('shop_user', ['cms_site_id' => $site, 'shop_order_id' => $order]);
    $as = function (bool $isBuyer, callable $do) use ($shop, $buyer) { $GLOBALS['moreVisitor'] = $isBuyer ? fn () => $shop->setCart(ShopUser::findOne($buyer)) : null; try { return $do(); } finally { $GLOBALS['moreVisitor'] = null; } };
    foreach ([[false, true, false], [true, false, true]] as $order) {
        Yii::$app->cache->flush();
        $pages = [];
        foreach ($order as $isBuyer) {
            $html = $as($isBuyer, fn () => $see('type="product" view="m-price" limit="3" sort="name"'));
            $pages[(int) $isBuyer] = [$keyOf($html), $idsOf($html)];
            $text = $as($isBuyer, fn () => $more(...$pages[(int) $isBuyer]))[1]['html'];
            same([!$isBuyer, $isBuyer], [(bool) preg_match('~1\s00\d~u', $text), (bool) preg_match('~\b50\d~u', $text)], ($isBuyer ? 'покупатель' : 'гость').': '.$text);
        }
        same($pages[0][0], $pages[1][0], 'ключ от посетителя не зависит');
        ok((bool) preg_match('~1\s00\d~u', $as(false, fn () => $more(...$pages[1]))[1]['html']), 'ключ покупателя у гостя — цены гостя');
    }
});
test('more.cache', function () use ($see, $content, $keyOf, $more, $idsOf, $tagOf) {
    view('m-cost', 'product', ['item' => '<b>{{ item.name }} {{ item.price }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    $rows = fn (): int => count((function () { return $this->_cache; })->call(Yii::$app->cache));
    foreach (['content' => $content, 'product' => 'type="product"'] as $source => $tag) {
        Yii::$app->cache->flush();
        $html = $see("$tag view=\"m-$source\" limit=\"3\"");
        [$key, $shown] = [$keyOf($html), $idsOf($html)];
        $more($key, $shown);
        $next = $more($key, $shown);
        $few = queries(fn () => $more($key, $shown));
        ok(!array_filter($few, fn ($q) => preg_match('~ORDER BY .*(priority|show_counter)~', $q)), "$source: вторая такая же порция список не собирает: ".implode("\n", $few));
        $was = $rows();
        $all = $idsOf($see("$tag view=\"f-$source\" limit=\"60\""));
        $was = $rows();
        foreach ([[...$shown, 999999], array_slice($all, 4, 3), [$all[0]], [$all[5], $all[1]], range(5000000, 5000100)] as $i => $list) { same(200, $more($key, $list)[0]); }
        $more($key, $shown, 2); $more($key, [...$shown, ...$idsOf($next[1]['html'])], 2); $more($key, array_slice($all, 0, 4));
        same($was + 1, $rows(), "$source: поддельные перечни в кеш не ложатся, «назад» из начала — ложится");
        same($idsOf($next[1]['html']), $idsOf($more($key, $shown)[1]['html']));
    }
    // Цену сменил обмен, мимо моделей: готовая порция собирается заново.
    $html = $see('type="product" view="m-cost" limit="3" sort="name"');
    [$key, $shown] = [$keyOf($html), $idsOf($html)];
    $ids = $idsOf($more($key, $shown)[1]['html']);
    ok(!str_contains($more($key, $shown)[1]['html'], '777'), 'прежняя цена');
    Yii::$app->db->createCommand()->update('{{%shop_product_price}}', ['price' => 777], ['product_id' => $ids[1]])->execute();
    ok(str_contains($more($key, $shown)[1]['html'], '777'), 'новая цена');
});
test('more.limit', function () use ($see, $keyOf, $idsOf, $more, $walk, $db, $site) {
    $tree = Fixture::$trees["$site/uslugi/design"]->id;
    $rows = [];
    for ($i = 1; $i <= 625; $i++) { $rows[] = [Fixture::$news->id, $site, "big-$i", 'Y', time() - 100, "Много $i", $tree, '', '']; }
    $db->createCommand()->batchInsert('{{%cms_content_element}}', ['content_id', 'cms_site_id', 'code', 'active', 'published_at', 'name', 'tree_id', 'meta_title', 'seo_h1'], $rows)->execute();
    Yii::$app->cache->flush();
    try {
        $tag = 'type="content" content="'.Fixture::$news->code.'" section="uslugi/design" view="m-content"';
        $shown = $walk($see("$tag limit=\"50\""));
        same([600, 600], [count($shown), count(array_unique($shown))], 'до предела и без повторов');
        $html = $see("$tag limit=\"7\"");
        $all = $more($keyOf($html), $idsOf($html), 999)[1];
        same([593, false], [$all['count'], $all['more']], 'возврат — тоже не дальше предела');
        $check = new ReflectionMethod(SiteBlocks::class, 'listAdvice');
        $page = Fixture::page();
        $advice = fn (string $more) => array_column($check->invoke($page, SiteBlocks::tagsOf("<sx-block $tag $more></sx-block>")[0], $page->source('content')), 0);
        same([['part.more.limit'], ['part.more.limit'], []], [$advice('limit="50"'), $advice('limit="50" skip="20"'), $advice('limit="50" skip="30"')], 'автору сказано, покупателю — нет');
    } finally {
        $db->createCommand()->delete('{{%cms_content_element}}', ['tree_id' => $tree])->execute();
        Yii::$app->cache->flush();
    }
});
test('more.check', function () use ($content) {
    $codes = fn (string $source, array $parts, array $with = []) => array_values(array_unique(array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts($source, $parts + ['item' => '<b>{{ item.name }}</b>', 'empty' => ''], $with))));
    $ok = '<div>{{ items }}{% part "more" %}</div>';
    foreach (['content', 'section', 'product', 'brand', 'collection'] as $source) { same([], $codes($source, ['wrapper' => $ok]), $source); }
    foreach (['menu', 'contacts', 'stats'] as $source) { same(['part.source'], $codes($source, ['item' => '1', 'wrapper' => $ok]), $source); }
    same(['part.twice'], $codes('content', ['wrapper' => '<div>{{ items }}{% part "more" %}{% part "more" %}</div>']));
    ok($codes('content', ['wrapper' => '<div>{% for i in (1..2) %}{% part "more" %}{% endfor %}{{ items }}</div>']) !== [], 'в цикле');
    same(['part.more.items'], $codes('content', ['wrapper' => '<div><p>{{items}}</p>{{ items }}{% part "more" %}</div>']));
    ok($codes('content', ['wrapper' => '<div>{{ count }}{% part "more" %}</div>']) !== [], 'без элементов');
    same(['part.more.slider'], $codes('content', ['wrapper' => $ok, 'css' => '.a { scroll-snap-type: x mandatory }']));
    foreach (['<div data-slider="x">{{ items }}{% part "more" %}</div>', '<div class="my swiper">{{ items }}{% part "more" %}</div>'] as $wrapper) { same(['part.more.slider'], $codes('product', ['wrapper' => $wrapper])); }
    ok(in_array('part.more.block', $codes('content', ['item' => '<b>{{ item.name }}<sx-block type="menu" view="m-menu">x</sx-block></b>', 'wrapper' => $ok]), true), 'блок в карточке');
    ok($codes('content', ['item' => '<b>{{ item.name }}{% part "more" %}</b>', 'wrapper' => '']) !== [], 'в карточке');
    same(['part.more.ids'], $codes('content', ['wrapper' => $ok], ['content' => Fixture::$news->code, 'ids' => '1,2,3']), 'ids целиком');
    same([], $codes('content', ['wrapper' => $ok], ['content' => Fixture::$news->code, 'ids' => '1,2,3', 'limit' => '2']));
    foreach (['header', 'footer'] as $area) { ok(str_contains(implode(' ', Fixture::page()->checkArea($area, ['item' => '<div>{% part "more" %}</div>'])), 'обёртке'), $area); }
    ok(str_contains(implode(' ', Fixture::page()->checkPage(['item' => '<h1>x</h1>{% part "more" %}'])), 'обёртке'), 'страница записи');
    ok(!str_contains(implode(' ', array_map('strval', Fixture::page()->checkText("<sx-block $content view=\"m-content\" limit=\"100\"></sx-block>", 'text'))), 'НЕТ') && str_contains(implode(' ', array_map('strval', Fixture::page()->checkText("<sx-block $content view=\"m-content\" limit=\"100\"></sx-block>", 'text'))), 'limit'), 'порция — обычный limit');
});
test('more.parts', function () use ($see, $content, $keyOf, $more, $idsOf) {
    view('m-choice', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "choices", field: "city" %}{{ items }}{% part "more" %}</div>']);
    view('m-plain', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "choices", field: "city" %}{{ items }}</div>']);
    $tag = "$content sort=\"own\"";
    $html = $see("$tag view=\"m-choice\" limit=\"1\"");
    ok((bool) preg_match('~class="sx-part-choices"[^>]* hidden>~', $html) && str_contains($html, 'data-sx-choice-key="=Химки"'), 'место для кнопок ждёт порцию: '.$html);
    $data = $more($keyOf($html), $idsOf($html), 20)[1];
    $labels = array_column($data['choices'], 1);
    sort($labels);
    same(['Рязань', 'Тверь', 'Химки'], $labels);
    preg_match_all('~data-sx-choice="([\d,]+)"~', $see("$tag view=\"m-plain\" limit=\"60\""), $m);
    $truth = array_diff(array_map('intval', explode(',', implode(',', $m[1]))), $idsOf($html));
    $got = array_merge(...array_column($data['choices'], 3));
    sort($truth); sort($got);
    same($truth, $got, 'у каждой записи порции своё значение');
    foreach (['limit="20"', 'limit="14"'] as $all) { same($see("$tag view=\"m-plain\" $all"), str_replace('m-choice', 'm-plain', $see("$tag view=\"m-choice\" $all")), 'всё выведено — кнопки выбора прежние'); }
    ok(!str_contains($see("$tag view=\"m-plain\" limit=\"3\""), 'choice-key'), 'без more признаков нет');
});
test('more.api', function () use ($content, $keyOf) {
    person();
    $about = call('cms_view_source_get', ['source' => 'product']);
    same(['more'], array_keys($about['wrapper_parts']['parts']));
    same(['map', 'choices', 'more'], array_keys(call('cms_view_source_get', ['source' => 'content'])['wrapper_parts']['parts']));
    ok(!isset(call('cms_view_source_get', ['source' => 'menu'])['wrapper_parts']), 'у меню частей нет');
    call('cms_view_draft_save', ['code' => 'api-more', 'source' => 'product', 'parts' => ['item' => '<b>{{ item.name }}</b>', 'wrapper' => $about['wrapper_parts']['example']]]);
    ok(call('cms_view_validate', ['code' => 'api-more'])['valid'], 'образец годится');
    $shown = call('cms_view_preview', ['code' => 'api-more', 'with' => ['limit' => '3']]);
    $html = json_encode($shown['html'], 256 | 64);
    ok(str_contains($html, 'Показать ещё') || str_contains($html, 'sx-part-more'), $html);
    ok(!str_contains($html, 'data-sx-more'), 'ключа в просмотре через API нет');
    Yii::$app->user->setIdentity(null);
});
test('more.preview', function () use ($see, $content, $keyOf, $more, $idsOf) {
    $store = Fixture::page()->views();
    $view = view('m-draft', 'content', ['item' => '<b>САЙТ {{ item.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>']);
    $version = $store->addVersion($view, ['item' => '<b>ЧЕРНОВИК {{ item.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "more" %}</div>', 'empty' => '']);
    $config = ['isolated' => true, 'drafts' => [(int) $view->id => (int) $version->id], 'moreUrl' => '/cmsSiteBlocks/more?sx-preview=x'];
    $html = $see("$content view=\"m-draft\" limit=\"3\"", $config);
    ok(str_contains($html, 'ЧЕРНОВИК') && str_contains($html, 'sx-preview=x'), $html);
    ok(str_contains($more($keyOf($html), $idsOf($html), 1, $config)[1]['html'], 'ЧЕРНОВИК'), 'порция того же черновика');
    same([410, []], $more($keyOf($html), $idsOf($html)), 'без ссылки просмотра черновика нет');
    $html = $see("$content view=\"m-draft\" limit=\"3\"", ['sandbox' => true] + $config);
    ok(str_contains($html, 'aria-disabled="true"') && $keyOf($html) === null && str_contains($html, ' data-sx-problem>В просмотре черновика кнопка не работает'), 'из песочницы к сайту не обратиться: кнопка не работает и говорит об этом');
});
Yii::$app->cms->cmsSite = $wasSite;
Yii::$app->controller = null;
