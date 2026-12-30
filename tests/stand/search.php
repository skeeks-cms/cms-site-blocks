<?php
// Поиск по страницам из секций: группа «Страницы» подсказок и результатов, список разделов админки.
require_once __DIR__.'/key.php';
use skeeks\cms\models\CmsTree;
use skeeks\cms\search\services\StorefrontSuggest;
use skeeks\siteblocks\section\{PageState, SectionStore};

person('Анна');
$n = 0;
$make = function (string $name, array $more = []) use (&$n): int {
    $n++;

    return (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "find$n", $name, $more + ['view_file' => PageState::VIEW, 'description_full' => '<p>Старыйтекст страницы</p>'])->id;
};
$save = fn (int $tree, string $code, string $html, array $more = []) => call('cms_section_save', $more + ['tree_id' => $tree, 'code' => $code, 'name' => "Имя $code", 'html' => $html]);
$edit = fn (int $tree, string $code, array $fields) => call('cms_section_save', $fields + ['tree_id' => $tree, 'code' => $code, 'revision' => call('cms_section_get', ['tree_id' => $tree, 'code' => $code])['revision']]);
$items = fn (string $text, int $page = 1) => (new StorefrontSuggest)->page($text, 'pages', $page)['items'];
$found = fn (string $text) => array_column($items($text), 'id');
$group = fn (string $text) => array_column((new StorefrontSuggest)->search($text), null, 'id')['pages']['items'] ?? [];
$admin = fn (string $text) => array_map('intval', CmsTree::find()->select('id')->andWhere(['cms_site_id' => Fixture::$site->id])->andWhere(Yii::$app->skeeks->treeTextCondition(CmsTree::tableName(), $text))->orderBy('id')->column());

test('search.visible', function () use ($make, $save, $edit, $found, $group) {
    $id = $make('Ремонт');
    same([], $found('Старыйтекст'), 'прежний текст не ищется');
    $save($id, 'hero', '<section><h1>Квартиры под ключ</h1><p>Считаем смету</p><!-- тайна --><style>.zebra{}</style></section>');
    $save($id, 'price', '<section><p>Штукатурка стен</p></section>');
    same([[$id], [$id]], [$found('штукатурка'), array_column($group('ШТУКАТУР'), 'id')]);
    same([$id], $found('квартиры штукатурка'), 'слова из разных секций');
    same([$id], $found('ремонт штукатурка'), 'слово из названия и слово из секции');
    same([[], [], [], []], [$found('квартиры бассейн'), $found('тайна'), $found('zebra'), $found('Старыйтекст')], 'не видно на странице — не находится');
    same([[], []], [$found('%'), $found("штук_турка' OR 1=1")], 'знаки запроса — просто знаки');
    // скрыли, показали, правка
    $edit($id, 'price', ['is_shown' => false]);
    same([[], [$id]], [$found('штукатурка'), $found('смету')]);
    $edit($id, 'price', ['is_shown' => true, 'html' => '<p>Шпатлёвка стен</p>']);
    same([[], [$id]], [$found('штукатурка'), $found('шпатлёвка')]);
    // раздел выключен, другой вид, ссылка на другой раздел
    foreach ([['active' => 'N'], ['view_file' => null], ['redirect' => '/x'], ['redirect_tree_id' => Fixture::$trees[Fixture::$site->id.'/blog']->id]] as $change) {
        $was = array_map(fn ($name) => stored('cms_tree', $id, $name), array_combine(array_keys($change), array_keys($change)));
        Yii::$app->db->createCommand()->update('{{%cms_tree}}', $change, ['id' => $id])->execute();
        same([], $found('смету'), json_encode($change));
        Yii::$app->db->createCommand()->update('{{%cms_tree}}', $was, ['id' => $id])->execute();
    }
    same([$id], $found('смету'));
});

