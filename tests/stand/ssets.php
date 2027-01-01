<?php
// Секции, их порядок и вид страницы — предметы набора: деление, публикация, конфликты, возврат, сбой посередине, право на скрипт.
require_once __DIR__.'/key.php';
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteChangeSetItem, CmsSiteSection, CmsSiteSectionOrder};
use skeeks\siteblocks\section\PageState;
use yii\base\Event;
use yii\db\BaseActiveRecord;

$anna = person('Анна');
$borya = person('Борис');
Yii::$app->user->setIdentity($anna);
$n = 0;
$type = (int) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar();
$make = function (string $text = '<section data-part="hero"><h1>Привет</h1></section><div data-part="about">О нас</div>', string $view = 'html-content') use (&$n, $type): int {
    $n++;

    return (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "set$n", "Страница $n", ['view_file' => $view, 'description_full' => $text, 'tree_type_id' => $type])->id;
};
$page = fn (int $id, array $config = []) => Fixture::page($config)->sectionsPage(CmsTree::findOne($id));
$save = fn (int $tree, string $code, string $html, array $more = [], ?TestKey $key = null) => call('cms_section_save', $more + ['tree_id' => $tree, 'code' => $code, 'name' => "Секция $code", 'html' => $html], $key);
$get = fn (int $tree, string $code, array $more = []) => call('cms_section_get', $more + ['tree_id' => $tree, 'code' => $code]);
$list = fn (int $tree, array $more = []) => call('cms_section_list', $more + ['tree_id' => $tree]);
$codes = fn (int $tree, array $more = []) => array_column($list($tree, $more)['items'], 'code');
$revert = fn (int $set, array $more = [], ?TestKey $key = null) => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true] + $more, $key);
$publish = fn (int $set, ?TestKey $key = null) => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], $key);
/** Деление в набор: показали и сохранили. */
$split = function (int $tree, int $set, array $more = [], ?TestKey $key = null): array {
    $shown = call('cms_section_split', $more + ['tree_id' => $tree], $key);

    return call('cms_section_split', $more + ['tree_id' => $tree, 'change_set_id' => $set, 'split_state' => $shown['split_state'] ?? 'нет', 'confirm' => true], $key);
};
$state = function (int $tree): string {
    $db = Yii::$app->db;

    return md5(serialize([$db->createCommand('SELECT view_file, description_full FROM {{%cms_tree}} WHERE id=:t', [':t' => $tree])->queryOne(), PageState::of($tree)->sections, $db->createCommand('SELECT id, current_version_id FROM {{%cms_site_view}} WHERE cms_site_id=:s AND current_version_id IS NOT NULL', [':s' => Fixture::$site->id])->queryAll(), (int) CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $tree])->max('id')]));
};

