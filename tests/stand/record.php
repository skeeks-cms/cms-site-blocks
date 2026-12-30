<?php
// Своя страница записи: места, данные, готовые части, переход на штатную страницу. Без HTTP — его проверяет records.php.
use skeeks\cms\models\{CmsContent, CmsContentElement, CmsTree};
use skeeks\siteblocks\cache\{BlockCache, DataTags};
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace};
use skeeks\siteblocks\SiteBlocks;

$db = Yii::$app->db;
$at = fn (string $dir) => Fixture::$trees[Fixture::$site->id.'/'.$dir]->id;
/** Второй вид содержимого со своими полями: дилер, город, регион. */
$region = new CmsContent(['name' => 'Регионы', 'code' => Fixture::$key.'-regions']); Fixture::saved($region);
$city = new CmsContent(['name' => 'Города', 'code' => Fixture::$key.'-cities']); Fixture::saved($city);
$dealer = new CmsContent(['name' => 'Дилеры', 'code' => Fixture::$key.'-dealers']); Fixture::saved($dealer);
Fixture::linkField($city, 'region', $region);
Fixture::linkField($dealer, 'town', $city);
foreach (['address', 'phone'] as $code) {
    $db->createCommand()->insert('{{%cms_content_property}}', ['name' => $code, 'code' => $code, 'property_type' => 'S', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'is_multiple' => 0, 'cms_site_id' => Fixture::$site->id])->execute();
    Fixture::$ids["prop.$code"] = (int) $db->lastInsertID;
    $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => Fixture::$ids["prop.$code"], 'cms_content_id' => $dealer->id])->execute();
}
DataTags::invalidate([DataTags::schema()]);
Fixture::element('obl', ['name' => 'Московская область', 'content_id' => $region->id]);
Fixture::element('khimki', ['name' => 'Химки', 'content_id' => $city->id], ['region' => Fixture::$ids['obl']]);
Fixture::element('oldtown', ['name' => 'НЕЛЬЗЯ город', 'content_id' => $city->id, 'published_to' => time() - 5], ['region' => Fixture::$ids['obl']]);
Fixture::element('d1', ['name' => 'Дилер Первый', 'content_id' => $dealer->id, 'tree_id' => $at('uslugi')], ['town' => Fixture::$ids['khimki'], 'address' => 'ул. Мира, 1', 'phone' => '+7 495 000-00-01']);
Fixture::element('d2', ['name' => 'Дилер Второй', 'content_id' => $dealer->id, 'tree_id' => $at('uslugi')], ['town' => Fixture::$ids['khimki'], 'address' => 'ул. Мира, 2']);

/** Новая редакция шаблона страницы; без публикации — $publish = false. */
function pageView(string $code, string|array $parts, bool $publish = true): CmsSiteView
{
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, "Страница $code", 'content', 'page');
    $version = $store->addVersion($view, is_array($parts) ? $parts : ['item' => $parts]);
    $publish and $store->publish($view, $version);

    return $view;
}
/** Открывает запись так же, как контроллер, и спрашивает страницу у точки ядра. */
function record(string|int $id, array $config = []): ?string
{
    $id = is_int($id) ? $id : Fixture::$ids[$id];
    $page = Fixture::page($config);
    $model = CmsContentElement::findOne($id);
    $tree = $model->cmsTree;
    (function ($tree) { $this->_tree = $tree; })->call(Yii::$app->cms, $tree);
    Yii::$app->breadcrumbs->parts = [];
    if ($tree) {
        Yii::$app->breadcrumbs->setPartsByTree($tree);
        Yii::$app->breadcrumbs->append(['url' => $model->url, 'name' => $model->name]);
    }
    $controller = (new ReflectionClass(skeeks\cms\controllers\ContentElementController::class))->newInstanceWithoutConstructor();
    $controller->id = 'content-element';
    $controller->_model = $model;
    $controller->action = new yii\base\InlineAction('view', $controller, 'actionView');
    Yii::$app->controller = $controller;

    return Yii::$app->skeeks->elementPage($model);
}
function why(): string
{
    $result = Yii::$app->siteBlocks->recordPageResult();

    return $result ? trim("$result->status $result->code") : 'нет места';
}
function sql(string $key, array $row): void
{
    Yii::$app->db->createCommand()->update('{{%cms_content_element}}', $row, ['id' => Fixture::$ids[$key]])->execute();
    // Правка мимо моделей: метку сбрасываем сами.
    DataTags::invalidate([DataTags::content((int) Fixture::$site->id, (int) Yii::$app->db->createCommand('SELECT content_id FROM {{%cms_content_element}} WHERE id='.Fixture::$ids[$key])->queryScalar())]);
}
$store = fn () => Fixture::page()->views();
$off = function () { CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]); };

