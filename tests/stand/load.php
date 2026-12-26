<?php
// Сколько блок стоит базе: число запросов не растёт от числа элементов, с кешем остаётся один.
$db = Yii::$app->db;
for ($i = 0; $i < 60; $i++) {
    $tree = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "s$i", "Раздел $i", ['image_id' => Fixture::$image] + ($i % 3 ? [] : ['redirect_tree_id' => Fixture::$trees[Fixture::$site->id.'/blog/tips']->id]));
    Fixture::tree(Fixture::$site, $tree, 'in', "Внутри $i");
    $id = Fixture::element("many$i", ['name' => "Много $i", 'tree_id' => $tree->id, 'image_id' => Fixture::$image, 'description_short' => '<p>Кратко'], ['city' => 'Химки', 'kind' => ['new', 'hit'], 'photo' => Fixture::$image, 'rate' => $i]);
    $db->createCommand()->insert('{{%cms_content_element_image}}', ['content_element_id' => $id, 'storage_file_id' => Fixture::$image])->execute();
}
view('full', 'content', '<article><a href="{{ item.url }}"><img src="{{ item.image | thumb: 60, 60 }}"></a>{{ item.intro | raw }}{{ item.section.name }}<a href="{{ item.section.url }}">1</a>{% for x in item.images %}<img src="{{ x | thumb: 50, 50 }}">{% endfor %}{{ item.props.city }}{{ item.props.kind | join: ", " }}<img src="{{ item.props.photo.image | thumb: 50, 50 }}"></article>');
view('short', 'content', '{{ item.name }}');
view('sfull', 'section', '<a href="{{ item.url }}"><img src="{{ item.image | thumb: 60, 60 }}">{{ item.props.icon }}</a>{% for x in item.items %}<a href="{{ x.url }}">{{ x.name }}</a>{% endfor %}');
view('mfull', 'menu', '<a href="{{ item.url }}">{{ item.name }}</a>{% for x in item.items %}<a href="{{ x.url }}">{{ x.name }}</a>{% for y in x.items %}<a href="{{ y.url }}">{{ y.name }}</a>{% endfor %}{% endfor %}');
view('cfull', 'contacts', '{% for x in item.phones %}{{ x.value }}{% endfor %}{% for x in item.addresses %}{{ x.value }}{% for y in x.phones %}{{ y.value }}{% endfor %}{% endfor %}');

/** Запросы первого показа и показа из кеша. */
function price(string $html): array
{
    show($html); // схема таблиц и домен сайта — не цена блока: их читает любая страница
    Yii::$app->cache->flush();
    $cold = queries(fn () => ok(end_ok(Fixture::page(), $html), 'показ'));
    $warm = queries(fn () => ok(end_ok(Fixture::page(), $html), 'показ'));

    return [count($cold), count($warm), $cold, $warm];
}
function end_ok(skeeks\siteblocks\SiteBlocks $page, string $html): bool
{
    $page->prepare($html);
    foreach ($page->results() as $result) {
        if ($result->status !== 'ok') {
            throw new Exception("$result->status $result->code $result->message");
        }
    }

    return true;
}

test('load.content', function () {
    [$few] = price(block(news('view="full" limit="2" section="uslugi"')));
    [$many, $warm, $list] = price(block(news('view="full" limit="60" section="uslugi"')));
    echo "  | записи: 2 элемента — $few, 60 элементов — $many, из кеша — $warm\n";
    same($few, $many, implode("\n", $list));
    ok($many <= 18, "$many:\n".implode("\n", $list));
    same(1, $warm);
});
test('load.uses', function () {
    // чего в шаблоне нет, того не загружаем
    [$short, , $list] = price(block(news('view="short" limit="60"')));
    [$full] = price(block(news('view="full" limit="60"')));
    echo "  | записи: только название — $short, все поля — $full\n";
    ok($short <= $full - 5, "$short и $full");
    ok(!preg_grep('~description_|storage_file|cms_content_element_property~', $list), implode("\n", $list));
});
test('load.section', function () {
    [$few] = price(block('type="section" parent="uslugi" view="sfull" limit="2"'));
    [$many, $warm, $list] = price(block('type="section" parent="uslugi" view="sfull"'));
    echo "  | разделы: 2 — $few, 60 с вложенными — $many, из кеша — $warm\n";
    ok($many <= $few + 1, "$few и $many: ".implode("\n", $list)); // раздел-ссылка читает цель
    same(1, $warm);
});
test('load.menu', function () {
    [$cold, $warm, $list] = price(block('type="menu" view="mfull"'));
    echo "  | меню на 130 пунктов — $cold, из кеша — $warm\n";
    ok($cold <= 6, "$cold: ".implode("\n", $list));
    same(1, $warm);
});
test('load.page', function () {
    // шаблоны всех блоков страницы читаются одним запросом
    [, $warm, , $list] = price(block(news('view="full"')).block(news('view="short"')).block('type="menu" view="mfull"').block('type="contacts" view="cfull"'));
    echo "  | страница из 4 блоков из кеша — $warm\n";
    same(1, $warm, implode("\n", $list));
});
