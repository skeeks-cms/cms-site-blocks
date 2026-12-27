<?php
// Отбор «как у открытой записи»: filter-<поле>="same".
use skeeks\cms\models\{CmsContent, CmsContentElement};
use skeeks\siteblocks\cache\DataTags;

$db = Yii::$app->db;
$type = function (string $code): CmsContent {
    $content = new CmsContent(['name' => $code, 'code' => Fixture::$key."-$code"]);
    Fixture::saved($content);

    return $content;
};
[$city, $other, $dealer, $shop] = [$type('towns'), $type('countries'), $type('sellers'), $type('shops')];
/** Поле с одним кодом у сайта и общее (без сайта) — два разных поля: так один код и получает разный смысл. */
$field = function (CmsContent $content, string $code, string $kind, string $class, int $multiple = 0, ?CmsContent $target = null) use ($db, $shop): int {
    $db->createCommand()->insert('{{%cms_content_property}}', ['name' => $code, 'code' => $code, 'property_type' => $kind, 'component' => "skeeks\\cms\\relatedProperties\\$class", 'is_multiple' => $multiple,
        'cms_site_id' => $content->id === $shop->id ? null : Fixture::$site->id, 'component_settings' => $target ? serialize(['content_id' => (string) $target->id]) : null])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => $id, 'cms_content_id' => $content->id])->execute();

    return $id;
};
$ids = [];
$link = fn (CmsContent $content, string $code, ?CmsContent $target, int $multiple = 0) => $field($content, $code, $target ? 'E' : 'T', 'propertyTypes\PropertyType'.($target ? 'Element' : 'Tree'), $multiple, $target);
foreach ([[$dealer, 'd'], [$shop, 's']] as [$content, $mark]) {
    $ids["$mark.town"] = $link($content, 'town', $city);
    $ids["$mark.towns"] = $link($content, 'towns', $city, 1);
    $ids["$mark.area"] = $link($content, 'area', null);
    $ids["$mark.net"] = $field($content, 'net', 'S', 'propertyTypes\PropertyTypeText');
    $ids["$mark.stars"] = $field($content, 'stars', 'N', 'propertyTypes\PropertyTypeNumber');
    $ids["$mark.level"] = $field($content, 'level', 'L', 'propertyTypes\PropertyTypeList');
    $ids["$mark.open"] = $field($content, 'open', 'B', 'propertyTypes\PropertyTypeBool');
    foreach (['Золото', 'Серебро'] as $value) {
        $db->createCommand()->insert('{{%cms_content_property_enum}}', ['property_id' => $ids["$mark.level"], 'code' => $mark.substr(md5($value), 0, 8), 'value' => $value])->execute();
        $ids["$mark.$value"] = (int) $db->lastInsertID;
    }
}
$ids['d.place'] = $link($dealer, 'place', $city);
$ids['s.place'] = $link($shop, 'place', $other);
$ids['d.mixed'] = $field($dealer, 'mixed', 'S', 'propertyTypes\PropertyTypeText');
$ids['s.mixed'] = $link($shop, 'mixed', $city);
$ids['d.zone'] = $field($dealer, 'zone', 'S', 'propertyTypes\PropertyTypeText');
$ids['s.zone'] = $link($shop, 'zone', null);
$ids['d.onlyDealer'] = $field($dealer, 'onlyDealer', 'S', 'propertyTypes\PropertyTypeText');
$ids['d.about'] = $field($dealer, 'about', 'S', 'userPropertyTypes\UserPropertyTypeComboText');
DataTags::invalidate([DataTags::schema()]);

$put = function (string $key, CmsContent $content, array $props = [], array $row = []) use ($db, &$ids, $dealer): void {
    $mark = $content->id === $dealer->id ? 'd' : 's';
    $id = Fixture::element($key, $row + ['name' => $key, 'content_id' => $content->id, 'priority' => count($ids)]);
    foreach ($props as $code => $values) {
        foreach ((array) $values as $value) {
            $value = $code === 'level' ? $ids["$mark.$value"] : $value;
            $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => $id, 'property_id' => $ids["$mark.$code"], 'value' => (string) $value, 'value_string' => (string) $value, 'value_enum' => (int) $value, 'value_num' => (float) $value, 'value_bool' => (int) (bool) $value])->execute();
        }
    }
    $ids[$key] = $id;
};
$put('Химки', $city); $put('Тверь', $city); $put('НЕЛЬЗЯ-город', $city, [], ['published_to' => time() - 5]);
[$khimki, $tver, $hidden] = [$ids['Химки'], $ids['Тверь'], $ids['НЕЛЬЗЯ-город']];
$area = Fixture::$trees[Fixture::$site->id.'/uslugi']->id;
$closed = Fixture::$trees[Fixture::$site->id.'/blog/hidden']->id;
$put('d1', $dealer, ['town' => $khimki, 'towns' => [$khimki, $tver], 'net' => 'Дом', 'stars' => 4.5, 'level' => 'Золото', 'open' => 1, 'area' => $area, 'place' => $khimki, 'mixed' => (string) $khimki]);
$put('d2', $dealer, ['town' => $khimki, 'towns' => [$khimki], 'net' => 'дом ', 'stars' => 4.5, 'level' => 'Золото', 'area' => $area]);
$put('d3', $dealer, ['town' => $tver, 'towns' => [$tver], 'net' => 'Сад', 'stars' => 3, 'level' => 'Серебро', 'open' => 1]);
$put('d4', $dealer, ['town' => $hidden, 'area' => $closed]);
$put('d5', $dealer, ['town' => $hidden, 'area' => $closed]);
$put('d6', $dealer);
$put('dOff', $dealer, ['town' => $khimki], ['active' => 'N', 'name' => 'НЕЛЬЗЯ выключен']);
$put('s1', $shop, ['town' => $khimki, 'level' => 'Золото', 'stars' => 4.5, 'place' => $khimki, 'mixed' => $khimki, 'zone' => $area]);

