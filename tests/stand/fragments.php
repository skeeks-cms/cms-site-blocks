<?php
// Фрагменты с параметрами и стили шаблонов.
use skeeks\siteblocks\css\{CssCheck, Stylesheets};

fragment('button', '<a class="btn" href="{{ url }}">{{ text }}</a>{% if note %}{{ note }}{% endif %}', ['url' => 'url', 'text' => 'string', 'note' => 'string?']);
fragment('card', '<h3>{{ post.name }}{{ post.section.name }}</h3>{% render "button", url: post.url, text: label %}', ['post' => 'content', 'label' => 'string']);
view('cards', 'content', '<article>{% render "card", post: item, label: "Читать" %}</article>');
fragment('one', '1');
fragment('two', '{% render "one" %}');
view('loop', 'content', '1');
view('other', 'content', '<i>{{ item.name }}</i>');
fragment('badge', '<u class="badge">{{ text }}</u>', ['text' => 'string'], '.badge{color:red}');
view('styled', 'content', ['item' => '<i class="styled">{{ item.name }}{% render "badge", text: "1" %}</i>', 'css' => '.styled{color:blue}']);
view('styled2', 'content', ['item' => '<i>{% if item.id == 0 %}{% render "badge", text: "1" %}{% endif %}</i>', 'css' => '.two{color:blue}']);

