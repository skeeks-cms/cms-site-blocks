<?php
// Дополнительные поля «Бренд» и «Коллекция» (LinkSource, сами поля — в skeeks/cms-shop) и обязательные поля в API (skeeks/cms-mcp).
// Вывод и отбор сверяются с независимым перебором: $truth() читает таблицы построчно и собирает ответ сама.
use skeeks\cms\models\{CmsContentElement, CmsTree};
use skeeks\cms\shop\properties\{BrandPropertyType, CollectionPropertyType};
use skeeks\siteblocks\mcp\Examples;

require_once __DIR__.'/key.php';
$db = Yii::$app->db;
$key = Fixture::$key;
$site = (int) Fixture::$site->id;
$sql = fn (string $text) => $db->createCommand($text)->execute();
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
$sql("INSERT IGNORE INTO shop_site (id) VALUES ($site)");
$sql("UPDATE shop_site SET is_show_product_no_price=1, is_show_product_only_quantity=0 WHERE id=$site");
Fixture::$site = skeeks\cms\shop\models\CmsSite::findOne($site);
$wasSite = Yii::$app->cms->cmsSite;
Yii::$app->cms->cmsSite = Fixture::$site;
Fixture::enter(Fixture::$site);
person('Анна');
$rights = new TestKey([...SCOPES, 'cms.shop.product.read', 'cms.shop.product.write', 'cms.shop.catalog_reference.read']);
/** Новый вызов API: память ядра об описаниях полей живёт до конца запроса. */
$api = function (string $tool, array $arguments = []) use ($rights, $db): array {
    CmsContentElement::$_relatedProperties = [];
    // Привязку полей соседние процессы пишут в один промежуток таблицы и встретились бы во взаимной блокировке.
    $isShared = str_contains($tool, '_property_create');
    $isShared && $db->createCommand("SELECT GET_LOCK('sx-fields', 30)")->queryScalar();
    try {
        return call($tool, $arguments, $rights);
    } finally {
        $isShared && $db->createCommand("SELECT RELEASE_LOCK('sx-fields')")->queryScalar();
    }
};
$no = function (string $tool, array $arguments) use ($api, $db): string {
    $rows = fn () => $db->createCommand('SELECT (SELECT COUNT(*) FROM cms_content_element), (SELECT COUNT(*) FROM cms_tree), (SELECT COUNT(*) FROM cms_content_element_property), (SELECT COUNT(*) FROM cms_tree_property)')->queryOne();
    $was = $rows();
    try {
        $api($tool, $arguments);
    } catch (yii\base\Exception $error) {
        // Соседние процессы пишут в те же таблицы, но не удаляют: лишнее этого вызова видно по его сайту.
        return $error->getMessage();
    }
    throw new Exception("не отказано: $tool ".json_encode($arguments, JSON_UNESCAPED_UNICODE));
};
$sql("INSERT IGNORE INTO cms_country (alpha2, alpha3, iso, phone_code, domain, name) VALUES ('IT', 'ITA', '380', '39', '.it', 'Италия')");
$italy = (string) $db->createCommand("SELECT name FROM cms_country WHERE alpha2='IT'")->queryScalar();
$brand = fn (string $name, string $code, array $row = []) => $add('shop_brand', $row + ['name' => $name, 'code' => "$key-$code", 'is_active' => 1, 'priority' => 100]);
$B = ['Керама' => $brand('Керама', 'kerama', ['logo_image_id' => Fixture::$image, 'country_alpha2' => 'IT', 'website_url' => 'https://kerama.example', 'description_short' => '<p>О <b>марке']), 'Витра' => $brand('Витра', 'Vitra'), 'Идис' => $brand('Идис <b>', 'iddis'),
    'НЕЛЬЗЯвыкл' => $brand('НЕЛЬЗЯвыкл', 'off', ['is_active' => 0]), 'НЕЛЬЗЯудалён' => $brand('НЕЛЬЗЯудалён', 'gone')];
// Код из одних цифр, который совпал с номером другого бренда.
$B['Цифры'] = $add('shop_brand', ['name' => 'Цифры', 'code' => (string) $B['Витра'], 'is_active' => 1]);
$B['Число'] = $add('shop_brand', ['name' => 'Число', 'code' => '9'.random_int(100000000, 999999999), 'is_active' => 1]);
$numeric = (string) $db->createCommand("SELECT code FROM shop_brand WHERE id={$B['Число']}")->queryScalar();
$C = ['Осло' => $add('shop_collection', ['name' => 'Осло', 'code' => "$key-oslo", 'is_active' => 1, 'shop_brand_id' => $B['Керама'], 'cms_image_id' => Fixture::$image, 'show_counter' => 0]),
    'Рига' => $add('shop_collection', ['name' => 'Рига', 'code' => "$key-riga", 'is_active' => 1, 'shop_brand_id' => $B['НЕЛЬЗЯвыкл'], 'show_counter' => 0])];
$dealers = $api('cms_content_create', ['name' => 'Дилеры', 'code' => "$key-dealers"])['id'];
$field = fn (string $code, string $component, array $more = []) => $api('cms_content_property_create', $more + ['name' => "Поле $code", 'code' => $code, 'component' => $component, 'content_ids' => [$dealers]]);
$multi = ['component_settings' => ['fieldElement' => 'selectMulti']];
$old = 'skeeks\cms\relatedProperties\propertyTypes\PropertyType';
$F = ['brands' => $field('brands', BrandPropertyType::class, $multi)['id'], 'main' => $field('mainBrand', BrandPropertyType::class)['id'], 'sets' => $field('sets', CollectionPropertyType::class, $multi)['id'],
    // Поля прежних видов: в них лежат такие же номера.
    'record' => $field('record', $old.'Element', ['component_settings' => ['content_id' => (string) $dealers]])['id'], 'place' => $field('place', $old.'Tree')['id']];
$made = 0;
$dealer = function (string $name, array $properties = [], array $more = []) use ($api, $dealers): int {
    return $api('cms_content_element_create', $more + ['content_id' => $dealers, 'name' => $name, 'publish' => true, 'properties' => $properties])['id'];
};
$list = fn (string $more = '', string $view = 'bf') => "type=\"content\" content=\"$key-dealers\" view=\"$view\" sort=\"name\" limit=\"60\" $more";
$shown = fn (string $html) => show($html);
view('bf', 'content', ['item' => '{{ item.name }}:{% for b in item.props.brands %}{{ b.name }},{% endfor %} ', 'wrapper' => '<b>{{ items }}</b>', 'empty' => 'пусто']);
$text = fn (string $more = '') => trim(strip_tags(show(block($list($more)))));
$name = fn (string $brand) => htmlspecialchars($brand);