test('ssets.split', function () use ($make, $page, $split, $codes, $publish, $revert, $list, $state) {
    $text = "<!-- верх -->\n<section data-part=\"hero\" data-scene=\"s1\" id=top><h1>Привет</h1></section>\n\n<style>.a{}</style><div data-part=about hidden aria-label='x' data-common=\"Кто вы такие?\">О нас</div><p>Без кода</p>\r\n<ul data-part=\"list\"><li>1</li></ul><script type=\"text/sx-page\" src=\"/uploads/a.js\" integrity=\"x\"></script>\n";
    $id = $make($text);
    $shown = call('cms_section_split', ['tree_id' => $id]);
    same(['parts', ['hero', 'about', 'part-3', 'list'], ['Привет', 'Секция 2', 'Секция 3', 'Секция 4'], [], true, [false, false, true, false]], [$shown['by'], array_column($shown['sections'], 'code'), array_column($shown['sections'], 'name'), $shown['problems'], $shown['requires_confirmation'], array_column($shown['sections'], 'is_wrapped')]);
    same('Кто вы такие?', $shown['sections'][1]['question']);
    same([], $codes($id), 'показ ничего не сохраняет');
    $before = $state($id);
    denied('только в набор', fn () => call('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'split_state' => $shown['split_state']]));
    $set = newSet();
    denied('не те, что были показаны', fn () => call('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'change_set_id' => $set, 'split_state' => 'x']));
    denied('не те, что были показаны', fn () => call('cms_section_split', ['tree_id' => $id, 'by' => 'tags', 'confirm' => true, 'change_set_id' => $set, 'split_state' => $shown['split_state'], 'sections' => [['name' => 'x']]]));
    // стоящий скрипт переезжает вместе с текстом: права на скрипты не нужно
    $done = $split($id, $set);
    same(['draft', ['hero', 'about', 'part-3', 'list']], [$done['state'], $done['codes']]);
    same($before, $state($id), 'сайт прежний');
    same([], $codes($id), 'черновиков на сайте не видно');
    same(['hero', 'about', 'part-3', 'list'], $codes($id, ['change_set_id' => $set]));
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, []], [$check['valid'], $check['errors']]);
    $publish($set);
    same([PageState::VIEW, $text], [stored('cms_tree', $id, 'view_file'), stored('cms_tree', $id, 'description_full')], 'текст раздела не тронут');
    $glued = implode('', array_map(fn ($code) => call('cms_section_get', ['tree_id' => $id, 'code' => $code])['html']['text'], $codes($id)));
    same($text, $glued, 'склейка даёт тот же HTML');
    same(strtr($text, ['data-part=about ' => 'id="about" data-part=about ']), preg_replace(['~<section data-part="part-3" id="part-3">(.*?)</section>~s', '~<div id="about" data-part=about~', '~<ul id="list" ~'], ['$1', '<div id="about" data-part=about', '<ul '], $page($id)), 'на странице — тот же текст с якорями');
    same(true, $revert($set)['changed']);
    same(['html-content', $text, []], [stored('cms_tree', $id, 'view_file'), stored('cms_tree', $id, 'description_full'), $codes($id)]);
    same('returned', CmsSiteChangeSet::findOne($set)->status);
});
test('ssets.split.refusals', function () use ($make, $split, $save, $publish) {
    foreach (['<div data-part="aa">1</div><div data-part="aa">2</div>' => 'повторяется', '<div data-part="A1">1</div>' => 'не подходит', '<div data-part="aa" data-common="мало">1</div>' => 'от 8 до 200'] as $text => $says) {
        $shown = call('cms_section_split', ['tree_id' => $id = $make($text)]);
        ok(str_contains(implode($shown['problems']), $says) && !isset($shown['split_state']), "$text: ".json_encode($shown, JSON_UNESCAPED_UNICODE));
        $set = newSet();
        denied('', fn () => call('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'change_set_id' => $set, 'split_state' => 'x']));
        same(0, (int) CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set])->count());
    }
    foreach (['<div>' => 'нельзя разделить, строка 1', ' ' => 'нечего делить', '<p>1</p>' => ''] as $text => $says) {
        $id = $make($text);
        $says === '' ? denied('нет элементов с data-part', fn () => call('cms_section_split', ['tree_id' => $id, 'by' => 'parts'])) : denied($says, fn () => call('cms_section_split', ['tree_id' => $id]));
    }
    $id = $make();
    $set = newSet();
    call('cms_tree_update', ['id' => $id, 'description_full' => '<p>черновик</p>', 'change_set_id' => $set]);
    denied('уже есть черновик этой страницы', fn () => $split($id, $set));
    $save($id, 'aa', 'x');
    denied('уже есть опубликованные секции', fn () => call('cms_section_split', ['tree_id' => $id]));
    // текст изменили после деления: набор откажет, а не выложит старое
    $id = $make();
    $split($id, $set = newSet());
    byHand('cms_tree', $id, 'description_full', '<p>Новый текст сотрудника</p>');
    denied('не опубликован', fn () => $publish($set));
    same('html-content', stored('cms_tree', $id, 'view_file'));
});
test('ssets.split.limits', function () use ($make, $split) {
    // столько на страницу не поместится: ответ короткий, быстрый и без split_state
    foreach (['many' => str_repeat('<div>x</div>', 30000), 'parts' => implode('', array_map(fn ($i) => "<div data-part=\"p-$i\">x</div>", range(1, 81))), 'big' => '<div>'.str_repeat('я', 1048577).'</div>'] as $name => $text) {
        $id = $make($text);
        $time = microtime(true);
        $shown = call('cms_section_split', ['tree_id' => $id]);
        ok(!isset($shown['split_state']) && count($shown['problems']) === 1 && str_contains($shown['problems'][0], 'не больше') && strlen(json_encode($shown)) < 4000, "$name: ".json_encode($shown, JSON_UNESCAPED_UNICODE));
        ok(microtime(true) - $time < 3, "$name: ".(microtime(true) - $time).' с');
        denied('не больше', fn () => call('cms_section_split', ['tree_id' => $id, 'confirm' => true, 'split_state' => 'x', 'change_set_id' => newSet()]));
    }
    same(80, count(call('cms_section_split', ['tree_id' => $make(str_repeat('<div>x</div>', 80))])['sections']), 'ровно предел');
    // заголовок в полтора мегабайта и заголовок без конца: название по номеру, а не ошибка сервера
    $shown = call('cms_section_split', ['tree_id' => $make('<div><h1>'.str_repeat('Слово ', 130000).'</h1></div><div><h2>Обычный <b>заголовок</b></h2></div>')]);
    same(['Секция 1', 'Обычный заголовок'], array_column($shown['sections'], 'name'));
});
test('ssets.heading', function () use ($make) {
    // заголовок останется без блока — говорим; рядом есть текст, картинка или форма — секция и без блока не пустая
    $set = newSet();
    $seen = function (string $html) use ($make, $set) { static $no = 0; $no++; $id = $make('<p>x</p>', 'site-sections'); call('cms_section_save', ['tree_id' => $id, 'code' => "h-$no", 'name' => "Секция $no", 'html' => $html, 'change_set_id' => $set]); return str_contains(implode(call('cms_change_set_validate', ['change_set_id' => $set])['warnings']), "«h-{$no}»: если блоку нечего показать"); };
    view('heading', Fixture::$news->code ? 'content' : '', '{{ item.name }}');
    $block = block(news('limit="1" view="heading"'), '');
    same([true, true, false, false, false], [$seen("<div><h2>Новости</h2>$block</div>"), $seen("<h2>Новости</h2><a href=\"/blog\">Все</a>$block"), $seen("<h2>Новости</h2><p>Раз в неделю</p>$block"), $seen("<h2>О нас</h2><img src=\"/uploads/a.jpg\" alt=\"\">$block"), $seen("<p>Просто</p>$block")]);
});
test('ssets.leaks', function () use ($make, $split) {
    // родитель сам выводит тексты подразделов: там останется прежний
    $id = $make();
    $db = Yii::$app->db;
    $parent = Fixture::$trees[Fixture::$site->id.'/uslugi']->id;
    $seen = fn () => implode(call('cms_change_set_validate', ['change_set_id' => $GLOBALS['leakSet']])['warnings']);
    $split($id, $GLOBALS['leakSet'] = newSet());
    ok(!str_contains($seen(), 'выводит тексты своих подразделов'), 'обычный родитель');
    $db->createCommand()->update('{{%cms_tree}}', ['view_file' => 'content-landing'], ['id' => $parent])->execute();
    ok(str_contains($seen(), 'Страница «Услуги» выводит тексты своих подразделов'), $seen());
    ok(str_contains(implode(call('cms_section_split', ['tree_id' => $make()])['warnings']), 'прежний текст'), 'и при показе деления');
    $db->createCommand()->update('{{%cms_tree}}', ['view_file' => 'home'], ['id' => $parent])->execute();
    ok(str_contains($seen(), 'прежний текст'), 'главная нынешней темы');
    // родитель в том же наборе сам переходит на секции: его прежнего вида с текстами подразделов уже не будет
    call('cms_section_save', ['tree_id' => $parent, 'code' => 'new', 'name' => 'Услуги', 'html' => '<p>Услуги</p>', 'change_set_id' => $GLOBALS['leakSet']]);
    call('cms_tree_update', ['id' => $parent, 'attributes' => ['view_file' => 'site-sections'], 'change_set_id' => $GLOBALS['leakSet']]);
    ok(!str_contains($seen(), 'прежний текст'), 'родитель в наборе: '.$seen());
    $db->createCommand()->update('{{%cms_tree}}', ['view_file' => null], ['id' => $parent])->execute();
});
test('ssets.scenario', function () use ($make, $page, $split, $save, $codes, $get, $list, $publish, $revert, $state, $anna, $borya) {
    // страница, порядок, шаблон и CSS одним набором; чужая правка; возврат с предупреждением
    $id = $make();
    $was = $state($id);
    $set = newSet('Сценарий');
    $split($id, $set);
    $new = $save($id, 'news', '<div>'.block(news('view="s-news" ids="'.Fixture::$ids['first'].'"')).'</div>', ['change_set_id' => $set, 'css' => '.n{color:red}']);
    same(['draft', 'draft', true], [$new['state'], $new['status'], str_starts_with($new['revision'], 'draft-')]);
    call('cms_view_draft_save', ['code' => 's-news', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}'], 'change_set_id' => $set]);
    call('cms_site_asset_save', ['kind' => 'css', 'text' => '.all{}', 'change_set_id' => $set]);
    ok(str_contains(implode(call('cms_change_set_validate', ['change_set_id' => $set])['errors'][0]), 'не все секции'), 'порядок не знает о новой секции');
    call('cms_section_order', ['tree_id' => $id, 'codes' => ['news', 'hero', 'about'], 'order_revision' => $list($id, ['change_set_id' => $set])['order_revision'], 'change_set_id' => $set]);
    $draft = $get($id, 'about', ['change_set_id' => $set]);
    denied('изменилась после того', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'about', 'revision' => 'draft-x', 'html' => 'x', 'change_set_id' => $set]));
    call('cms_html_patch', ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'about', 'field' => 'html', 'edits' => [['old' => 'О нас', 'new' => 'О КОМПАНИИ']], 'revision' => $draft['revision'], 'change_set_id' => $set]);
    call('cms_section_save', ['tree_id' => $id, 'code' => 'hero', 'revision' => $get($id, 'hero', ['change_set_id' => $set])['revision'], 'is_shown' => false, 'change_set_id' => $set]);
    same($was, $state($id), 'сайт прежний');
    denied('Секции «news»', fn () => $get($id, 'news'));
    same([], $codes($id));
    $diff = call('cms_change_set_diff', ['change_set_id' => $set])['items'];
    $kinds = array_unique(array_column($diff, 'kind'));
    sort($kinds);
    same(['section', 'section_order', 'text', 'view'], $kinds);
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, []], [$check['valid'], $check['errors']], json_encode($check, JSON_UNESCAPED_UNICODE));
    // предпросмотр видит всё: те же черновики, что ставит PagePreview
    $sets = new skeeks\siteblocks\changes\ChangeSets(Fixture::page(), (int) Fixture::$site->id, skeeks\siteblocks\changes\Access::full());
    $drafts = new skeeks\siteblocks\preview\Drafts;
    foreach ($sets->find($set)->items as $item) {
        $sets->kind($item)->show($item, $drafts);
    }
    $preview = $page($id, ['isolated' => true, 'drafts' => $drafts->views, 'sectionDrafts' => $drafts->sections, 'orderDrafts' => $drafts->orders]);
    ok(preg_match('~data-part="news".*Первая.*О КОМПАНИИ~s', $preview) && !str_contains($preview, 'Привет'), $preview);
    $publish($set);
    same(['news', 'hero', 'about'], $codes($id));
    same($preview, $page($id), 'на сайте — то же, что в предпросмотре');
    ok(!str_contains($page($id), 'Привет'), 'скрытая не выводится');
    // чужая правка
    Yii::$app->user->setIdentity($borya);
    call('cms_section_save', ['tree_id' => $id, 'code' => 'about', 'revision' => $get($id, 'about')['revision'], 'html' => '<div data-part="about">Рука Бориса</div>'], keyOf([], 'Другой'));
    Yii::$app->user->setIdentity($anna);
    $before = $state($id);
    $warned = $revert($set);
    same([false, true, 1], [$warned['changed'], $warned['requires_confirmation'], count($warned['later_changes'])], json_encode($warned, JSON_UNESCAPED_UNICODE));
    ok(str_contains($warned['later_changes'][0]['changes'][0], 'Борис') && str_contains($warned['later_changes'][0]['title'], 'about'), json_encode($warned['later_changes'], JSON_UNESCAPED_UNICODE));
    same($before, $state($id));
    same(true, $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']])['changed']);
    same(['html-content', '<section data-part="hero"><h1>Привет</h1></section><div data-part="about">О нас</div>', []], [stored('cms_tree', $id, 'view_file'), stored('cms_tree', $id, 'description_full'), $codes($id)], 'всё как было');
});
test('ssets.conflict', function () use ($make, $save, $get, $list, $publish, $state, $codes) {
    $id = $make();
    foreach (['aa', 'bb'] as $code) {
        $save($id, $code, "<p>$code</p>");
    }
    $edits = [
        'секция' => [fn ($set) => call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $get($id, 'aa')['revision'], 'html' => '<p>черновик</p>', 'change_set_id' => $set]), fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $get($id, 'aa')['revision'], 'html' => '<p>'.bin2hex(random_bytes(3)).'</p>'], keyOf([], 'Другой'))],
        'порядок' => [fn ($set) => call('cms_section_order', ['tree_id' => $id, 'codes' => array_reverse($codes($id)), 'order_revision' => $list($id)['order_revision'], 'change_set_id' => $set]), fn () => $save($id, 'new-'.bin2hex(random_bytes(2)), '<p>x</p>')],
        'вид' => [fn ($set) => call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'change_set_id' => $set]), fn () => byHand('cms_tree', $id, 'view_file', 'home')],
        'новая с тем же кодом' => [fn ($set) => $save($id, 'fresh', '<p>черновик</p>', ['change_set_id' => $set]), fn () => $save($id, 'fresh', '<p>на сайте раньше</p>')],
    ];
    foreach ($edits as $name => [$draft, $other]) {
        $draft($set = newSet($name));
        $other();
        $before = $state($id);
        same(1, count(call('cms_change_set_validate', ['change_set_id' => $set])['conflicts']), $name);
        denied('не опубликован', fn () => $publish($set));
        same([$before, 'open'], [$state($id), CmsSiteChangeSet::findOne($set)->status], $name);
    }
    // согласились с новым состоянием
    $item = call('cms_change_set_diff', ['change_set_id' => $set])['items'][0];
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item['item'], 'published_revision' => $item['published_revision']]]);
    $publish($set);
    same('<p>черновик</p>', $get($id, 'fresh')['html']['text']);
});
test('ssets.view', function () use ($make, $save, $publish, $revert, $get, $codes) {
    // вид без секций, текст под видом секций, замена вида посреди набора
    $id = $make();
    $set = newSet();
    call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'change_set_id' => $set]);
    ok(str_contains(call('cms_change_set_validate', ['change_set_id' => $set])['errors'][0]['message'], 'ни одной секции'), 'проверка');
    denied('ни одной секции', fn () => $publish($set));
    denied('cms_section_save', fn () => call('cms_tree_update', ['id' => $id, 'description_full' => '<p>x</p>', 'change_set_id' => $set, 'change_set_state' => setState($set)]));
    denied('cms_section_save', fn () => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $id, 'field' => 'description_full', 'edits' => [['old' => 'О нас', 'new' => 'x']], 'change_set_id' => $set]));
    denied('нет. Ничего не изменено', fn () => call('cms_tree_update', ['id' => $id, 'view_file' => 'no-such', 'change_set_id' => newSet()]));
    denied('Нет таких параметров', fn () => call('cms_content_element_update', ['id' => Fixture::$ids['first'], 'view_file' => 'x', 'change_set_id' => $set]));
    $save($id, 'aa', '<p>1</p>', ['change_set_id' => $set]);
    $publish($set);
    // страница из секций: текст можно менять только в наборе, который возвращает прежний вид; убрали вид — публикация откажет
    $back = newSet();
    denied('cms_section_save', fn () => call('cms_tree_update', ['id' => $id, 'description_full' => '<p>y</p>', 'change_set_id' => $back]));
    call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'description_full' => '<p>y</p>', 'change_set_id' => $back]);
    $view = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $back, 'field' => 'view_file']);
    call('cms_change_set_save', ['change_set_id' => $back, 'change_set_state' => setState($back), 'remove_item' => (int) $view->id]);
    denied('посетитель его не увидит', fn () => $publish($back));
    // возврат, который оставил бы вид секций без секций
    $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set, 'field' => 'view_file']);
    denied('уберёт все секции', fn () => $revert($set, ['except' => [(int) $item->id]]));
    same([PageState::VIEW, ['aa']], [stored('cms_tree', $id, 'view_file'), $codes($id)]);
    same(true, $revert($set)['changed']);
    same(null, stored('cms_tree', $make('x', ''), 'view_file') ?: null);
});
test('ssets.codes', function () use ($make, $save, $get, $publish, $codes) {
    // проверка кодов — по итогу всего набора: перенос куска между секциями и обмен
    $id = $make();
    $save($id, 'aa', '<div><p data-part="move">1</p></div>');
    $save($id, 'bb', '<div><p data-part="swap">2</p></div>');
    $put = fn (int $set, string $code, string $html) => call('cms_section_save', ['tree_id' => $id, 'code' => $code, 'revision' => $get($id, $code, ['change_set_id' => $set])['revision'], 'html' => $html, 'change_set_id' => $set]);
    $set = newSet();
    $put($set, 'aa', '<div><p data-part="swap">2</p></div>');
    ok(str_contains(json_encode(call('cms_change_set_validate', ['change_set_id' => $set])['errors'], JSON_UNESCAPED_UNICODE), 'swap'), 'пока половина — ошибка');
    denied('Код «swap»', fn () => $publish($set));
    $put($set, 'bb', '<div><p data-part="move">1</p></div>');
    $publish($set);
    // код от закрытого набора не пропадает, а занят только на сайте
    $save($id, 'temp', 'x', ['change_set_id' => $closed = newSet()]);
    call('cms_change_set_save', ['change_set_id' => $closed, 'change_set_state' => setState($closed), 'close' => true]);
    same(true, $save($id, 'temp', '<p>новая</p>')['changed']);
    same(1, (int) CmsSiteSection::find()->andWhere(['cms_tree_id' => $id, 'code' => 'temp'])->count());
});
test('ssets.script', function () use ($make, $split, $publish, $revert, $save, $get, $codes) {
    $code = '<div data-part="aa"><script>a()</script></div><p data-part="bb">x</p>';
    // перенос стоящего кода туда и обратно — без права; лишний повтор, другой код и JS — с правом
    $id = $make($code);
    $split($id, $set = newSet());
    same(false, call('cms_change_set_preview', ['change_set_id' => $set])['sandbox'], 'нового кода нет — песочница не нужна');
    $publish($set);
    same(true, $revert($set)['changed'], 'и возврат деления');
    $split($id, $set = newSet());
    $publish($set);
    // скопировать стоящий код в другую секцию — уже второй раз
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => $get($id, 'bb')['revision'], 'html' => '<p data-part="bb">x</p><script>a()</script>', 'change_set_id' => newSet()]));
    // перенос из секции в секцию одним набором: код на странице тот же
    $move = newSet();
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $get($id, 'aa')['revision'], 'html' => '<div data-part="aa">пусто</div>', 'change_set_id' => $move]);
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => $get($id, 'bb')['revision'], 'html' => '<div data-part="bb"><script>a()</script></div>', 'change_set_id' => $move]));
    call('cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => $get($id, 'bb')['revision'], 'html' => '<div data-part="bb"><script>a()</script></div>', 'change_set_id' => $move], scripter());
    same(false, call('cms_change_set_preview', ['change_set_id' => $move])['sandbox']);
    $publish($move);
    // возврат вида: код в тексте тот же, что сейчас виден
    $back = newSet();
    call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'change_set_id' => $back]);
    $publish($back);
    same('html-content', stored('cms_tree', $id, 'view_file'));
    same(true, $revert($back)['changed'], 'и обратно');
    same(PageState::VIEW, stored('cms_tree', $id, 'view_file'));
    // код убрали или скрыли — прежний вид его оживил бы
    call('cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => $get($id, 'bb')['revision'], 'is_shown' => false]);
    barred('cms.view.script', fn () => call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content']));
    barred('cms.view.script', fn () => call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'change_set_id' => newSet()]));
    $late = newSet();
    call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'change_set_id' => $late], scripter());
    barred('cms.view.script', fn () => $publish($late));
    same(true, call('cms_change_set_preview', ['change_set_id' => $late])['sandbox']);
    // возврат из истории — те же проверки
    $views = call('cms_revision_list', ['object' => 'cms_tree', 'id' => $id, 'field' => 'view_file'])['items'];
    $old = array_values(array_filter($views, fn ($item) => $item['kind'] === 'initial'))[0]['number'];
    barred('cms.view.script', fn () => call('cms_revision_restore', ['number' => $old, 'confirm' => true, 'revision' => call('cms_tree_get', ['id' => $id])['revisions']['view_file']['revision']]));
    // опубликовать чужой черновик со скриптом
    $id = $make('<p>1</p>');
    $save($id, 'aa', '<script>a()</script>', ['change_set_id' => $set = newSet()], scripter());
    barred('cms.view.script', fn () => $publish($set));
    $publish($set, scripter());
    // возврат снова ставит скрипт
    $drop = newSet();
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $get($id, 'aa')['revision'], 'html' => '<p>без кода</p>', 'change_set_id' => $drop]);
    call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'change_set_id' => $drop]);
    $publish($drop);
    barred('cms.view.script', fn () => $revert($drop));
    same(true, $revert($drop, [], scripter())['changed']);
    // отдельный JS под перенос не попадает
    $id = $make($code);
    $split($id, $set = newSet());
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'bb', 'revision' => $get($id, 'bb', ['change_set_id' => $set])['revision'], 'js' => 'a()', 'change_set_id' => $set]));
});
test('ssets.view.script', function () use ($make, $split, $publish, $revert, $get) {
    // секция скрывается и вид возвращается одним набором: посреди публикации кода на странице нет, а до и после он один и тот же
    $id = $make('<div data-part="aa"><script>a()</script></div>');
    $split($id, $set = newSet());
    $publish($set);
    $back = newSet();
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $get($id, 'aa')['revision'], 'is_shown' => false, 'change_set_id' => $back]);
    call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'change_set_id' => $back], scripter());
    same(true, $publish($back)['changed']);
    same('html-content', stored('cms_tree', $id, 'view_file'));
});
test('ssets.script.twice', function () use ($make, $save, $publish) {
    // на странице код один, а станет два: второй — новый
    $id = $make('<div><script>a()</script></div>');
    $set = newSet();
    foreach (['aa', 'bb'] as $code) {
        $save($id, $code, '<div><script>a()</script></div>', ['change_set_id' => $set], scripter());
    }
    call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'change_set_id' => $set], scripter());
    barred('cms.view.script', fn () => $publish($set));
    $publish($set, scripter());
});
test('ssets.nothing', function () use ($make, $save, $page, $codes) {
    // черновик не виден нигде, кроме своего набора
    $id = $make();
    $save($id, 'aa', '<p>1</p>');
    $save($id, 'draft', '<p>ЧЕРНОВИК</p>', ['change_set_id' => newSet()]);
    $save($id, 'aa', '<p>1</p>');
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => call('cms_section_get', ['tree_id' => $id, 'code' => 'aa'])['revision'], 'html' => '<p>ЧЕРНОВИК</p>', 'change_set_id' => $set = newSet()]);
    call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW]);
    $seen = $page($id).json_encode([call('cms_tree_get', ['id' => $id]), call('cms_section_list', ['tree_id' => $id]), call('cms_section_get', ['tree_id' => $id, 'code' => 'aa'])], JSON_UNESCAPED_UNICODE);
    ok(!str_contains($seen, 'ЧЕРНОВИК') && !str_contains($seen, '"draft"'), $seen);
    same(['aa'], $codes($id));
    same(['aa'], $codes($id, ['change_set_id' => $set]), 'и чужого набора не видно');
    denied('Секции «draft»', fn () => call('cms_section_get', ['tree_id' => $id, 'code' => 'draft', 'change_set_id' => $set]));
});
test('ssets.alien', function () use ($make, $save) {
    $id = $make();
    $store = Fixture::page()->sections();
    foreach (['aa', 'bb'] as $code) {
        $save($id, $code, "<p>$code</p>");
        $$code = $store->byCode($id, $code);
    }
    denied('уже нет', fn () => $store->version($aa, (int) $bb->current_version_id));
    same(['aa' => 'aa'], array_map(fn ($section) => $section['code'], array_filter(['aa' => PageState::of($id, [(int) $aa->id => (int) $aa->current_version_id, (int) $bb->id => (int) $aa->current_version_id])->sections[(int) $aa->id]])));
    ok(!isset(PageState::of($id, [(int) $bb->id => (int) $aa->current_version_id])->sections[(int) $bb->id]), 'редакция другой секции');
});
test('ssets.rights', function () use ($make, $save, $publish, $revert) {
    $id = $make();
    $save($id, 'secret', '<p>СЕКРЕТНЫЙ ТЕКСТ</p>', ['change_set_id' => $set = newSet()]);
    $blind = keyOf(['cms.tree.read']);
    $seen = json_encode([call('cms_change_set_diff', ['change_set_id' => $set], $blind)], JSON_UNESCAPED_UNICODE);
    ok(!str_contains($seen, 'СЕКРЕТ') && !str_contains($seen, 'secret') && !str_contains($seen, 'Страница'), $seen);
    foreach (['cms_change_set_validate', 'cms_change_set_preview'] as $tool) {
        barred('cms.tree.read', fn () => call($tool, ['change_set_id' => $set], $blind));
    }
    $weak = keyOf(['cms.tree.write']);
    barred('cms.tree.write', fn () => $publish($set, $weak));
    $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set]);
    barred('cms.tree.write', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'remove_item' => (int) $item->id], $weak));
    // повтор кода в наборе: какой он, без права читать не узнать
    $save($id, 'aa', '<div><b data-part="secret">1</b></div>', ['change_set_id' => $twice = newSet()]);
    $save($id, 'secret', '<p>СЕКРЕТНЫЙ ТЕКСТ</p>', ['change_set_id' => $twice]);
    ok(!str_contains(denied('не один раз', fn () => $publish($twice, $blind)), 'secret'), 'коды из набора');
    $publish($set);
    barred('cms.tree.write', fn () => $revert($set, [], $weak));
    denied('', fn () => $save($id, 'zz', 'x', ['change_set_id' => $set]));
});
test('ssets.gone', function () use ($make, $save, $publish, $revert, $state) {
    // раздел удалили: до публикации — отказ, после — остальное возвращается с except
    $keep = $make();
    $id = $make();
    $set = newSet();
    $save($id, 'aa', '<p>1</p>', ['change_set_id' => $set]);
    call('cms_section_order', ['tree_id' => $id, 'codes' => ['aa'], 'order_revision' => call('cms_section_list', ['tree_id' => $id, 'change_set_id' => $set])['order_revision'], 'change_set_id' => $set]);
    call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'change_set_id' => $set]);
    $save($keep, 'bb', '<p>2</p>', ['change_set_id' => $set]);
    $copy = $set;
    $publish($set);
    Yii::$app->db->createCommand()->delete('{{%cms_tree}}', ['id' => $id])->execute();
    $items = array_map(fn ($item) => (int) $item->id, CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set])->andWhere(['or', ['object_type' => 'cms_tree'], ['object_id' => CmsSiteChangeSetItem::find()->select('MIN(object_id)')->andWhere(['cms_site_change_set_id' => $set, 'kind' => 'section'])]])->all());
    $text = denied('перечислите их в except', fn () => $revert($set));
    ok(str_contains($text, 'удалена') && str_contains($text, 'удалён'), $text);
    call('cms_change_set_diff', ['change_set_id' => $set]);
    same(true, $revert($set, ['except' => $items])['changed']);
    same([], PageState::of($keep)->codes());
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['change_set_id' => $set = newSet()]);
    Yii::$app->db->createCommand()->delete('{{%cms_tree}}', ['id' => $id])->execute();
    denied('remove_item', fn () => $publish($set));
    call('cms_change_set_validate', ['change_set_id' => $set]);
});
test('ssets.failure', function () use ($make, $split, $save, $list, $publish, $revert, $state) {
    // сбой при записи каждой строки: сайт прежний, набор открыт и потом публикуется
    $id = $make();
    $set = newSet();
    $split($id, $set);
    $save($id, 'cc', '<p>3</p>', ['change_set_id' => $set]);
    call('cms_section_order', ['tree_id' => $id, 'codes' => ['cc', 'about', 'hero'], 'order_revision' => $list($id, ['change_set_id' => $set])['order_revision'], 'change_set_id' => $set]);
    foreach (['publish', 'revert'] as $step) {
        $before = $state($id);
        $fails = 0;
        for ($at = 1; $at <= 40; $at++) {
            $count = 0;
            $break = function (Event $event) use (&$count, $at) {
                if (preg_match('~cms_(tree|site_section|site_section_order|site_change_set|site_change_set_item)\b~', $event->sender::tableName()) && ++$count === $at) {
                    throw new RuntimeException("сбой $at");
                }
            };
            Event::on(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_UPDATE, $break);
            Event::on(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_INSERT, $break);
            try {
                $step === 'publish' ? $publish($set) : $revert($set);
                break;
            } catch (RuntimeException $error) {
                same("сбой $at", $error->getMessage());
                $fails++;
                same([$before, $step === 'publish' ? 'open' : 'published', null], [$state($id), CmsSiteChangeSet::findOne($set)->status, Yii::$app->db->getTransaction()], "$step, сбой $at");
            } finally {
                Event::off(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_UPDATE, $break);
                Event::off(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_INSERT, $break);
            }
        }
        ok($fails >= 10, "$step: проверено мест сбоя $fails");
        ok($before !== $state($id), "$step прошёл, когда сбоя нет");
    }
});
test('ssets.usage', function () use ($make, $save) {
    // где стоит шаблон: и в секциях на сайте
    view('u-card', 'content', '{{ item.name }}');
    $id = $make();
    $save($id, 'aa', '<div>'.block(news('view="u-card"')).'</div>');
    $save($id, 'bb', '<div>'.block(news('view="u-card"')).'</div>', ['change_set_id' => newSet()]);
    $usage = call('cms_view_usage_list', ['code' => 'u-card']);
    same([['cms_site_section', 'html']], array_map(fn ($place) => [$place['object'], $place['field']], $usage['pages']));
    same(1, call('cms_view_usage_list', ['code' => 'u-card'], keyOf(['cms.tree.read']))['hidden_pages']);
});
test('ssets.view.hint', function () use ($make, $save, $list) {
    // Секции готовы, а вид страницы прежний: какой нужен, ответ говорит сам, пока его не поставят в тот же набор.
    $id = $make('', '');
    $set = newSet();
    $hint = '"view_file": "site-sections"';
    ok(str_contains($list($id)['message'], $hint) && str_contains($save($id, 'one', '<p>1</p>', ['change_set_id' => $set])['message'], $hint), 'вид не назван');
    call('cms_tree_update', ['id' => $id, 'attributes' => ['view_file' => 'site-sections'], 'change_set_id' => $set]);
    ok(!str_contains($save($id, 'two', '<p>2</p>', ['change_set_id' => $set])['message'], $hint), 'вид уже стоит');
});