test('record.none', function () use ($dealer) {
    same(null, record('first'), 'нет места — штатная');
    same('нет места', why());
    pageView('post', '<h1>{{ item.name }}</h1>');
    same(null, record('first'), 'шаблон без места ничего не меняет');
    Yii::$app->siteBlocks->views()->setPagePlace(pageView('dealer', '<h1>{{ item.name }}</h1>'), $dealer->code);
    same(null, record('first'), 'место у другого вида');
    same('<h1>Дилер Первый</h1>', record('d1'));
    same('ok', why());
});
test('record.order', function () use ($store, $off, $at) {
    $off();
    $all = pageView('p-all', 'ОБЩАЯ {{ item.name }}');
    $blog = pageView('p-blog', 'БЛОГ {{ item.name }}');
    $tips = pageView('p-tips', 'СОВЕТЫ {{ item.name }}');
    $news = Fixture::$news->code;
    $store()->setPagePlace($blog, $news, 'blog');
    same(['БЛОГ Первая', 'БЛОГ Вторая', null], [record('first'), record('second'), record('third')], 'раздел действует на подразделы, а на другие — нет');
    $store()->setPagePlace($all, (string) Fixture::$news->id);
    same(['БЛОГ Первая', 'БЛОГ Вторая', 'ОБЩАЯ Третья'], [record('first'), record('second'), record('third')]);
    $store()->setPagePlace($tips, $news, 'blog/tips');
    same(['БЛОГ Первая', 'СОВЕТЫ Вторая', 'ОБЩАЯ Третья'], [record('first'), record('second'), record('third')], 'ближайший раздел');
    ok($store()->offPagePlace($news, 'blog/tips'), 'выключено');
    same(false, $store()->offPagePlace($news, 'blog/tips'), 'второй раз нечего');
    same('БЛОГ Вторая', record('second'), 'выключенного места будто нет');
    $store()->offPagePlace($news, $at('blog'));
    same('ОБЩАЯ Вторая', record('second'));
    $store()->offPagePlace($news);
    same(null, record('second'), 'все выключены');
    $store()->setPagePlace($all, $news);
    same('ОБЩАЯ Вторая', record('second'), 'назначить заново — включить');
    // Дополнительный раздел записи места не выбирает.
    Yii::$app->db->createCommand()->insert('{{%cms_content_element_tree}}', ['element_id' => Fixture::$ids['third'], 'tree_id' => $at('blog')])->execute();
    $store()->setPagePlace($blog, $news, 'blog');
    same('ОБЩАЯ Третья', record('third'));
    // Записи без раздела — место вида.
    Fixture::element('alone', ['name' => 'Без раздела', 'tree_id' => null]);
    same('ОБЩАЯ Без раздела', record('alone'));
    same(3, count($store()->pagePlaces($news)));
    same(1, (int) CmsSiteViewPlace::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'place' => 'page.content.'.Fixture::$news->id, 'scope_type' => ''])->count(), 'место одно, а не строка на каждую замену');
});
test('record.nearest.decides', function () use ($store, $off) {
    $off();
    $news = Fixture::$news->code;
    $store()->setPagePlace(pageView('p-all', 'ОБЩАЯ {{ item.name }}'), $news);
    $blog = pageView('p-blog', 'БЛОГ {{ item.name }}');
    $store()->setPagePlace($blog, $news, 'blog');
    $store()->setActive($blog, false);
    same([null, 'error view.off'], [record('first'), why()], 'шаблон раздела выключен — штатная, а не общая');
    $store()->setActive($blog, true);
    $store()->point($blog, 0);
    same([null, 'error view.draft'], [record('first'), why()]);
    same('ОБЩАЯ Третья', record('third'));
});
test('place.refusals', function () use ($store, $off, $dealer, $at) {
    $off();
    $page = pageView('post', '<h1>{{ item.name }}</h1>');
    $card = view('post-card', 'content', '<b>{{ item.name }}</b>');
    $code = fn (callable $call) => explode(' ', refusal($call))[0];
    $products = CmsContent::find()->andWhere(['base_role' => 'products'])->one();
    same('place.products', $code(fn () => $store()->setPagePlace($page, $products->code)));
    same('place.products', $code(fn () => $store()->setPagePlace($page, $products->id, 'blog')));
    same('view.purpose', $code(fn () => $store()->setPagePlace($card, Fixture::$news->code)));
    same('content.unknown', $code(fn () => $store()->setPagePlace($page, 'net-takogo')));
    same('section.unknown', $code(fn () => $store()->setPagePlace($page, Fixture::$news->code, 'net-takogo')));
    same('section.unknown', $code(fn () => $store()->setPagePlace($page, Fixture::$news->code, Fixture::$trees[Fixture::$other->id.'/blog']->id)), 'раздел чужого сайта');
    same('section.unknown', $code(fn () => $store()->setPagePlace($page, Fixture::$news->code, 'blog/hidden')), 'выключенный раздел');
    same('view.unknown', $code(fn () => Fixture::page()->views(Fixture::$other)->setPagePlace($page, Fixture::$news->code)), 'чужой шаблон');
    same('view.unknown', $code(function () use ($page) { $places = Fixture::page()->views(Fixture::$other)->places(); $places->set($places->pageKey(Fixture::$news->code), $page); }), 'чужой шаблон мимо ViewStore');
    same('view.draft', $code(fn () => $store()->setPagePlace(pageView('p-draft', 'x', false), Fixture::$news->code)));
    $store()->setActive($page, false);
    same('view.off', $code(fn () => $store()->setPagePlace($page, Fixture::$news->code)));
    $store()->setActive($page, true);
    same('view.source', $code(fn () => $store()->setPlace('content', $page)), 'страница — не карточка блока');
    same('error:view.source', reason(block(news('view="post"'))), 'и в блоке её нет');
    same('view.source', $code(fn () => $store()->create('p-menu', 'x', 'menu', 'page')));
    same('view.part', $code(fn () => $store()->addVersion($page, ['item' => 'x', 'wrapper' => '{{ items }}'])));
    // Поле другого вида содержимого.
    $phone = pageView('p-phone', '{{ item.props.phone }}');
    same('view.invalid', $code(fn () => $store()->setPagePlace($phone, Fixture::$news->code)));
    $store()->setPagePlace($phone, $dealer->code);
    same('view.invalid', $code(function () use ($store, $phone) { $store()->publish($phone, $store()->addVersion($phone, ['item' => '{{ item.props.rate }}'])); }), 'новая редакция сверяется с видом, за которым закреплена');
    same('view.invalid', $code(function () use ($store, $phone) { $store()->publish($phone, $store()->addVersion($phone, ['item' => '{{ item.props.phoneee }}'])); }));
    same('view.invalid', $code(function () use ($store, $phone) { $store()->publish($phone, $store()->addVersion($phone, ['item' => '{{ item.props.rate }}']), ['content' => Fixture::$news->code]); }), 'и тогда, когда назван другой вид');
    same([], CmsSiteViewPlace::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'place' => 'page.content.'.Fixture::$news->id])->all(), 'после отказов мест нет');
    same([], $store()->pageWarnings($dealer->code));
    $dealer->updateAttributes(['is_have_page' => 0]);
    ok(str_contains($store()->pageWarnings($dealer->code)[0] ?? '', 'отключены собственные страницы'), 'нет своих страниц — предупреждение');
    $dealer->updateAttributes(['is_have_page' => 1]);
    $module = Yii::$app->getModule('cms');
    $map = $module->controllerMap;
    $own = new class('content-element', $module) extends skeeks\cms\controllers\ContentElementController { public function actionView() {} };
    $module->controllerMap = ['content-element' => $own::class] + $map;
    ok(str_contains($store()->pageWarnings($dealer->code)[0] ?? '', 'свой код проекта'), 'проект вывел страницу сам');
    $module->controllerMap = ['content-element' => 'net\Takogo'] + $map;
    ok(str_contains($store()->pageWarnings($dealer->code)[0] ?? '', 'Не удалось узнать'), 'контроллер неизвестен');
    $module->controllerMap = $map;
});
test('place.lock', function () use ($store, $off) {
    $off();
    $views = [pageView('p-one', 'один'), pageView('p-two', 'два')];
    // Соседний процесс держит замок шаблонов сайта: назначение ждёт его, а не пишет мимо.
    $other = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
    $other->open();
    $transaction = $other->beginTransaction();
    // Занят другой шаблон сайта: без общей очереди это назначение прошло бы.
    $other->createCommand('SELECT id FROM cms_site_view WHERE id='.$views[1]->id.' FOR UPDATE')->queryColumn();
    Yii::$app->db->createCommand('SET SESSION innodb_lock_wait_timeout=1')->execute();
    same('busy', explode(' ', refusal(fn () => $store()->setPagePlace($views[0], Fixture::$news->code)))[0]);
    same(0, count($store()->pagePlaces(Fixture::$news->code)), 'ничего не изменено');
    $transaction->rollBack();
    foreach ([0, 1, 0, 1] as $i) {
        $store()->setPagePlace($views[$i], Fixture::$news->code);
    }
    same([1, 'два'], [count($store()->pagePlaces(Fixture::$news->code)), record('first')]);
});
test('record.not.mine', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', '<h1>{{ item.name }}</h1>'), Fixture::$news->code);
    same(null, record('foreign'), 'запись другого сайта');
    same('<h1>Первая</h1>', record('first'));
    $products = CmsContent::find()->andWhere(['base_role' => 'products'])->one();
    // Вид стал товарами уже после назначения.
    Yii::$app->db->createCommand()->update('{{%cms_content_element}}', ['content_id' => $products->id], ['id' => Fixture::$ids['third']])->execute();
    Yii::$app->db->createCommand()->insert('{{%cms_site_view_place}}', ['cms_site_id' => Fixture::$site->id, 'place' => "page.content.{$products->id}", 'cms_site_view_id' => $store()->find('post')->id])->execute();
    same(null, record('third'), 'товар');
    Yii::$app->db->createCommand()->update('{{%cms_content_element}}', ['content_id' => Fixture::$news->id], ['id' => Fixture::$ids['third']])->execute();
    Yii::$app->params['siteBlocks']['pages'] = false;
    same([null, 'нет места'], [record('first'), why()], 'выключатель');
    same('pages_off', explode(' ', refusal(fn () => $store()->setPagePlace($store()->find('post'), Fixture::$news->code)))[0]);
    same('pages_off', explode(' ', refusal(fn () => $store()->create('p-new', 'x', 'content', 'page')))[0]);
    unset(Yii::$app->params['siteBlocks']['pages']);
    ok(SiteBlocks::arePagesEnabled(), 'обычный сайт — включено');
    $quick = shell_exec('SX_SRC='.escapeshellarg((string) getenv('SX_SRC')).' php -r '.escapeshellarg('define("QUICK_SITE", 1); require "'.__DIR__.'/boot.php"; echo "\nпо умолчанию ", (int) skeeks\siteblocks\SiteBlocks::arePagesEnabled(); Yii::$app->params["siteBlocks"]["pages"] = true; echo (int) skeeks\siteblocks\SiteBlocks::arePagesEnabled();'));
    ok(str_contains((string) $quick, 'по умолчанию 01'), 'быстрый сайт: '.$quick);
});
test('record.data', function () use ($store, $off, $dealer) {
    $off();
    $store()->setPagePlace(pageView('dealer', '<h1>{{ item.name }}</h1><p>{{ item.props.address }}, {{ item.props.phone }}</p><p>{{ item.props.town.name }}, {{ item.props.town.props.region.name }}</p>{{ page.kind }} {{ page.name }} {{ section.name }} {{ site.name }} {{ item.section.name }}
        <sx-block type="content" content="'.$dealer->code.'" filter-town="'.Fixture::$ids['khimki'].'" exclude="current" view="mini">НЕТ</sx-block>'), $dealer->code);
    view('mini', 'content', '<b>{{ item.name }}</b>');
    $html = trim(preg_replace(['~ data-sx-[a-z]+(="[^"]*")?~', '~</?span[^>]*>~', '~\s+~'], ['', '', ' '], record('d1')));
    same('<h1>Дилер Первый</h1><p>ул. Мира, 1, +7 495 000-00-01</p><p>Химки, Московская область</p>record Дилер Первый Услуги Сайт site Услуги <b>Дилер Второй</b>', $html);
    // Связь идёт через обычную проверку, сама запись — нет.
    Yii::$app->db->createCommand()->update('{{%cms_content_element_property}}', ['value' => Fixture::$ids['oldtown'], 'value_enum' => Fixture::$ids['oldtown']], ['element_id' => Fixture::$ids['d1'], 'property_id' => Fixture::$ids['prop.town']])->execute();
    ok(!str_contains((string) record('d1'), 'НЕЛЬЗЯ'), 'снятый город не выводится');
    Yii::$app->db->createCommand()->update('{{%cms_content_element_property}}', ['value' => Fixture::$ids['khimki'], 'value_enum' => Fixture::$ids['khimki']], ['element_id' => Fixture::$ids['d1'], 'property_id' => Fixture::$ids['prop.town']])->execute();
    sql('d1', ['published_at' => time() + 5000]);
    ok(str_contains((string) record('d1'), 'Дилер Первый'), 'запись вне срока показана: доступ решил контроллер');
    sql('d1', ['published_at' => time() - 100]);
    // Поля — как у карточки того же шаблона.
    $fields = '{{ item.id }}|{{ item.code }}|{{ item.name }}|{{ item.url }}|{{ item.date }}|{{ item.intro | raw }}|{{ item.text | raw }}|{{ item.image.src }}|{{ item.views }}|{{ item.section.url }}|{{ item.props.city }}|{{ item.props.rate }}|{% for k in item.props.kind %}{{ k }},{% endfor %}|{{ item.props.body | raw }}|{{ item.image | thumb: 100, 100 }}|{{ item.props.photo.name }}';
    $store()->setPagePlace(pageView('p-fields', "<div>$fields</div>"), Fixture::$news->code);
    view('c-fields', 'content', "<div>$fields</div>");
    $card = show(block(news('ids="'.Fixture::$ids['first'].'" view="c-fields"')));
    same($card, trim((string) record('first')), 'поля записи — те же, что в блоке content');
});
test('record.only.named', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', '<h1>{{ item.name }}</h1>'), Fixture::$news->code);
    record('first');
    $few = queries(fn () => record('first'));
    ok(!array_filter($few, fn ($sql) => preg_match('~content_element_property|storage_file|cms_faq|cms_site_phone~', $sql)), 'лишние запросы: '.implode("\n", $few));
    $none = $off;
    $none();
    record('first');
    $plain = queries(fn () => record('first'));
    ok(count(array_filter($plain, fn ($sql) => str_contains($sql, 'cms_site_view'))) === 1, 'без места — один запрос пакета: '.implode("\n", $plain));
});
test('part.text', function () use ($store, $off) {
    $off();
    view('mini', 'content', '<b>{{ item.name }}</b>');
    $store()->setPagePlace(pageView('post', '<main>{% part "text" %}</main><aside>{{ item.text | raw }}</aside>'), Fixture::$news->code);
    $text = '<p id="t">Текст <button onclick="go()">Кнопка</button></p><script>var a = "</p>";</script><form action="/x"><input name="a"></form><svg><path d="M0"/></svg>'.block(news('ids="'.Fixture::$ids['second'].'" view="mini"'));
    sql('first', ['description_full' => $text]);
    $html = (string) record('first');
    [, $main, $aside] = preg_split('~<main>|</main>~', $html);
    same(Fixture::page()->prepare($text), $main, 'текст — тот же, что на штатной странице');
    ok(str_contains($main, '<b data-sx-item="content_element:'.Fixture::$ids['second'].'">Вторая</b>') && str_contains($main, 'onclick="go()"') && str_contains($main, 'var a'), $main);
    same('<aside><p id="t">Текст </p></aside>', $aside, 'raw — очищенный');
    sql('first', ['description_full' => null]);
    same('<main></main><aside></aside>', record('first'), 'пустой текст');
    sql('first', ['description_full' => 'a < b и <']);
    same('<main>a < b и &lt;</main><aside>a &lt; b и &lt;</aside>', record('first'), '«<» в конце не срастается с тегом шаблона');
});
test('text.not.closed', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', '<main>{% part "text" %}</main>'), Fixture::$news->code);
    sql('first', ['description_full' => '<div class="a"><p>раз<p>два <b>три']);
    same('<main><div class="a"><p>раз</p><p>два <b>три</b></p></div></main>', record('first'), 'закрыт');
    foreach (['блок' => '<div>'.block(news('view="mini"')), 'кнопка' => '<div><button>x</button>', 'скрипт' => '<div><script>1</script>', 'лишний </div>' => 'x</div><script>1</script>', 'тег в конце' => 'x<b title="'] as $what => $text) {
        sql('first', ['description_full' => $text]);
        $html = record('first');
        same([null, 'error page.text'], [$html, why()], $what);
        ok(str_contains(Yii::$app->siteBlocks->recordPageResult()->message, '#'.Fixture::$ids['first']), 'номер записи в журнале');
    }
    sql('first', ['description_full' => 'x</div></main></section>y']);
    same('<main>xy</main>', record('first'), 'лишние закрывающие');
    sql('first', ['description_full' => 'x<!-- <button>']);
    same('<main>x</main>', record('first'), 'незакрытый комментарий скрывал всё после себя и у посетителя');
});
test('page.not.closed', function () use ($store, $off) {
    $off();
    $code = fn (string $text) => explode(' ', refusal(fn () => pageView('p-bad', $text)))[0];
    foreach (['<div>{% part "text" %}', '{% part "text" %}</div>', '{% if item.intro %}<div>{% endif %}x', '<p>x<div>y</div>', '<ul>{% for k in item.props.kind %}<li>{{ k }}{% endfor %}</ul>', '<table><div>x</div></table>', '<sx-block type="menu"></sx-block></b>'] as $bad) {
        same('view.invalid', $code($bad), $bad);
    }
    // Тег не закрывает карточка блока: вместо неё запасной текст.
    view('broken', 'content', '<div><b>{{ item.name }}</b>');
    $store()->setPagePlace(pageView('post', '<h1>{{ item.name }}</h1>'.block(news('view="broken" limit="1"'), '<i>запасной</i>').'<p>дальше</p>'), Fixture::$news->code);
    same('<h1>Первая</h1><i>запасной</i><p>дальше</p>', record('first'));
    // И текст, и карточка.
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '{% part "text" %}'.block(news('view="broken" limit="1"'), '<i>запасной</i>')]));
    sql('first', ['description_full' => '<p>раз']);
    same('<p>раз</p><i>запасной</i>', record('first'));
    // Ссылка в ссылке: части по отдельности законченные, вместе — нет.
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '<a href="/x">{% part "text" %}</a>']));
    sql('first', ['description_full' => '<a href="/y">раз</a>']);
    same([null, 'error page.html'], [record('first'), why()]);
});
test('part.breadcrumbs', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', '{% part "breadcrumbs", class: "crumbs" %}'), Fixture::$news->code);
    $html = (string) record('second');
    ok(str_starts_with($html, '<nav aria-label="Навигация" class="crumbs"><ol itemscope itemtype="https://schema.org/BreadcrumbList"><li '), $html);
    same(['Главная', 'Блог', 'Советы', 'Вторая'], preg_match_all('~itemprop="name">([^<]*)<~', $html, $m) ? $m[1] : []);
    same(3, substr_count($html, '<a itemprop="item" href="'));
    same('4', preg_match_all('~content="(\d)"~', $html, $m) ? end($m[1]) : '');
    ok(!str_contains($html, '<h1'), 'без заголовка');
    $evil = '"><script>alert(1)</script><sx-block type="menu" view="x">';
    sql('second', ['name' => $evil]);
    $html = (string) record('second');
    ok(!preg_match('~<script|<sx-block~', $html) && str_contains($html, '&quot;&gt;&lt;script&gt;'), $html);
    sql('second', ['name' => 'Вторая']);
    $page = record('second');
    Yii::$app->breadcrumbs->parts[1]['url'] = 'javascript:alert(1)';
    ok(!str_contains((string) Yii::$app->siteBlocks->recordPage(CmsContentElement::findOne(Fixture::$ids['second'])), 'javascript:'), 'опасный адрес');
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => 'x{% part "breadcrumbs" %}']));
    sql('second', ['tree_id' => null]);
    same('x', record('second'), 'без раздела крошек нет');
    sql('second', ['tree_id' => Fixture::$trees[Fixture::$site->id.'/blog/tips']->id]);
});
test('part.schema', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', 'x{% part "schema", type: "news" %}'), Fixture::$news->code);
    $evil = '</script><script>alert(1)</script><!-- & "\'';
    sql('first', ['name' => $evil, 'description_short' => '<p>Кратко &amp; ясно</p><script>x</script>', 'created_at' => 1000000000, 'updated_at' => 1100000000, 'published_at' => 1050000000]);
    $html = (string) record('first');
    same(1, substr_count(strtolower($html), '</script'), $html);
    ok(!str_contains($html, '<!--'), 'комментарий в JSON');
    same(1, preg_match('~^x<script type="application/ld\+json">(.*)</script>$~s', $html, $m));
    $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    same(['NewsArticle', $evil, 'Кратко & ясно', skeeks\siteblocks\SiteTime::format(1050000000, 'c'), skeeks\siteblocks\SiteTime::format(1100000000, 'c'), 'Organization'], [$data['@type'], $data['headline'], $data['description'], $data['datePublished'], $data['dateModified'], $data['publisher']['@type']]);
    ok(str_starts_with($data['image']['url'], 'http') && str_starts_with($data['mainEntityOfPage']['@id'], 'http'), 'полные адреса');
    ok(!isset($data['author']), 'автора нет');
    // У сотрудника без имени displayName — это почта: наружу она не выходит.
    Yii::$app->db->createCommand()->insert('{{%cms_user}}', ['auth_key' => bin2hex(random_bytes(16)), 'cms_site_id' => Fixture::$site->id, 'is_active' => 1, 'username' => 'secret'.Fixture::$key])->execute();
    $user = (int) Yii::$app->db->lastInsertID;
    sql('first', ['created_by' => $user]);
    ok(!str_contains((string) record('first'), 'secret'), 'логин вместо имени');
    Yii::$app->db->createCommand()->update('{{%cms_user}}', ['first_name' => 'Анна', 'last_name' => 'Ли'], ['id' => $user])->execute();
    ok(str_contains((string) record('first'), '"author":{"@type":"Person","name":"Ли Анна"}'), 'автор');
    sql('first', ['created_by' => null, 'name' => 'Первая', 'description_short' => '', 'description_full' => '<p>'.str_repeat('слово ', 100).'</p>', 'image_id' => null]);
    preg_match('~json">(.*)</script>~s', (string) record('first'), $m);
    $data = json_decode($m[1], true);
    ok(mb_strlen($data['description']) <= 251 && str_ends_with($data['description'], '…') && !isset($data['image']), 'описание из текста, картинки нет');
    sql('first', ['image_id' => Fixture::$image]);
    same(['page.text', 'page.schema'], array_map(fn ($issue) => $issue->code, $store()->advice($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '{{ item.text | raw }}']))));
    same([], $store()->advice($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '{% part "text" %}{% part "schema" %}'])));
});
test('record.faq', function () use ($store, $off) {
    $off();
    foreach ([['Есть доставка?', '<p>Да, <b>по всей стране', 1, 20], ['Второй вопрос', 'Второй ответ', 1, 30], ['Первый по порядку', 'Ответ', 1, 10], ['НЕЛЬЗЯ скрытый', 'НЕЛЬЗЯ', 0, 1]] as [$name, $answer, $active, $priority]) {
        Yii::$app->db->createCommand()->insert('{{%cms_faq}}', ['name' => $name, 'response' => $answer, 'is_active' => $active, 'priority' => $priority])->execute();
        Yii::$app->db->createCommand()->insert('{{%cms_faq2content_element}}', ['cms_faq_id' => Yii::$app->db->lastInsertID, 'cms_content_element_id' => Fixture::$ids['first']])->execute();
    }
    $schema = function (): array { // разметка печатается в конце страницы
        $view = Yii::$app->view;
        ob_start();
        $view->trigger(yii\web\View::EVENT_END_BODY);
        $html = ob_get_clean();

        return preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m) ? array_map(fn ($json) => json_decode($json, true), $m[1]) : [];
    };
    $faq = '{% for q in item.faq %}<details><summary>{{ q.question }}</summary>{{ q.answer | raw }}</details>{% endfor %}';
    $store()->setPagePlace(pageView('post', $faq), Fixture::$news->code);
    Yii::$app->set('view', ['class' => skeeks\cms\web\View::class]);
    $html = (string) record('first');
    same('<details><summary>Первый по порядку</summary>Ответ</details><details><summary>Есть доставка?</summary><p>Да, <b>по всей стране</b></p></details><details><summary>Второй вопрос</summary>Второй ответ</details>', $html);
    $found = $schema();
    same([['FAQPage', 3]], array_map(fn ($data) => [$data['@type'], count($data['mainEntity'])], $found));
    // Только видимое: последний вопрос не выведен.
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '{% for q in item.faq limit: 1 %}<p>{{ q.question }}</p>{{ q.answer | raw }}{% endfor %}{% part "text" %}']));
    sql('first', ['description_full' => '<p>Второй вопрос. Второй ответ</p>']);
    Yii::$app->set('view', ['class' => skeeks\cms\web\View::class]);
    record('first');
    same([['Первый по порядку']], array_map(fn ($data) => array_column($data['mainEntity'], 'name'), $schema()), 'вопрос из текста записи — не вопрос шаблона');
    // Своя разметка в тексте — вторая не нужна.
    sql('first', ['description_full' => '<div itemscope itemtype="https://schema.org/FAQPage"></div>']);
    Yii::$app->set('view', ['class' => skeeks\cms\web\View::class]);
    record('first');
    same([], $schema());
    same('view.invalid', explode(' ', refusal(fn () => view('c-faq', 'content', '{% for q in item.faq %}x{% endfor %}')))[0], 'в карточке списка этого поля нет');
});
test('record.fallback.clean', function () use ($store, $off) {
    $off();
    // Всё, что могло остаться от неудавшейся страницы: стили, скрипт, вопросы, расход, отметки у страницы.
    view('mini', 'content', ['item' => '<b>{{ item.name }}</b>', 'css' => '.mini{color:red}', 'js' => 'mini()']);
    fragment('hint', '<i>{{ t }}</i>', ['t' => 'string'], '.hint{color:red}');
    $store()->setPagePlace(pageView('post', ['item' => '{% render "hint", t: "x" %}'.block(news('view="mini"')).'{% for q in item.faq %}<p>{{ q.question }}</p>{{ q.answer | raw }}{% endfor %}{% part "text" %}', 'css' => '.post{color:red}', 'js' => 'post()']), Fixture::$news->code);
    /** Страница целиком, как её собирает макет: своя или, если её нет, слово «ШТАТНАЯ». */
    $whole = function (): string {
        $own = Yii::$app->view;
        Yii::$app->set('view', $view = new yii\web\View);
        $view->on(yii\web\View::EVENT_END_BODY, fn () => (new ReflectionMethod(skeeks\siteblocks\theme\PageEnd::class, 'finish'))->invoke(null, Yii::$app, $view));
        $view->title = 'Заголовок';
        $view->registerMetaTag(['name' => 'description', 'content' => 'x'], 'description');
        $html = record('first') ?? 'ШТАТНАЯ';
        ob_start();
        $view->beginPage();
        echo "<head><title>$view->title</title>";
        $view->head();
        echo '</head><body>';
        $view->beginBody();
        echo $html;
        $view->endBody();
        echo '</body>';
        $view->endPage();
        Yii::$app->set('view', $own);

        return preg_replace('~<meta name="csrf[^>]*>\n?~', '', (string) ob_get_clean());
    };
    sql('first', ['description_full' => '<p>ok</p>']);
    $html = $whole();
    preg_match_all('~/uploads/site-blocks/([a-z]+)-~', $html, $m);
    same(['hint', 'post', 'mini', 'page'], $m[1], 'фрагмент, страница, карточка, скрипт: '.why().$html);
    ok(str_contains($html, '--site-color-primary') && str_contains($html, 'FAQPage'), 'палитра и вопросы');
    $off();
    $plain = $whole();
    ok(str_contains($plain, 'ШТАТНАЯ') && !preg_match('~site-|uploads|<script~', $plain), $plain);
    $store()->setPagePlace($store()->find('post'), Fixture::$news->code);
    foreach (['<div><button>x</button>', '<div itemtype="https://schema.org/FAQPage"><script>1</script>'] as $text) {
        sql('first', ['description_full' => $text]);
        same($plain, $whole(), 'после ошибки страница — как без места');
        same(['error page.text', false, []], [why(), Yii::$app->siteBlocks->isUsed(), Yii::$app->siteBlocks->results()]);
    }
    // Своё у вида записал другой пакет, пока страница собиралась.
    Yii::$app->skeeks->trustedHtmlFilters['stranger'] = function (string $html) {
        Yii::$app->view->registerJs('stranger()');
        Yii::$app->view->title = 'НЕЛЬЗЯ';
        Yii::$app->view->params['x'] = 1;

        return $html;
    };
    same($plain, $whole(), 'и чужих следов нет');
    unset(Yii::$app->skeeks->trustedHtmlFilters['stranger']);
});
test('record.errors', function () use ($store, $off) {
    $off();
    $news = Fixture::$news->code;
    sql('first', ['description_full' => '<p>ok</p>']);
    $store()->setPagePlace(pageView('post', '{% for a in (1..1000) %}{% for b in (1..1000) %}{% assign c = b | plus: 1 %}{% endfor %}{% endfor %}x'), $news);
    $time = microtime(true);
    same([null, 'error limit.steps'], [record('first'), why()]);
    ok(microtime(true) - $time < 3.5, 'предел времени');
    $again = queries(fn () => same([null, 'error limit.steps'], [record('first'), why()], 'ошибка помнится'));
    ok(!array_filter($again, fn ($sql) => str_contains($sql, 'cms_site_view_version')), 'второй раз шаблон не выполняется');
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '{% if item.props.city == "нет" %}x{% endif %}']));
    same([null, 'error page.blank'], [record('first'), why()], 'пустая страница');
    // Мимо службы: редакция с запрещённым тегом и с тем, чего нет.
    foreach (['<script>alert(1)</script>' => 'html.tag', '{% part "login" %}' => 'part.unknown', '{{ item.name' => 'syntax', '{% render "net" %}' => 'fragment.unknown', '<div>x' => 'page.html', '<b onclick="x">y</b>' => 'html.handler'] as $text => $code) {
        $view = $store()->find('post');
        Yii::$app->db->createCommand()->insert('{{%cms_site_view_version}}', ['cms_site_view_id' => $view->id, 'version' => 1000 + random_int(1, 100000), 'created_at' => time(), 'item_html' => $text])->execute();
        $store()->point($view, (int) Yii::$app->db->lastInsertID);
        same([null, "error $code"], [record('first'), why()], $text);
    }
    // Сбой внутри — тоже штатная страница, и ядро о нём не узнаёт.
    $store()->point($store()->find('post'), (int) $store()->addVersion($store()->find('post'), ['item' => '{% part "text" %}'])->id);
    $filters = Yii::$app->skeeks->trustedHtmlFilters;
    Yii::$app->skeeks->elementPages = ['bad' => fn () => throw new Error('сломан'), 'array' => fn () => ['x']] + Yii::$app->skeeks->elementPages;
    same('<p>ok</p>', record('first'), 'сломанный сосед');
    unset(Yii::$app->skeeks->elementPages['bad'], Yii::$app->skeeks->elementPages['array']);
    // Поле удалили после публикации: страница остаётся, поле пустое.
    $store()->publish($store()->find('post'), $store()->addVersion($store()->find('post'), ['item' => '<p>{{ item.name }}{{ item.props.city }}</p>']));
    Yii::$app->db->createCommand()->update('{{%cms_content_property}}', ['is_active' => 0], ['id' => Fixture::$ids['prop.city']])->execute();
    DataTags::invalidate([DataTags::schema()]);
    same('<p>Первая</p>', record('first'));
    Yii::$app->db->createCommand()->update('{{%cms_content_property}}', ['is_active' => 1], ['id' => Fixture::$ids['prop.city']])->execute();
    DataTags::invalidate([DataTags::schema()]);
});
test('record.log', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('p-log', '<main>{% part "text" %}</main>'), Fixture::$news->code);
    $lines = function (callable $call): int {
        Yii::getLogger()->flushInterval = PHP_INT_MAX;
        $from = count(Yii::getLogger()->messages);
        $call();

        return count(array_filter(array_slice(Yii::getLogger()->messages, $from), fn ($message) => $message[2] === SiteBlocks::LOG && str_contains((string) $message[0], 'Шаблон страницы')));
    };
    sql('first', ['description_full' => '<div><button>x</button>']);
    sql('second', ['description_full' => '<div><button>x</button>']);
    same([1, 0, 1], [$lines(fn () => record('first')), $lines(fn () => record('first')), $lines(fn () => record('second'))], 'раз в 10 минут, у каждой записи свой');
    $store()->point($store()->find('p-log'), 0);
    same([1, 0], [$lines(fn () => record('first')), $lines(fn () => record('second'))], 'ошибка шаблона — одна на все записи');
    sql('second', ['description_full' => null]);
});
test('record.attack', function () use ($store, $off, $dealer) {
    $off();
    view('mini', 'content', '<b>{{ item.name }}</b>');
    $block = block(news('view="mini"'), 'ЗАПАС');
    foreach ([$block, '{{ site.name }}{% part "text" %}', '<script>alert(1)</script>', '"><img src=x onerror=alert(1)>', '<sx-x-part-text></sx-x-part-text>'] as $evil) {
        sql('first', ['name' => $evil, 'code' => 'e-first', 'description_short' => $evil, 'description_full' => '<p>текст</p>']);
        Yii::$app->db->createCommand()->update('{{%cms_content_element_property}}', ['value' => $evil], ['element_id' => Fixture::$ids['first'], 'property_id' => Fixture::$ids['prop.city']])->execute();
        $store()->setPagePlace(pageView('post', '<h1 title="{{ item.name }}">{{ item.name }}</h1><a href="{{ item.name }}">{{ item.props.city }}</a>{{ item.intro | raw }}{{ page.name }}{% part "breadcrumbs" %}{% part "schema" %}'), Fixture::$news->code);
        $html = (string) record('first');
        ok($html !== '', why());
        foreach (skeeks\siteblocks\html\HtmlLexer::tokens($html) as $token) {
            $names = array_column($token['attributes'] ?? [], 'name');
            ok(!str_starts_with($token['name'] ?? '', 'sx-') && !preg_grep('~^on~', $names) && (($token['name'] ?? '') !== 'script' || $token['type'] === 'close' || $token['attributes'][0]['value'] === 'application/ld+json'), "$evil → $html");
        }
        same(1, preg_match_all('~<script~i', $html), 'скрипт один — разметка');
        ok(!str_contains($html, 'Сайт site</h1>'), 'язык шаблонов в значении');
        same(0, count(Yii::$app->siteBlocks->results()), 'блок из данных не выполнен');
    }
    // Адресная строка до шаблона не доходит.
    $_GET = ['id' => 1, 'q' => $block, 'tree_id' => Fixture::$trees[Fixture::$site->id.'/uslugi']->id];
    Yii::$app->request->setQueryParams($_GET);
    ok(!str_contains((string) record('first'), 'ЗАПАС'), 'запрос');
    $_GET = [];
    Yii::$app->request->setQueryParams([]);
    // Раздел места берётся у записи, а не у открытой страницы.
    $off();
    $store()->setPagePlace(pageView('p-tree', 'x'), Fixture::$news->code, 'uslugi');
    record('first');
    (function ($tree) { $this->_tree = $tree; })->call(Yii::$app->cms, CmsTree::findOne(Fixture::$trees[Fixture::$site->id.'/uslugi']->id));
    same(null, Yii::$app->siteBlocks->recordPage(CmsContentElement::findOne(Fixture::$ids['first'])), 'подмена раздела');
    // Место с шаблоном чужого сайта, вписанное мимо службы.
    $off();
    Fixture::enter(Fixture::$other);
    $foreign = pageView('foreign', 'НЕЛЬЗЯ');
    Fixture::enter(Fixture::$site);
    Yii::$app->db->createCommand()->insert('{{%cms_site_view_place}}', ['cms_site_id' => Fixture::$site->id, 'place' => 'page.content.'.Fixture::$news->id, 'cms_site_view_id' => $foreign->id])->execute();
    same(null, record('first'), 'чужой шаблон');
    $off();
    $card = view('mini', 'content', 'НЕЛЬЗЯ карточка');
    Yii::$app->db->createCommand()->insert('{{%cms_site_view_place}}', ['cms_site_id' => Fixture::$site->id, 'place' => 'page.content.'.Fixture::$news->id, 'cms_site_view_id' => $card->id])->execute();
    same(null, record('first'), 'карточка на месте страницы');
    sql('first', ['name' => 'Первая', 'description_short' => '']);
});
test('record.fragments', function () use ($store, $off) {
    $off();
    $hint = fragment('hint', '<i>{{ t }}</i>', ['t' => 'string'], '.hint{color:red}');
    $store()->setPagePlace(pageView('post', '{% render "hint", t: item.name %}'), Fixture::$news->code);
    same('<i>Первая</i>', record('first'));
    same(['post'], array_values(array_intersect(array_keys($store()->usage('hint')), ['post'])), 'видно, где стоит фрагмент');
    ok(str_starts_with(refusal(fn () => $store()->setActive($hint, false)), 'view.used'), 'фрагмент страницы не выключить');
    ok(str_starts_with(refusal(fn () => fragment('hint', '<i>{{ other }}</i>', ['other' => 'string'])), 'view.used'), 'и не сломать новой редакцией');
    fragment('hint', '<u>{{ t }}</u>', ['t' => 'string']);
    same('<u>Первая</u>', record('first'), 'новая редакция фрагмента видна сразу');
    // Закомментированный фрагмент не стоит, и готовая часть рядом разбору не мешает.
    pageView('p-comment', '{% comment %}{% render "hint", t: item.name %}{% endcomment %}{% part "text" %}');
    ok(!isset($store()->usage('hint')['p-comment']), 'фрагмент в заметке');
    ok(str_starts_with(refusal(fn () => fragment('bad', '{% part "text" %}')), 'view.invalid'), 'часть во фрагменте');
    ok(str_starts_with(refusal(fn () => view('bad-card', 'content', '{% part "text" %}')), 'view.invalid'), 'часть в карточке');
    // Блок без view не находит шаблон страницы.
    same('error:view.missing', reason(block(news())));
    $usage = (new skeeks\siteblocks\changes\Usage(Fixture::page(), (int) Fixture::$site->id));
    sql('third', ['description_full' => block(news())]);
    same([], $usage->texts([$store()->find('post')]), 'блок без view — не страница');
    sql('third', ['description_full' => null]);
});
test('record.big', function () use ($store, $off) {
    $off();
    $store()->setPagePlace(pageView('post', '<h1>{{ item.name }}</h1><main>{% part "text" %}</main>'), Fixture::$news->code);
    $piece = '<h2>Раздел</h2><p>Текст <b>статьи</b> со <a href="/x?a=1">ссылкой</a>.</p><ul><li>раз</li></ul>';
    $text = str_repeat($piece, intdiv(1048000, strlen($piece)));
    sql('first', ['description_full' => $text]);
    $time = microtime(true);
    ok('<h1>Первая</h1><main>'.$text.'</main>' === record('first'), why());
    printf("  1 МБ: %.0f мс\n", (microtime(true) - $time) * 1000);
    sql('first', ['description_full' => $text.'<p>x']);
    $time = microtime(true);
    ok(str_ends_with((string) record('first'), '<p>x</p></main>'), 'незакрытый: '.why());
    printf("  1 МБ, незакрытый: %.0f мс\n", (microtime(true) - $time) * 1000);
    $time = microtime(true);
    record('first');
    printf("  он же второй раз: %.0f мс\n", (microtime(true) - $time) * 1000);
    sql('first', ['description_full' => $text.'<div><button>x</button>']);
    foreach (['первый раз', 'второй раз'] as $try) {
        same([null, 'error page.text'], [record('first', ['errorDuration' => 0]), why()], "длинный и незакрытый, $try");
    }
    sql('first', ['description_full' => str_repeat($text, 5)]);
    same([null, 'error limit.output'], [record('first'), why()], '5 МБ — предел страницы');
    sql('first', ['description_full' => '<p>ok</p>']);
});
test('record.queries', function () use ($store, $off, $city, $dealer) {
    $off();
    Fixture::linkField($dealer, 'towns', $city, true);
    DataTags::invalidate([DataTags::schema()]);
    $store()->setPagePlace(pageView('dealer', '<h1>{{ item.name }}</h1>{% for t in item.props.towns %}<p>{{ t.name }}, {{ t.props.region.name }}</p>{% endfor %}'), $dealer->code);
    $add = fn (int $id) => Yii::$app->db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => Fixture::$ids['d1'], 'property_id' => Fixture::$ids['prop.towns'], 'value' => $id, 'value_enum' => $id])->execute();
    $add(Fixture::$ids['khimki']);
    record('d1');
    $one = count(queries(fn () => record('d1')));
    for ($i = 0; $i < 15; $i++) {
        $add(Fixture::element("town$i", ['name' => "Город $i", 'content_id' => $city->id], ['region' => Fixture::$ids['obl']]));
    }
    $many = count(queries(function () { same(16, substr_count((string) record('d1'), '<p>')); }));
    same($one, $many, 'число запросов от числа связанных не растёт');
    echo "  запросов: $many\n";
});
test('place.cards.stay', function () use ($store, $off) {
    $off();
    view('mini', 'content', '<b>{{ item.name }}</b>');
    $store()->setPlace('content', $store()->find('mini'));
    $store()->setPagePlace(pageView('post', '<h1>{{ item.name }}</h1>'), Fixture::$news->code);
    same('<b>Первая</b>', show(block(news('ids="'.Fixture::$ids['first'].'"'))), 'место карточки прежнее');
    $store()->offPagePlace(Fixture::$news->code);
    same('<b>Первая</b>', show(block(news('ids="'.Fixture::$ids['first'].'"'))));
});