test('bfields.api', function () use ($api, $no, $B, $C, $key, $numeric, $dealers, $db, $F, $dealer) {
    $new = fn ($value, string $code = 'brands') => $api('cms_content_element_create', ['content_id' => $dealers, 'name' => 'Проба', 'properties' => [$code => $value]])['properties'][$code];
    same([$B['Витра'], $B['Керама']], $new(["$key-VITRA", $B['Керама'], "$key-vitra"]), 'код без учёта регистра, номер, повтор; порядок сохранён');
    same([$B['Керама']], $new("$key-kerama"), 'одно значение списку');
    same([$B['Керама']], $new((string) $B['Керама']), 'номер строкой');
    same([$B['Число']], $new([$numeric]), 'код из цифр');
    same([$B['Витра']], $new([$B['Витра']]), 'номер числом: код другого бренда ни при чём');
    same([$B['НЕЛЬЗЯвыкл']], $new(["$key-off"]), 'выключенный в поле стоять может');
    same($B['Витра'], $new("$key-vitra", 'mainBrand'));
    same($B['Витра'], $new(["$key-vitra"], 'mainBrand'), 'список из одного');
    same([null, null, []], [$new(null, 'mainBrand'), $new('', 'mainBrand'), $new([])]);
    same([$C['Рига'], $C['Осло']], $new(["$key-riga", $C['Осло']], 'sets'));
    $refuse = fn ($value, string $code = 'brands') => $no('cms_content_element_create', ['content_id' => $dealers, 'name' => "НЕЛЬЗЯ $key", 'properties' => [$code => $value]]);
    ok(str_contains($error = $refuse([(string) $B['Витра']]), 'укажите номер числом') && str_contains($error, "{$B['Витра']} — ") && str_contains($error, "{$B['Цифры']} — "), $error);
    ok(str_contains($error = $refuse(["$key-kerama", "$key-keramo"]), "«$key-keramo» в магазине не найден") && str_contains($error, "{$B['Керама']} — $key-kerama «Керама»") && str_contains($error, 'shop_brand_list'), $error);
    ok(str_contains($error = $refuse("$key витра"), "$key-Vitra «Витра»"), $error);
    ok(str_contains($error = $refuse(["$key-vitra", "$key-kerama"], 'mainBrand'), 'в поле одно значение') && str_contains($error, 'selectMulti'), $error);
    ok(str_contains($error = $refuse(999999999), 'не найден'), $error);
    ok(str_contains($error = $refuse(['id' => [1]]), 'ожидается бренд') && str_contains($refuse(true), 'ожидается бренд'), $error);
    ok(str_contains($error = $refuse("$key-осло", 'sets'), 'не найдена') && str_contains($error, 'shop_collection_list'), $error);
    same('0', (string) $db->createCommand("SELECT COUNT(*) FROM cms_content_element WHERE name='НЕЛЬЗЯ $key'")->queryScalar(), 'после отказа записи нет');
    $id = $dealer('Правка', ['brands' => ["$key-vitra"], 'mainBrand' => "$key-kerama"]);
    ok(str_contains($no('cms_content_element_update', ['id' => $id, 'name' => 'НЕЛЬЗЯ', 'properties' => ['brands' => 'net-takogo']]), 'Ничего не изменено'), 'правка');
    $row = $api('cms_content_element_get', ['id' => $id]);
    same(['Правка', [$B['Витра']], $B['Керама']], [$row['name'], $row['properties']['brands'], $row['properties']['mainBrand']]);
    same([$B['Идис'], $B['Витра']], $api('cms_content_element_update', ['id' => $id, 'properties' => ['brands' => ["$key-iddis", "$key-vitra"]]])['properties']['brands'], 'новый порядок');
    same([$B['Идис'], $B['Витра']], $api('cms_content_element_get', ['id' => $id])['properties']['brands'], 'и из базы');
    same([], $api('cms_content_element_update', ['id' => $id, 'properties' => ['brands' => []]])['properties']['brands'], 'снять');
    // На эти два столбца смотрят внешние связи базы: чужого номера в них быть не должно.
    same('0', (string) $db->createCommand('SELECT COUNT(*) FROM cms_content_element_property WHERE property_id IN ('.implode(',', [$F['brands'], $F['main'], $F['sets']]).') AND (value_element_id IS NOT NULL OR value_enum_id IS NOT NULL)')->queryScalar());
    // Что это за поле и как его задать — в перечне видов, в описании поля и у самой записи.
    $kinds = array_column($api('cms_content_property_component_list')['items'], null, 'id');
    same(['V', 'C'], [$kinds[BrandPropertyType::class]['value_type'], $kinds[CollectionPropertyType::class]['value_type']]);
    ok(str_contains($kinds[BrandPropertyType::class]['value_hint'], 'selectMulti') && !isset($kinds['skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText']['value_hint']), 'подсказка вида');
    foreach ([$api('cms_content_property_get', ['id' => $F['brands']]), array_column($row['property_definitions'], null, 'code')['brands']] as $about) {
        ok(str_contains($about['value_hint'], 'shop_brand_list') && str_contains($about['value_hint'], 'массивом'), 'подсказка поля');
    }
    ok(!str_contains($api('cms_content_property_get', ['id' => $F['main']])['value_hint'], 'массивом'), 'одно значение');
    same(true, $api('cms_content_element_validate', ['content_id' => $dealers, 'name' => 'x', 'properties' => ['brands' => "$key-vitra"]])['valid']);
    $check = $api('cms_content_element_validate', ['content_id' => $dealers, 'name' => 'x', 'properties' => ['brands' => 'net']]);
    ok(!$check['valid'] && str_contains($check['property_errors']['brands'][0], 'не найден'), 'проверка отвечает то же');
    $db->createCommand()->delete('{{%cms_content_element}}', ['content_id' => $dealers])->execute();
});

