<?php
// Кеш: общий HTML не зависит от того, кто смотрит, и пропадает, когда данные изменились.
use skeeks\cms\models\{CmsContentElement, CmsContentElementProperty, CmsContentPropertyEnum, CmsSitePhone, CmsStorageFile, CmsTree};

view('line', 'content', '<i>{{ item.name }}{{ item.props.city }}{{ item.section.name }}</i>');
view('menu', 'menu', '<i>{{ item.name }}{% if item.open %}*{% endif %}{% for x in item.items %}{{ x.name }}{% if x.open %}*{% endif %}{% endfor %}</i>');
view('phones', 'contacts', '{% for x in item.phones %}{{ x.value }};{% endfor %}');
view('sections', 'section', '<i>{{ item.name }}</i>');

/** Показ новой страницы: [текст, взят ли из кеша]. */
function look(string $html): array
{
    $page = Fixture::page();
    $text = show($html, $page);

    return [$text, $page->results()[0]->cached];
}
/** До правки — из кеша, после — новый текст. */
function changes(string $html, callable $change, string $what): string
{
    look($html);
    [$before, $cached] = look($html);
    same(true, $cached, "$what: до правки из кеша");
    $change();
    [$after, $cached] = look($html);
    same(false, $cached, "$what: после правки заново");
    ok($after !== $before, "$what: $after");

    return $after;
}
/** Правка постороннего кеш не трогает. */
function keeps(string $html, callable $change, string $what): void
{
    look($html);
    $change();
    same(true, look($html)[1], $what);
}
$list = block(news('view="line" sort="name"'));
$first = fn () => CmsContentElement::findOne(Fixture::$ids['first']);

