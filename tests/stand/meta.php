<?php
// Блоки в заголовке и описании страницы: только текст, ничего лишнего на странице, набор изменений. Вывод в <head> через HTTP — visitor.php.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsContentElement, CmsSitePhone, CmsTree};
use skeeks\siteblocks\SiteBlocks;

$anna = person('Анна');
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$first = Fixture::$ids['first'];
view('t-name', 'content', '<b class="t">{{ item.name }}</b>');
view('t-here', 'content', '{{ item.name }}|{{ page.name }}|{{ section.name }}');
view('t-loud', 'content', ['item' => '<p title="атрибут">{{ item.name }}</p><!-- примечание -->', 'css' => '.t-loud{color:red}', 'js' => 'loud()']);
view('t-faq', 'content', '<div>{{ item.name }} {{ item.intro | raw }}</div>');
view('t-off', 'content', '<i>{% if false %}x{% endif %}</i>');
view('t-bad', 'content', '{% for x in (1..99999999) %}{% endfor %}');
view('t-long', 'content', str_repeat('слово ', 120));
view('t-menu', 'menu', '{{ item.name }}');
view('t-phone', 'contacts', '{{ item.phones[0].value }}');
$one = fn (string $view, string $fallback = 'ЗАПАСНОЙ') => block(news("view=\"$view\" ids=\"$first\""), $fallback);
/** То, что получит контроллер ядра. */
$meta = function (string $text, bool $strip = false, array $config = []): string {
    Fixture::page($config);

    return Yii::$app->skeeks->metaText($text, $strip);
};
visit('blog');