$truth = function (array $refs) use ($db, $dealers, $site, $F): string {
    $brands = array_column($db->createCommand('SELECT id, name, code, is_active FROM shop_brand')->queryAll(), null, 'id');
    $rows = $db->createCommand("SELECT id, name, active FROM cms_content_element WHERE content_id=$dealers AND cms_site_id=$site")->queryAll();
    $values = [];
    foreach ($db->createCommand("SELECT * FROM cms_content_element_property WHERE property_id={$F['brands']} ORDER BY id")->queryAll() as $row) {
        $values[$row['element_id']][] = $row['value'];
    }
    usort($rows, fn ($a, $b) => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);
    $result = '';
    foreach ($rows as $row) {
        $own = $values[$row['id']] ?? [];
        if ($row['active'] === 'Y' && (!$refs || array_intersect($refs, $own))) {
            $result .= $row['name'].':'.implode('', array_map(fn ($id) => ($brands[$id]['is_active'] ?? 0) ? htmlspecialchars($brands[$id]['name']).',' : '', $own)).' ';
        }
    }

    return trim($result) ?: 'пусто';
};
/** Дилеры со случайными брендами: одни на все испытания, и на отдельно запущенное тоже. */
$seed = function () use ($dealer, $B, $db, &$made): void {
    if ($made++) {
        return;
    }
    mt_srand(33);
    $pool = array_values(array_diff_key($B, ['Цифры' => 1]));
    for ($i = 0; $i < 25; $i++) {
        $keys = (array) array_rand($pool, mt_rand(1, 4));
        shuffle($keys);
        $dealer(sprintf('д%02d', $i), $i % 6 ? ['brands' => array_map(fn ($k) => $pool[$k], $keys)] : [], ['publish' => $i % 7 !== 3]);
    }
    $db->createCommand()->delete('{{%shop_brand}}', ['id' => $B['НЕЛЬЗЯудалён']])->execute();
};
test('bfields.truth', function () use ($seed, $dealer, $text, $truth, $B, $C, $key, $db, $dealers, $F, $add) {
    $seed();
    // Тот же номер в поле-записи, поле-разделе и в поле другого вида: бренд он значит только в своём поле.
    $wrong = $dealer('д90');
    foreach (['record', 'place', 'sets'] as $other) {
        $add('cms_content_element_property', ['element_id' => $wrong, 'property_id' => $F[$other], 'value' => (string) $B['Керама'], 'value_enum' => $B['Керама'], 'value_string' => (string) $B['Керама'], 'value_num' => 1]);
    }
    Yii::$app->cache->flush();
    foreach (['' => [], "filter-brands=\"$key-kerama\"" => ['Керама'], "filter-brands=\"$key-KERAMA|{$B['Идис']}\"" => ['Керама', 'Идис'], "filter-BRANDS=\"$key-vitra\"" => ['Витра']] as $more => $names) {
        same($truth(array_map(fn ($one) => (string) $B[$one], $names)), $text($more), $more);
    }
    ok(!str_contains($all = $text(), 'НЕЛЬЗЯ') && str_contains($all, 'Идис &lt;b&gt;'), 'выключенный и удалённый пропущены: '.$all);
    same('пусто', $text("filter-sets=\"{$C['Осло']}\""), 'коллекций ни у кого нет');
    // Код из цифр, совпавший с чужим номером: в отборе код важнее, как у параметра brand.
    same('пусто', $text("filter-brands=\"{$B['Витра']}\""));
    same('пусто', $text("filter-mainbrand=\"$key-kerama\""));
});
test('bfields.fresh', function () use ($seed, $text, $truth, $sql, $B, $key, $list, $C, $dealer, $italy) {
    $seed();
    $last = function () { $all = Fixture::page()->results(); return end($all); };
    Yii::$app->cache->flush();
    $see = function (string $view, string $more = '') use ($list): array {
        $page = Fixture::page();
        $html = trim(strip_tags(show(block($list($more, $view)), $page)));
        $results = $page->results();

        return [$html, end($results)->cached];
    };
    [$was] = $see('bf');
    same([$was, true], $see('bf'), 'второй показ из кеша');
    // Правки мимо моделей: обмен, прямой запрос.
    foreach (["name='Новое имя'" => 'имя', 'is_active=0' => 'выключение', 'is_active=1' => 'включение', "name='Керама'" => 'обратно'] as $set => $what) {
        $sql("UPDATE shop_brand SET $set WHERE id={$B['Керама']}");
        same([$truth([]), !in_array($what, ['имя', 'выключение'], true)], $see('bf'), $what); // прежний вид вернулся — и готовый блок годится
    }
    $id = $dealer('яя', ['mainBrand' => "$key-kerama", 'sets' => ["$key-oslo", "$key-riga"]]);
    view('bf-all', 'content', ['item' => '{% if item.props.mainBrand %}{{ item.props.mainBrand.id }};{{ item.props.mainBrand.code }};{{ item.props.mainBrand.url }};{{ item.props.mainBrand.country }};{{ item.props.mainBrand.site_url }};{{ item.props.mainBrand.intro | raw }};{{ item.props.mainBrand.logo.src }};{{ item.props.mainBrand.products_count }}/{{ item.props.mainBrand.collections_count }}{% endif %}']);
    [$html] = $see('bf-all', "filter-mainbrand=\"$key-kerama\"");
    ok(preg_match("~^{$B['Керама']};$key-kerama;/$key-kerama-b{$B['Керама']};$italy;https://kerama\\.example;\\s*О марке;[^;]+\\.(jpg|jpeg|png|webp);0/0$~u", $html) === 1, $html);
    foreach (["country_alpha2=NULL" => ";;https", "website_url='https://new.example'" => 'https://new.example', "description_short='Иначе'" => ';Иначе;', 'logo_image_id=NULL' => ';;0/0'] as $set => $says) {
        $sql("UPDATE shop_brand SET $set WHERE id={$B['Керама']}");
        ok(str_contains($html = $see('bf-all', "filter-mainbrand=\"$key-kerama\"")[0], $says), "$set: $html");
    }
    view('bf-c', 'content', ['item' => '{% for c in item.props.sets %}{{ c.name }}/{{ c.brand.name }}/{{ c.brand.country }}/{{ c.images.size }}/{% for l in c.labels %}{{ l.text }}{% endfor %};{% endfor %}']);
    same('Осло/Керама//1/;Рига///0/;', $see('bf-c', "filter-sets=\"$key-oslo\"")[0], 'бренд коллекции: без товаров виден, выключенный — нет');
    $sql("UPDATE shop_brand SET name='Дальний' WHERE id={$B['Керама']}");
    same('Осло/Дальний//1/;Рига///0/;', $see('bf-c', "filter-sets=\"$key-oslo\"")[0], 'имя бренда коллекции');
    $sql("INSERT INTO shop_collection_sticker (name, color, priority) VALUES ('Хит$key', '#fff', 1)");
    $sticker = (int) Yii::$app->db->lastInsertID;
    $sql("INSERT INTO shop_collection2sticker (shop_collection_id, shop_collection_sticker_id) VALUES ({$C['Осло']}, $sticker)");
    same("Осло/Дальний//1/Хит$key;Рига///0/;", $see('bf-c', "filter-sets=\"$key-oslo\"")[0], 'метка');
    $sql("INSERT INTO shop_collection2image (shop_collection_id, storage_file_id) SELECT {$C['Рига']}, ".Fixture::$image);
    same("Осло/Дальний//1/Хит$key;Рига///1/;", $see('bf-c', "filter-sets=\"$key-oslo\"")[0], 'фото');
    $sql("UPDATE shop_brand SET name='Керама', country_alpha2='IT', logo_image_id=".Fixture::$image." WHERE id={$B['Керама']}");
    CmsContentElement::findOne($id)->delete();
});
test('bfields.filter', function () use ($seed, $sql, $B, $key, $list) {
    // Шаблон брендов не выводит, но отобран по ним: код отдали другому бренду, потом бренд выключили.
    $seed();
    view('bf-only', 'content', ['item' => '{{ item.name }} ', 'wrapper' => '<b>{{ items }}</b>', 'empty' => 'пусто']);
    $see = fn () => trim(strip_tags(show(block($list("filter-brands=\"$key-iddis\"", 'bf-only')))));
    Yii::$app->cache->flush();
    $was = $see();
    same($was, $see());
    $sql("UPDATE shop_brand SET code=IF(id={$B['Идис']}, '$key-Vitra', '$key-iddis') WHERE id IN ({$B['Идис']}, {$B['Витра']})");
    $now = $see();
    ok($was !== '' && $now !== $was, "$was / $now");
    $sql("UPDATE shop_brand SET is_active=0 WHERE id={$B['Витра']}");
    same('ЗАПАСНОЙ', $see(), 'выключенный бренд: ошибка, а не прежний список');
    $sql("UPDATE shop_brand SET is_active=1, code=IF(id={$B['Идис']}, '$key-iddis', '$key-Vitra') WHERE id IN ({$B['Идис']}, {$B['Витра']})");
    Yii::$app->cache->flush();
    same($was, $see());
});
test('bfields.counts', function () use ($add, $B, $key, $list, $dealer, $site) {
    $id = $dealer('яя', ['mainBrand' => "$key-kerama"]);
    view('bf-n', 'content', '{{ item.props.mainBrand.products_count }}');
    $content = (int) Yii::$app->shop->contentProducts->id;
    $count = function () use ($list, $key) { Yii::$app->cache->flush(); return trim(strip_tags(show(block($list("filter-mainbrand=\"$key-kerama\"", 'bf-n'))))); };
    same('0', $count());
    foreach ([$site, (int) Fixture::$other->id] as $where) {
        $product = $add('cms_content_element', ['name' => 'Товар', 'content_id' => $content, 'cms_site_id' => $where, 'active' => 'Y', 'published_at' => 1, 'tree_id' => Fixture::$trees["$where/blog"]->id, 'code' => 't', 'meta_title' => '', 'seo_h1' => '']);
        $add('shop_product', ['id' => $product, 'product_type' => 'simple', 'brand_id' => $B['Керама'], 'quantity' => 1]);
    }
    same('1', $count(), 'товары этого сайта, а не всех');
    CmsContentElement::findOne($id)->delete();
});
/** Открывает страницу бренда или коллекции, как контроллер магазина. */
$open = function (?string $class, ?object $model): void {
    visit();
    if ($class) {
        $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $controller->_model = $model;
        $controller->action = new yii\base\InlineAction('view', $controller, 'actionView');
        Yii::$app->controller = $controller;
    }
};
test('bfields.page', function () use ($seed, $open, $text, $truth, $B, $C, $key, $dealer, $list, $dealers) {
    $seed();
    [$brandPage, $setPage] = [skeeks\cms\shop\controllers\BrandController::class, skeeks\cms\shop\controllers\CollectionController::class];
    $brandModel = fn (string $name) => skeeks\cms\shop\models\ShopBrand::findOne($B[$name]);
    $why = fn (string $more) => reason(block($list($more)));
    foreach (['сборка', 'из кеша'] as $pass) {
        foreach (['Керама', 'Витра', 'Идис'] as $name) { // страницы брендов для ядра одинаковы: чужой список на них — самая вероятная ошибка
            $open($brandPage, $brandModel($name));
            same($truth([(string) $B[$name]]), $text('filter-brands="current"'), "$pass, $name");
        }
    }
    $open($brandPage, $brandModel('Керама'));
    same($truth([(string) $B['Керама'], (string) $B['Идис']]), $text("filter-brands=\"current|$key-iddis\""), 'вместе с названным');
    same('error:current.missing', $why('filter-sets="current"'), 'на странице бренда коллекции нет');
    $off = $brandModel('НЕЛЬЗЯвыкл');
    $open($brandPage, $off);
    same('error:current.missing', $why('filter-brands="current"'));
    $open(null, null);
    same('error:current.missing', $why('filter-brands="current"'), 'посторонняя страница: не список без отбора');
    $a = $dealer('яа', ['sets' => ["$key-oslo"], 'brands' => ["$key-vitra", "$key-off"]]);
    $b = $dealer('яб', ['sets' => ["$key-oslo", "$key-riga"]]);
    $empty = $dealer('яв');
    $open($setPage, skeeks\cms\shop\models\ShopCollection::findOne($C['Осло']));
    same('яа:Витра, яб:', $text('filter-sets="current"'));
    $open($setPage, skeeks\cms\shop\models\ShopCollection::findOne($C['Рига']));
    same('яб:', $text('filter-sets="current"'));
    // same — то же значение, что у открытой записи.
    visit(null, $a);
    same($truth([(string) $B['Витра']]), $text('filter-brands="same"'), 'выключенный бренд записи в отборе не участвует');
    visit(null, $empty);
    same('пусто', $text('filter-brands="same"'));
    same('error:param.filter', $why('filter-name="same"'));
    visit();
    foreach ([$a, $b, $empty] as $id) {
        CmsContentElement::findOne($id)->delete();
    }
});
test('bfields.same', function () use ($seed, $text, $truth, $B, $key, $dealer) {
    $seed();
    // Общий бренд двух дилеров выключен: одинаковым его считать нельзя.
    [$a, $b] = [$dealer('яа', ['brands' => ["$key-off", "$key-vitra"]]), $dealer('яб', ['brands' => ["$key-off"]])];
    visit(null, $a);
    $html = $text('filter-brands="same"');
    ok(str_contains($html, 'яа:') && !str_contains($html, 'яб:'), $html);
    visit();
    foreach ([$a, $b] as $id) {
        CmsContentElement::findOne($id)->delete();
    }
});
test('bfields.swap', function () use ($seed, $text, $truth, $sql, $B, $key) {
    $seed();
    Yii::$app->cache->flush();
    $text();
    // Два бренда поменялись местами целиком: строк с таким содержанием столько же.
    $names = fn (string $a, string $b) => $sql("UPDATE shop_brand SET name=IF(id={$B['Керама']}, '$a', '$b'), code=IF(id={$B['Керама']}, '$key-".($a === 'Керама' ? 'kerama' : 'Vitra')."', '$key-".($a === 'Керама' ? 'Vitra' : 'kerama')."') WHERE id IN ({$B['Керама']}, {$B['Витра']})");
    // Не раз: соседние испытания заводят свои бренды, и отпечаток мог смениться из-за них.
    foreach (range(1, 30) as $pass) {
        $text();
        $names(...($pass % 2 ? ['Витра', 'Керама'] : ['Керама', 'Витра']));
        same($truth([]), $text(), "проход $pass");
    }
});
test('bfields.midway', function () use ($seed, $list, $sql, $B, $key, $truth, $text) {
    $seed();
    // Название меняется посреди сборки и потом возвращается: под прежним отпечатком чужого вида остаться не должно.
  foreach (range(1, 5) as $pass) { // не раз: соседи меняют справочник тоже
    Yii::$app->cache->flush();
    $done = false;
    $hook = function ($event) use (&$done, $sql, $B) {
        if ($event->sender instanceof skeeks\cms\shop\models\ShopBrand && $event->sender->id == $B['Витра']) {
            $done = true;
            $sql("UPDATE shop_brand SET name='Мимолётное' WHERE id={$B['Витра']}");
            $event->sender->name = 'Мимолётное';
        }
    };
    yii\base\Event::on(yii\db\BaseActiveRecord::class, yii\db\BaseActiveRecord::EVENT_AFTER_FIND, $hook);
    try {
        $first = $text("filter-brands=\"$key-vitra\"");
    } finally {
        yii\base\Event::off(yii\db\BaseActiveRecord::class, yii\db\BaseActiveRecord::EVENT_AFTER_FIND, $hook);
        $sql("UPDATE shop_brand SET name='Витра' WHERE id={$B['Витра']}");
    }
    ok($done, 'подмена не сработала');
    same($truth([(string) $B['Витра']]), $text("filter-brands=\"$key-vitra\""), "проход $pass");
  }
    // Отпечатков у показа столько, сколько полей назвал шаблон: повторный вопрос к источнику их не копит.
    $context = new skeeks\siteblocks\source\SourceContext(Fixture::$site, new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 600), ['item.props.brands[].name']);
    $source = new skeeks\siteblocks\source\ContentSource;
    $was = $context->ruleOf($source, ['content' => "$key-dealers"])->variant;
    $sql("UPDATE shop_brand SET name='Второе' WHERE id={$B['Витра']}");
    $now = $context->ruleOf($source, ['content' => "$key-dealers"])->variant;
    ok($was !== $now && strlen($was) === strlen($now), "$was, $now");
    $sql("UPDATE shop_brand SET name='Витра' WHERE id={$B['Витра']}");
});
test('bfields.section', function () use ($api, $no, $key, $B, $sql) {
    $type = new skeeks\cms\models\CmsTreeType(['name' => 'Тип', 'code' => "$key-type"]);
    Fixture::saved($type);
    $made = $api('cms_tree_type_property_create', ['name' => 'Бренды', 'code' => "b$key", 'component' => BrandPropertyType::class, 'component_settings' => ['fieldElement' => 'selectMulti'], 'tree_type_ids' => [$type->id]]);
    ok($made['property_type'] === 'V' && (int) $made['is_multiple'] === 1 && str_contains($made['value_hint'], 'shop_brand_list'), 'поле раздела');
    $parent = Fixture::$trees[Fixture::$site->id.'/uslugi'];
    $new = fn (string $name, $value) => ['parent_id' => $parent->id, 'name' => $name, 'publish' => true, 'attributes' => ['tree_type_id' => $type->id], 'properties' => ["b$key" => $value]];
    same([$B['Идис'], $B['Керама']], $api('cms_tree_create', $new('С брендами', ["$key-iddis", "$key-kerama"]))['properties']["b$key"]);
    $api('cms_tree_create', $new('Другой', ["$key-vitra"]));
    ok(str_contains($no('cms_tree_create', $new('НЕЛЬЗЯ', 'net')), 'Ничего не создано'), 'отказ');
    ok(!CmsTree::find()->andWhere(['name' => 'НЕЛЬЗЯ', 'cms_site_id' => Fixture::$site->id])->exists(), 'раздела нет');
    view('bf-s', 'section', ['item' => "{{ item.name }}:{% for b in item.props.b$key %}{{ b.name }},{% endfor %} ", 'wrapper' => '<b>{{ items }}</b>']);
    $html = fn (string $more = '') => trim(strip_tags(show(block("type=\"section\" parent=\"uslugi\" view=\"bf-s\" $more"))));
    ok(str_contains($html(), 'С брендами:Идис &lt;b&gt;,Керама,') && str_contains($html(), 'Другой:Витра,'), $html());
    same('Другой:Витра,', $html("filter-b$key=\"$key-vitra\""));
    $sql("UPDATE shop_brand SET name='Витра 2' WHERE id={$B['Витра']}");
    same('Другой:Витра 2,', $html("filter-b$key=\"$key-vitra\""), 'правка мимо модели');
    $sql("UPDATE shop_brand SET name='Витра' WHERE id={$B['Витра']}");
    // То же поле у раздела записи и в меню.
    view('bf-m', 'menu', ['item' => "{{ item.name }}:{% for b in item.props.b$key %}{{ b.name }},{% endfor %} "]);
    ok(str_contains($menu = show(block('type="menu" root="uslugi" view="bf-m"')), 'Другой:Витра,'), $menu);
});
test('bfields.area', function () use ($seed, $sql, $B, $key, $list) {
    $seed();
    // Готовая шапка хранится целиком, и отпечатков чужих данных в ней никто не сверяет: с таким блоком она собирается каждый раз.
    call('cms_view_draft_save', ['code' => 'bf-head', 'purpose' => 'header', 'parts' => ['item' => '<header>'.block($list("filter-brands=\"$key-vitra\"")).'</header>']]);
    call('cms_view_publish', ['code' => 'bf-head', 'version' => 1, 'current_version' => 0]);
    call('cms_view_place_set', ['place' => 'header', 'view' => 'bf-head']);
    $area = fn () => (string) Fixture::page()->area('header');
    ok(str_contains($area(), 'Витра') && str_contains($area(), 'Витра'), 'шапка');
    $sql("UPDATE shop_brand SET name='Шапочный' WHERE id={$B['Витра']}");
    ok(str_contains($html = $area(), 'Шапочный'), $html);
    $sql("UPDATE shop_brand SET name='Витра' WHERE id={$B['Витра']}");
});
test('bfields.check', function () use ($key, $list, $dealers) {
    $problem = fn (string $more) => (fn () => $this->checkTag(skeeks\siteblocks\html\AuthorHtml::blocks(block($more))[0] ?? throw new Exception('блок не найден')))->call(Fixture::page());
    $check = function (string $type, array $params): string {
        try {
            $page = Fixture::page();
            $source = $page->anySource($type);
            $source->check((fn () => $this->params($source, $params))->call($page), (fn () => $this->plainContext())->call($page));
        } catch (skeeks\siteblocks\BlockError $error) {
            return $error->issueCode;
        }

        return '';
    };
    $of = ['content' => "$key-dealers"];
    same(['', 'brand.unknown', 'collection.unknown', ''], [$check('content', $of + ['filter-brands' => "$key-kerama|current"]), $check('content', $of + ['filter-brands' => "$key-kerama|net"]), $check('content', $of + ['filter-sets' => 'net']), $check('content', $of + ['filter-brands' => 'same'])]);
    same(['', 'brand.unknown'], [$check('section', ["filter-b$key" => "$key-kerama"]), $check('section', ["filter-b$key" => 'net'])]);
    // Публикация текста с опечаткой в коде.
    $tree = Fixture::$trees[Fixture::$site->id.'/uslugi/design'];
    $set = newSet();
    call('cms_tree_update', ['id' => $tree->id, 'change_set_id' => $set, 'attributes' => ['description_full' => block($list('filter-brands="net-takogo"'))]]);
    $answer = call('cms_change_set_validate', ['change_set_id' => $set]);
    ok(str_contains(implode($answer['warnings']), 'net-takogo'), 'текст: предупреждение, как о любой ошибке блока — '.json_encode($answer, JSON_UNESCAPED_UNICODE));
    // Шаблон страницы с такой опечаткой не публикуется.
    $page = ['item' => '<main>{{ item.name }}'.block($list('filter-brands="net-takogo"')).'</main>', 'wrapper' => '', 'empty' => ''];
    call('cms_view_draft_save', ['code' => 'bf-page', 'purpose' => 'page', 'parts' => ['item' => $page['item']]]);
    ok(str_contains(denied('net-takogo', fn () => call('cms_view_publish', ['code' => 'bf-page', 'version' => 1, 'current_version' => 0])), 'магазин'), 'шаблон страницы');
});
test('bfields.limits', function () use ($dealer, $brand, $list, $key, $B) {
    $ids = array_map(fn ($i) => $brand(sprintf('Б%02d', $i), "m$i", ['logo_image_id' => Fixture::$image, 'country_alpha2' => 'IT']), range(1, 25));
    $many = $dealer('яя', ['brands' => $ids]);
    Yii::$app->cache->flush();
    $page = Fixture::page();
    $html = show(block($list("filter-brands=\"$key-m1\"")), $page);
    $results = $page->results();
    ok(substr_count($html, 'Б') === 20 && str_contains($html, 'Б20,') && end($results)->notices[0][0] === 'limit.links', 'прежний предел связей: '.$html);
    CmsContentElement::findOne($many)->delete();
    view('bf-q', 'content', '{{ item.name }}{% for b in item.props.brands %}{{ b.name }}{{ b.url }}{{ b.country }}{{ b.logo.src }}{% endfor %} ');
    $asked = function (bool $fresh) use ($list, $key): array {
        $fresh and Yii::$app->cache->flush();

        return queries(fn () => show(block($list("filter-brands=\"$key-m1\"", 'bf-q'))));
    };
    $made = [$dealer('я0', ['brands' => array_slice($ids, 0, 5)])];
    $asked(true);
    $few = [count($asked(true)), count($asked(false))];
    for ($i = 1; $i < 30; $i++) {
        $made[] = $dealer("я$i", ['brands' => [$ids[0], ...array_slice($ids, $i % 20 + 1, 4)]]);
    }
    $asked(true);
    same($few, [count($log = $asked(true)), count($asked(false))], 'число запросов от числа дилеров и брендов не зависит'."\n".implode("\n", array_map(fn ($q) => mb_substr($q, 0, 140), $log)));
    ok($few[1] <= 5, "из кеша: $few[1]");
    foreach ($made as $id) {
        CmsContentElement::findOne($id)->delete();
    }
});
test('bfields.core', function () use ($api, $dealer, $B, $key, $F, $dealers, $db, $sql) {
    $id = $dealer('Ядро', ['brands' => ["$key-iddis", "$key-off", "$key-vitra"], 'mainBrand' => "$key-kerama"]);
    $fresh = function () use ($id) { CmsContentElement::$_relatedProperties = []; return CmsContentElement::findOne($id)->relatedPropertiesModel; };
    $rp = $fresh();
    same(['Идис <b>, Витра', 'Идис &lt;b&gt;, Витра', 'Керама'], [$rp->getAttributeAsText('brands'), $rp->getAttributeAsHtml('brands'), $rp->getAttributeAsHtml('mainBrand')], 'посетителю выключенного не видно');
    // Загрузка файлом пишет то, что выгрузила: названия через запятую.
    $sql("UPDATE shop_brand SET name='Витра $key' WHERE id={$B['Витра']}");
    $sql("UPDATE shop_brand SET name='Идис $key <b>, Ко' WHERE id={$B['Идис']}");
    foreach (["Витра $key, $key-kerama" => [$B['Витра'], $B['Керама']], "Идис $key &lt;b&gt;, Ко" => [$B['Идис']], "$key-kerama" => [$B['Керама']], (string) $B['Идис'] => [$B['Идис']], (string) $B['Витра'] => [$B['Витра']], '' => []] as $text => $ids) {
        $rp = $fresh();
        $rp->setAttribute('brands', (string) $text);
        ok($rp->save(), json_encode($rp->errors, JSON_UNESCAPED_UNICODE));
        same($ids, $fresh()->getAttribute('brands'), (string) $text);
    }
    $rp = $fresh();
    $rp->setAttribute('brands', 'Нет такого');
    ok(!$rp->save() && str_contains($rp->getFirstError('brands'), 'не найден'), 'название с опечаткой');
    $sql("UPDATE shop_brand SET name='Витра' WHERE id={$B['Витра']}");
    $sql("UPDATE shop_brand SET name='Идис <b>' WHERE id={$B['Идис']}");
    // Бренд удалили: поле пустеет, а запись по-прежнему сохраняется — формой и загрузкой.
    $gone = $brandId = (int) (function () use ($db, $key) { $db->createCommand()->insert('{{%shop_brand}}', ['name' => 'Уйдёт', 'code' => "$key-go", 'is_active' => 1])->execute(); return $db->lastInsertID; })();
    $api('cms_content_element_update', ['id' => $id, 'properties' => ['brands' => [$gone, "$key-vitra"], 'mainBrand' => $gone]]);
    $sql("DELETE FROM shop_brand WHERE id=$gone");
    $rp = $fresh();
    same(['Витра', ''], [$rp->getAttributeAsText('brands'), $rp->getAttributeAsText('mainBrand')]);
    ok($rp->save(), 'сохранить прежнее: '.json_encode($rp->errors, JSON_UNESCAPED_UNICODE));
    same($gone, $api('cms_content_element_update', ['id' => $id, 'name' => 'Ядро 2'])['properties']['mainBrand'], 'правка другого поля');
    // Поиск ядра по полю: номер совпадает с номером записи, раздела и варианта, а вид — нет.
    $handler = new skeeks\cms\eavqueryfilter\CmsEavQueryFilterHandler(['baseQuery' => CmsContentElement::find()->andWhere(['content_id' => $dealers])]);
    $handler->initRPByQuery($handler->getRPQuery()->andWhere(['cmap.cms_content_id' => $dealers]));
    $properties = array_column(array_map(fn ($p) => ['id' => $p->id, 'p' => $p], $handler->getRPQuery()->andWhere(['cmap.cms_content_id' => $dealers])->all()), 'p', 'id');
    same([], $handler->getOprionsByRp($properties[$F['brands']]), 'фильтр каталога этого поля не предлагает');
    CmsContentElement::findOne($id)->delete();
});
test('bfields.absent', function () use ($seed, $dealers, $B, $key, $list, $text) {
    $seed();
    // Пакет магазина прежний или снят, а поле в базе осталось.
    Yii::$app->cache->flush();
    $text();
    $kind = fn () => skeeks\siteblocks\source\Properties::content((int) Fixture::$site->id, $dealers, (fn () => $this->plainContext())->call(Fixture::page()))->about('brands')['kind'] ?? null;
    [$links, $handlers] = [Yii::$app->params['siteBlocks']['links'], Yii::$app->cms->relatedHandlers];
    try {
        Yii::$app->params['siteBlocks']['links'] = [];
        $without = $kind();
        same('ok:', reason(block($list())), 'блок цел');
        ok(str_contains($html = $text(), 'д01: д02: д04:'), 'поле пустое: '.$html);
        ok(str_contains(implode(array_map('strval', Fixture::page()->checkParts('content', ['item' => '{{ item.props.brands[0].name }}', 'wrapper' => '', 'empty' => '']))), 'brands'), 'а новый шаблон с ним не опубликуется');
        view('bf-x', 'content', '{{ item.name }} ');
        ok(str_contains(show(block($list('', 'bf-x'))), 'д01'), 'остальные блоки прежние');
        Yii::$app->cms->relatedHandlers = array_diff_key($handlers, [BrandPropertyType::class => 1, CollectionPropertyType::class => 1]);
        CmsContentElement::$_relatedProperties = [];
        $element = CmsContentElement::find()->andWhere(['name' => 'д01', 'cms_site_id' => Fixture::$site->id])->one();
        same('skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', get_class($element->relatedPropertiesModel->getRelatedProperty('brands')->handler), 'ядро читает такое поле как текст');
        ok(ctype_digit($element->relatedPropertiesModel->getAttributeAsText('brands')), 'номер первого бренда');
    } finally {
        Yii::$app->params['siteBlocks']['links'] = $links;
        Yii::$app->cms->relatedHandlers = $handlers;
        CmsContentElement::$_relatedProperties = [];
        same([null, 'link'], [$without, $kind()], 'описание полей у каждого состава пакетов своё');
        Yii::$app->cache->flush(); // состав пакетов меняют вместе с кешем
    }
    ok(str_contains($html = $text(), 'Витра'), 'пакет вернулся — поле на месте: '.$html);
});
test('bfields.example', function () use ($api, $dealers, $dealer, $list, $key) {
    foreach (['city', 'phone'] as $code) { // такие поля у сайта испытаний уже есть у новостей
        $db = Yii::$app->db;
        $id = $db->createCommand("SELECT id FROM cms_content_property WHERE code='$code' AND cms_site_id=".Fixture::$site->id)->queryScalar();
        $id ? $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => $id, 'cms_content_id' => $dealers])->execute()
            : $api('cms_content_property_create', ['name' => $code, 'code' => $code, 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'content_ids' => [$dealers]]);
    }
    Yii::$app->cache->flush();
    ok(isset(Examples::of('content')['dealer-brands']), 'образец назван');
    $example = Examples::get('content', 'dealer-brands');
    same([], array_map('strval', Fixture::page()->checkParts('content', $example['parts'])));
    view('dealer-brands', 'content', $example['parts']);
    $id = $dealer('Салон', ['city' => 'Тверь', 'phone' => '+7 900 000-00-00', 'brands' => ["$key-kerama", "$key-vitra"]]);
    $page = Fixture::page();
    $html = $page->prepare(block($list('filter-city="Тверь"', 'dealer-brands')));
    ok(preg_match('~<img src="[^"]+" alt="Керама"~', $html) && str_contains($html, "/$key-Vitra-b") && str_contains($html, '>Витра</a>') && !str_contains($html, 'НЕЛЬЗЯ'), $html);
    CmsContentElement::findOne($id)->delete();
});

