<?php
// Показ блоков на своём сайте: что выводится, в каком порядке и что получает посетитель при ошибке.
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\CmsSiteViewVersion;

view('line', 'content', '<i>{{ item.name }}</i>');
view('menu', 'menu', ['wrapper' => '<nav><ul>{{ items }}</ul></nav>', 'item' => '<li class="{% if item.open %}open{% endif %}{% if item.active %} active{% endif %}"><a href="{{ item.url }}">{{ item.name }}</a>{% for child in item.items %}<b class="{% if child.open %}open{% endif %}">{{ child.name }}</b>{% endfor %}</li>']);
$names = fn (string $more) => str_replace(['<i>', '</i>'], ['', ''], show(block(news('view="line" '.$more))));

// --- записи
test('content.published', function () use ($names) {
    same('Третья Вторая Первая', $names(''), 'свой порядок; выключенной, будущей, снятой и чужой нет');
    foreach (['off', 'future', 'past', 'foreign'] as $key) {
        same('', $names('ids="'.Fixture::$ids[$key].'"'), "перечень не открывает: $key");
    }
});
test('content.sort', function () use ($names) {
    same('Третья Вторая Первая', $names('sort="date"'));
    same('Первая Вторая Третья', $names('sort="date-asc"'));
    same('Вторая Первая Третья', $names('sort="name"'));
    same('Третья Первая Вторая', $names('sort="name-desc"'));
    same('Вторая Третья Первая', $names('sort="popular"'), 'просмотров поровну — по номеру');
    same('Третья Вторая', $names('limit="2"'));
});
test('content.ids', function () use ($names) {
    $ids = Fixture::$ids;
    same('Вторая Третья Первая', $names("ids=\"{$ids['second']}, {$ids['third']},{$ids['off']},{$ids['first']},999999999\""));
    same('Третья Вторая Первая', $names("ids=\"{$ids['second']},{$ids['third']},{$ids['first']}\" sort=\"date\""));
    same('Вторая', $names("ids=\"{$ids['second']},{$ids['third']}\" limit=\"1\""), 'предел отрезает конец перечня');
});
test('content.section', function () use ($names) {
    $id = Fixture::element('deep', ['name' => 'Глубокая', 'tree_id' => Fixture::$trees[Fixture::$site->id.'/blog/hidden/deep']->id, 'priority' => 1]);
    same('Вторая Первая', $names('section="blog"'), 'раздел под выключенным не считается');
    same('Первая', $names('section="blog" subsections="no"'));
    same('Вторая', $names('section="blog/tips"'));
    same('Вторая', $names('section="'.Fixture::$trees[Fixture::$site->id.'/blog/tips']->id.'"'));
    Yii::$app->db->createCommand()->insert('{{%cms_content_element_tree}}', ['element_id' => Fixture::$ids['third'], 'tree_id' => Fixture::$trees[Fixture::$site->id.'/blog/tips']->id])->execute();
    Yii::$app->cache->flush();
    same('Третья Вторая', $names('section="blog/tips"'), 'дополнительный раздел записи');
    Yii::$app->db->createCommand()->delete('{{%cms_content_element_tree}}', ['element_id' => Fixture::$ids['third']])->execute();
    Yii::$app->db->createCommand()->delete('{{%cms_content_element}}', ['id' => $id])->execute();
    Yii::$app->cache->flush();
});
test('content.section.errors', function () {
    same('error:section.unknown', reason(block(news('view="line" section="net"'))));
    same('error:section.unknown', reason(block(news('view="line" section="blog/hidden"'))), 'выключенный раздел');
    same('error:section.unknown', reason(block(news('view="line" section="'.Fixture::$trees[Fixture::$other->id.'/blog']->id.'"'))), 'раздел чужого сайта');
    $tree = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], 'tips', 'Ещё советы');
    same('error:section.ambiguous', reason(block(news('view="line" section="tips"'))));
    $tree->delete();
});
test('content.filter', function () use ($names) {
    same('Третья Первая', $names('filter-city="Химки"'));
    same('Третья Вторая Первая', $names('filter-city="Химки | Тверь"'));
    same('Вторая Первая', $names('filter-kind="hit"'), 'по коду значения');
    same('Первая', $names('filter-kind="Новинка"'), 'по самому значению');
    same('Первая', $names('filter-istop="yes"'), 'код с большой буквой: разборщик HTML отдаёт строчные');
    same('Третья Вторая', $names('filter-isTop="no"'));
    same('Первая', $names('filter-rate="4.5" filter-city="Химки"'));
    same('Первая', $names('has="image"'));
    foreach (['filter-net="1"' => 'param.filter', 'filter-photo="1"' => 'param.filter', 'filter-client="current"' => 'current.missing', 'filter-city="current"' => 'param.filter', 'filter-rate="много"' => 'param.value', 'filter-="1"' => 'param.unknown'] as $more => $code) {
        same("error:$code", reason(block(news('view="line" '.$more))), $more);
    }
});
test('content.fields', function () {
    view('all', 'content', '{{ item.id }}|{{ item.code }}|{{ item.date | date: "%Y" }}|{{ item.views }}|{{ item.intro | raw }}|{{ item.text | raw }}|{{ item.section.name }}|{{ item.section.url }}|{{ item.url }}|{{ item.image.alt }}|{{ item.image.width }}|<img src="{{ item.image | thumb: 60, 40 }}">|{{ item.props.city }}|{{ item.props.rate }}|{{ item.props.kind | join: "+" }}|{% if item.props.isTop %}да{% endif %}|<img src="{{ item.props.photo.image | thumb: 50, 50 }}">{{ item.props.photo.ext }}|{{ item.props.body | raw }}');
    $id = Fixture::$ids['first'];
    $parts = explode('|', show(block(news("view=\"all\" ids=\"$id\""))));
    same([(string) $id, 'e-first', (new DateTime('@'.(time() - 3000)))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y'), '5', '<p>Кратко <b>о первой</b></p>', '<p>Полный текст</p>', 'Блог'], array_slice($parts, 0, 7), 'незакрытые теги закрыты');
    ok(str_ends_with($parts[7], '/blog') && str_ends_with($parts[8], "/e-first-$id"), "$parts[7] $parts[8]");
    same('Первая', $parts[9]);
    ok($parts[10] > 700 && preg_match('~<img src="/uploads/[^"]+sx-filter__skeeks-cms-components-imaging-filters-Thumbnail/[^"]+w=60&amp;h=40~', $parts[11]), $parts[11]);
    same(['Химки', '4.5', 'Новинка+Хит', 'да'], array_slice($parts, 12, 4));
    ok(preg_match('~w=50&amp;h=50[^"]*">(jpg|png|webp|jpeg)$~', $parts[16]), $parts[16]);
    same('<i>тело</i>', $parts[17]);
    // те же адреса, что у ядра
    same(skeeks\cms\models\CmsContentElement::findOne($id)->getUrl(), html_entity_decode($parts[8]));
});
test('content.same-day', function () {
    // Одна дата: сначала поле «Сортировка», затем номер — у date больший первым, у date-asc меньший.
    $at = time() - 500000;
    foreach (['d1' => 30, 'd2' => 10, 'd3' => 20, 'd4' => 20] as $key => $priority) {
        Fixture::element($key, ['name' => $key, 'published_at' => $at, 'priority' => $priority, 'tree_id' => null]);
    }
    Fixture::element('d5', ['name' => 'd5', 'published_at' => $at + 1, 'priority' => 900, 'tree_id' => null]);
    $ids = implode(',', array_map(fn ($key) => Fixture::$ids[$key], ['d1', 'd2', 'd3', 'd4', 'd5']));
    foreach (['date' => 'd5 d2 d4 d3 d1', 'date-asc' => 'd2 d3 d4 d1 d5'] as $sort => $right) {
        same($right, strip_tags(show(block(news("view=\"line\" ids=\"$ids\" sort=\"$sort\"")))), $sort);
    }
    skeeks\cms\models\CmsContentElement::deleteAll(['id' => explode(',', $ids)]);
    Yii::$app->cache->flush();
});
test('content.total', function () {
    $db = Yii::$app->db;
    $see = fn (string $code, string $more = '') => show(block(news("view=\"$code\" $more")));
    $of = fn (string $code, string $more = '') => (function () use ($code, $more, $see) { Yii::$app->cache->flush(); return queries(fn () => $see($code, $more)); })();
    view('n-total', 'content', ['wrapper' => '<p>{{ total }} {{ total | plural: "запись", "записи", "записей" }}, выведено бы {{ count }}</p>', 'item' => '', 'empty' => 'пусто']);
    same('<p>3 записи, выведено бы 3</p>', $see('n-total'));
    same('<p>3 записи, выведено бы 2</p>', $see('n-total', 'limit="2"'));
    same('<p>1 запись, выведено бы 1</p>', $see('n-total', 'section="uslugi"'), 'отборы действуют');
    same('пусто', $see('n-total', 'filter-city="Нет такого"'));
    same('пусто', $see('n-total', 'min-items="4"'));
    ok(str_starts_with(Fixture::page()->prepare(block(news('view="n-total"'))), '<p data-sx-block="content:n-total">'), 'без лишней обёртки');
    same([], array_filter($of('n-total'), fn ($sql) => preg_match('~^SELECT (?!COUNT|MIN).* FROM `cms_content_element`~', $sql)), 'записи не загружаются');
    // Число рядом со списком: считать заново нужно, только если список упёрся в предел.
    view('n-both', 'content', ['wrapper' => '<p>{{ count }} из {{ total }}: {{ items }}</p>', 'item' => '{{ item.name }}']);
    same('<p>2 из 3: Третья Вторая</p>', $see('n-both', 'limit="2"'));
    same('<p>3 из 3: Третья Вторая Первая</p>', $see('n-both'));
    $counted = fn (array $list) => count(array_filter($list, fn ($sql) => str_starts_with($sql, 'SELECT COUNT(*)') && str_contains($sql, 'cms_content_element')));
    same([1, 0], [$counted($of('n-both', 'limit="2"')), $counted($of('n-both'))]);
    // Будущая запись появляется в числе сама, выключенная уходит.
    $id = Fixture::element('later', ['name' => 'Скоро', 'published_at' => time() + 2, 'tree_id' => null]);
    Yii::$app->cache->flush();
    ok(str_contains($see('n-total'), '3 записи'), 'ещё рано');
    sleep(3);
    ok(str_contains($see('n-total'), '4 записи'), 'вышла');
    $record = skeeks\cms\models\CmsContentElement::findOne($id);
    $record->delete();
    ok(str_contains($see('n-total'), '3 записи'), 'удалена');
    // Другие источники.
    foreach (['section' => [2, ''], 'menu' => [2, ''], 'contacts' => [1, '']] as $source => [$count]) {
        view("n-$source", $source, ['wrapper' => '<p>{{ total }}/{{ count }}</p>', 'item' => '']);
        same("<p>$count/$count</p>", show(block("type=\"$source\" view=\"n-$source\"")), $source);
    }
    same('<p>1/1</p>', show(block('type="menu" view="n-menu" items="blog"')));
    // До публикации: число или элементы — что-то одно быть обязано.
    $check = fn (array $parts) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', $parts));
    same([[], ['view.items'], ['view.items', 'view.item'], ['view.item'], [], ['view.item']], [$check(['item' => '', 'wrapper' => '{{ count }}']), $check(['item' => 'x', 'wrapper' => '<p>x</p>']), array_reverse($check(['item' => '', 'wrapper' => '<p>x</p>'])), $check(['item' => '', 'wrapper' => '{{ items }}']),
        $check(['item' => 'x', 'wrapper' => '{{ total }}{{ items }}']), $check(['item' => ''])]);
});
test('content.loop', function () {
    view('loop', 'content', ['wrapper' => '<div>{{ count }}:{{ items }}</div>', 'item' => '<b>{{ loop.index }}{% if loop.first %}первая{% endif %}{% if loop.last %}последняя{% endif %}</b>']);
    same('<div>3:<b>1первая</b> <b>2</b> <b>3последняя</b></div>', show(block(news('view="loop"'))));
});
test('content.access', function () {
    // запись с собственным доступом: как на её странице
    $db = Yii::$app->db;
    $name = 'cms/cms-content-element__'.Fixture::$ids['second'];
    $db->createCommand()->insert('{{%auth_item}}', ['name' => $name, 'type' => 2])->execute();
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => Fixture::$news->id])->execute();
    Yii::$app->cache->flush();
    $page = Fixture::page();
    same('<i>Третья</i> <i>Первая</i>', show(block(news('view="line"')), $page));
    same(false, $page->results()[0]->cached);
    show(block(news('view="line"')), $page = Fixture::page());
    same(false, $page->results()[0]->cached, 'в общий кеш такой список не попадает');
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 0], ['id' => Fixture::$news->id])->execute();
    $db->createCommand()->delete('{{%auth_item}}', ['name' => $name])->execute();
    Yii::$app->cache->flush();
});
test('content.off', function () {
    same('error:content.unknown', reason(block('type="content" content="net" view="line"')));
    Yii::$app->db->createCommand()->update('{{%cms_content}}', ['is_active' => 0], ['id' => Fixture::$news->id])->execute();
    Yii::$app->cache->flush();
    same('error:content.unknown', reason(block(news('view="line"'))));
    Yii::$app->db->createCommand()->update('{{%cms_content}}', ['is_active' => 1, 'is_have_page' => 0], ['id' => Fixture::$news->id])->execute();
    Yii::$app->cache->flush();
    view('link', 'content', '{% if item.url %}ссылка{% else %}нет{% endif %}');
    same('нет нет нет', show(block(news('view="link"'))), 'у записей нет своих страниц');
    Yii::$app->db->createCommand()->update('{{%cms_content}}', ['is_have_page' => 1], ['id' => Fixture::$news->id])->execute();
    Yii::$app->cache->flush();
});