test('search.draft', function () use ($make, $save, $edit, $found) {
    $id = $make('Набор');
    $save($id, 'one', '<p>Опубликовано</p>');
    $set = newSet('Поиск');
    $edit($id, 'one', ['html' => '<p>Черновиксекции</p>', 'change_set_id' => $set]);
    $save($id, 'two', '<p>Новаячерновая</p>', ['change_set_id' => $set]);
    same([[], [], [$id]], [$found('Черновиксекции'), $found('Новаячерновая'), $found('Опубликовано')]);
    publishSet($set);
    same([[$id], [$id], []], [$found('Черновиксекции'), $found('Новаячерновая'), $found('Опубликовано')]);
    call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true, 'confirm' => true]);
    same([[], [], [$id]], [$found('Черновиксекции'), $found('Новаячерновая'), $found('Опубликовано')], 'вернули — и поиск прежний');
});

test('search.period', function () use ($make, $save, $found) {
    // один и тот же ответ страницы и поиска в одну и ту же минуту, без сохранений
    $id = $make('Сроки');
    $at = fn (int $shift) => skeeks\siteblocks\SiteTime::format(time() + $shift, 'Y-m-d H:i');
    $save($id, 'gone', '<p>Прошлогодняя</p>', ['from' => '2020-01-01', 'until' => '2021-01-01']);
    $save($id, 'later', '<p>Будущегодняя</p>', ['from' => '2090-01-01']);
    $save($id, 'open', '<p>Идущаясейчас</p>', ['from' => $at(-120), 'until' => $at(600)]);
    $save($id, 'edge', '<p>Закрылась</p>', ['from' => '2020-01-01', 'until' => $at(0)]);
    $save($id, 'start', '<p>Началась</p>', ['from' => $at(0)]);
    $page = strip_tags(Fixture::page()->sectionsPage(CmsTree::findOne($id)));
    foreach (['Прошлогодняя' => false, 'Будущегодняя' => false, 'Идущаясейчас' => true, 'Закрылась' => false, 'Началась' => true] as $word => $isShown) {
        same([$isShown, $isShown ? [$id] : []], [str_contains($page, $word), $found($word)], $word);
    }
    // часовой пояс сайта, а не базы
    $zone = Yii::$app->formatter->timeZone;
    Yii::$app->formatter->timeZone = 'Pacific/Kiritimati';
    try {
        $save($id, 'far', '<p>Насевере</p>', ['from' => $at(0)]);
        same([$id], $found('Насевере'));
        Yii::$app->formatter->timeZone = 'Pacific/Midway';
        same([], $found('Насевере'));
    } finally {
        Yii::$app->formatter->timeZone = $zone;
    }
});

test('search.site', function () use ($make, $save, $found) {
    $id = $make('Свой');
    $save($id, 'a1', '<p>Общееслово</p>');
    $foreign = (int) Fixture::tree(Fixture::$other, Fixture::$trees[Fixture::$other->id.'/uslugi'], 'foreign', 'Чужой', ['view_file' => PageState::VIEW])->id;
    $db = Yii::$app->db;
    $db->createCommand('INSERT INTO {{%cms_site_section}} (cms_site_id, cms_tree_id, code, created_at) SELECT :s, :t, code, created_at FROM {{%cms_site_section}} WHERE cms_tree_id=:i', [':s' => Fixture::$other->id, ':t' => $foreign, ':i' => $id])->execute();
    $section = (int) $db->lastInsertID;
    $row = $db->createCommand('SELECT v.* FROM {{%cms_site_section_version}} v JOIN {{%cms_site_section}} s ON s.current_version_id=v.id WHERE s.cms_tree_id=:i', [':i' => $id])->queryOne();
    unset($row['id']);
    $db->createCommand()->insert('{{%cms_site_section_version}}', ['cms_site_section_id' => $section] + $row)->execute();
    $db->createCommand()->update('{{%cms_site_section}}', ['current_version_id' => $db->lastInsertID], ['id' => $section])->execute();
    same([$id], $found('Общееслово'));
    Fixture::enter(Fixture::$other);
    try {
        same([$foreign], $found('Общееслово'));
    } finally {
        Fixture::enter(Fixture::$site);
    }
});