$required = function () use ($api, $key): array {
    $kind = $api('cms_content_create', ['name' => 'Анкеты', 'code' => "$key-q".random_int(1000, 9999)])['id'];
    $x = 'q'.bin2hex(random_bytes(3));
    $make = fn (string $code, string $type, array $more = []) => $api('cms_content_property_create', $more + ['name' => "Поле $code", 'code' => "$x$code", 'component' => $type, 'content_ids' => [$kind]]);

    return [$kind, $x, $make, 'skeeks\cms\relatedProperties\propertyTypes\PropertyType'];
};
test('bfields.required', function () use ($required, $api, $no, $key, $db, $multi) {
    [$kind, $x, $make, $T] = $required();
    $before = $api('cms_content_element_create', ['content_id' => $kind, 'name' => 'Старая'])['id'];
    $make('city', $T.'Text', ['is_required' => true]);
    $list = $make('kind', $T.'List', ['is_required' => true] + $multi)['id'];
    $enum = $api('cms_content_property_enum_create', ['property_id' => $list, 'value' => 'Салон'])['id'];
    $make('brand', BrandPropertyType::class, ['is_required' => true]);
    $make('note', $T.'Text');
    $flag = $make('flag', $T.'Bool')['id'];
    $make('off', $T.'Text', ['is_required' => true, 'is_active' => false]);
    $new = ['content_id' => $kind, 'name' => 'Новая'];
    $full = ["{$x}city" => 'Тверь', "{$x}kind" => [$enum], "{$x}brand" => "$key-kerama"];
    $count = fn () => (int) $db->createCommand("SELECT COUNT(*) FROM cms_content_element WHERE content_id=$kind")->queryScalar();
    foreach ([$new, $new + ['properties' => []], $new + ['properties' => ["{$x}city" => ' ', "{$x}kind" => [''], "{$x}brand" => 0]]] as $try) {
        $error = $no('cms_content_element_create', $try);
        ok(str_starts_with($error, 'Не заполнены обязательные поля') && str_contains($error, "{$x}city «Поле city» — текст") && str_contains($error, "cms_content_property_enum_list (property_id=$list)") && str_contains($error, "{$x}brand «Поле brand» — Бренд магазина") && !str_contains($error, "{$x}off"), $error);
        $check = $api('cms_content_element_validate', $try);
        $codes = array_keys($check['property_errors']);
        sort($codes);
        same([false, ["{$x}brand", "{$x}city", "{$x}kind"]], [$check['valid'], $codes], 'проверка отвечает то же');
    }
    // Одним ответом: и чего не хватает, и что задано неверно.
    $error = $no('cms_content_element_create', $new + ['properties' => ["{$x}city" => 'Тверь', "{$x}brand" => 'net-takogo']]);
    ok(str_contains($error, "{$x}kind") && str_contains($error, 'net-takogo') && !str_contains($error, "{$x}city"), $error);
    same(1, $count(), 'после отказов записей не прибавилось');
    $id = $api('cms_content_element_create', $new + ['properties' => $full])['id'];
    // Старая запись без обязательных: правка, которая их не касается, проходит.
    same('х', $api('cms_content_element_update', ['id' => $before, 'properties' => ["{$x}note" => 'х']])['properties']["{$x}note"]);
    same('Тверь', $api('cms_content_element_update', ['id' => $before, 'properties' => ["{$x}city" => 'Тверь']])['properties']["{$x}city"], 'по одному');
    same('Имя', $api('cms_content_element_update', ['id' => $before, 'name' => 'Имя'])['name']);
    same(true, $api('cms_content_element_validate', ['id' => $before, 'properties' => ["{$x}note" => 'у']])['valid']);
    foreach ([["{$x}city" => ''], ["{$x}city" => null], ["{$x}kind" => []], ["{$x}kind" => ['']], ["{$x}brand" => null], ["{$x}note" => 'ы', "{$x}brand" => '']] as $clear) {
        ok(str_contains($error = $no('cms_content_element_update', ['id' => $id, 'name' => 'НЕЛЬЗЯ', 'properties' => $clear]), 'нельзя очистить') && str_contains($error, 'Ничего не изменено'), $error);
        same(false, $api('cms_content_element_validate', ['id' => $id, 'properties' => $clear])['valid']);
    }
    $row = $api('cms_content_element_get', ['id' => $id]);
    same(['Новая', 'Тверь', null], [$row['name'], $row['properties']["{$x}city"], $row['properties']["{$x}note"]], 'отказ ничего не изменил');
    // Прочие проверки переданного прежние, а непереданного — не касаются.
    $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => $id, 'property_id' => $flag, 'value' => '7'])->execute();
    same('ы', $api('cms_content_element_update', ['id' => $id, 'properties' => ["{$x}note" => 'ы']])['properties']["{$x}note"], 'негодное значение в другом поле');
    foreach (["{$x}flag" => '7', "{$x}kind" => [999999]] as $code => $wrong) {
        ok(str_contains($no('cms_content_element_update', ['id' => $id, 'properties' => [$code => $wrong]]), 'Property validation failed'), 'а переданное — отказ');
    }
});
test('bfields.required.section', function () use ($required, $api, $no) {
    [$kind, $x, $make, $T] = $required();
    // Поле только в одном разделе: требуется там и нигде больше.
    $tree = Fixture::$trees[Fixture::$site->id.'/blog']->id;
    $make('own', $T.'Text', ['is_required' => true, 'tree_ids' => [$tree]]);
    $id = $api('cms_content_element_create', ['content_id' => $kind, 'name' => 'Вне раздела'])['id'];
    ok(str_contains($no('cms_content_element_create', ['content_id' => $kind, 'name' => 'В разделе', 'attributes' => ['tree_id' => $tree]]), "{$x}own"), 'в разделе');
    same($tree, (int) $api('cms_content_element_update', ['id' => $id, 'attributes' => ['tree_id' => $tree]])['tree_id'], 'перенос полей не касается');
    // Значение по умолчанию — тоже значение.
    [$kind, $x, $make] = $required();
    $make('def', $T.'Text', ['is_required' => true, 'component_settings' => ['default_value' => 'Россия']]);
    $id = $api('cms_content_element_create', ['content_id' => $kind, 'name' => 'По умолчанию'])['id'];
    same('Россия', Yii::$app->db->createCommand("SELECT value FROM cms_content_element_property WHERE element_id=$id")->queryScalar());
    // «Да» у флага: нет — это незаполненное, как в форме.
    [$kind, $x, $make] = $required();
    $make('yes', $T.'Bool', ['is_required' => true]);
    ok(str_contains($no('cms_content_element_create', ['content_id' => $kind, 'name' => 'x']), '«да»: 1'), 'флаг');
    ok($api('cms_content_element_create', ['content_id' => $kind, 'name' => 'x', 'properties' => ["{$x}yes" => 1]])['id'] > 0, 'да');
    // Вид без обязательных полей отвечает как прежде: значений по умолчанию сам не пишет.
    [$kind, $x, $make] = $required();
    $make('def', $T.'Text', ['component_settings' => ['default_value' => 'Россия']]);
    $id = $api('cms_content_element_create', ['content_id' => $kind, 'name' => 'x'])['id'];
    same('0', (string) Yii::$app->db->createCommand("SELECT COUNT(*) FROM cms_content_element_property WHERE element_id=$id")->queryScalar());
});
test('bfields.required.tree', function () use ($api, $no, $key) {
    $T = 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText';
    [$own, $child] = array_map(function ($code) use ($key) { $type = new skeeks\cms\models\CmsTreeType(['name' => $code, 'code' => "$key-$code"]); Fixture::saved($type); return $type; }, ['parent', 'child']);
    $own->default_children_tree_type = $child->id;
    Fixture::saved($own);
    $r = "r$key";
    $api('cms_tree_type_property_create', ['name' => 'Обязательное', 'code' => $r, 'component' => $T, 'tree_type_ids' => [$child->id], 'is_required' => true]);
    $api('cms_tree_type_property_create', ['name' => 'Прочее', 'code' => "o$key", 'component' => $T, 'tree_type_ids' => [$child->id]]);
    $parent = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], 'typed', 'Родитель', ['tree_type_id' => $own->id]);
    // Тип не назван: его даст родитель, вместе с полями.
    ok(str_contains($error = $no('cms_tree_create', ['parent_id' => $parent->id, 'name' => 'НЕЛЬЗЯ-т']), "$r «Обязательное» — текст"), $error);
    $check = $api('cms_tree_validate', ['parent_id' => $parent->id, 'name' => 'x']);
    same([false, [$r]], [$check['valid'], array_keys($check['property_errors'])]);
    ok(!CmsTree::find()->andWhere(['name' => 'НЕЛЬЗЯ-т', 'cms_site_id' => Fixture::$site->id])->exists(), 'раздела нет');
    $id = $api('cms_tree_create', ['parent_id' => $parent->id, 'name' => 'Раздел', 'properties' => [$r => 'есть']])['id'];
    // Раньше отказ в поле оставлял раздел уже изменённым.
    ok(str_contains($no('cms_tree_update', ['id' => $id, 'name' => 'НЕЛЬЗЯ', 'properties' => [$r => '']]), 'нельзя очистить'), 'очистка');
    same('Раздел', CmsTree::findOne($id)->name);
    $before = Fixture::tree(Fixture::$site, $parent, 'was', 'Старый', ['tree_type_id' => $child->id])->id;
    same('х', $api('cms_tree_update', ['id' => $before, 'properties' => ["o$key" => 'х']])['properties']["o$key"], 'старый раздел правится');
    // Черновик в наборе полей не касается: текст старого раздела публикуется.
    $set = newSet();
    call('cms_tree_update', ['id' => $before, 'change_set_id' => $set, 'attributes' => ['description_full' => '<p>Новый текст</p>']]);
    publishSet($set);
    same('<p>Новый текст</p>', stored('cms_tree', $before, 'description_full'));
});
test('bfields.product', function () use ($api, $no, $key, $B, $db) {
    // Загрузка товаров: обязательное поле её не останавливает, как и раньше, а бренд в поле товара понимается кодом.
    $content = (int) Yii::$app->shop->contentProducts->id;
    $tree = Fixture::$trees[Fixture::$site->id.'/blog']->id;
    $db->createCommand("UPDATE cms_tree SET tree_type_id=(SELECT id FROM cms_tree_type WHERE code='catalog' LIMIT 1) WHERE id=$tree")->execute();
    foreach (['r' => ['is_required' => true, 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText'], 'v' => ['component' => BrandPropertyType::class]] as $code => $more) {
        $made[] = $api('cms_content_property_create', $more + ['name' => $code, 'code' => "$code$key", 'content_ids' => [$content]])['id'];
    }
    $item = ['match' => ['external_id' => "$key-1", 'content_id' => $content], 'element' => ['name' => 'Товар', 'external_id' => "$key-1", 'tree_id' => $tree]];
    $id = $api('shop_product_upsert', $item)['id'];
    ok($id > 0, 'создан без обязательного');
    ok(str_starts_with($no('shop_product_upsert', $item + ['properties' => ["v$key" => $B['Керама']]]), 'Property validation failed'), 'с полями — прежняя проверка всех');
    $api('shop_product_upsert', $item + ['properties' => ["r$key" => 'x', "v$key" => "$key-kerama"]]);
    same((string) $B['Керама'], $db->createCommand("SELECT value FROM cms_content_element_property WHERE element_id=$id AND property_id=$made[1]")->queryScalar());
    $db->createCommand()->delete('{{%cms_content_property}}', ['id' => $made])->execute();
});
Yii::$app->cms->cmsSite = $wasSite;
$sql('DELETE FROM shop_collection2sticker WHERE shop_collection_id IN ('.implode(',', $C).')');
$db->createCommand()->delete('{{%shop_collection}}', ['id' => array_values($C)])->execute();
$db->createCommand()->delete('{{%shop_product}}', ['brand_id' => array_values($B)])->execute();
$db->createCommand()->delete('{{%shop_brand}}', ['id' => array_values($B)])->execute();