test('content.section.off', function () {
    // запись видна, а её выключенный раздел — нет
    view('of', 'content', '{{ item.name }}{% if item.section %}: {{ item.section.name }}{% endif %}');
    $id = Fixture::element('inoff', ['name' => 'Запись', 'tree_id' => Fixture::$trees[Fixture::$site->id.'/blog/hidden']->id]);
    same('Запись', show(block(news("view=\"of\" ids=\"$id\""))));
    $foreign = Fixture::element('inforeign', ['name' => 'Запись', 'tree_id' => Fixture::$trees[Fixture::$other->id.'/blog']->id]);
    same('Запись', show(block(news("view=\"of\" ids=\"$foreign\""))), 'раздел чужого сайта');
    Yii::$app->db->createCommand()->delete('{{%cms_content_element}}', ['id' => [$id, $foreign]])->execute();
});

// --- разделы
test('section.list', function () {
    view('sections', 'section', '<i>{{ item.name }}{% for child in item.items %}+{{ child.name }}{% endfor %}</i>');
    same('<i>Услуги+Ссылка+Дизайн</i> <i>Блог+Советы</i>', show(block('type="section" view="sections"')));
    same('<i>Советы</i>', show(block('type="section" parent="blog" view="sections"')));
    same('<i>Блог+Советы</i>', show(block('type="section" view="sections" has="image"')));
    same('<i>Советы</i> <i>Блог+Советы</i>', show(block('type="section" view="sections" ids="'.Fixture::$trees[Fixture::$site->id.'/blog/tips']->id.','.Fixture::$trees[Fixture::$site->id.'/blog/hidden']->id.','.Fixture::$trees[Fixture::$other->id.'/blog']->id.','.Fixture::$trees[Fixture::$site->id.'/blog']->id.'"')), 'выключенный и чужой пропущены');
    same('<i>Советы</i> <i>Услуги+Ссылка+Дизайн</i> <i>Блог+Советы</i> <i>Ссылка</i> <i>Дизайн</i>', show(block('type="section" view="sections" subsections="yes"')), 'все уровни одним списком, под выключенным — нет');
});
test('section.url', function () {
    view('urls', 'section', '{{ item.url }}');
    $trees = Fixture::$trees;
    $site = Fixture::$site->id;
    ok(str_ends_with(show(block('type="section" view="urls" ids="'.$trees["$site/uslugi/seo"]->id.'"')), '/blog/tips'), 'раздел-ссылка');
    // ссылки по кругу: штатный адрес зациклился бы
    Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['redirect_tree_id' => $trees["$site/uslugi/seo"]->id], ['id' => $trees["$site/blog/tips"]->id])->execute();
    Yii::$app->cache->flush();
    same('', show(block('type="section" view="urls" ids="'.$trees["$site/uslugi/seo"]->id.'"')));
    Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['redirect_tree_id' => null], ['id' => $trees["$site/blog/tips"]->id])->execute();
    Yii::$app->cache->flush();
});

