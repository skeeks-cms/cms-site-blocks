<?php
// Страница из секций: сохранение, вывод, порядок, история, сразу на сайте. Набор изменений — sections-sets.php.
require_once __DIR__.'/key.php';
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\{CmsSiteSection, CmsSiteSectionVersion};
use skeeks\siteblocks\section\PageState;

$anna = person('Анна');
$n = 0;
$type = (int) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar();
/** Новая страница сайта. */
$make = function (string $view = '', string $text = '<main>Прежний текст</main>', array $more = []) use (&$n, $type): int {
    $n++;

    return (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "page$n", "Страница $n", $more + ['view_file' => $view ?: null, 'description_full' => $text, 'tree_type_id' => $type])->id;
};
/** HTML страницы раздела так, как его выводит вид пакета. */
$page = fn (int $id, array $config = []) => Fixture::page($config)->sectionsPage(CmsTree::findOne($id));
$save = fn (int $tree, string $code, string $html, array $more = [], ?TestKey $key = null) => call('cms_section_save', $more + ['tree_id' => $tree, 'code' => $code, 'name' => "Секция $code", 'html' => $html], $key);
$get = fn (int $tree, string $code) => call('cms_section_get', ['tree_id' => $tree, 'code' => $code]);
$edit = fn (int $tree, string $code, array $fields, ?TestKey $key = null) => call('cms_section_save', $fields + ['tree_id' => $tree, 'code' => $code, 'revision' => call('cms_section_get', ['tree_id' => $tree, 'code' => $code])['revision']], $key);
$codes = fn (int $tree) => array_column(call('cms_section_list', ['tree_id' => $tree])['items'], 'code');
$on = fn (int $tree) => call('cms_tree_update', ['id' => $tree, 'view_file' => PageState::VIEW]);

test('sections.page', function () use ($make, $page, $save, $on, $get) {
    $id = $make();
    $one = $save($id, 'hero', '<h1>Привет</h1><p>Текст</p>');
    same(['published', true, 'hero', 'hero', 'shown', 1], [$one['state'], $one['changed'], $one['code'], $one['anchor'], $one['status'], $one['version']]);
    ok(str_contains($one['message'], 'cms_tree_update'), $one['message']);
    $save($id, 'about', '<div class="a">О нас</div>');
    same('<section data-part="hero" id="hero"><h1>Привет</h1><p>Текст</p></section><div data-part="about" id="about" class="a">О нас</div>', $page($id));
    same('Прежний текст', strip_tags((string) stored('cms_tree', $id, 'description_full')), 'текст раздела не тронут');
    $on($id);
    same(['site-sections', 'sections', ['hero', 'about']], [stored('cms_tree', $id, 'view_file'), ($about = call('cms_tree_get', ['id' => $id]))['page_mode'], array_column($about['sections'], 'code')]);
    ok(str_contains($about['page_note'], 'не видит') && str_contains($about['description_full'], 'Прежний'), 'раздел говорит о секциях');
    same('text', call('cms_tree_get', ['id' => $make()])['page_mode']);
    same(['<h1>Привет</h1><p>Текст</p>', $one['revision']], [$get($id, 'hero')['html']['text'], $get($id, 'hero')['revision']]);
});