test('fragment.show', function () {
    $id = Fixture::$ids['first'];
    $html = show(block(news("view=\"cards\" ids=\"$id\"")));
    ok((bool) preg_match('~^<article><h3>ПерваяБлог</h3><a class="btn" href="[^"]*/e-first-'.$id.'">Читать</a></article>$~', $html), $html);
});
test('fragment.loads', function () {
    // поля, названные только во фрагменте, источник загружает, остальные — нет
    Yii::$app->cache->flush();
    $list = implode("\n", queries(fn () => show(block(news('view="cards"')))));
    ok(!str_contains($list, 'description_') && !str_contains($list, 'cms_storage_file') && !str_contains($list, 'cms_content_element_property`'), $list);
});
test('fragment.params', function () {
    $store = Fixture::page()->views();
    $check = fn (string $item) => array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', ['item' => $item]));
    foreach (['{% render "button", url: item.url %}' => 'fragment.param', '{% render "button", url: item.url, text: "1", extra: 1 %}' => 'fragment.param', '{% render "button", url: item, text: "1" %}' => 'fragment.param',
        '{% render "nope" %}' => 'fragment.unknown', '{% render "cards" %}' => 'fragment.unknown'] as $item => $code) {
        same([$code], $check($item), $item);
    }
    $add = fn (string $text, array $params) => refusal(fn () => $store->publish($store->find('button'), $store->addVersion($store->find('button'), ['item' => $text], '', $params)));
    foreach ([['{{ a }}', ['a' => 'secret']], ['{{ a }}', ['A b' => 'string']], ['{{ a }}', ['a' => 'string[][]']], ['{{ a }}', ['forloop' => 'string']], ['1', array_fill_keys(array_map(fn ($i) => "p$i", range(1, 21)), 'string')], ['{{ page.name }}', []], ['{{ item.name }}', []],
        ['<sx-block type="menu"></sx-block>', []], ['{% render "button" %}', []], ['', []], ['<script>1</script>', []]] as [$text, $params]) {
        ok(str_starts_with($add($text, $params), 'view.invalid'), "$text ".json_encode($params).' '.$add($text, $params));
    }
    ok(str_starts_with(refusal(fn () => $store->addVersion($store->find('button'), ['item' => '1', 'wrapper' => '<b></b>'])), 'view.part'), 'обёртки нет');
    ok(str_starts_with(refusal(fn () => $store->addVersion($store->find('cards'), ['item' => '1'], '', ['a' => 'string'])), 'view.part'), 'параметры только у фрагмента');
    ok(str_starts_with(refusal(fn () => $store->create('x', 'x', 'content', 'fragment')), 'view.source'), 'источник фрагменту не нужен');
    same('error:view.source', reason(block(news('view="button"'))), 'фрагмент блоком не выводится');
});
test('fragment.loop', function () {
    $store = Fixture::page()->views();
    ok(str_contains(refusal(fn () => $store->publish($store->find('one'), $store->addVersion($store->find('one'), ['item' => '{% render "two" %}']))), 'fragment.loop'), 'круг через другой фрагмент');
    // круг, который попал в базу мимо проверки
    $db = Yii::$app->db;
    $db->createCommand()->update('{{%cms_site_view_version}}', ['item_html' => '{% render "two" %}'], ['id' => $store->find('one')->current_version_id])->execute();
    $db->createCommand()->update('{{%cms_site_view_version}}', ['item_html' => '{% render "one" %}'], ['id' => $store->find('loop')->current_version_id])->execute();
    Yii::$app->cache->flush();
    same('error:fragment.loop', reason(block(news('view="loop"'))));
    $db->createCommand()->update('{{%cms_site_view_version}}', ['item_html' => '1'], ['id' => $store->find('one')->current_version_id])->execute();
    Yii::$app->cache->flush();
});
test('fragment.version', function () {
    $look = function (string $view = 'cards') {
        $page = Fixture::page();

        return [show(block(news("view=\"$view\" limit=\"1\"")), $page), $page->results()[0]->cached];
    };
    $look();
    $look('other');
    same(true, $look()[1]);
    fragment('button', '<a class="new" href="{{ url }}">{{ text }}</a>', ['url' => 'url', 'text' => 'string', 'note' => 'string?']);
    [$html, $cached] = $look();
    ok(!$cached && str_contains($html, 'class="new"'), "фрагмент внутри фрагмента: $html");
    same(true, $look('other')[1], 'шаблон без фрагмента остался в кеше');
});
test('fragment.dependents', function () {
    // новая редакция, с которой сломались бы шаблоны, не публикуется
    $store = Fixture::page()->views();
    $button = $store->find('button');
    $try = fn (string $text, array $params) => refusal(fn () => $store->publish($button, $store->addVersion($button, ['item' => $text], '', $params)));
    $message = $try('{{ text }}размер {{ size }}', ['url' => 'url', 'text' => 'string', 'size' => 'int']);
    ok(str_starts_with($message, 'view.used') && str_contains($message, '«card»') && str_contains($message, '«cards»'), $message);
    ok(!str_contains(show(block(news('view="cards" limit="1"'))), 'размер'), 'на сайте прежняя');
    same('не отказано', $try('<a class="new" href="{{ url }}">{{ text }}</a>', ['url' => 'url', 'text' => 'string', 'size' => 'int?']), 'необязательный параметр ничего не ломает');
    ok(str_starts_with(refusal(fn () => $store->setActive($button, false)), 'view.used'), 'выключить стоящий в шаблонах нельзя');
    same(['card', 'cards'], array_keys($store->usage('button')));
    // чужие ошибки шаблона публикации фрагмента не мешают
    Yii::$app->db->createCommand()->update('{{%cms_site_view_version}}', ['item_html' => '{{ item.gone }}{% render "one" %}'], ['id' => $store->find('loop')->current_version_id])->execute();
    same('не отказано', refusal(fn () => $store->publish($store->find('one'), $store->addVersion($store->find('one'), ['item' => '2']))));
});
test('fragment.usage', function () {
    // движок понимает разную запись, и каждая считается применением
    $store = Fixture::page()->views();
    foreach (['{% render"used", text: item.name %}', "{%render'used',text:item.name%}", "{%-\n  render\n  \"used\", text: item.name -%}", '{% if item.id %}{% else %}{% render"used", text: "1" %}{% endif %}'] as $text) {
        fragment('used', '<i>{{ text }}</i>', ['text' => 'string']);
        view('spelling', 'content', $text);
        same(['spelling'], array_keys($store->usage('used')), $text);
        ok(str_starts_with(refusal(fn () => $store->setActive($store->find('used'), false)), 'view.used'), "выключается: $text");
        ok(str_starts_with(refusal(fn () => fragment('used', '{{ text }}{{ size }}', ['text' => 'string', 'size' => 'int'])), 'view.used'), "ломается: $text");
    }
    same('', show(block(news('view="spelling" limit="1"'))), 'ветвь не выполнена, а применение есть');
    // названо, но не вставлено
    view('spelling', 'content', '1{% raw %}{% render "used" %}{% endraw %}{% comment %}{% render "used" %}{% endcomment %}');
    same([], $store->usage('used'));
    // в обёртке, пустом списке и в другом фрагменте
    fragment('through', '{% render"used", text: "1" %}');
    view('spelling', 'content', ['item' => '1', 'wrapper' => '{{ items }}{% render"through" %}']);
    view('spelling2', 'content', ['item' => '1', 'empty' => '{% render"used", text: "1" %}']);
    $codes = array_keys($store->usage('used'));
    sort($codes);
    same(['spelling', 'spelling2', 'through'], $codes);
    // шаблон, который не разбирается: применение видно по записи
    Yii::$app->db->createCommand()->update('{{%cms_site_view_version}}', ['item_html' => '{{ item.name {% render"through" %}'], ['id' => $store->find('spelling2')->current_version_id])->execute();
    Yii::$app->db->createCommand()->update('{{%cms_site_view_version}}', ['empty_html' => null], ['id' => $store->find('spelling2')->current_version_id])->execute();
    ok(isset($store->usage('used')['spelling2']), 'сломанный шаблон, через другой фрагмент');
});
test('fragment.site', function () {
    Fixture::enter(Fixture::$other);
    same(['fragment.unknown'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', ['item' => '{% render "one" %}'])), 'фрагмент чужого сайта');
    Fixture::enter(Fixture::$site);
    // один процесс, два сайта, фрагменты с одним кодом
    Fixture::enter(Fixture::$other);
    fragment('one', 'чужой');
    view('two-sites', 'content', '{% render "one" %}');
    Fixture::enter(Fixture::$site);
    view('two-sites', 'content', '{% render "one" %}');
    $page = Fixture::page();
    $mine = $page->prepare(block(news('view="two-sites" limit="1"')));
    Fixture::enter(Fixture::$other);
    $theirs = $page->prepare(block(news('view="two-sites" limit="1"')));
    Fixture::enter(Fixture::$site);
    ok(!str_contains($mine, 'чужой') && str_contains($theirs, 'чужой'), "$mine $theirs");
});
test('fragment.queries', function () {
    Yii::$app->cache->flush();
    $cold = queries(fn () => show(block(news('view="cards" limit="60"'))));
    $warm = queries(fn () => show(block(news('view="cards" limit="60"'))));
    echo '  | шаблон с фрагментом во фрагменте: '.count($cold).', из кеша — '.count($warm)."\n";
    same(3, count(preg_grep('~cms_site_view_version` WHERE `id` IN|cms_site_view_version` WHERE `id`=~', $cold)), 'сам шаблон и по запросу на уровень: '.implode("\n", $cold));
    same(1, count($warm));
});

// --- стили
/** Стили, подключённые к странице: [адреса по порядку, вся голова]. */
function styles(string $html, ?callable $before = null): array
{
    Yii::$app->set('view', ['class' => yii\web\View::class]);
    Yii::$app->assetManager->bundles = [];
    $view = Yii::$app->view;
    ob_start();
    $view->beginPage();
    $view->head();
    $view->beginBody();
    $before and $before($view);
    $page = Fixture::page();
    echo $page->prepare($html);
    $view->endBody();
    $view->endPage();
    $out = ob_get_clean();
    preg_match_all('~<link href="([^"]+)" rel="stylesheet">~', $out, $m);

    return [$m[1], $out, $page];
}
$folder = Yii::getAlias('@webroot/uploads/site-blocks');
test('css.page', function () use ($folder) {
    $theme = fn ($view) => $view->registerCssFile('/theme.css', ['depends' => [yii\web\YiiAsset::class], 'appendTimestamp' => false]);
    foreach (['первый показ', 'из кеша'] as $try) {
        [$links, $out, $page] = styles(block(news('view="styled2"')).block(news('view="styled"')).block(news('view="styled" limit="1"')), $theme);
        $names = array_map(fn ($link) => preg_replace('~^/uploads/site-blocks/([a-z0-9]+)-\d+-[0-9a-f]{16}\.css$~', '$1', $link), $links);
        same(['/theme.css', 'badge', 'styled2', 'styled'], $names, "$try: тема, фрагменты, шаблоны, каждый файл один раз");
        same($try === 'из кеша', $page->results()[0]->cached);
        ok(strpos($out, 'site-blocks/styled') < strpos($out, '<i'), 'стили в начале страницы');
    }
    same('.styled{color:blue}', file_get_contents($folder.'/'.basename($links[3])));
    [$links] = styles(block(news('view="styled2"')));
    same(1, count($links), 'фрагмент не выведен — его стилей нет');
    [$links] = styles(block(news('view="styled" ids="999999999"')).block(news('view="styled" limit="x"')));
    same([], $links, 'пустой блок и ошибка стилей не подключают');
    [$links] = styles('<p>текст</p>');
    same([], $links);
});
test('css.version', function () use ($folder) {
    $before = styles(block(news('view="styled"')))[0][1];
    // папку почистили, а блок в кеше
    array_map('unlink', glob("$folder/*"));
    same($before, styles(block(news('view="styled"')))[0][1]);
    ok(is_file($folder.'/'.basename($before)), 'файл восстановлен');
    view('styled', 'content', ['item' => '<i class="styled">{{ item.name }}{% render "badge", text: "1" %}</i>', 'css' => '.styled{color:green}']);
    $after = styles(block(news('view="styled"')))[0][1];
    ok($before !== $after && is_file($folder.'/'.basename($after)), 'новая редакция — новый адрес');
    // фрагменту поменяли только стили
    $badge = styles(block(news('view="styled"')))[0][0];
    fragment('badge', '<u class="badge">{{ text }}</u>', ['text' => 'string'], '.badge{color:pink}');
    ok(styles(block(news('view="styled"')))[0][0] !== $badge, 'стили фрагмента из кеша не застревают');
});
test('css.ajax', function () {
    // подгруженный кусок приносит свои стили сам
    Yii::$app->set('view', ['class' => yii\web\View::class]);
    file_put_contents(Yii::getAlias('@runtime/part.php'), '<?= $html ?>');
    $out = Yii::$app->view->renderAjax('@runtime/part.php', ['html' => Fixture::page()->prepare(block(news('view="styled"')))]);
    same(2, substr_count($out, '/uploads/site-blocks/'));
});
test('css.unsafe', function () use ($folder) {
    // стиль, попавший в базу мимо проверки, не подключается, а блок остаётся
    $view = view('evil', 'content', ['item' => '<i>{{ item.name }}</i>', 'css' => 'a{}']);
    Yii::$app->db->createCommand()->update('{{%cms_site_view_version}}', ['css' => '@import "//evil.test/x.css";'], ['id' => $view->current_version_id])->execute();
    Yii::$app->cache->flush();
    [$links, $out] = styles(block(news('view="evil"')));
    same([], $links);
    ok(str_contains($out, 'Первая'), $out);
    ok(str_starts_with(refusal(fn () => view('evil', 'content', ['item' => '1', 'css' => 'a{background:url(//evil.test/x)}'])), 'view.invalid'), 'публикация');
    ok(str_starts_with(refusal(fn () => fragment('evilf', '1', [], '@import "x";')), 'view.invalid'), 'публикация фрагмента');
    // папка не пишется — страница цела
    $page = Fixture::page(['cssPath' => '/proc/nope']);
    same('<i></i>', show(block(news('view="styled2" limit="1"')), $page));
});