// --- меню и контакты
test('menu.open', function () {
    $site = Fixture::$site->id;
    $shown = function (string $dir) use ($site) {
        Yii::$app->cms->setCurrentTree(Fixture::$trees["$site/$dir"]);

        return preg_replace('~ href="[^"]*"~', '', show(block('type="menu" view="menu"')));
    };
    same('<nav><ul><li class=""><a>Услуги</a><b class="">Ссылка</b><b class="">Дизайн</b></li> <li class="open active"><a>Блог</a><b class="">Советы</b></li></ul></nav>', $shown('blog'));
    same('<nav><ul><li class="open"><a>Услуги</a><b class="">Ссылка</b><b class="open">Дизайн</b></li> <li class=""><a>Блог</a><b class="">Советы</b></li></ul></nav>', $shown('uslugi/design'));
    same('<nav><ul><li class="open"><a>Услуги</a><b class="open">Ссылка</b><b class="">Дизайн</b></li> <li class="open"><a>Блог</a><b class="open">Советы</b></li></ul></nav>', $shown('blog/tips'), 'открыт раздел, на который ведёт ссылка');
    same('<nav><ul><li class=""><a>Дизайн</a></li></ul></nav>', preg_replace(['~ href="[^"]*"~', '~<li class="[^"]*"><a>Ссылка</a></li> ~'], '', show(block('type="menu" root="uslugi" view="menu"'))));
});
test('menu.items', function () {
    $site = Fixture::$site->id;
    view('mi', 'menu', '<i>{{ item.name }}{% if item.active %}!{% elsif item.open %}*{% endif %}{% for x in item.items %}({{ x.name }}{% if x.active %}!{% elsif x.open %}*{% endif %}{% for y in x.items %}[{{ y.name }}]{% endfor %}){% endfor %}</i>');
    $deep = Fixture::tree(Fixture::$site, Fixture::$trees["$site/blog/tips"], 'one', 'Один', ['priority' => 2]);
    Fixture::tree(Fixture::$site, $deep, 'two', 'Два');
    Yii::$app->cache->flush();
    $see = function (string $more, ?string $dir = null) { visit($dir); return preg_replace('~</?i>~', '', str_replace('</i> <i>', ' / ', show(block('type="menu" view="mi" '.$more)))); };
    $note = fn () => array_column(Yii::$app->siteBlocks->results()[0]->notices, 1);
    same('Блог(Советы[Один]) / Услуги(Ссылка)(Дизайн)', $see('items="blog|uslugi"'), 'порядок как написан, подразделы на месте');
    same('Услуги(Ссылка)(Дизайн) / Блог(Советы[Один])', $see(' items=" uslugi | blog | uslugi " '), 'повтор и пробелы');
    same('Советы(Один[Два]) / Блог(Советы[Один])', $see('items="blog/tips|blog"'), 'раздел и сам по себе, и внутри другого; глубина — три уровня');
    same('Дизайн / Советы(Один[Два])', $see('items="design|tips"'), 'код раздела второго уровня');
    same('Блог*(Советы![Один]) / Услуги*(Ссылка!)(Дизайн)', $see('items="blog|uslugi"', 'blog/tips'), 'открытый пункт и ветка, ссылка на него — тоже');
    same('Услуги(Ссылка)(Дизайн)', $see('items="uslugi|blog" limit="1"'));
    ok(str_contains($note()[0], 'больше 1 пунктов'), implode($note()));
    // Выключен, удалён, чужой, неоднозначный: остальные на месте.
    same('Блог(Советы[Один])', $see('items="blog/hidden|blog|net"'));
    same(['Пунктов меню нет. Раздел «blog/hidden» выключен; Раздела «net» на сайте нет'], $note());
    $see('items="blog/hidden|blog|net"');
    ok(Yii::$app->siteBlocks->results()[0]->cached && count($note()) === 1, 'и из кеша об этом помнится');
    same('', $see('items="net"'), 'ни одного — пустое меню');
    same('empty', Yii::$app->siteBlocks->results()[0]->status);
    foreach (['items="blog" root="uslugi"' => 'param.value', 'items="current"' => 'param.value', 'items="|"' => 'limit.items', 'items="a b"' => 'param.value', 'items="'.implode('|', range(1, 61)).'"' => 'limit.items'] as $more => $code) {
        same("error:$code", reason(block('type="menu" view="mi" '.$more)), $more);
    }
    // До публикации: неизвестный раздел — ошибка, выключенный — предупреждение.
    $check = fn (string $more, string $part = 'wrapper') => [array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('contacts', ['item' => 'x', 'wrapper' => '<b>{{ items }}</b>'.block('type="menu" view="mi" '.$more)])),
        array_map(fn ($issue) => $issue->code, Fixture::page()->blockAdvice(['wrapper' => block('type="menu" view="mi" '.$more)])), array_map(fn ($issue) => $issue->code, Fixture::page()->checkText(block('type="menu" view="mi" '.$more), 'текст'))];
    same([[], [], []], $check('items="blog|uslugi"'));
    same([['section.unknown'], [], ['section.unknown']], $check('items="blog|net"'));
    same([[], ['menu.item'], ['menu.item']], $check('items="blog|blog/hidden"'));
    same([['param.value'], [], ['param.value']], $check('items="blog" root="blog"'));
    $foreign = Fixture::$trees[Fixture::$other->id.'/blog']->id;
    same([['section.unknown'], [], ['section.unknown']], $check("items=\"$foreign\""), 'раздел чужого сайта');
    same('', $see("items=\"$foreign\""));
    CmsTree::deleteAll(['id' => Fixture::$trees["$site/blog/tips/one/two"]->id]);
    CmsTree::deleteAll(['id' => $deep->id]);
    visit(null);
    Yii::$app->cache->flush();
});
test('menu.deep', function () {
    // Раздел четвёртого уровня выбран отдельно: внутри чужой ветки он глубже трёх уровней не выходит.
    $site = Fixture::$site->id;
    $made = [];
    $parent = Fixture::$trees["$site/blog/tips"];
    foreach (['a', 'b', 'c'] as $code) {
        $made[] = $parent = Fixture::tree(Fixture::$site, $parent, $code, strtoupper($code));
    }
    Yii::$app->cache->flush();
    $items = (new skeeks\siteblocks\source\MenuSource)->load(['items' => ['blog', 'blog/tips/a/b'], 'limit' => 60], new skeeks\siteblocks\source\SourceContext(Fixture::$site, new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 60), ['item.items']))->items;
    $names = fn (array $items) => implode(' ', array_map(fn ($item) => $item['name'].($item['items'] ? '('.implode(' ', array_map(fn ($inner) => $inner['name'].($inner['items'] ? '['.implode(' ', array_map(fn ($last) => $last['name'].count($last['items']), $inner['items'])).']' : ''), $item['items'])).')' : ''), $items));
    same('Блог(Советы[A0]) B(C)', $names($items));
    foreach (array_reverse($made) as $tree) {
        CmsTree::deleteAll(['id' => $tree->id]);
    }
    Yii::$app->cache->flush();
});
test('markup.svg', function () {
    // Значок со «/» на конце тега карточку в обёртку не заворачивает, а обычный незакрытый тег — по-прежнему.
    view('icon', 'content', ['wrapper' => '<div><svg viewBox="0 0 1 1"><path d="M1"/></svg>{{ items }}</div>', 'item' => '<a href="{{ item.url }}">{{ item.name }}<svg viewBox="0 0 24 24"><path d="M5 12h14"/><circle r="1"/></svg></a>']);
    $html = Fixture::page()->prepare(block(news('view="icon" limit="1"')));
    ok(!str_contains($html, 'display:contents') && preg_match('~^<div data-sx-block="content:icon" data-sx-list><svg viewBox="0 0 1 1"><path d="M1"/></svg><a data-sx-item="content_element:\d+" href=~', $html) === 1, $html);
    view('icon', 'content', '<a href="{{ item.url }}">{{ item.name }}<i/></a>');
    ok(str_contains(Fixture::page()->prepare(block(news('view="icon" limit="1"'))), '<span data-sx-item='), 'незакрытый <i/>');
});
test('menu.props', function () {
    $db = Yii::$app->db;
    $site = Fixture::$site->id;
    $ids = array_map(fn ($dir) => Fixture::$trees["$site/$dir"]->id, ['blog', 'blog/tips', 'uslugi', 'uslugi/design']);
    $db->createCommand()->insert('{{%cms_tree_type_property}}', ['name' => 'Короткое имя', 'code' => $code = 'sn'.Fixture::$key, 'property_type' => 'S', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'is_multiple' => 0])->execute();
    $property = (int) $db->lastInsertID;
    foreach ([$ids[0] => 'Б <b>', $ids[1] => 'С', $ids[3] => 'Д'] as $id => $value) {
        $db->createCommand()->insert('{{%cms_tree_property}}', ['element_id' => $id, 'property_id' => $property, 'value' => $value, 'value_string' => $value])->execute();
    }
    CmsTree::updateAll(['description_short' => '<p>Кратко <b>о блоге</p><script>x()</script>'], ['id' => $ids[0]]);
    Yii::$app->cache->flush();
    view('mp', 'menu', "{{ item.props.$code | default: item.name }}:{{ item.intro | raw }}{% for x in item.items %}({{ x.props.$code | default: x.name }}{{ x.intro }}){% endfor %};");
    view('mn', 'menu', '{{ item.name }}{% for x in item.items %}({{ x.name }}){% endfor %};');
    same('Б &lt;b&gt;:<p>Кратко <b>о блоге</b></p>(С); Услуги:(Ссылка)(Д);', show(block('type="menu" items="blog|uslugi" view="mp"')));
    Yii::$app->cache->flush();
    show(block('type="menu" view="mn"'));
    Yii::$app->cache->flush();
    $plain = queries(fn () => show(block('type="menu" view="mn"')));
    Yii::$app->cache->flush();
    $rich = queries(fn () => show(block('type="menu" view="mp"')));
    $of = fn (array $list, string $piece) => count(array_filter($list, fn ($sql) => str_contains($sql, $piece)));
    same([0, 0, 2, 2], [$of($plain, 'FROM `cms_tree_property`'), $of($plain, 'description_short'), $of($rich, 'FROM `cms_tree_property`'), $of($rich, 'description_short')], 'только названное и по запросу на уровень');
    // Отметок шаблон не берёт — меню у всех страниц одно; подразделов нет — о них не спрашивают.
    view('mo', 'menu', '{{ item.name }};');
    Yii::$app->cache->flush();
    $one = queries(function () { foreach (['blog', 'uslugi', 'blog/tips'] as $i => $dir) { visit($dir); show(block('type="menu" items="blog|uslugi" view="mo"')); same($i > 0, Yii::$app->siteBlocks->results()[0]->cached, $dir); } visit(null); });
    same([1, 0], [$of($one, 'FROM `cms_tree` WHERE (`cms_site_id`'), $of($one, 'LIKE')], implode("\n", $one));
    // Поле сменили — меню новое сразу.
    show(block('type="menu" items="uslugi" view="mp"'));
    $record = skeeks\cms\models\CmsTreeProperty::findOne(['element_id' => $ids[3], 'property_id' => $property]);
    $record->value = $record->value_string = 'Дизайн-2';
    ok($record->save(false), 'поле');
    ok(str_contains(show(block('type="menu" items="uslugi" view="mp"')), 'Дизайн-2'), show(block('type="menu" items="uslugi" view="mp"')));
    CmsTree::updateAll(['description_short' => null], ['id' => $ids[0]]);
    $db->createCommand()->delete('{{%cms_tree_property}}', ['property_id' => $property])->execute();
    $db->createCommand()->delete('{{%cms_tree_type_property}}', ['id' => $property])->execute();
    Yii::$app->cache->flush();
});
test('contacts.phone', function () {
    foreach (['+7 495 789-02-52' => '+7 (495) 789-02-52', '+7 495 789-02-52 ext. 12' => '+7 (495) 789-02-52 доб. 12', '+7 (495) 111-22-33' => '+7 (495) 111-22-33', '+74957890252' => '+7 (495) 789-02-52', '+7 (495) 789-02-52, доб.: 7' => '+7 (495) 789-02-52 доб. 7',
        '+7 800 555-35-35' => '+7 (800) 555-35-35', '+7 8352 12-34-56' => '+7 (8352) 12-34-56', '+7 (81378) 2-34-56' => '+7 (81378) 2-34-56', '+7 495 789 02 52 #101' => '+7 (495) 789-02-52 доб. 101',
        // иностранные и неразобранные — знак в знак
        '+375 17 123-45-67' => null, '+7 701 123-45-67' => null, '+7 7172 12-34-56' => null, '+44 20 7946 0958 ext. 3' => null, '8 (495) 789-02-52' => null, '+7 495 789-02' => null, '+7 495 789-02-52-1' => null,
        '+7 495 789-02-52 спросить Анну' => null, '+7 999 НЕЛЬЗЯ' => null, '' => null, "+7 495 789-02-52\n<b>" => null, '02' => null] as $value => $text) {
        same($text ?? (string) $value, skeeks\siteblocks\source\ContactText::phone((string) $value), $value);
    }
    Yii::$app->language = 'en';
    same('+7 (495) 789-02-52 ext. 12', skeeks\siteblocks\source\ContactText::phone('+7 495 789-02-52 ext. 12'));
    Yii::$app->language = 'ru';
});
test('contacts.hours', function () {
    $db = Yii::$app->db;
    view('hours', 'contacts', '{{ item.hours }}|{{ item.hours_full }}{% for a in item.addresses %}|{{ a.hours }}|{{ a.hours_full }}{% endfor %}{% for p in item.phones %}|{{ p.value }}|{{ p.text }}|{{ p.url }}{% endfor %}');
    $see = fn () => show(block('type="contacts" view="hours"'));
    $row = fn (string $days, ?string $from, ?string $to) => ['day' => str_split($days)] + ($from === null ? [] : ['startHour' => explode(':', $from)[0], 'startMinutes' => explode(':', $from)[1]]) + ($to === null ? [] : ['endHour' => explode(':', $to)[0], 'endMinutes' => explode(':', $to)[1]]);
    $set = function (string $table, ?array $time, array $more = []) use ($db) { $db->createCommand()->update("{{%$table}}", ['work_time' => $time === null ? null : json_encode($time)] + $more, [$table === 'cms_site' ? 'id' : 'cms_site_id' => Fixture::$site->id])->execute(); skeeks\siteblocks\cache\DataTags::invalidate([skeeks\siteblocks\cache\DataTags::contacts((int) Fixture::$site->id)]); };
    $site = $db->createCommand('SELECT work_time FROM {{%cms_site}} WHERE id='.Fixture::$site->id)->queryScalar();
    $phone = '|+7 (495) 111-22-33|+7 (495) 111-22-33|tel:+74951112233';
    foreach ([
        [[$row('12345', '09:00', '18:00')], 'Пн–пт, 9:00–18:00', 'Понедельник–пятница, 9:00–18:00'],
        [[$row('12345', '09:00', '18:00'), $row('67', '10:30', '15:05')], 'Пн–пт, 9:00–18:00; сб, вс, 10:30–15:05', 'Понедельник–пятница, 9:00–18:00; суббота, воскресенье, 10:30–15:05'],
        [[$row('1356', '00:00', '23:59')], 'Пн, ср, пт, сб, 0:00–23:59', 'Понедельник, среда, пятница, суббота, 0:00–23:59'],
        [[$row('7', null, null)], 'Вс', 'Воскресенье'], [[$row('1', '09:00', null)], 'Пн, с 9:00', 'Понедельник, с 9:00'], [[$row('1', null, '12:00')], 'Пн, до 12:00', 'Понедельник, до 12:00'],
        [null, '', ''], [[], '', ''], [[['day' => ['9']]], '', ''],
    ] as [$time, $short, $full]) {
        $set('cms_site', $time);
        same("$short|$full|$short|$full$phone", $see(), $short);
    }
    // У адреса свой режим, у сайта свой.
    $set('cms_site', [$row('12345', '09:00', '18:00')]);
    $set('cms_site_address', [$row('6', '10:00', '14:00')]);
    same("Пн–пт, 9:00–18:00|Понедельник–пятница, 9:00–18:00|Сб, 10:00–14:00|Суббота, 10:00–14:00$phone", $see());
    foreach (['en-US', 'de'] as $language) { // своего перевода нет — английский, как у готовых частей
        Yii::$app->language = $language;
        same("Mon–Fri, 9:00–18:00|Monday–Friday, 9:00–18:00|Sat, 10:00–14:00|Saturday, 10:00–14:00$phone", $see(), $language);
    }
    Yii::$app->language = 'ru';
    same("Пн–пт, 9:00–18:00|Понедельник–пятница, 9:00–18:00|Сб, 10:00–14:00|Суббота, 10:00–14:00$phone", $see(), 'язык — в ключе кеша');
    // Нужно одно время — телефон для этого не нужен.
    view('only', 'contacts', '{{ item.hours }}');
    same('Пн–пт, 9:00–18:00', show(block('type="contacts" view="only"')));
    $set('cms_site_address', null);
    $db->createCommand()->update('{{%cms_site}}', ['work_time' => $site], ['id' => Fixture::$site->id])->execute();
    skeeks\siteblocks\cache\DataTags::invalidate([skeeks\siteblocks\cache\DataTags::contacts((int) Fixture::$site->id)]);
});
test('contacts.fields', function () {
    view('contacts', 'contacts', '{% for x in item.phones %}<a href="{{ x.url }}">{{ x.value }}</a>{{ x.name }}{% endfor %}|{% for x in item.emails %}<a href="{{ x.url }}">{{ x.value }}</a>{% endfor %}|{% for x in item.addresses %}{{ x.value }}, {{ x.lat }}{% for s in x.schedule %}{{ s.days }}{% endfor %}{% endfor %}|{% for x in item.schedule %}{{ x.days }} {{ x.from }}–{{ x.to }};{% endfor %}|{% for x in item.socials %}{{ x.type }} {{ x.name }} {{ x.url }}{% endfor %}');
    $site = Fixture::$site->id;
    same("<a href=\"tel:+74951112233\">+7 (495) 111-22-33</a>Отдел продаж|<a href=\"mailto:mail@blocks.test\">mail@blocks.test</a>|Москва, д. $site, 55.7Пн–ПтВс|Пн–Пт 09:00–18:30;Вс 10:00–15:00;|telegram Telegram https://t.me/x$site", show(block('type="contacts" view="contacts"')));
});