test('meta.text', function () use ($meta, $one) {
    same('Панели — Первая', $meta('Панели — '.$one('t-name')));
    same('Первая', $meta($one('t-loud')), 'разметка, стили, скрипты, примечания и атрибуты в текст не попадают');
    same('A "Б" & <5 Первая', $meta("A \"Б\" & <5\n  ".$one('t-name')), 'написанное автором остаётся, пробелы схлопнуты');
    same('A & Первая', $meta('<i>A</i> & '.$one('t-name'), true), 'описание — без тегов');
    same('Первая|Блог|Блог', $meta($one('t-here')), 'раздел и страница — открытые');
    foreach (['Без блока', "  два  пробела ", '<b>x</b> &amp; [sx]w=1[/sx]'] as $plain) {
        same($plain, $meta($plain), 'без блока — байт в байт');
    }
    Yii::$app->set('siteBlocks', ['class' => SiteBlocks::class]);
    Yii::$app->skeeks->metaText('Без блока');
    same([false, []], [Yii::$app->has('siteBlocks', true), queries(fn () => Yii::$app->skeeks->metaText('Без блока'))], 'и ничего не стоит');
});
test('meta.fallback', function () use ($meta, $one) {
    same('Панели — цена по запросу', $meta('Панели — '.$one('t-bad', 'цена <b>по</b> запросу')), 'ошибка');
    same('Панели — цена', $meta('Панели — '.$one('no-such-view', 'цена')), 'нет шаблона');
    same('Панели — цена', $meta('Панели — '.block('type="nope"', 'цена')), 'нет источника');
    same('запас', $meta($one('t-off', 'запас')), 'вышло пусто — запасной текст');
    same('Панели — запас', $meta('Панели — '.$one('t-off', 'запас')), 'текста у блока не вышло — запасной и рядом с другим текстом');
    same('Панели —', $meta('Панели — '.block(news('view="t-name" until="2020-01-01"'), 'запас')), 'срок вышел');
    same('ф', $meta('<sx-block type="form" form="x">ф</sx-block>'), 'форма');
    same(['цена'], [$meta($one('t-name', 'цена'), false, ['sources' => ['content' => null]])], 'источник выключен');
    same('ПерваяПерваяПерваяХ', $meta(str_repeat($one('t-name'), 3).$one('t-name', '<b>Х</b>')), 'четвёртый блок — уже запасной текст');
});
test('meta.trace', function () use ($meta, $one) {
    // Страница о показе не знает: ни стилей, ни скриптов, ни палитры, ни вопросов, ни занятых пределов.
    $page = Fixture::page();
    $view = Yii::$app->view;
    $before = [$view->css, $view->js, $view->jsFiles, $view->cssFiles, $view->assetBundles, $view->metaTags, $view->params];
    $text = Yii::$app->skeeks->metaText($one('t-loud').$one('t-faq'));
    ok(str_starts_with($text, 'ПерваяПервая'), $text);
    same($before, [$view->css, $view->js, $view->jsFiles, $view->cssFiles, $view->assetBundles, $view->metaTags, $view->params]);
    same([false, [], ''], [$page->isUsed(), $page->results(), $page->takeCss()], 'страница блоков не показывала');
    // Предел заголовка — свой: текст страницы после него выводится целиком.
    $page = Fixture::page(['maxBlocks' => 2]);
    Yii::$app->skeeks->metaText($one('t-bad').$one('t-name'));
    same('ПерваяПервая', strip_tags($page->prepare($one('t-name').$one('t-name'))));
    // И наоборот: заголовок посреди показа ничего у страницы не отнимает.
    Yii::$app->skeeks->metaText($one('t-loud'));
    same(2, count($page->results()));
    ok($page->isUsed(), 'страница блоки показывала');
    same('Первая', Yii::$app->skeeks->metaText($one('t-name')), 'и счёт блоков у заголовка свой');
});
test('meta.attack', function () use ($meta, $first, $one) {
    $name = CmsContentElement::findOne($first)->name;
    $set = fn (string $text) => Yii::$app->db->createCommand()->update('{{%cms_content_element}}', ['name' => $text], ['id' => $first])->execute();
    try {
        foreach ([
            '</title><script>alert(1)</script>' => '</title><script>alert(1)</script>', '"><img src=x onerror=a()>' => '"><img src=x onerror=a()>',
            "О'Нил \"кавычки\" & <5 мм" => "О'Нил \"кавычки\" & <5 мм", '&lt;b&gt; &amp;amp;' => '&lt;b&gt; &amp;amp;',
        ] as $evil => $expected) {
            $set($evil);
            Yii::$app->cache->flush();
            same("x $expected", $meta('x '.$one('t-name')), 'текст как есть: экранирует тот, кто выводит');
            ok(!str_contains(yii\helpers\Html::encode($meta($one('t-name'))), '<'), 'после экранирования тега нет');
        }
        $set($inner = block(news('view="t-name"'), 'чужой').'[sx]w=1[/sx]');
        Yii::$app->cache->flush();
        $text = $meta($one('t-name'));
        ok(str_contains($text, 'чужой') && stripos($text, '<sx-') === false && !str_contains($text, '[sx') && !str_contains($text, '[/sx'), "блок и прежняя разметка в названии — не блок: $text");
        same(1, count((new ReflectionMethod(SiteBlocks::class, 'metaText'))->invoke(Fixture::page(), $one('t-name'))[1]), 'и он не выполнен');
    } finally {
        $set($name);
        Yii::$app->cache->flush();
    }
});
test('meta.fresh', function () use ($meta) {
    // Телефон поменяли или скрыли — в заголовке это видно сразу.
    $text = 'Звоните: '.block('type="contacts" view="t-phone"', 'по телефону на странице');
    $row = new CmsSitePhone(['cms_site_id' => Fixture::$site->id, 'value' => '+7 900 111-22-33', 'priority' => -5]);
    Fixture::saved($row);
    same('Звоните: +7 900 111-22-33', $meta($text));
    $sql = queries(fn () => $meta($text));
    ok(count($sql) <= 1, 'второй раз — из кеша: '.implode("\n", $sql));
    $row->value = '+7 900 111-22-44';
    Fixture::saved($row);
    same('Звоните: +7 900 111-22-44', $meta($text));
    $row->is_active = 0;
    Fixture::saved($row);
    ok(!str_contains($meta($text), '111-22-44'), $meta($text));
    $row->delete();
});
test('meta.set', function () use ($blog, $first, $meta, $one) {
    $set = newSet('Заголовки');
    $was = [stored('cms_tree', $blog, 'meta_title'), stored('cms_content_element', $first, 'meta_description')];
    call('cms_view_draft_save', ['code' => 't-new', 'source' => 'content', 'parts' => ['item' => '<i>{{ item.name }}!</i>'], 'change_set_id' => $set]);
    call('cms_tree_update', ['id' => $blog, 'meta_title' => 'Блог — '.$one('t-new'), 'change_set_id' => $set]);
    call('cms_content_element_update', ['id' => $first, 'attributes' => ['meta_description' => 'О записи: '.$one('t-new')], 'change_set_id' => $set]);
    same($was, [stored('cms_tree', $blog, 'meta_title'), stored('cms_content_element', $first, 'meta_description')], 'до публикации сайт прежний');
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, [], [], []], [$check['valid'], $check['errors'], $check['warnings'], $check['conflicts']], 'шаблон из того же набора виден');
    publishSet($set);
    same(['Блог — Первая!', 'О записи: Первая!'], [$meta((string) stored('cms_tree', $blog, 'meta_title')), $meta((string) stored('cms_content_element', $first, 'meta_description'), true)]);
    ok(isset(call('cms_revision_list', ['object' => 'cms_tree', 'id' => $blog])['revisions']['meta_title']), 'у заголовка есть история');
    // Правка заголовка мимо набора — чужая правка, как и у текста.
    byHand('cms_tree', $blog, 'meta_title', 'Руками');
    $back = call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    same([false, true], [$back['changed'], $back['requires_confirmation'] ?? false], json_encode($back, JSON_UNESCAPED_UNICODE));
    $number = call('cms_revision_list', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'meta_title'])['items'][1]['number'];
    call('cms_revision_restore', ['number' => $number, 'confirm' => true, 'revision' => call('cms_revision_list', ['object' => 'cms_tree', 'id' => $blog])['revisions']['meta_title']['revision']]);
    $back = call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]);
    $back['changed'] or $back = call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true, 'confirm' => true, 'return_state' => $back['return_state']]);
    same([(string) $was[0], (string) $was[1]], [(string) stored('cms_tree', $blog, 'meta_title'), (string) stored('cms_content_element', $first, 'meta_description')], json_encode($back, JSON_UNESCAPED_UNICODE));
});
test('meta.check', function () use ($blog, $first, $one) {
    $say = function (string $field, string $text) use ($blog): array {
        $set = newSet('Проверка '.random_int(1, 1e9));
        call('cms_tree_update', ['id' => $blog, $field => $text, 'change_set_id' => $set]);
        $check = call('cms_change_set_validate', ['change_set_id' => $set]);

        return [$check['valid'], implode("\n", array_column($check['errors'], 'message')), implode("\n", $check['warnings']), $set];
    };
    foreach ([
        ['type="form" form="x"', 'meta.html'], ['type="nope"', 'source.unknown'], [news('view="no-such"'), 'view.unknown'], [news('view="t-name" limit="много"'), 'param'], [news('view="t-bad"'), 'limit.steps'],
        // Срок ещё не наступил, а ошибка уже видна.
        [news('view="no-such" from="2099-01-01"'), 'view.unknown'], ['type="menu" items="no-such-section" view="t-menu" from="2099-01-01"', ''],
    ] as [$attributes, $code]) {
        [$valid, $errors, , $set] = $say('meta_title', 'x '.block($attributes));
        ok(!$valid && str_contains($errors, "[$code") && str_contains($errors, 'meta_title') && str_contains($errors, 'Блог'), "$attributes: $errors");
        denied('не опубликован', fn () => publishSet($set));
    }
    [$valid, $errors] = $say('meta_description', str_repeat($one('t-name'), 4));
    ok(!$valid && str_contains($errors, 'не больше 3') && str_contains($errors, 'meta_description'), $errors);
    [$valid, , $warnings] = $say('meta_title', $one('t-off', ''));
    ok($valid && str_contains($warnings, 'meta.empty'), $warnings);
    [$valid, , $warnings] = $say('meta_description', $one('t-long'));
    ok($valid && str_contains($warnings, 'meta.long') && str_contains($warnings, '719'), $warnings);
    [$valid, , $warnings] = $say('meta_title', 'Панели — '.$one('t-name'));
    same([true, ''], [$valid, $warnings]);
    denied('не больше 500', fn () => $say('meta_title', str_repeat('я', 501)));
    // current в заголовке — страница, чьё это поле, а не та, что открыта.
    visit(null);
    [$valid, $errors, $warnings] = $say('meta_title', block('type="content" content="'.Fixture::$news->code.'" section="current" limit="1" view="t-here"'));
    same([true, '', ''], [$valid, $errors, $warnings]);
    // Код в заголовке не выполняется, и отдельного права он не требует.
    $set = newSet('Без права');
    call('cms_tree_update', ['id' => $blog, 'meta_title' => '<script>x</script>', 'change_set_id' => $set], keyOf());
    same(true, call('cms_change_set_validate', ['change_set_id' => $set])['valid']);
});
test('meta.usage', function () use ($blog, $one) {
    byHand('cms_tree', $blog, 'meta_title', 'Блог '.$one('t-name'));
    $found = (new skeeks\siteblocks\changes\Usage(Yii::$app->siteBlocks, (int) Fixture::$site->id))->texts([Fixture::page()->views()->find('t-name')]);
    same([['cms_tree', $blog, 'meta_title']], array_map(fn ($row) => [$row['object'], (int) $row['id'], $row['field']], array_values(array_filter($found, fn ($row) => $row['field'] !== 'description_full'))), 'шаблон, занятый заголовком, занят');
    byHand('cms_tree', $blog, 'meta_title', '');
});