test('search.answer', function () use ($make, $save, $items, $group) {
    $id = $make('Ответ <b>');
    $long = str_repeat('начало ', 60).'Найденноеслово &lt;script&gt; '.str_repeat('конец ', 60);
    $save($id, 'a1', "<p>$long</p>");
    $item = $items('найденноеслово')[0];
    ok(str_contains($item['subtitle'], 'Найденноеслово <script>') && str_starts_with($item['subtitle'], '…начало') && str_ends_with($item['subtitle'], 'конец…') && mb_strlen($item['subtitle']) < 170, $item['subtitle']);
    same(CmsTree::findOne($id)->url, $item['url']);
    $_GET['q'] = 'найденноеслово';
    Yii::$app->request->setQueryParams(['q' => 'найденноеслово']);
    $html = Yii::$app->view->render('@skeeks/cms/search/views/result/groups', ['only' => ['pages'], 'title' => false]);
    ok(str_contains($html, 'Ответ &lt;b&gt;') && str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>') && !str_contains($html, '<h1'), $html);
    $empty = Yii::$app->view->render('@skeeks/cms/search/views/result/empty', ['query' => 'найденноеслово']);
    ok(str_contains($empty, 'data-group="pages"') && !str_contains($empty, 'ничего не найдено'), 'магазин без товаров: страница всё же найдена');
    Yii::$app->request->setQueryParams(null);
    // найдена по названию — уже в «Разделах», второй раз не показывается
    $same = $make('Двойноеимя');
    $save($same, 'a1', '<p>Двойноеимя</p>');
    $all = array_column((new StorefrontSuggest)->search('двойноеимя'), null, 'id');
    same([[$same], false], [array_column($all['sections']['items'], 'id'), isset($all['pages'])]);
    same([$same], array_column($items('двойноеимя'), 'id'), 'но сама группа её знает: на сайте без «Разделов» в результатах');
});

test('search.pages', function () use ($make, $save, $items) {
    for ($i = 0; $i < 10; $i++) {
        $save($make("Много $i"), 'a1', '<p>Повторяемое</p>');
    }
    $first = (new StorefrontSuggest)->page('повторяемое', 'pages');
    same([8, 2, 2, null], [count($first['items']), $first['nextPage'], count($items('повторяемое', 2)), (new StorefrontSuggest)->page('повторяемое', 'pages', 2)['nextPage']]);
    same(10, count(array_unique(array_column([...$first['items'], ...$items('повторяемое', 2)], 'id'))));
});

test('search.off', function () use ($make, $save, $found, $group) {
    $id = $make('Выключен');
    $save($id, 'a1', '<p>Отключаемое</p>');
    $was = Yii::$app->params;
    Yii::$app->params['cmsSearch']['pageTexts']['site-blocks'] = null;
    try {
        same([[], [], false], [$found('отключаемое'), $group('отключаемое'), StorefrontSuggest::hasPageTexts()]);
    } finally {
        Yii::$app->params = $was;
    }
    same([$id], $found('отключаемое'));
});

test('search.admin', function () use ($make, $save, $edit, $admin) {
    $page = $make('Секции');
    $fresh = $make('Без секций', ['description_full' => '<p>Старыйтекст второй</p>']);
    $plain = $make('Текст', ['view_file' => null, 'description_full' => '<p>Старыйтекст третий</p>']);
    $save($page, 'a1', '<p>Админскоеслово</p>', ['is_shown' => false, 'name' => 'Имядлясотрудника']);
    same([$page], $admin('админскоеслово'), 'сотрудник находит и скрытое');
    same([$page], $admin('Имядлясотрудника'));
    $all = $admin('Старыйтекст');
    same([false, true, true], [in_array($page, $all, true), in_array($fresh, $all, true), in_array($plain, $all, true)], 'прежний текст — только пока его видно');
});