// --- служебная разметка, пустой список, запасной текст
test('markup.platform', function () {
    view('grid', 'content', ['wrapper' => '<section><h2>Новости</h2><div class="grid">{{ items }}</div></section>', 'item' => '<article data-sx-item="content_element:1" class="card">{{ item.name }}</article>']);
    $id = Fixture::$ids['first'];
    same('<section data-sx-block="content:grid"><h2>Новости</h2><div data-sx-list class="grid"><article data-sx-item="content_element:'.$id.'" class="card">Первая</article></div></section>', Fixture::page()->prepare(block(news("view=\"grid\" ids=\"$id\""))), 'свой признак автора убран');
    view('two', 'content', '<dt>{{ item.name }}</dt><dd>1</dd>');
    same('<span data-sx-block="content:two" data-sx-list style="display:contents"><span data-sx-item="content_element:'.$id.'" style="display:contents"><dt>Первая</dt><dd>1</dd></span></span>', Fixture::page()->prepare(block(news("view=\"two\" ids=\"$id\""))));
    ok(str_contains(Fixture::page()->prepare(block('type="contacts" view="contacts"')), 'data-sx-item="contacts"'), 'у контактов номера нет');
});
test('empty.list', function () {
    $none = news('ids="999999999"');
    same('<p></p>', show('<p>'.block("$none view=\"grid\"").'</p>'), 'обёртка пустого списка не выводится');
    $page = Fixture::page();
    $page->prepare(block("$none view=\"grid\""));
    same('empty', $page->results()[0]->status);
    view('none', 'content', ['wrapper' => '<div>{{ items }}</div>', 'item' => '1', 'empty' => '<p>Пока пусто</p>']);
    same('<div><p>Пока пусто</p></div>', show(block("$none view=\"none\"")));
});
test('error.fallback', function () {
    foreach (['type="net" view="line"' => 'source.unknown', 'view="line"' => 'param.missing', news('view="net"') => 'view.unknown', news('view="menu"') => 'view.source', 'type="content" view="line"' => 'param.missing', news('') => 'view.missing',
        news('view="line" limt="3"') => 'param.unknown', news('view="line" limit="0"') => 'param.value', news('view="line" limit="61"') => 'limit.items', news('view="line" sort="price"') => 'param.value', news('view="line" ids="1;DROP TABLE x"') => 'param.value',
        news('view="line" ids="'.implode(',', range(1, 61)).'"') => 'limit.items', news('view="../line"') => 'view.unknown', news("view=\"line\" section=\"a' OR 1=1\"") => 'param.value'] as $attributes => $code) {
        same("error:$code", reason(block($attributes)), $attributes);
        same('<p>ЗАПАСНОЙ</p>', Fixture::page()->prepare('<p>'.block($attributes).'</p>'), $attributes);
    }
});
test('error.template', function () {
    // опубликовать такое нельзя, но в базе оно может оказаться: страница цела
    $view = view('broken', 'content', '1');
    foreach (['{{ item.name' => 'syntax', '<script>1</script>' => 'html.tag', '{% for x in (1..99999999) %}{% endfor %}' => 'limit.steps', '{{ item.name | nope }}' => 'filter.unknown', '<a href="{{ item.url }}' => 'html.syntax', '' => 'view.item'] as $source => $code) {
        Yii::$app->db->createCommand()->insert('{{%cms_site_view_version}}', ['cms_site_view_id' => $view->id, 'version' => random_int(10, 1 << 30), 'item_html' => $source, 'created_at' => time()])->execute();
        Yii::$app->db->createCommand()->update('{{%cms_site_view}}', ['current_version_id' => Yii::$app->db->lastInsertID], ['id' => $view->id])->execute();
        same("error:$code", reason(block(news('view="broken"'))), $source);
        same('<p>ЗАПАСНОЙ</p>', Fixture::page()->prepare('<p>'.block(news('view="broken"')).'</p>'), $source);
    }
});
final class BadSource implements skeeks\siteblocks\source\SourceInterface
{
    public function title(): string { return ''; }
    public function params(): array { return []; }
    public function type(?array $params, skeeks\siteblocks\source\SourceContext $context): skeeks\siteblocks\template\Type { return skeeks\siteblocks\template\Type::object('bad', ['name' => skeeks\siteblocks\template\Type::string()]); }
    public function load(array $params, skeeks\siteblocks\source\SourceContext $context): skeeks\siteblocks\source\ItemList { throw new RuntimeException('пароль базы'); }
    public function cache(array $params, skeeks\siteblocks\source\SourceContext $context): ?skeeks\siteblocks\source\CacheRule { return null; }
    public function placeScopes(array $params, skeeks\siteblocks\source\SourceContext $context): array { return []; }
}