view('n', 'content', ['item' => '<i>{{ item.name }}</i>', 'empty' => '']);
view('e', 'content', ['item' => '<i>{{ item.name }}</i>', 'empty' => 'пусто']);
$list = fn (string $more, string $view = 'n', ?CmsContent $content = null) => block('type="content" content="'.($content ?? $dealer)->code."\" view=\"$view\" sort=\"name\" $more");
$at = function (string $key) use (&$ids): void { visit(null, $ids[$key] ?? Fixture::$ids[$key]); };

test('same.link', function () use ($list, $at, $shop) {
    $at('d1');
    same('<i>d1</i> <i>d2</i>', show($list('filter-town="same"')), 'сама открытая запись остаётся');
    same('<i>d2</i>', show($list('filter-town="same" exclude="current"')));
    $at('d3');
    same('<i>d3</i>', show($list('filter-town="same"')));
    same('<i>s1</i>', show($list('filter-town="'.Fixture::$ids['Химки'].'"', 'n', $shop)), 'прежний отбор по номеру');
});
test('same.kinds', function () use ($list, $at, $shop) {
    $at('d1');
    same('<i>d1</i> <i>d2</i> <i>d3</i>', show($list('filter-towns="same"')), 'множественное: хотя бы одно значение');
    same('<i>d1</i> <i>d2</i>', show($list('filter-net="same"')), 'строка: как у обычного отбора, без учёта регистра и пробела в конце');
    same('<i>d1</i> <i>d2</i>', show($list('filter-stars="same"')));
    same('<i>d1</i> <i>d2</i>', show($list('filter-level="same"')));
    same('<i>d1</i> <i>d3</i>', show($list('filter-open="same"')));
    same('<i>d1</i> <i>d2</i>', show($list('filter-area="same"')));
    same('<i>d1</i>', show($list('filter-area="same" filter-open="same"')), 'два условия вместе');
    same('<i>s1</i>', show($list('filter-town="same" filter-level="same" filter-stars="same"', 'n', $shop)), 'список другого вида: список значений сверяется по названию, а не по номеру');
    $at('d2');
    same('<i>d2</i> <i>d4</i> <i>d5</i> <i>d6</i>', show($list('filter-open="same"')), 'не отмечено — «нет»');
});
test('same.empty', function () use ($list, $at) {
    $at('d6');
    foreach (['town', 'towns', 'net', 'stars', 'level', 'area'] as $field) {
        same(['', 'empty:'], [show($list("filter-$field=\"same\"")), reason($list("filter-$field=\"same\""))], "$field не заполнено — пустой блок, а не все записи");
    }
    same('пусто', show($list('filter-town="same"', 'e')));
});
test('same.refused', function () use ($list, $at, $shop) {
    visit('blog');
    same('error:same.missing', reason($list('filter-town="same"')), 'открыт раздел');
    visit();
    same(['error:same.missing', 'ЗАПАСНОЙ'], [reason($list('filter-town="same"')), Fixture::page()->prepare($list('filter-town="same"'))]);
    $at('s1');
    same('error:same.field', reason($list('filter-onlyDealer="same"')), 'у открытой нет такого поля');
    same('error:same.kind', reason($list('filter-place="same"')), 'ссылки на разные виды содержимого');
    same('error:same.kind', reason($list('filter-mixed="same"')), 'строка и ссылка');
    same('error:same.kind', reason($list('filter-zone="same"')), 'строка и раздел');
    $at('d1');
    same('error:same.kind', reason($list('filter-mixed="same"', 'n', $shop)), 'и наоборот: номер в строке не совпал случайно');
    same('error:param.filter', reason($list('filter-nope="same"')));
    same('error:param.filter', reason($list('filter-about="same"')));
    same('error:param.value', reason($list('filter-town="same|Химки"')));
    same('error:param.value', reason(block('type="section" view="n" filter-x="same"')));
    same('error:param.unknown', reason(block('type="menu" view="n" filter-x="same"')));
    $at('d1');
    same('error:current.missing', reason($list('filter-town="current"')), 'смысл current прежний');
});
test('same.closed', function () use ($list, $at, &$ids) {
    // Город снят с публикации: будто поле не заполнили. Ни списка, ни причины, ни замечания.
    $results = [];
    foreach (['d4', 'd6'] as $key) {
        $at($key);
        $page = Fixture::page();
        $html = $page->prepare($list('filter-town="same"').$list('filter-area="same"'));
        $results[] = [$html, array_map(fn ($r) => [$r->status, $r->code, $r->message, $r->notices], $page->results())];
    }
    same($results[1], $results[0], 'закрытая связь неотличима от пустого поля');
    // Запись с доступом: одному посетителю видна, другому нет.
    $db = Yii::$app->db;
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['code' => Fixture::$key.'-towns'])->execute();
    $db->createCommand('INSERT IGNORE INTO {{%auth_item}} (name, type) VALUES (:n, 2)', [':n' => 'cms/cms-content-element__'.$ids['Химки']])->execute();
    DataTags::invalidate([DataTags::schema()]);
    $at('d1');
    same(['', 'empty:'], [show($list('filter-town="same"')), reason($list('filter-town="same"'))]);
    $db->createCommand()->delete('{{%auth_item}}', ['name' => 'cms/cms-content-element__'.$ids['Химки']])->execute();
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 0], ['code' => Fixture::$key.'-towns'])->execute();
    DataTags::invalidate([DataTags::schema()]);
    same('<i>d1</i> <i>d2</i>', show($list('filter-town="same"')));
});
test('same.cache', function () use ($list, $at, &$ids) {
    withoutForeignAccess();
    $html = $list('filter-town="same"');
    $cached = function (string $key) use ($at, $html): array {
        $at($key);
        $page = Fixture::page();
        $text = strip_tags($page->prepare($html));

        return [preg_replace('~\s+~', ' ', $text), $page->results()[0]->cached];
    };
    Yii::$app->cache->flush();
    same(['d1 d2', false], $cached('d1'));
    same(['d1 d2', true], $cached('d2'), 'у дилеров одного города блок общий');
    same(['d3', false], $cached('d3'), 'у другого города — свой');
    same(['', false], $cached('d6'));
    same(['d1 d2', true], $cached('d1'));
    // У записи сменили город: блок другой сразу.
    Yii::$app->db->createCommand()->update('{{%cms_content_element_property}}', ['value' => $ids['Тверь'], 'value_enum' => $ids['Тверь']], ['element_id' => $ids['d2'], 'property_id' => $ids['d.town']])->execute();
    same(['d3', true], $cached('d2'), 'значение берётся у записи при каждом показе');
    Yii::$app->db->createCommand()->update('{{%cms_content_element_property}}', ['value' => $ids['Химки'], 'value_enum' => $ids['Химки']], ['element_id' => $ids['d2'], 'property_id' => $ids['d.town']])->execute();
    $at('d1');
    Fixture::page()->prepare($html);
    same(true, count(queries(fn () => Fixture::page()->prepare($html))) <= 3, 'из кеша — не больше двух лишних запросов');
});
test('same.check', function () use ($dealer, $shop) {
    $check = fn (string $filter, ?int $open) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkPage(['item' => '<h1>{{ item.name }}</h1><sx-block type="content" content="'.$dealer->code."\" view=\"n\" $filter></sx-block>"], [$open]));
    same([], $check('filter-town="same"', (int) $dealer->id));
    same([], $check('filter-town="same"', (int) $shop->id));
    same([], $check('filter-town="same"', null), 'вид ещё не выбран');
    same(['param.filter'], $check('filter-nope="same"', null));
    same(['same.field'], $check('filter-onlyDealer="same"', (int) $shop->id));
    same(['same.kind'], $check('filter-place="same"', (int) $shop->id));
    same(['param.value'], $check('filter-town="same|1"', (int) $dealer->id));
    $store = Fixture::page()->views();
    $view = $store->create('p-same', 'x', 'content', 'page');
    $store->publish($view, $store->addVersion($view, ['item' => '<h1>{{ item.name }}</h1><sx-block type="content" content="'.$dealer->code.'" view="n" filter-onlyDealer="same"></sx-block>']));
    $store->setPagePlace($view, $dealer->code);
    ok(str_contains(refusal(fn () => Fixture::page()->views()->setPagePlace($view, $shop->code)), 'same.field'), 'назначение сверяет отбор с видом содержимого');
});
visit();
