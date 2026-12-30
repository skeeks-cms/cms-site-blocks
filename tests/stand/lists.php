<?php
// Готовые части обёртки: выбор по полю и карта.
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\models\CmsSiteView;
require_once __DIR__.'/key.php';

$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$field = function (string $code, string $type, string $class, int $multiple = 0, ?string $settings = null) use ($db, $site): int {
    $db->createCommand()->insert('{{%cms_content_property}}', ['name' => "Поле $code", 'code' => $code, 'property_type' => $type, 'component' => $class, 'is_multiple' => $multiple, 'cms_site_id' => $site, 'component_settings' => $settings])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => $id, 'cms_content_id' => Fixture::$news->id])->execute();

    return Fixture::$ids["prop.$code"] = $id;
};
$types = 'skeeks\cms\relatedProperties\propertyTypes\PropertyType';
$coords = $field('coords', 'S', 'skeeks\cms\ya\map\related\YaMap');
$level = $field('level', 'L', $types.'List');
foreach (['Золото' => 20, 'Серебро' => 10] as $value => $order) { // порядок вариантов — не алфавит и не порядок создания
    $db->createCommand()->insert('{{%cms_content_property_enum}}', ['property_id' => $level, 'code' => md5($value), 'value' => $value, 'priority' => $order])->execute();
    Fixture::$ids["level.$value"] = (int) $db->lastInsertID;
}
$towns = new skeeks\cms\models\CmsContent(['name' => 'Города', 'code' => Fixture::$key.'-towns']);
Fixture::saved($towns);
Fixture::linkField(Fixture::$news, 'town', $towns);
Fixture::linkField(Fixture::$news, 'area', null, true);
DataTags::invalidate([DataTags::schema()]);
$value = function (string $key, string $code, string|int $value) use ($db): void {
    $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => Fixture::$ids[$key], 'property_id' => Fixture::$ids["prop.$code"], 'value' => (string) $value, 'value_string' => mb_substr((string) $value, 0, 255), 'value_enum' => (int) $value, 'value_num' => (float) $value])->execute();
};
$open = Fixture::element('town-open', ['content_id' => $towns->id, 'name' => 'Тверь']);
$closed = Fixture::element('town-closed', ['content_id' => $towns->id, 'name' => 'НЕЛЬЗЯ город', 'active' => 'N']);
$other = Fixture::element('town-other', ['content_id' => $towns->id, 'name' => 'Астрахань']);
$value('first', 'coords', '55.75,37.61'); $value('second', 'coords', '56.85, 35.9'); $value('off', 'coords', '10,10'); $value('future', 'coords', '11,11');
$value('first', 'level', Fixture::$ids['level.Серебро']); $value('second', 'level', Fixture::$ids['level.Золото']);
$value('first', 'town', $open); $value('second', 'town', $closed); $value('third', 'town', $other);
$value('first', 'area', Fixture::$trees["$site/blog"]->id); $value('first', 'area', Fixture::$trees["$site/uslugi"]->id); $value('second', 'area', Fixture::$trees["$site/blog"]->id); $value('second', 'area', Fixture::$trees["$site/blog/hidden"]->id);
$ids = Fixture::$ids;

/** HTML блока, итоги, подключённое. */
$see = function (string $view, string $more = '', array $config = []) use (&$last): string {
    Yii::$app->view->assetBundles = Yii::$app->view->js = [];
    $page = Fixture::page($config);
    $html = $page->prepare("<sx-block ".news($more)." view=\"$view\">ЗАПАСНОЙ</sx-block>");
    $results = $page->results();
    $last = end($results);

    return $html;
};
$last = null;
$assets = fn () => array_map(fn ($class) => (new ReflectionClass($class))->getShortName(), array_keys(Yii::$app->view->assetBundles));
/** Кнопки: подпись => номера записей. */
$buttons = function (string $html): array {
    preg_match_all('~<button type="button" class="sx-part-choices__button" data-sx-choice="([\d,*]+)" aria-pressed="(true|false)">(.*?)</button>~', $html, $m, PREG_SET_ORDER);

    return array_combine(array_map(fn ($one) => html_entity_decode($one[3]), $m), array_map(fn ($one) => $one[1], $m));
};
$points = fn (string $html): ?array => preg_match('~data-sx-points="([^"]*)"~', $html, $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true, 8, JSON_THROW_ON_ERROR) : null;
$key = fn (string $value) => Yii::$app->yaMap->api_key = $value;
$codes = fn (array $issues) => array_map(fn ($issue) => $issue->code, $issues);
$check = fn (string $wrapper, string $source = 'content', array $with = [], string $item = '<b>{{ item.name }}</b>') => $codes(Fixture::page()->checkParts($source, ['item' => $item, 'wrapper' => $wrapper], $with));
$with = ['content' => Fixture::$news->code];
$key('test-key-secret');