test('error.source', function () {
    // источник чужого пакета упал
    $config = ['sources' => ['bad' => BadSource::class, 'wrong' => stdClass::class, 'off' => null, 'menu' => null]];
    Fixture::page($config)->views()->create('bad', 'bad', 'bad');
    $store = Fixture::page($config)->views();
    $store->publish($store->find('bad'), $store->addVersion($store->find('bad'), ['item' => '1']));
    foreach (['bad' => 'internal', 'wrong' => 'source.class', 'off' => 'source.unknown', 'menu' => 'source.unknown'] as $type => $code) {
        same("error:$code", reason(block("type=\"$type\" view=\"bad\""), $config), $type);
    }
});
// --- вложенные блоки
test('nested', function () {
    view('phones', 'contacts', '{% for x in item.phones %}{{ x.value }}{% endfor %}');
    view('outer', 'content', ['wrapper' => "<div>{{ items }}<sx-block type=\"contacts\" view=\"phones\"></sx-block></div>", 'item' => '<b>{{ item.name }}</b>']);
    $html = block(news('view="outer" limit="1"'));
    same('<div><b>Третья</b>+7 (495) 111-22-33</div>', show($html));
    same('<div><b>Третья</b>+7 (495) 111-22-33</div>', show($html), 'из кеша');
    view('outer2', 'content', '<b><sx-block type="content" content="'.Fixture::$news->code.'" limit="1" view="outer">нет</sx-block></b>');
    same('<b><div><b>Третья</b></div></b>', show(block(news('view="outer2" limit="1"'))), 'третий уровень — запасной текст');
    view('self', 'content', '<b><sx-block type="content" content="'.Fixture::$news->code.'" view="self">!</sx-block></b>');
    same('<b><b>!</b> <b>!</b> <b>!</b></b>', preg_replace('~^(<b>.*?</b></b>).*~', '$1', show(block(news('view="self"')))), 'сам в себе останавливается');
});
test('limit.blocks', function () {
    $page = Fixture::page(['maxBlocks' => 3]);
    same('11111 11111 11111 ЗАПАСНОЙ', str_replace(['<i>Третья</i>', 'x'], '11111', show(implode(' ', array_fill(0, 4, block(news('view="line" limit="1"')))), $page)));
    same('limit.blocks', $page->results()[3]->code);
    same(50, (new skeeks\siteblocks\SiteBlocks)->maxBlocks);
});
test('limit.page', function () {
    // общий расход: блоки по отдельности в пределах, страница — нет; показ из кеша тоже считается
    foreach (['первый показ' => implode('', array_map(fn ($i) => block(news('view="line" ids="'.Fixture::$ids['first'].','.(900000 + $i).'"')), range(1, 20))), 'из кеша' => str_repeat(block(news('view="line"')), 20)] as $try => $html) {
        $page = Fixture::page(['pageLimits' => ['outputBytes' => 200]]);
        $page->prepare($html);
        $codes = array_map(fn ($result) => $result->code, $page->results());
        ok($codes[0] === '' && end($codes) === 'limit.output', "$try: ".implode(',', $codes));
    }
});