test('sections.edit', function () use ($make, $page, $save, $on, $get, $edit, $codes) {
    $id = $make();
    $first = $save($id, 'aa', '<p>1</p>');
    $save($id, 'bb', '<p>2</p>');
    $on($id);
    // поля, которых нет в вызове, не меняются; чужая правка — отказ
    $second = $edit($id, 'aa', ['name' => 'Другое', 'css' => '.x{color:red}']);
    same([2, 'Другое', true, '<p>1</p>'], [$second['version'], $second['name'], $second['has_css'], $get($id, 'aa')['html']['text']]);
    denied('изменилась после того', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $first['revision'], 'html' => 'x']));
    denied('уже есть', fn () => $save($id, 'aa', '<p>иное</p>'));
    same(false, call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $second['revision'], 'css' => '.x{color:red}'])['changed'], 'то же самое');
    same(false, $save($id, 'bb', '<p>2</p>')['changed'], 'повтор вызова второй секции не создаёт');
    same(['aa', 'bb'], $codes($id));
    // скрыть, показать
    $hidden = $edit($id, 'aa', ['is_shown' => false]);
    same(['hidden', '<section data-part="bb" id="bb"><p>2</p></section>'], [$hidden['status'], $page($id)]);
    $last = $edit($id, 'bb', ['is_shown' => false]);
    ok(str_contains(implode($last['warnings']), 'пустое место'), json_encode($last['warnings'], JSON_UNESCAPED_UNICODE));
    same('', $page($id), 'всё скрыто: прежний текст не всплывает');
    // копия: рядом, со своим кодом
    $edit($id, 'aa', ['is_shown' => true]);
    $edit($id, 'aa', ['html' => '<section id="aa" data-part="aa" class="k">A</section>']);
    $copy = call('cms_section_save', ['tree_id' => $id, 'copy_from' => 'aa']);
    same(['aa-2', 'Другое (копия)', ['aa', 'aa-2', 'bb']], [$copy['code'], $copy['name'], $codes($id)]);
    same('<section data-part="aa-2" id="aa-2" class="k">A</section>', preg_replace('~ +~', ' ', $get($id, 'aa-2')['html']['text']), 'код и якорь копии свои');
    same(2, substr_count($page($id), '<section'));
    denied('copy_from', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'zz', 'copy_from' => 'aa', 'revision' => 'x']));
    denied('Секции «нет»', fn () => call('cms_section_save', ['tree_id' => $id, 'copy_from' => 'нет']));
    foreach (['1a', 'a', 'A-b', 'a_b', str_repeat('a', 31), "ab\n", 'aa bb'] as $bad) {
        denied('Код секции', fn () => $save($id, $bad, '<p>1</p>'));
    }
    foreach ([['question' => 'Коротко'], ['question' => str_repeat('я', 201)], ['question' => "Две строки\nвопроса"]] as $more) {
        denied('от 8 до 200', fn () => $save($id, 'qq', '<p>1</p>', $more));
    }
    denied('Нет таких параметров', fn () => $save($id, 'qq', '<p>1</p>', ['cod' => 1]));
    denied('Нужно название', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'qq', 'html' => 'x']));
    same(null, CmsSiteSection::findOne(['cms_tree_id' => $id, 'code' => 'qq']), 'отказ не оставил секции');
});
test('sections.wrap', function () use ($make, $page, $save, $edit, $get) {
    // [HTML, что на странице]: один внешний элемент сам становится секцией, остальным нужна обёртка
    $cases = [
        ['<section class="a">x</section>', '<section data-part="ss" id="ss" class="a">x</section>'],
        ['<header>x</header>', '<header data-part="ss" id="ss">x</header>'],
        ["\n<!-- a --><div>x</div><style>.a{}</style>\n", "\n<!-- a --><div data-part=\"ss\" id=\"ss\">x</div><style>.a{}</style>\n"],
        ['<section data-part="ss" id="ss">x</section>', '<section data-part="ss" id="ss">x</section>'],
        ['<section data-part=ss id=my>x</section>', '<section data-part=ss id=my>x</section>'],
        ['<ul data-part="ss"><li>x</li></ul>', '<ul id="ss" data-part="ss"><li>x</li></ul>'],
        ['<p>x</p>', '<section data-part="ss" id="ss"><p>x</p></section>'],
        ['<a href="/">x</a>', '<section data-part="ss" id="ss"><a href="/">x</a></section>'],
        ['<ul><li>x</li></ul>', '<section data-part="ss" id="ss"><ul><li>x</li></ul></section>'],
        ['<div>1</div><div>2</div>', '<section data-part="ss" id="ss"><div>1</div><div>2</div></section>'],
        ['текст', '<section data-part="ss" id="ss">текст</section>'],
        ['<div>1</div>текст', '<section data-part="ss" id="ss"><div>1</div>текст</section>'],
        ['<table><tr><td>1</td></tr></table>', '<section data-part="ss" id="ss"><table><tr><td>1</td></tr></table></section>'],
        ['<form action="/"><input name="q"></form>', '<section data-part="ss" id="ss"><form action="/"><input name="q"></form></section>'],
        ['<template><b>x</b></template>', '<section data-part="ss" id="ss"><template><b>x</b></template></section>'],
        [block('type="contacts" until="2020-01-01"'), ''], [' <!-- только заметка --> ', ''], ['', ''],
        ['<section hidden data-scene="s" aria-label="q">x</section>', '<section data-part="ss" id="ss" hidden data-scene="s" aria-label="q">x</section>'],
    ];
    foreach ($cases as [$html, $shown]) {
        $id = $make();
        $save($id, 'ss', $html);
        same($shown, $page($id), $html);
        same($html, $get($id, 'ss')['html']['text'], 'сохранённое — как написано');
    }
    // вопрос посетителя: на том же элементе, экранирован
    $id = $make();
    $save($id, 'ss', '<div>x</div>', ['question' => 'Сколько "стоит" <b>?']);
    same('<div data-part="ss" data-common="Сколько &quot;стоит&quot; &lt;b&gt;?" id="ss">x</div>', $page($id));
    $edit($id, 'ss', ['html' => '<div data-common="Другой вопрос здесь">x</div>']);
    same(['Другой вопрос здесь', '<div data-part="ss" id="ss" data-common="Другой вопрос здесь">x</div>'], [$get($id, 'ss')['question'], $page($id)], 'вопрос взят из HTML');
    $edit($id, 'ss', ['question' => 'Меняем только поле']);
    ok(str_contains($page($id), 'data-common="Меняем только поле"') && !str_contains($page($id), 'Другой'), $page($id));
    denied('стоит другой data-common', fn () => $edit($id, 'ss', ['question' => 'Вопрос из поля', 'html' => '<div data-common="Вопрос из HTML">x</div>']));
    denied('её код — «ss»', fn () => $edit($id, 'ss', ['html' => '<div data-part="other">x</div>']));
    denied('от 8 до 200', fn () => $edit($id, 'ss', ['html' => '<div data-common="мало">x</div>']));
    // код без code берётся из HTML
    same('from-html', call('cms_section_save', ['tree_id' => $id, 'name' => 'Из HTML', 'html' => '<section data-part="from-html">x</section>'])['code']);
    ok(preg_match('~^part-\d+$~', call('cms_section_save', ['tree_id' => $id, 'name' => 'Без кода', 'html' => '<p>x</p>'])['code']), 'код выдан');
});
test('sections.codes', function () use ($make, $page, $save, $edit, $get) {
    // коды и data-part внутри секций — одно множество на страницу; якоря
    $id = $make();
    $inner = $save($id, 'aa', '<div><p data-part="inner">1</p><h1>1</h1><b id="dd">1</b></div>');
    ok(str_contains(implode($inner['warnings']), 'свои data-part (inner)'), implode($inner['warnings']));
    denied('Код «inner»', fn () => $save($id, 'inner', '<p>1</p>'));
    denied('Код «aa»', fn () => $save($id, 'bb', '<div><p data-part="aa">1</p></div>'));
    denied('Код «xx»', fn () => $save($id, 'bb', '<div><p data-part="xx">1</p><p data-part="xx">1</p></div>'));
    $save($id, 'bb', '<h1>2</h1><i id="dd">2</i>');
    $warned = implode("\n", call('cms_section_list', ['tree_id' => $id])['warnings']);
    ok(str_contains($warned, 'больше одного <h1>') && str_contains($warned, 'id="dd" повторяется'), $warned);
    $anchor = $save($id, 'dd', '<p>3</p>');
    same('', $anchor['anchor'], 'такой id уже стоит у другого элемента');
    ok(!str_contains($page($id), 'data-part="dd" id="dd"') && str_contains(implode($anchor['warnings']), '#dd'), $page($id));
    same('own', $save($id, 'ee', '<section id="own">x</section>')['anchor']);
    // скрытая секция место кода держит: показать её можно в любую минуту
    $edit($id, 'aa', ['is_shown' => false]);
    denied('Код «inner»', fn () => $save($id, 'inner', '<p>1</p>'));
});
test('sections.finished', function () use ($make, $save, $edit) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>');
    foreach (["<div>\n<p>1\n</div>" => 'строка 3: Лишний </div>', '<div>' => 'строка 1: Не закрыт <div>', '</div>' => 'Лишний </div>', "a\n<ul><li>1<li>2</ul>" => 'строка 2: <li> внутри <li>', '<p title="a>1</p>' => 'не дописан', '<!-- a' => 'Комментарий не закрыт', '<style>.a{}' => 'Не закрыт <style>', 'a<' => '&lt;'] as $html => $says) {
        denied($says, fn () => $save($id, 'bb', $html));
        denied($says, fn () => $edit($id, 'aa', ['html' => $html]));
    }
    denied('@import', fn () => $save($id, 'bb', 'x', ['css' => '@import "a"']));
    denied('можно не больше 512 КБ', fn () => $save($id, 'bb', str_repeat('я', 262145)));
    foreach (['<style>.a{}</style><p>1</p>' => 'поле css', '<div><h2>Новости</h2>'.block('type="contacts" view="nope"').'</div>' => 'заголовок рядом'] as $html => $says) {
        $warned = implode("\n", $save($id, 'w'.substr(md5($html), 0, 6), $html)['warnings']);
        ok(str_contains($warned, $says), "$html: $warned");
    }
});
test('sections.period', function () use ($make, $page, $save, $edit, $codes) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['from' => '2026-10-01', 'until' => '2026-11-01 12:30']);
    $save($id, 'bb', '<p>2</p>');
    $zone = new DateTimeZone(Yii::$app->formatter->timeZone);
    foreach (['2026-09-30 23:59:59' => false, '2026-10-01 00:00:00' => true, '2026-11-01 12:29:59' => true, '2026-11-01 12:30:00' => false] as $moment => $seen) {
        $at = (new DateTimeImmutable($moment, $zone))->getTimestamp();
        same($seen, str_contains($page($id, ['at' => $at]), 'data-part="aa"'), $moment);
        // тот же срок в запросе к базе — в ту же секунду тот же ответ
        $now = skeeks\siteblocks\Period::now($at);
        same($seen, (bool) CmsSiteSectionVersion::find()->andWhere(['cms_site_section_id' => CmsSiteSection::findOne(['cms_tree_id' => $id, 'code' => 'aa'])->id])->andWhere(['or', ['show_from' => null], ['<=', 'show_from', $now]])->andWhere(['or', ['show_until' => null], ['>', 'show_until', $now]])->exists(), "$moment в базе");
    }
    same(['expired', 'shown'], array_column(call('cms_section_list', ['tree_id' => $id])['items'], 'status'));
    same('waiting', $edit($id, 'aa', ['from' => '2090-01-01', 'until' => ''])['status']);
    foreach ([['from' => '2026-02-30'], ['until' => 'завтра'], ['from' => '2026-10-02', 'until' => '2026-10-02']] as $more) {
        denied($more === ['from' => '2026-10-02', 'until' => '2026-10-02'] ? 'не раньше' : 'дата вида', fn () => $save($id, 'cc', 'x', $more));
    }
    denied('is_shown', fn () => $save($id, 'cc', 'x', ['is_shown' => 'false']));
});
test('sections.blocks', function () use ($make, $page, $save) {
    // блоки в секции живые; сломанный шаблон не ломает соседей
    view('ok', 'content', ['item' => '{{ item.name }}', 'wrapper' => '<ul>{{ items }}</ul>']);
    view('bad', 'content', ['item' => '{{ item.name }}', 'wrapper' => '<div>{{ items }}']);
    $id = $make();
    $save($id, 'aa', '<div>'.block(news('view="ok" ids="'.Fixture::$ids['first'].'"')).'</div>');
    $save($id, 'bb', '<div>'.block(news('view="bad" ids="'.Fixture::$ids['first'].'"'), '<i>запас</i>').'</div>');
    $save($id, 'cc', '<p>после</p>');
    $html = preg_replace('~ data-sx-\w+(="[^"]*")?~', '', $page($id));
    ok(str_contains($html, '<ul>') && str_contains($html, 'Первая'), $html);
    ok(str_contains($html, '<div data-part="bb" id="bb"><i>запас</i></div><section data-part="cc"'), "вместо сломанного — запасной текст: $html");
    // блок из записи и отзыва не выполняется, служебные признаки автора убраны
    $save($id, 'dd', '<p data-sx-item="content_element:1">x</p>');
    ok(!str_contains($page($id), 'content_element:1"'), 'признаки ставит только платформа');
    // испорчено мимо проверки: секции нет, соседи на месте
    Yii::$app->db->createCommand()->update('{{%cms_site_section_version}}', ['html' => '<div><b>'], ['id' => CmsSiteSection::findOne(['cms_tree_id' => $id, 'code' => 'aa'])->current_version_id])->execute();
    $html = $page($id);
    ok(!str_contains($html, 'data-part="aa"') && str_contains($html, '<p>после</p>'), $html);
});
test('sections.order', function () use ($make, $page, $save, $codes, $edit) {
    $id = $make();
    foreach (['aa', 'bb', 'cc'] as $code) {
        $save($id, $code, "<p>$code</p>");
    }
    $order = fn (array $list, ?string $revision = null) => call('cms_section_order', ['tree_id' => $id, 'codes' => $list, 'order_revision' => $revision ?? call('cms_section_list', ['tree_id' => $id])['order_revision']]);
    $was = call('cms_section_list', ['tree_id' => $id])['order_revision'];
    $done = $order(['cc', 'aa', 'bb']);
    same([true, ['cc', 'aa', 'bb'], ['cc', 'aa', 'bb']], [$done['changed'], $done['codes'], $codes($id)]);
    same('ccaabb', strip_tags($page($id)));
    same(false, $order(['cc', 'aa', 'bb'], $was)['changed'], 'повтор вызова');
    denied('изменился после того', fn () => $order(['bb', 'aa', 'cc'], $was));
    denied('нет секций: bb', fn () => $order(['cc', 'aa']));
    denied('повторяется', fn () => $order(['cc', 'aa', 'aa', 'bb']));
    denied('Секции «zz»', fn () => $order(['cc', 'aa', 'bb', 'zz']));
    $now = $done['order_revision'];
    $save($id, 'dd', '<p>dd</p>');
    denied('нет секций: dd', fn () => $order(['aa', 'bb', 'cc'], $now));
    denied('состав секций изменился', fn () => $order(['dd', 'aa', 'bb', 'cc'], $now));
    // правка и скрытие порядка не меняют
    $edit($id, 'aa', ['is_shown' => false, 'name' => 'Переименована']);
    same(['cc', 'aa', 'bb', 'dd'], $codes($id));
    $history = call('cms_revision_list', ['object' => 'cms_site_section_order', 'tree_id' => $id])['items'];
    same([['cc', 'aa', 'bb'], ['aa', 'bb', 'cc']], array_column($history, 'codes'));
    $back = call('cms_revision_restore', ['object' => 'cms_site_section_order', 'tree_id' => $id, 'number' => $history[1]['number'], 'revision' => call('cms_section_list', ['tree_id' => $id])['order_revision']]);
    same(['aa', 'bb', 'cc', 'dd'], $back['codes'], 'о новой секции прежний порядок не знал: она в конце');
});
test('sections.history', function () use ($make, $page, $save, $edit, $get) {
    $id = $make();
    $save($id, 'aa', '<p>раз</p>');
    $edit($id, 'aa', ['html' => '<p>два</p>'], keyOf([], 'Другая программа'));
    $list = call('cms_revision_list', ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa']);
    same([[2, 1], [true, false], ['Другая программа', 'Помощник']], [array_column($list['items'], 'number'), array_column($list['items'], 'is_published'), array_column($list['items'], 'client')]);
    same('<p>раз</p>', call('cms_revision_list', ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'number' => 1])['html']['text']);
    $restore = fn (array $more = []) => call('cms_revision_restore', $more + ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'number' => 1]);
    $warned = $restore();
    same([false, true, 1], [$warned['changed'], $warned['requires_confirmation'], count($warned['later_changes'])]);
    same(false, $restore(['confirm' => true])['changed'], 'одного confirm мало');
    $edit($id, 'aa', ['html' => '<p>три</p>'], keyOf([], 'Другая программа'));
    same(false, $restore(['confirm' => true, 'revision' => $warned['revision']])['changed'], 'соглашались с другим состоянием');
    same(true, $restore(['confirm' => true, 'revision' => $get($id, 'aa')['revision']])['changed']);
    same('раз', strip_tags($page($id)));
    denied('нет редакции 9', fn () => $restore(['number' => 9]));
    // правка куска
    $revision = $get($id, 'aa')['revision'];
    $patch = fn (array $more) => call('cms_html_patch', $more + ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'field' => 'html', 'revision' => $revision]);
    denied('Нужен параметр revision', fn () => $patch(['edits' => [['old' => 'раз', 'new' => 'x']], 'revision' => null]));
    same('<p>РАЗ</p>', [$patch(['edits' => [['old' => 'раз', 'new' => 'РАЗ']]]), $get($id, 'aa')['html']['text']][1]);
    denied('изменилась после того', fn () => $patch(['edits' => [['old' => 'РАЗ', 'new' => 'x']]]));
    denied('Лишний', fn () => $patch(['edits' => [['old' => '<p>', 'new' => '']], 'revision' => $get($id, 'aa')['revision']]));
    denied('field', fn () => $patch(['field' => 'name', 'edits' => [['old' => 'a', 'new' => 'b']]]));
});
test('sections.text', function () use ($make, $save, $on, $page) {
    // прежний текст страницы из секций: писать нельзя, вернуть и поправить в админке можно
    $id = $make('html-content');
    call('cms_tree_update', ['id' => $id, 'description_full' => '<main>Второй</main>']);
    denied('нет опубликованных секций', fn () => $on($id));
    $save($id, 'aa', '<p>1</p>');
    $on($id);
    foreach ([fn () => call('cms_tree_update', ['id' => $id, 'description_full' => 'x']), fn () => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $id, 'field' => 'description_full', 'edits' => [['old' => 'Второй', 'new' => 'x']]])] as $write) {
        denied('cms_section_save', $write);
    }
    call('cms_tree_update', ['id' => $id, 'description_short' => 'Кратко', 'description_full' => '<main>Второй</main>']);
    same(['Кратко', '<main>Второй</main>'], [stored('cms_tree', $id, 'description_short'), stored('cms_tree', $id, 'description_full')]);
    $first = array_values(array_filter(call('cms_revision_list', ['object' => 'cms_tree', 'id' => $id, 'field' => 'description_full'])['items'], fn ($item) => $item['kind'] === 'initial'))[0]['number'];
    $back = call('cms_revision_restore', ['number' => $first]);
    ok($back['changed'] && str_contains($back['warning'], 'не видит'), json_encode($back, JSON_UNESCAPED_UNICODE));
    byHand('cms_tree', $id, 'description_full', '<main>Админка</main>');
    same('<main>Админка</main>', stored('cms_tree', $id, 'description_full'));
    // вид с текстом вместе: судим по тому, что получится
    call('cms_tree_update', ['id' => $id, 'view_file' => 'html-content', 'description_full' => '<main>Снова текст</main>']);
    same(['html-content', '<main>Снова текст</main>'], [stored('cms_tree', $id, 'view_file'), stored('cms_tree', $id, 'description_full')]);
    denied('cms_section_save', fn () => call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW, 'description_full' => 'x']));
    // вид — поле истории, но не текст: кусками не правится, возврат проверяется
    denied('Править по кускам', fn () => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $id, 'field' => 'view_file', 'edits' => [['old' => 'html', 'new' => 'x']]]));
    $views = call('cms_revision_list', ['object' => 'cms_tree', 'id' => $id, 'field' => 'view_file'])['items'];
    same(['change', 'change', 'initial'], array_column($views, 'kind'));
    same(true, call('cms_revision_restore', ['number' => $views[1]['number']])['changed']);
    same(PageState::VIEW, stored('cms_tree', $id, 'view_file'));
    $empty = $make('html-content');
    Yii::$app->db->createCommand()->insert('{{%cms_site_revision}}', ['created_at' => 1, 'cms_site_id' => Fixture::$site->id, 'object_type' => 'cms_tree', 'object_id' => $empty, 'field' => 'view_file', 'kind' => 'change', 'source' => 'api', 'client' => 'Помощник', 'created_by' => Yii::$app->user->id, 'size' => 13, 'hash' => substr(hash('sha256', PageState::VIEW), 0, 16), 'content' => gzcompress(PageState::VIEW)])->execute();
    $number = (int) Yii::$app->db->lastInsertID;
    denied('нет опубликованных секций', fn () => call('cms_revision_restore', ['number' => $number, 'confirm' => true, 'revision' => call('cms_tree_get', ['id' => $empty])['revisions']['view_file']['revision']]));
    // ни одной секции, а вид поставлен рукой: виден прежний текст
    Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['view_file' => PageState::VIEW], ['id' => $empty])->execute();
    same('<main>Прежний текст</main>', $page($empty));
});
test('sections.lock', function () use ($make, $save, $on, $edit) {
    // страницу меняет кто-то ещё: он держит её замок, и ни секция, ни порядок, ни прежний текст мимо него не проходят
    $id = $make('html-content');
    $save($id, 'aa', '<p>1</p>');
    $save($id, 'bb', '<p>2</p>');
    $other = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
    $name = 'sx-rev-'.md5(Yii::$app->db->dsn.'|'.Yii::$app->db->tablePrefix.'|cms_tree|'.$id);
    $order = call('cms_section_list', ['tree_id' => $id])['order_revision'];
    same(1, (int) $other->createCommand('SELECT GET_LOCK(:n, 1)', [':n' => $name])->queryScalar());
    try {
        denied('сейчас меняют', fn () => $edit($id, 'aa', ['html' => '<p>3</p>']));
        denied('сейчас меняют', fn () => call('cms_section_order', ['tree_id' => $id, 'codes' => ['bb', 'aa'], 'order_revision' => $order]));
        denied('сейчас меняют', fn () => call('cms_tree_update', ['id' => $id, 'description_full' => 'x']));
        call('cms_tree_update', ['id' => $id, 'name' => 'Название замка не ждёт']);
    } finally {
        $other->close();
    }
    same('<main>Прежний текст</main>', stored('cms_tree', $id, 'description_full'));
    // раздел прочитан до того, как страница стала секциями
    $old = CmsTree::findOne($id);
    $on($id);
    $old->description_full = 'поздно';
    denied('cms_section_save', fn () => (new skeeks\siteblocks\mcp\PageTexts)->assertWrite($old, ['description_full']));
    denied('cms_section_save', fn () => Yii::$app->siteRevisions->replace($old, 'description_full', [['old' => 'Прежний', 'new' => 'x']]));
});
test('sections.foreign', function () use ($make, $save, $get) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>');
    $other = $make();
    $section = CmsSiteSection::findOne(['cms_tree_id' => $id, 'code' => 'aa']);
    denied('Секции «aa»', fn () => $get($other, 'aa'));
    denied('стоит не в разделе', fn () => call('cms_section_get', ['tree_id' => $other, 'id' => (int) $section->id]));
    same('aa', call('cms_section_get', ['id' => (int) $section->id])['code']);
    $foreign = (int) Fixture::$trees[Fixture::$other->id.'/blog']->id;
    foreach (['cms_section_list' => [], 'cms_section_get' => ['code' => 'aa'], 'cms_section_save' => ['code' => 'aa', 'name' => 'x', 'html' => 'x'], 'cms_section_order' => ['codes' => [], 'order_revision' => 'x'], 'cms_section_split' => []] as $tool => $more) {
        denied('такого номера нет', fn () => call($tool, $more + ['tree_id' => $foreign]));
        denied('работают только с сайтом', fn () => call($tool, $more + ['tree_id' => $id, 'cms_site_id' => (int) Fixture::$other->id]));
    }
    Fixture::enter(Fixture::$other);
    try {
        denied('такого номера нет', fn () => call('cms_section_get', ['id' => (int) $section->id]));
        denied('секция #', fn () => Fixture::page()->sections()->find((int) $section->id));
        foreach (['cms_html_patch' => ['field' => 'html', 'edits' => [['old' => '1', 'new' => '2']], 'revision' => 'x'], 'cms_revision_list' => [], 'cms_revision_restore' => ['number' => 1]] as $tool => $more) {
            denied('такого номера нет', fn () => call($tool, $more + ['object' => 'cms_site_section', 'id' => (int) $section->id]));
        }
    } finally {
        Fixture::enter(Fixture::$site);
    }
    // права по одному
    $read = ['cms_section_list' => ['tree_id' => $id], 'cms_section_get' => ['tree_id' => $id, 'code' => 'aa'], 'cms_revision_list' => ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa']];
    $write = ['cms_section_order' => ['tree_id' => $id, 'codes' => ['aa'], 'order_revision' => 'x'], 'cms_section_save' => ['tree_id' => $id, 'code' => 'bb', 'name' => 'b', 'html' => 'b'], 'cms_section_split' => ['tree_id' => $other],
        'cms_html_patch' => ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'field' => 'html', 'edits' => [['old' => '1', 'new' => '2']], 'revision' => $get($id, 'aa')['revision']], 'cms_revision_restore' => ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'number' => 1]];
    foreach ($read as $tool => $arguments) {
        barred('cms.tree.read', fn () => call($tool, $arguments, keyOf(['cms.tree.read'])));
        call($tool, $arguments, new TestKey(['cms.tree.read']));
    }
    foreach ($write as $tool => $arguments) {
        barred('cms.tree.write', fn () => call($tool, $arguments, keyOf(['cms.tree.write'])));
        $tool === 'cms_section_split' ? barred('cms.tree.read', fn () => call($tool, $arguments, new TestKey(['cms.tree.write']))) : call($tool, $arguments, new TestKey(['cms.tree.write']));
    }
});
test('sections.blind', function () use ($make, $save) {
    // писать можно, читать нельзя: ни кодов, ни названий чужих секций нет ни в отказе, ни в ответе
    $id = $make();
    $save($id, 'secret', '<div><b data-part="hidden-part" id="x">1</b><h1>1</h1></div>', ['question' => 'Секретный вопрос посетителя']);
    $save($id, 'other', '<p>1</p>');
    $key = keyOf(['cms.tree.read']);
    $leak = function (string $text) {
        ok(!preg_match('~secret|other|hidden-part|Секция [a-z]|Секретный~u', $text), $text);
    };
    $leak(str_replace('В codes', '', denied('нет секций: 2', fn () => call('cms_section_order', ['tree_id' => $id, 'codes' => [], 'order_revision' => 'x'], $key))));
    $leak(denied('не один раз', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'hidden-part', 'name' => 'x', 'html' => 'x'], $key)) === '' ? '' : str_replace('Код секции', '', denied('не один раз', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'hidden-part', 'name' => 'x', 'html' => 'x'], $key))));
    $own = call('cms_section_save', ['tree_id' => $id, 'code' => 'mine', 'name' => 'Моя', 'html' => '<h1 id="x">2</h1>'], $key);
    $leak(json_encode($own, JSON_UNESCAPED_UNICODE));
    call('cms_section_save', ['tree_id' => $id, 'code' => 'secret', 'revision' => call('cms_section_get', ['tree_id' => $id, 'code' => 'secret'])['revision'], 'html' => '<p>2</p>']);
    $section = CmsSiteSection::findOne(['cms_tree_id' => $id, 'code' => 'secret']);
    $back = call('cms_revision_restore', ['object' => 'cms_site_section', 'id' => (int) $section->id, 'number' => 1], $key);
    same(true, $back['changed']);
    ok(!str_contains(json_encode($back, JSON_UNESCAPED_UNICODE), 'Секретный') && !isset($back['name']), json_encode($back, JSON_UNESCAPED_UNICODE));
});
test('sections.script', function () use ($make, $save, $edit, $on, $get, $page) {
    $id = $make();
    $script = '<p>1</p><script>a()</script>';
    foreach (['html' => fn ($key) => $save($id, 'aa', $script, [], $key), 'js' => fn ($key) => $save($id, 'aa', 'x', ['js' => 'a()'], $key), 'скрытая' => fn ($key) => $save($id, 'aa', $script, ['is_shown' => false], $key), 'срок потом' => fn ($key) => $save($id, 'aa', $script, ['from' => '2090-01-01'], $key), 'срок прошёл' => fn ($key) => $save($id, 'aa', $script, ['until' => '2020-01-01'], $key)] as $name => $write) {
        barred('cms.view.script', fn () => $write(null));
        same(null, CmsSiteSection::findOne(['cms_tree_id' => $id]), "$name: не сохранено");
    }
    $save($id, 'aa', $script, ['js' => 'b()', 'is_shown' => false], scripter());
    $on($id);
    // правка рядом права не требует, показ, копия и новый срок — требуют
    $edit($id, 'aa', ['name' => 'Имя', 'html' => '<p>2</p><script>a()</script>']);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['is_shown' => true]));
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'copy_from' => 'aa']));
    $edit($id, 'aa', ['is_shown' => true], scripter());
    $edit($id, 'aa', ['html' => '<p>3</p><script>a()</script>']);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['html' => '<p>3</p><script>a();b()</script>']));
    barred('cms.view.script', fn () => $edit($id, 'aa', ['html' => '<p onclick="a()">3</p>']));
    barred('cms.view.script', fn () => $edit($id, 'aa', ['js' => 'c()']));
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'copy_from' => 'aa']));
    // убрать скрипт можно, вернуть его — нет
    $edit($id, 'aa', ['html' => '<p>4</p>', 'js' => '']);
    $restore = fn (?TestKey $key) => call('cms_revision_restore', ['object' => 'cms_site_section', 'tree_id' => $id, 'code' => 'aa', 'number' => 3, 'confirm' => true, 'revision' => $get($id, 'aa')['revision']], $key);
    barred('cms.view.script', fn () => $restore(null));
    same(true, $restore(scripter())['changed']);
    $edit($id, 'aa', ['is_shown' => false]);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['is_shown' => true]));
    // спрятать код в скрытой, а показать её потом — не обход; перенос видимого из секции в секцию на сайте — две правки, и вторая новая
    $save($id, 'bb', '<p>x</p>', ['is_shown' => false]);
    barred('cms.view.script', fn () => $edit($id, 'bb', ['html' => $script]));
});
test('sections.script.later', function () use ($make, $save, $edit, $on) {
    // показать потом — всё равно что показать: через год права уже никто не спросит
    $id = $make();
    $save($id, 'aa', '<script>a()</script>', ['is_shown' => false], scripter());
    $on($id);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['is_shown' => true, 'from' => '2090-01-01']));
    $edit($id, 'aa', ['is_shown' => true, 'until' => '2020-01-01']);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['until' => '']));
});
test('sections.script.shown', function () use ($make, $save, $edit, $on) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['js' => 'a()', 'is_shown' => false], scripter());
    $on($id);
    $edit($id, 'aa', ['name' => 'Другое имя']);
    barred('cms.view.script', fn () => $edit($id, 'aa', ['is_shown' => true]));
});
test('sections.assets', function () use ($make, $save, $page, $edit) {
    // свои CSS и JS: подключены один раз и только у выведенной секции
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['css' => '.sa{color:red}', 'js' => 'window.sa=1'], scripter());
    $save($id, 'bb', '<p>2</p>', ['css' => '.sb{color:red}', 'is_shown' => false]);
    $save($id, 'cc', block('type="contacts" until="2020-01-01"'), ['css' => '.sc{color:red}']);
    $blocks = Fixture::page(['isolated' => true]);
    $blocks->sectionsPage(CmsTree::findOne($id));
    same('.sa{color:red}', $blocks->takeCss());
    $script = (function () { return $this->script->pieces(); })->call($blocks);
    same(['section:aa'], array_column($script, 0));
});
test('sections.limits', function () use ($make, $save, $page) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>');
    $blocks = fn (array $config, callable $do) => (function () use ($config, $do) { Yii::$app->set('siteBlocks', $config + ['class' => skeeks\siteblocks\SiteBlocks::class]); return $do(Yii::$app->get('siteBlocks')->sections()); })();
    $add = fn (string $code, string $html) => fn ($store) => $store->publish($id, $code, ['name' => $code, 'html' => $html], null, null, '', skeeks\siteblocks\changes\Access::full());
    denied('можно не больше 1', fn () => $blocks(['maxSections' => 1], $add('bb', 'x')));
    denied('можно не больше 1 КБ', fn () => $blocks(['pageBytes' => 1024], $add('bb', str_repeat('x', 1100))));
    same(['aa'], PageState::of($id)->codes(), 'ничего не осталось');
    // время вышло: секции на месте, блоки — запасным текстом
    view('late', 'content', '{{ item.name }}');
    $save($id, 'cc', '<div>'.block(news('view="late" ids="'.Fixture::$ids['first'].'"'), 'запас').'</div>');
    $late = $page($id, ['sectionsSeconds' => -1.0]);
    ok(str_contains($late, 'запас') && !str_contains($late, 'Первая') && str_contains($late, '<p>1</p>') && str_contains($page($id), 'Первая'), 'после предела времени');
});
test('sections.off', function () use ($make, $save, $page) {
    // выключено настройкой, как на быстрых сайтах: нельзя ни сохранить, ни включить вид, а опубликованное показывается
    $id = $make();
    $save($id, 'aa', '<p>1</p>');
    ok(isset(Yii::$app->skeeks->offeredTreeViews()[PageState::VIEW]), 'вид предлагается');
    $was = Yii::$app->params['siteBlocks'];
    Yii::$app->params['siteBlocks']['sections'] = false;
    try {
        ok(!isset(Yii::$app->skeeks->offeredTreeViews()[PageState::VIEW]), 'вид не предлагается');
        denied('не включены', fn () => $save($id, 'bb', 'x'));
        denied('не включены', fn () => call('cms_tree_update', ['id' => $id, 'view_file' => PageState::VIEW]));
        denied('не включены', fn () => call('cms_section_split', ['tree_id' => $id]));
        ok(str_contains($page($id), '<p>1</p>'), 'показ прежний');
    } finally {
        Yii::$app->params['siteBlocks'] = $was;
    }
});
test('sections.source', function () use ($make, $save, $on) {
    // блок «раздел»: прежний текст страницы из секций не всплывает и в списке
    view('sec', 'section', '[{{ item.name }}|{{ item.text | raw }}]');
    $id = $make('html-content');
    $show = fn () => show(block("type=\"section\" view=\"sec\" ids=\"$id\""));
    ok(str_contains($show(), 'Прежний текст'), $show());
    $save($id, 'aa', '<p>1</p>');
    $on($id);
    ok(preg_match('~^\[Страница \d+\|\]$~', $show()) === 1, $show());
});
test('sections.queries', function () use ($make, $save, $page) {
    // число запросов не зависит от числа секций
    $id = $make();
    $counts = [];
    foreach ([1, 12] as $many) {
        for ($i = count($counts) ? 1 : 0; $i < $many; $i++) {
            $save($id, "s-$i", "<p>$i</p>");
        }
        $tree = CmsTree::findOne($id);
        $blocks = Fixture::page();
        $counts[] = count(queries(fn () => $blocks->sectionsPage($tree)));
    }
    same($counts[0], $counts[1]);
    ok($counts[0] <= 4, "запросов {$counts[0]}");
});