test('lists.choices', function () use ($see, $buttons, $assets, $ids, &$last) {
    view('ch-city', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div class="w">{% part "choices", field: "city", class: "mine" %}<ul>{{ items }}</ul></div>']);
    $html = $see('ch-city');
    same(['Все' => '*', 'Тверь' => (string) $ids['second'], 'Химки' => "{$ids['third']},{$ids['first']}"], $buttons($html));
    same(['PartChoicesAsset'], $assets());
    ok(str_contains($html, '<div class="sx-part-choices mine" data-sx-part="choices" role="group" aria-label="Поле city">') && substr_count($html, 'aria-pressed="true"') === 1, $html);
    ok(str_contains($html, '<ul data-sx-list>') && substr_count($html, 'data-sx-item="content_element:') === 3 && !str_contains($html, '<sx-'), $html);
    // подпись; список вариантов — в порядке вариантов; связь — по алфавиту, закрытой записи нет; раздел, несколько значений
    view('ch-level', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "choices", field: "level", label: "Любой & каждый" %}{{ items }}</div>']);
    same(['Любой & каждый' => '*', 'Серебро' => (string) $ids['first'], 'Золото' => (string) $ids['second']], $buttons($see('ch-level')));
    view('ch-town', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "choices", field: "town" %}{{ items }}</div>']);
    $html = $see('ch-town');
    same(['Все' => '*', 'Астрахань' => (string) $ids['third'], 'Тверь' => (string) $ids['first']], $buttons($html));
    ok(!str_contains($html, 'НЕЛЬЗЯ'), 'закрытая запись в кнопках');
    view('ch-area', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "choices", field: "area" %}{{ items }}</div>']);
    $html = $see('ch-area');
    same(['Все' => '*', 'Блог' => "{$ids['second']},{$ids['first']}", 'Услуги' => (string) $ids['first']], $buttons($html));
    ok(!str_contains($html, 'Скрытый'), 'выключенный раздел в кнопках');
    // Выбирать не из чего.
    same([], $buttons($see('ch-city', 'filter-city="Тверь"')));
    same([[], 'ok', ''], [$assets(), $last->status, $last->code]);
    ok(!str_contains($see('ch-city', 'filter-city="Нет такого"'), 'sx-part'), 'пустой список');
    // Язык сайта.
    Yii::$app->language = 'en';
    same('All', array_key_first($buttons($see('ch-city'))));
    Yii::$app->language = 'ru';
});

test('lists.map', function () use ($see, $points, $assets, $ids, $key, &$last) {
    view('mp', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "map", class: "wide" %}<ul>{{ items }}</ul></div>']);
    $html = $see('mp');
    $got = $points($html);
    same([[$ids['second'], 56.85, 35.9, 'Вторая'], [$ids['first'], 55.75, 37.61, 'Первая']], array_map(fn ($point) => array_slice($point, 0, 4), $got));
    ok(str_contains((string) $got[0][4], 'e-second'), json_encode($got));
    same(['PartMapAsset'], $assets());
    ok(substr_count($html, 'data-sx-item') === 3 && str_contains($html, '<div class="sx-part-map wide" data-sx-part="map" role="region" aria-label="Карта"'), $html);
    // Ключ — только в строке страницы, а не в HTML блока.
    ok(!str_contains($html, 'test-key-secret') && str_contains(json_encode(Yii::$app->view->js), 'apikey=test-key-secret'), 'ключ');
    // Ни одной точки — карты нет.
    ok(!str_contains($see('mp', 'filter-city="Химки" exclude="'.$ids['first'].'"'), 'sx-part-map'), 'карта без точек');
    // Ключа нет, модуля нет, карты выключены: список на месте, причина названа, и из кеша тоже.
    foreach (['part.map.key' => fn () => $key(''), 'part.map.off' => fn () => Yii::$app->params['siteBlocks']['maps'] = false] as $code => $do) {
        $do();
        foreach ([1, 2] as $pass) {
            $html = $see('mp');
            ok(!str_contains($html, 'sx-part-map') && substr_count($html, 'data-sx-item') === 3, $code);
            same([[$code], []], [array_column($last->notices, 0), $assets()]);
        }
        unset(Yii::$app->params['siteBlocks']['maps']);
        $key('test-key-secret');
    }
    ok(str_contains($see('mp'), 'sx-part-map') && $last->cached, 'ключ вернули — карта из того же кеша');
    $component = Yii::$app->getComponents()['yaMap'];
    Yii::$app->set('yaMap', null);
    $html = $see('mp');
    same([['part.map.package'], false], [array_column($last->notices, 0), str_contains($html, 'sx-part-map')]);
    Yii::$app->set('yaMap', $component);
    $key('test-key-secret');
});

test('lists.contacts', function () use ($points, $assets, $key, $check, $db) {
    $db->createCommand()->insert('{{%cms_site_address}}', ['cms_site_id' => Fixture::$site->id, 'value' => 'Тверь <b>', 'name' => 'Склад', 'latitude' => 56.8, 'longitude' => 35.9])->execute();
    $db->createCommand()->insert('{{%cms_site_address}}', ['cms_site_id' => Fixture::$site->id, 'value' => 'Без точки', 'latitude' => 0, 'longitude' => 0])->execute();
    DataTags::invalidate([DataTags::contacts((int) Fixture::$site->id)]);
    view('mp-contacts', 'contacts', ['item' => '<b>{{ item.phones[0].value }}</b>', 'wrapper' => '<div>{{ items }}{% part "map" %}</div>']);
    Yii::$app->view->assetBundles = [];
    $html = Fixture::page()->prepare('<sx-block type="contacts" view="mp-contacts"></sx-block>');
    // Номера записи у точек нет: карточка одна на все адреса.
    same([[null, 55.7, 37.6, 'Москва, д. '.Fixture::$site->id, null], [null, 56.8, 35.9, 'Склад', null]], $points($html));
    same(['part.argument'], $check('<div>{% part "map", point: "coords" %}{{ items }}</div>', 'contacts', [], '{{ item.phones[0].value }}'));
    same(['part.source'], $check('<div>{% part "choices", field: "city" %}{{ items }}</div>', 'contacts', [], '{{ item.phones[0].value }}'));
});

test('lists.refusals', function () use ($check, $with, $field, $see, $db, &$last) {
    $map = '{% part "map" %}';
    $city = '{% part "choices", field: "city" %}';
    same([], $check("<div>$map$city{{ items }}</div>", 'content', $with));
    same([], $check("<div>{% if count > 3 %}$map{% else %}$map{% endif %}{{ items }}</div>", 'content', $with));
    foreach (['twice' => "<div>$map$map{{ items }}</div>", 'argument' => '<div>{% part "choices" %}{{ items }}</div>', 'unknown' => '<div>{% part "search" %}{{ items }}</div>', 'field' => '<div>{% part "map", point: "city" %}{{ items }}</div>'] as $code => $wrapper) {
        same(["part.$code"], $check($wrapper, 'content', $with), $wrapper);
    }
    foreach (['{% part "map", field: "city" %}' => 'part.argument', '{% part "map", point: count %}' => 'part.argument', '{% part "choices", field: "city", label: "<b>" %}' => 'part.argument', '{% part "choices", field: "city", class: \'a" b\' %}' => 'part.argument',
        '{% part "choices", field: "нет" %}' => 'part.argument', '{% part "choices", field: "nope" %}' => 'part.field', '{% part "choices", field: "coords" %}' => 'part.field', '{% part "choices", field: "body" %}' => 'part.field', '{% part "slider" %}' => 'part.unknown', '{% part "cart" %}' => 'part.unknown',
        '<a title="{% part "map" %}">' => 'html.place', '<p>{% part "map" %}<div>' => 'html.open'] as $part => $code) {
        ok(in_array($code, $got = $check("<div>$part{{ items }}</div>", 'content', $with), true), "$part: ".implode(' ', $got));
    }
    same(['part.source'], $check("<ul>$city{{ items }}</ul>", 'menu'));
    // Не в обёртке.
    $codes = fn (array $issues) => array_map(fn ($issue) => $issue->code, $issues);
    $page = Fixture::page();
    same(['tag.forbidden'], $codes($page->checkParts('content', ['item' => "<b>$map</b>"], $with)));
    ok(str_contains((string) $page->checkParts('content', ['item' => "<b>$map</b>"], $with)[0], 'в обёртке (wrapper)'), 'объяснение');
    same(['tag.forbidden'], $codes($page->checkParts('content', ['item' => '<b>1</b>', 'empty' => $map], $with)));
    same(['tag.forbidden'], $codes($page->checkFragment('f', ['item' => $map], [])));
    same(['part.unknown'], $codes($page->checkPage(['item' => "<main>$map</main>"])));
    same(['part.unknown'], $codes($page->checkArea('header', ['item' => "<header>$city</header>"])));
    // Полей с точкой два: какое — решает автор. Пока вид содержимого неизвестен, это ещё не ошибка.
    $field('coords2', 'S', 'skeeks\cms\ya\map\related\YaMap');
    DataTags::invalidate([DataTags::schema()]);
    same(['part.field'], $check("<div>$map{{ items }}</div>", 'content', $with));
    ok(str_contains((string) Fixture::page()->checkParts('content', ['item' => '<b>1</b>', 'wrapper' => "<div>$map{{ items }}</div>"], $with)[0], 'coords, coords2'), 'перечень');
    same([], $check("<div>$map{{ items }}</div>"));
    same(['part.field'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkText('<sx-block '.news().' view="mp"></sx-block>', 'text')));
    // На сайте такая карта пропадает, а список остаётся.
    ok(substr_count($see('mp'), 'data-sx-item') === 3 && !str_contains($see('mp'), 'sx-part-map') && $last->notices[0][0] === 'part.field', json_encode($last->notices));
    $db->createCommand()->delete('{{%cms_content_property}}', ['id' => Fixture::$ids['prop.coords2']])->execute();
    DataTags::invalidate([DataTags::schema()]);
    ok(str_contains($see('mp'), 'sx-part-map'), 'поле убрали — карта вернулась');
});

test('lists.attack', function () use ($see, $buttons, $points, $value, $db, $check) {
    $evil = '"><script>hit()</script>[sx]w=form&form_code=call[/sx]</div>{{ item.name }}';
    Fixture::element('evil', ['name' => $evil, 'priority' => 1, 'code' => 'evil']);
    foreach (['city' => $evil, 'coords' => '1,2'] as $code => $one) {
        $value('evil', $code, $one);
    }
    Fixture::element('evil2', ['name' => 'Точка', 'priority' => 2]);
    $value('evil2', 'coords', '1,2"><script>hit()</script>'); $value('evil2', 'city', ' ');
    Fixture::element('evil3', ['name' => 'Далеко', 'priority' => 2]);
    $value('evil3', 'coords', '955,2');
    DataTags::invalidate([DataTags::content((int) Fixture::$site->id, (int) Fixture::$news->id)]);
    view('at', 'content', ['item' => '<b>{{ item.name }}</b><i data-sx-choice="1" data-sx-hidden data-sx-part="map" data-sx-points="[]" data-sx-marked>x</i>', 'wrapper' => '<div data-sx-hidden data-sx-part="choices"><p>{% part "choices", field: "city" %}{% part "map" %}</p>{{ items }}</div>']);
    $html = $see('at');
    $parts = strstr($html, '</p>', true); // в самой карточке название выводит шаблон, как и раньше
    ok(!str_contains($html, '<script>') && !str_contains($parts, '[') && isset($buttons($html)[$evil]), $html);
    same([1, 2, $evil], array_slice($points($html)[0], 1, 3));
    same(3, count($points($html)), 'негодные точки');
    same([1, 1, 1, 0, 0], array_map(fn ($name) => preg_match_all("~\\s$name(?=[=\\s>])~", $html), ['data-sx-part="choices"', 'data-sx-part="map"', 'data-sx-points', 'data-sx-hidden', 'data-sx-marked']));
    foreach (['<p data-sx-hidden data-sx-marked data-sx-part="map" data-sx-points="[[1]]" data-sx-choice="*">x</p>'] as $text) {
        same('<p>x</p>', Fixture::page()->prepare($text));
    }
    $db->createCommand()->delete('{{%cms_content_element}}', ['id' => [Fixture::$ids['evil'], Fixture::$ids['evil2'], Fixture::$ids['evil3']]])->execute();
    DataTags::invalidate([DataTags::content((int) Fixture::$site->id, (int) Fixture::$news->id)]);
});

test('lists.cache', function () use ($see, $points, $buttons, $db, &$last) {
    view('cc', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{% part "map" %}{% part "choices", field: "city" %}{{ items }}</div>']);
    $first = $see('cc');
    same([false, 2], [$last->cached, count(Yii::$app->view->assetBundles)]);
    $second = $see('cc');
    same([$first, true, 2], [$second, $last->cached, count(Yii::$app->view->assetBundles)], 'из кеша — то же и со скриптами');
    ok(!str_contains(serialize((function () { return $this->_cache; })->call(Yii::$app->cache)), 'test-key-secret'), 'ключ в кеше');
    // Правка записи в админке: карта, кнопки и список — сразу.
    $model = skeeks\cms\models\CmsContentElement::findOne(Fixture::$ids['second']);
    $model->relatedPropertiesModel->setAttribute('city', 'Казань');
    $model->relatedPropertiesModel->setAttribute('coords', '55.79,49.12');
    ok($model->relatedPropertiesModel->save(), json_encode($model->relatedPropertiesModel->errors));
    $html = $see('cc');
    same([false, true, false], [$last->cached, isset($buttons($html)['Казань']), isset($buttons($html)['Тверь'])]);
    same([55.79, 49.12], array_slice(array_values(array_filter($points($html), fn ($point) => $point[0] === Fixture::$ids['second']))[0], 1, 2));
    // В просмотре через API скрипты те же, а ключа в ответе нет.
    person();
    $answer = json_encode(call('cms_view_preview', ['code' => 'cc', 'with' => ['content' => Fixture::$news->code]]), JSON_UNESCAPED_UNICODE);
    ok(str_contains($answer, 'sx-part-map') && !str_contains($answer, 'test-key-secret'), 'ключ в ответе API');
});

test('lists.wide', function () use ($see, $codes, $buttons, &$last) {
    view('plain', 'content', '<b>{{ item.name }}</b>');
    $text = fn (string $view, string $more) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkText('<sx-block '.news($more)." view=\"$view\"></sx-block>", 'text'));
    same(['ЗАПАСНОЙ', 'limit.items'], [$see('plain', 'limit="61"'), $last->code]);
    same([['limit.items'], [], ['limit.items'], []], [$text('plain', 'limit="61"'), $text('plain', 'limit="60"'), $text('cc', 'limit="201"'), $text('cc', 'limit="200"')]);
    // У меню широкого предела нет вовсе.
    same(['limit.items'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkText('<sx-block type="menu" limit="61" view="nope"></sx-block>', 'text')));
    ok(substr_count($see('cc', 'limit="200"'), 'data-sx-item') === 3, 'до 200 с частью');
    // Вошли не все: совет, а не отказ. Прочие шаблоны об этом молчат.
    same([['part.more'], [], []], [$text('cc', 'limit="2"'), $text('cc', 'limit="3"'), $text('plain', 'limit="2"')]);
    same([], $text('cc', 'limit="1" exclude="current"'), 'по открытой странице не сосчитать');
    // Без ключа — совет при проверке шаблона и текста.
    Yii::$app->yaMap->api_key = '';
    same(['part.map.key'], $text('cc', 'limit="60"'));
    same(['part.map.key'], array_map(fn ($issue) => $issue->code, Fixture::page()->blockAdvice(['item' => 'x', 'wrapper' => '{%- part "map" -%}{{ items }}'])));
    Yii::$app->yaMap->api_key = 'test-key-secret';
});

test('lists.queries', function () use ($see) {
    // Число запросов от числа записей не растёт.
    $count = function (int $limit) use ($see): int {
        Yii::$app->cache->flush();
        $see('cc', "limit=\"$limit\"");

        return count(queries(function () use ($see, $limit) {
            DataTags::invalidate([DataTags::content((int) Fixture::$site->id, (int) Fixture::$news->id)]);
            $see('cc', "limit=\"$limit\"");
        }));
    };
    $few = $count(3);
    for ($i = 0; $i < 60; $i++) {
        Fixture::element("many$i", ['name' => "Запись $i", 'priority' => 900 + $i], ['city' => "Город $i"]);
    }
    same($few, $count(60));
});

test('lists.old', function () use ($see) {
    // Обёртка без частей идёт прежним движком: слово part в тексте ничего не меняет.
    view('old', 'content', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div class="part">part {{ items }}</div>']);
    $page = Fixture::page();
    $page->prepare('<sx-block '.news('limit="1"').' view="old"></sx-block>');
    same(null, (function () { return $this->wrapperEngine; })->call($page));
});

test('lists.examples', function () use ($see) {
    // Примеры принимаются как есть, в том виде, в каком их отдаёт API и читает команда site-blocks/save.
    person();
    same(['cards-slider', 'cards-grid', 'dealer-brands'], array_keys(call('cms_view_source_get', ['source' => 'content'])['examples']));
    denied('Примера «nope»', fn () => call('cms_view_source_get', ['source' => 'content', 'example' => 'nope']));
    denied('ни одного', fn () => call('cms_view_source_get', ['source' => 'menu', 'example' => 'cards-grid']));
    // Ключу без права на скрипты часть js не отдаётся, а остальные образцы на той же карточке приходят сразу.
    $plain = call('cms_view_source_get', ['source' => 'content', 'example' => 'cards-grid']);
    same([['cards-slider'], false, true], [array_keys($plain['example']['also']), isset($plain['example']['also']['cards-slider']['parts']['js']), str_contains($plain['message'], 'cms.view.script')]);
    foreach (['cards-slider', 'cards-grid'] as $code) {
        $example = call('cms_view_source_get', ['source' => 'content', 'example' => $code], scripter())['example'];
        same([$code === 'cards-slider', $code !== 'cards-slider'], [isset($example['parts']['js']), isset($example['also']['cards-slider']['parts']['js'])]);
        foreach ($example['fragments'] as $name => $fragment) {
            $saved = call('cms_view_draft_save', ['code' => $name] + $fragment + (CmsSiteView::findOne(['code' => $name, 'cms_site_id' => Fixture::$site->id]) ? ['version' => 1] : []));
            same([true, []], [$saved['valid'], $saved['issues']]);
            $saved['published_version'] or call('cms_view_publish', ['code' => $name, 'version' => 1, 'current_version' => 0]);
        }
        // Без права на скрипты: пример ставится без части js.
        $saved = call('cms_view_draft_save', ['code' => $code, 'source' => 'content', 'parts' => array_diff_key($example['parts'], ['js' => 1])]);
        same([true, [], false], [$saved['valid'], $saved['issues'], isset($saved['advice'])]);
        isset($example['parts']['js']) and barred('cms.view.script', fn () => call('cms_view_draft_save', ['code' => "$code-js", 'source' => 'content', 'parts' => $example['parts']]));
        call('cms_view_publish', ['code' => $code, 'version' => 1, 'current_version' => 0]);
        $html = $see($code, 'limit="3"');
        ok(substr_count($html, ' class="card"') === 3 && !str_contains($html, '<button'), $html);
    }
    same(true, call('cms_view_draft_save', ['code' => 'cards-slider', 'version' => 1, 'parts' => call('cms_view_source_get', ['source' => 'content', 'example' => 'cards-slider'])['example']['parts']], scripter())['valid']);
});