// --- шаблоны
test('views.texts', function () {
    // Тексты шаблонов страницы — одним запросом; редакция, которая записана за другим шаблоном, чужого текста не отдаёт.
    foreach (['t1', 't2', 't3'] as $code) {
        view($code, 'content', "<b>$code</b>");
    }
    Yii::$app->cache->flush();
    $html = block(news('view="t1" limit="1"')).block(news('view="t2" limit="1"')).block(news('view="t3" limit="1"'));
    $sql = queries(function () use ($html) { same('<b>t1</b><b>t2</b><b>t3</b>', show($html)); });
    same(1, count(preg_grep('~FROM `cms_site_view_version`~', $sql)), implode("\n", $sql));
    $store = Fixture::page()->views();
    [$one, $two] = [$store->find('t1'), $store->find('t2')];
    same([(int) $one->current_version_id], array_keys($store->texts([(int) $one->current_version_id => (int) $one->id, (int) $two->current_version_id => (int) $one->id])));
    same([], $store->texts([(int) $one->current_version_id => (int) $one->id], [(int) $one->current_version_id]), 'прочитанное второй раз не читается');
    Yii::$app->db->createCommand()->update('{{%cms_site_view}}', ['current_version_id' => $two->current_version_id], ['id' => $one->id])->execute();
    same('error:view.version', reason(block(news('view="t1"'))));
});
test('views.versions', function () {
    $store = Fixture::page()->views();
    $view = view('post', 'content', ['item' => '<b>1</b>', 'css' => 'b{}', 'js' => 'alert(1)']);
    $first = $view->current_version_id;
    $second = $store->addVersion($view, ['item' => '<b>2</b>'], 'правка');
    same([2, '<b>2</b>', 'b{}', 'alert(1)'], [(int) $second->version, $second->item_html, $second->css, $second->js], 'часть, которой нет, берётся из прежней');
    same('<b>1</b>', show(block(news('view="post" limit="1"'))), 'черновик не виден');
    $store->publish($view, $second);
    same('<b>2</b>', show(block(news('view="post" limit="1"'))));
    $store->publish($view, CmsSiteViewVersion::findOne($first));
    same('<b>1</b>', show(block(news('view="post" limit="1"'))), 'возврат');
    ok(!str_contains(Fixture::page()->prepare(block(news('view="post"'))), 'alert'), 'JS никуда не выводится');
    foreach (['save' => fn () => $second->save(), 'delete' => fn () => $second->delete()] as $name => $call) {
        try {
            $second->item_html = 'x';
            $call();
        } catch (yii\base\NotSupportedException) {
            continue;
        }
        throw new Exception("редакцию можно изменить: $name");
    }
});
test('views.publish', function () {
    $store = Fixture::page()->views();
    $refused = function (string $code, callable $call) {
        try {
            $call();
        } catch (skeeks\siteblocks\BlockError $error) {
            same($code, $error->issueCode, $error->getMessage());

            return;
        }
        throw new Exception("не отказано: $code");
    };
    $view = $store->find('post');
    foreach (['{{ item.nope }}', '<b style="{{ item.name }}">', '', '<sx-block type="net"></sx-block>', '<sx-block type="menu" x="1"></sx-block>'] as $item) {
        $refused('view.invalid', fn () => $store->publish($view, $store->addVersion($view, ['item' => $item])));
    }
    $refused('view.invalid', fn () => $store->publish($view, $store->addVersion($view, ['item' => '1', 'wrapper' => '<div></div>'])));
    $refused('view.version', fn () => $store->publish($view, $store->find('line')->currentVersion));
    $refused('limit.template', fn () => $store->addVersion($view, ['item' => str_repeat('a', 70000)]));
    $refused('view.part', fn () => $store->addVersion($view, ['html' => '1']));
    $refused('view.save', fn () => $store->create('post', 'x', 'content'));
    $refused('view.save', fn () => $store->create('Post Card', 'x', 'content'));
    $refused('source.unknown', fn () => $store->create('x', 'x', 'net'));
    same('<b>1</b>', show(block(news('view="post" limit="1"'))));
    // чужой сайт
    $other = Fixture::page()->views(Fixture::$other);
    same(null, $other->find('post'));
    $refused('view.unknown', fn () => $other->publish($view, $view->currentVersion));
    $refused('view.unknown', fn () => $other->addVersion($view, ['item' => '1']));
    $store->setActive($view, false);
    same('error:view.off', reason(block(news('view="post"'))));
    $store->setActive($view, true);
    view('draft', 'content', '1', false);
    same('error:view.draft', reason(block(news('view="draft"'))));
});
test('views.place', function () {
    $store = Fixture::page()->views();
    foreach (['common', 'by-content', 'by-tree'] as $code) {
        view($code, 'content', "<b>$code</b>");
    }
    $shown = fn (string $more = '') => show(block(news('limit="1" '.$more)));
    $store->setPlace('content', $store->find('common'));
    same('<b>common</b>', $shown());
    $store->setPlace('content', $store->find('by-content'), 'content', (int) Fixture::$news->id);
    same('<b>by-content</b>', $shown());
    $store->setPlace('content', $store->find('by-tree'), 'tree', (int) Fixture::$trees[Fixture::$site->id.'/blog']->id);
    same('<b>by-content</b>', $shown());
    same('<b>by-tree</b>', $shown('section="blog"'), 'узкое условие важнее');
    same('<i>Вторая</i>', $shown('section="blog" view="line"'), 'view важнее места');
    $store->setPlace('content', $store->find('common'), 'content', (int) Fixture::$news->id);
    same('<b>common</b>', $shown(), 'место одно, шаблон заменён');
});