test('cache.content', function () use ($list, $first) {
    changes($list, function () { $item = new CmsContentElement(['name' => 'Аааа', 'content_id' => Fixture::$news->id, 'active' => 'Y']); Fixture::saved($item); Fixture::$ids['added'] = (int) $item->id; }, 'новая запись');
    changes($list, function () { $item = CmsContentElement::findOne(Fixture::$ids['added']); $item->name = 'Аббб'; Fixture::saved($item); }, 'название');
    changes($list, function () { $item = CmsContentElement::findOne(Fixture::$ids['added']); $item->active = 'N'; Fixture::saved($item); }, 'выключена');
    changes($list, function () { $item = CmsContentElement::findOne(Fixture::$ids['added']); $item->active = 'Y'; Fixture::saved($item); }, 'включена');
    changes($list, fn () => CmsContentElement::findOne(Fixture::$ids['added'])->delete(), 'удалена');
    changes($list, function () { $value = CmsContentElementProperty::find()->andWhere(['element_id' => Fixture::$ids['first'], 'property_id' => Fixture::$ids['prop.city']])->one(); $value->value = 'Клин'; Fixture::saved($value); }, 'поле записи, без сохранения самой записи');
    changes($list, function () { $tree = CmsTree::findOne(Fixture::$trees[Fixture::$site->id.'/blog']->id); $tree->name = 'Журнал'; Fixture::saved($tree); }, 'раздел записи');
});
test('cache.moved', function () use ($list) {
    // запись ушла в другой вид содержимого, на другой сайт: обновиться обязаны оба списка
    $other = new skeeks\cms\models\CmsContent(['name' => 'Другой вид', 'code' => Fixture::$key.'-other']);
    Fixture::saved($other);
    $there = block('type="content" content="'.$other->code.'" view="line"');
    $id = Fixture::element('mover', ['name' => 'Переезд', 'tree_id' => null]);
    Yii::$app->cache->flush();
    look($there);
    $text = changes($list, function () use ($id, $other) { $item = CmsContentElement::findOne($id); $item->content_id = $other->id; Fixture::saved($item); }, 'прежний вид');
    ok(!str_contains($text, 'Переезд') && str_contains(look($there)[0], 'Переезд'), 'переехала');
    look($there);
    changes($there, function () use ($id) { $item = CmsContentElement::findOne($id); $item->cms_site_id = Fixture::$other->id; Fixture::saved($item); }, 'прежний сайт');
    CmsContentElement::findOne($id)->delete();
});
test('cache.transaction', function () use ($list) {
    // внутри транзакции посетитель ещё видит прежнее и кладёт его в кеш: после неё кеш сбрасывается ещё раз
    look($list);
    $transaction = Yii::$app->db->beginTransaction();
    $item = CmsContentElement::findOne(Fixture::$ids['first']);
    $item->name = 'Транзакция';
    Fixture::saved($item);
    look($list);
    same(true, look($list)[1]);
    $transaction->commit();
    same(false, look($list)[1], 'после транзакции заново');
});
test('cache.race', function () {
    // правка, сохранённая между чтением базы и записью в кеш
    $cache = new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 600);
    $tag = skeeks\siteblocks\cache\DataTags::contacts(Fixture::$site->id);
    $dependency = $cache->depend([$tag]);
    skeeks\siteblocks\cache\DataTags::invalidate([$tag]);
    $cache->set(['race'], 'старое', $dependency);
    same(false, $cache->get(['race']));
});
test('cache.manual', function () use ($list, $first) {
    // правка мимо моделей: кеш о ней не знает, его сбрасывают вручную — кнопкой в админке или тем же вызовом
    foreach (['updateAll', 'updateAttributes'] as $i => $how) {
        look($list);
        $name = "Мимо $i";
        $how === 'updateAll' ? CmsContentElement::updateAll(['name' => $name], ['id' => Fixture::$ids['first']]) : $first()->updateAttributes(['name' => $name]);
        [$text, $cached] = look($list);
        ok($cached && !str_contains($text, $name), "$how: до срока прежнее");
        yii\caching\TagDependency::invalidate(Yii::$app->cache, Yii::$app->skeeks->site->cacheTag);
        [$text, $cached] = look($list);
        ok(!$cached && str_contains($text, $name), "$how: после сброса — новое");
    }
});
test('cache.scope', function () use ($list) {
    keeps($list, function () { $item = CmsContentElement::find()->andWhere(['content_id' => 1])->andWhere(['!=', 'cms_site_id', Fixture::$site->id])->one(); $item->name .= '.'; Fixture::saved($item); }, 'запись другого вида и сайта');
    keeps($list, function () { $phone = CmsSitePhone::find()->andWhere(['cms_site_id' => Fixture::$site->id])->one(); $phone->name = 'x'.random_int(1, 9999); Fixture::saved($phone); }, 'телефон');
});
test('cache.time', function () use ($list) {
    // запись с будущей датой появится сама: кеш живёт не дольше
    $id = Fixture::element('soon', ['name' => 'Скоро', 'published_at' => time() + 2, 'tree_id' => null]);
    Yii::$app->cache->flush();
    ok(!str_contains(look($list)[0], 'Скоро'), 'ещё рано');
    same(true, look($list)[1]);
    sleep(3);
    ok(str_contains(look($list)[0], 'Скоро'), 'появилась');
    Yii::$app->db->createCommand()->delete('{{%cms_content_element}}', ['id' => $id])->execute();
    Yii::$app->cache->flush();
});
test('cache.menu', function () {
    $html = block('type="menu" view="menu"');
    $open = fn (string $dir) => Yii::$app->cms->setCurrentTree(Fixture::$trees[Fixture::$site->id.'/'.$dir]);
    $open('blog');
    look($html);
    [$blog, $cached] = look($html);
    same(true, $cached);
    $open('uslugi');
    [$services, $cached] = look($html);
    same(false, $cached, 'другой открытый пункт — другой кусок');
    ok($blog !== $services, $blog);
    $open('blog/hidden');
    same($blog, look($html)[0], 'внутри блога, но пункта нет');
    $open('blog/hidden/deep');
    same(true, look($html)[1], 'раздел, которого в меню нет, открывает ту же ветку, что и сосед');
    $open('blog');
    changes($html, function () { $tree = new CmsTree(['name' => 'Новый раздел', 'code' => 'fresh']); ok($tree->appendTo(CmsTree::findOne(Fixture::$trees[Fixture::$site->id.'/']->id))->save(), implode(' ', $tree->getFirstErrors())); }, 'новый раздел');
    changes(block('type="section" view="sections"'), function () { $tree = CmsTree::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'code' => 'fresh'])->one(); $tree->active = 'N'; Fixture::saved($tree); }, 'раздел выключен');
});
test('cache.contacts', function () {
    $html = block('type="contacts" view="phones"');
    $text = changes($html, fn () => Fixture::saved(new CmsSitePhone(['cms_site_id' => Fixture::$site->id, 'value' => '+7 900 000-00-00'])), 'новый телефон');
    ok(str_contains($text, '+7 900 000-00-00'), $text);
    changes($html, fn () => CmsSitePhone::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'value' => '+7 900 000-00-00'])->one()->delete(), 'телефон удалён');
});
test('cache.contacts.hidden', function () {
    // Скрытое в карточке сайта посетитель не видит нигде и сразу: ни в блоке, ни в условии шаблона, ни в числе.
    view('all', 'contacts', '{{ item.phones.size }}{% for x in item.phones %}[{{ x.value }}]{% endfor %}{{ item.emails.size }}{% for x in item.emails %}[{{ x.value }}]{% endfor %}{{ item.addresses.size }}{% for x in item.addresses %}[{{ x.value }}|{{ x.lat }}]{% endfor %}{{ item.socials.size }}{% for x in item.socials %}[{{ x.url }}]{% endfor %}');
    $html = block('type="contacts" view="all"');
    $own = ['cms_site_id' => Fixture::$site->id];
    foreach ([
        [CmsSitePhone::class, ['value' => '+7 900 000-00-00']], [skeeks\cms\models\CmsSiteEmail::class, ['value' => 'hidden@example.com']],
        [skeeks\cms\models\CmsSiteAddress::class, ['value' => 'Скрытая улица, 1']], [skeeks\cms\models\CmsSiteSocial::class, ['social_type' => 'vk', 'url' => 'https://vk.com/hidden']],
    ] as [$class, $data]) {
        $text = $data['value'] ?? $data['url'];
        $before = show($html);
        $with = changes($html, fn () => Fixture::saved(new $class($own + $data)), "$text: новая запись");
        ok(str_contains($with, "[$text"), $with);
        $row = $class::find()->andWhere($own + $data)->one();
        $row->is_active = 0;
        same($before, changes($html, fn () => Fixture::saved($row), "$text: скрыта"), 'скрытой записи будто нет');
        $row->is_active = 1;
        same($with, changes($html, fn () => Fixture::saved($row), "$text: показана снова"));
        $row->delete();
    }
});
test('cache.contacts.point', function () {
    // Адрес без точки в списке есть, на карте его нет.
    $own = ['cms_site_id' => Fixture::$site->id];
    view('points', 'contacts', '{% for x in item.addresses %}[{{ x.value }}|{% if x.lat %}{{ x.lat }},{{ x.lng }}{% else %}нет точки{% endif %}]{% endfor %}');
    Fixture::saved($row = new skeeks\cms\models\CmsSiteAddress($own + ['value' => 'Без точки, 1', 'priority' => 9000]));
    ok(str_contains($text = show(block('type="contacts" view="points"')), '[Без точки, 1|нет точки]'), $text);
    $row->setAttributes(['latitude' => 55.75, 'longitude' => 37.61]);
    Fixture::saved($row);
    ok(str_contains($text = show(block('type="contacts" view="points"')), '[Без точки, 1|55.75,37.61]'), $text);
    $row->delete();
});
test('cache.key', function () use ($list) {
    // язык, адрес сайта, параметры и редакция шаблона — свой кусок у каждого
    look($list);
    same(true, look($list)[1]);
    $language = Yii::$app->language;
    Yii::$app->language = 'en';
    same(false, look($list)[1], 'язык');
    Yii::$app->language = $language;
    Yii::$app->urlManager->hostInfo = 'https://second.test';
    same(false, look($list)[1], 'адрес сайта');
    Yii::$app->urlManager->hostInfo = null;
    same(false, look(block(news('view="line" sort="name" limit="1"')))[1], 'параметры');
    same(true, look(block('view="line" sort="name" limit="12" '.news('')))[1], 'порядок параметров и умолчание — тот же кусок');
    $webp = Yii::$app->seo->is_webp;
    Yii::$app->seo->is_webp = !$webp;
    same(false, look($list)[1], 'webp');
    Yii::$app->seo->is_webp = $webp;
    view('line', 'content', '<u>{{ item.name }}</u>');
    [$text, $cached] = look($list);
    ok(!$cached && str_contains($text, '<u>'), 'редакция шаблона');
    // чужой сайт
    Fixture::enter(Fixture::$other);
    view('line', 'content', '<u>{{ item.name }}</u>');
    $text = look($list)[0];
    Fixture::enter(Fixture::$site);
    same('<u>НЕЛЬЗЯ чужая</u>', $text);
});
test('cache.error', function () {
    // блок, который упёрся в предел, не тратит его на каждой странице
    $view = view('slow', 'content', '1');
    Yii::$app->db->createCommand()->insert('{{%cms_site_view_version}}', ['cms_site_view_id' => $view->id, 'version' => 99, 'item_html' => '{% for x in (1..99999999) %}{% endfor %}', 'created_at' => time()])->execute();
    Yii::$app->db->createCommand()->update('{{%cms_site_view}}', ['current_version_id' => Yii::$app->db->lastInsertID], ['id' => $view->id])->execute();
    same('error:limit.steps', reason(block(news('view="slow"'))));
    $list = queries(function () { same('error:limit.steps', reason(block(news('view="slow"')))); });
    same(1, count($list), 'только указатель на редакцию: '.implode("\n", $list));
});
