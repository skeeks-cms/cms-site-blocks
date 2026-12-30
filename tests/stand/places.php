<?php
// Места через API: назначение, история, набор изменений, права, скрипты, применение, предпросмотр на записи.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsContent, CmsContentElement, CmsFaq, CmsTree};
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\models\{CmsSiteChangeSetItem, CmsSiteView, CmsSiteViewPlace, CmsSiteViewPlaceVersion};

$anna = person('Анна');
$db = Yii::$app->db;
$news = Fixture::$news->code;
$first = Fixture::$ids['first'];
$db->createCommand()->update('{{%cms_content_element}}', ['description_full' => '<p>Текст</p>'], ['id' => $first])->execute();

/** Страница записи так, как её увидит посетитель: null — штатная. */
$seen = function (string|int $key = 'first'): ?string {
    $page = Fixture::page();
    $model = CmsContentElement::findOne(is_int($key) ? $key : Fixture::$ids[$key]);
    (function ($tree) { $this->_tree = $tree; })->call(Yii::$app->cms, $model->cmsTree);

    return $page::elementPage($model);
};
/** Новая редакция страницы; с набором — черновик, без него сразу на сайте. */
$page = function (string $code, string|array $parts, ?int $set = null, ?TestKey $key = null) {
    $view = CmsSiteView::findOne(['code' => $code, 'cms_site_id' => Fixture::$site->id]);
    $latest = $view ? (int) $view->getVersions()->max('version') : 0;
    $saved = call('cms_view_draft_save', ['code' => $code, 'purpose' => 'page', 'parts' => is_array($parts) ? $parts : ['item' => $parts]] + ($latest ? ['version' => $latest] : []) + ($set ? ['change_set_id' => $set] : []), $key);
    ok($saved['valid'], json_encode($saved['issues'], JSON_UNESCAPED_UNICODE));
    $set or call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => $saved['published_version']], $key);

    return $saved;
};
$place = fn (array $arguments, ?TestKey $key = null) => call('cms_view_place_set', $arguments + ['content' => $news], $key);
$list = fn (array $arguments = []) => call('cms_view_place_list', $arguments)['items'];
$revision = function (?string $section = null, ?int $set = null) use ($list, $news): string {
    foreach ($list(['content' => $news] + ($set ? ['change_set_id' => $set] : [])) as $row) {
        if ($row['place'] === 'page' && $row['section'] === $section) {
            return $row['revision'];
        }
    }

    return '';
};
$off = function () use ($place, $list, $news) {
    foreach ($list(['content' => $news]) as $row) {
        $row['place'] === 'page' && $row['is_active'] and $place(['is_active' => false, 'revision' => $row['revision']] + ($row['section'] ? ['section' => $row['section']] : []));
    }
};
$revert = fn (int $set, array $more = [], ?TestKey $key = null) => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true] + $more, $key);

test('places.set', function () use ($page, $place, $list, $seen, $news, $revision, $anna) {
    $page('post', '<h1>{{ item.name }}</h1>');
    same([], $list(['content' => $news]));
    $check = $place(['view' => 'post', 'check' => true]);
    same(['check', false, 3], [$check['state'], $check['changed'], $check['pages']['records']]);
    same([null, [], 0], [$seen(), $list(['content' => $news]), (int) CmsSiteViewPlace::find()->andWhere(['cms_site_id' => Fixture::$site->id])->count()], 'проверка ничего не оставила');
    $done = $place(['view' => 'post']);
    same(['published', true, 3, '1-'.CmsSiteView::findOne(['code' => 'post', 'cms_site_id' => Fixture::$site->id])->id], [$done['state'], $done['changed'], $done['pages']['records'], $done['revision']]);
    same('<h1>Первая</h1>', $seen());
    same(false, $place(['view' => 'post', 'revision' => $done['revision']])['changed'], 'повтор');
    [$row] = $list(['content' => $news]);
    same(['page', $news, null, 'post', true, true, $anna->id], [$row['place'], $row['content'], $row['section'], $row['view'], $row['is_active'], $row['works'], $row['changed_by']['id']]);
    // чужая правка
    $text = denied('изменили после того', fn () => $place(['view' => 'post', 'section' => 'blog', 'revision' => '7-1']));
    ok(str_contains($text, 'на сайте его ещё нет'), $text);
    $page('post2', '<h2>{{ item.name }}</h2>');
    $text = denied('изменили после того', fn () => $place(['view' => 'post2']));
    ok(str_contains($text, '«post»') && str_contains($text, 'Испытаний Анна') && str_contains($text, skeeks\siteblocks\SiteTime::format(time(), 'd.m.Y')) && str_contains($text, 'Помощник'), 'имя, время и программа: '.$text);
    $place(['view' => 'post2', 'revision' => $revision()]);
    same('<h2>Первая</h2>', $seen());
    // раздел важнее, выключенное — будто нет
    $place(['view' => 'post', 'section' => 'blog']);
    same(['<h1>Первая</h1>', '<h1>Вторая</h1>', '<h2>Третья</h2>'], [$seen(), $seen('second'), $seen('third')]);
    $place(['is_active' => false, 'section' => 'blog', 'revision' => $revision('blog')]);
    same('<h2>Первая</h2>', $seen());
    same([false, null], (fn ($rows) => [$rows[1]['is_active'], $rows[1]['view']])($list(['content' => $news])), 'выключенное остаётся в списке');
    $place(['is_active' => false, 'revision' => $revision()]);
    same(null, $seen());
    // история
    $history = call('cms_view_place_list', ['place_id' => $row['id']]);
    same([[3, null, true], [2, 'post2', false], [1, 'post', false]], array_map(fn ($item) => [$item['version'], $item['view'], $item['is_current']], $history['items']));
    same(['Помощник', $anna->id], [$history['items'][0]['client'], $history['items'][0]['created_by']['id']]);
});
test('places.refusals', function () use ($page, $place, $news, $revision) {
    $products = CmsContent::find()->andWhere(['base_role' => 'products'])->one();
    call('cms_view_draft_save', ['code' => 'card', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}']]);
    call('cms_view_publish', ['code' => 'card', 'version' => 1, 'current_version' => 0]);
    call('cms_view_draft_save', ['code' => 'raw', 'purpose' => 'page', 'parts' => ['item' => 'x']]);
    $before = siteState();
    denied('товары', fn () => $place(['view' => 'post', 'content' => $products->code]));
    denied('не страница записи', fn () => $place(['view' => 'card', 'revision' => $revision()]));
    denied('ещё не опубликован', fn () => $place(['view' => 'raw', 'revision' => $revision()]));
    denied('нет шаблона «net»', fn () => $place(['view' => 'net']));
    denied('Нужен view', fn () => $place([]));
    denied('view в этом вызове не нужен', fn () => $place(['view' => 'post', 'is_active' => false]));
    denied('Нет таких параметров: contnet', fn () => $place(['view' => 'post', 'contnet' => 'x']));
    denied('раздела', fn () => $place(['view' => 'post', 'section' => (string) Fixture::$trees[Fixture::$other->id.'/blog']->id]));
    denied('к которому обращён запрос', fn () => $place(['view' => 'post', 'cms_site_id' => (int) Fixture::$other->id]));
    denied('Нужен source', fn () => $place(['view' => 'card', 'place' => 'block']));
    barred('cms.view.write', fn () => $place(['view' => 'post'], keyOf(['cms.view.write'])));
    barred('cms.view.read', fn () => call('cms_view_place_list', [], keyOf(['cms.view.read'])));
    same($before, siteState(), 'ничего не изменено');
    // Чужой сайт: ни места, ни подробностей.
    $id = (int) CmsSiteViewPlace::find()->select('id')->andWhere(['cms_site_id' => Fixture::$site->id])->scalar();
    Fixture::enter(Fixture::$other);
    try {
        same([], call('cms_view_place_list')['items']);
        same("Места #$id на этом сайте нет", denied('на этом сайте нет', fn () => call('cms_view_place_list', ['place_id' => $id])));
        denied('нет шаблона «post»', fn () => $place(['view' => 'post']));
    } finally {
        Fixture::enter(Fixture::$site);
    }
});
test('places.block', function () use ($place, $list, $news) {
    $done = $place(['place' => 'block', 'source' => 'content', 'view' => 'card']);
    same(['published', 0], [$done['state'], $done['pages']['records']]);
    same('Третья Вторая Первая', show(block(news('sort="date"'))));
    $row = array_values(array_filter($list(), fn ($row) => $row['place'] === 'block'))[0];
    same(['content', $news, 'card'], [$row['source'], $row['content'], $row['view']]);
    denied('сделан для источника', fn () => $place(['place' => 'block', 'source' => 'menu', 'content' => null, 'view' => 'card']));
    $place(['place' => 'block', 'source' => 'content', 'is_active' => false, 'revision' => $row['revision']]);
    same('error:view.missing', reason(block(news())));
});
test('places.old', function () use ($db, $list, $seen) {
    // Место, вписанное до появления истории: работает, а первая же правка сохраняет, что там было.
    $view = CmsSiteView::findOne(['code' => 'card', 'cms_site_id' => Fixture::$site->id]);
    $db->createCommand()->insert('{{%cms_site_view_place}}', ['cms_site_id' => Fixture::$site->id, 'place' => 'block.content', 'cms_site_view_id' => $view->id, 'scope_type' => '', 'scope_id' => 0, 'is_active' => 1])->execute();
    $id = (int) $db->lastInsertID;
    same('Третья Вторая Первая', show(block(news('sort="date"'))));
    $row = array_values(array_filter($list(), fn ($row) => $row['id'] === $id))[0];
    call('cms_view_place_set', ['place' => 'block', 'source' => 'content', 'is_active' => false, 'revision' => $row['revision']]);
    same([[2, null], [1, 'card']], array_map(fn ($item) => [$item['version'], $item['view']], call('cms_view_place_list', ['place_id' => $id])['items']));
});
test('places.in.set', function () use ($page, $place, $seen, $off, $news, $revert, $list, $revision) {
    $off();
    $set = newSet('Страница');
    // Место раньше шаблона: порядок ничего не решает.
    call('cms_view_draft_save', ['code' => 'set-post', 'purpose' => 'page', 'parts' => ['item' => '<h3>{{ item.name }}</h3>{% part "text" %}{% part "schema" %}', 'css' => '.x{color:red}'], 'change_set_id' => $set]);
    $before = siteState();
    $draft = $place(['view' => 'set-post', 'change_set_id' => $set, 'revision' => $revision()]);
    same(['draft', true, 3], [$draft['state'], $draft['changed'], $draft['pages']['records']]);
    same([null, $before], [$seen(), siteState()], 'посетитель видит прежнее');
    same(['set-post', true, false], (fn ($row) => [$row['view'], $row['is_draft'], $row['published_view'] !== null])(array_values(array_filter($list(['content' => $news, 'change_set_id' => $set]), fn ($row) => $row['place'] === 'page' && $row['section'] === null))[0]));
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, [], 3], [$check['valid'], $check['warnings'], $check['pages']['records']], json_encode($check, JSON_UNESCAPED_UNICODE));
    same(['самый длинный текст', 'без картинки'], array_slice(array_column($check['pages']['examples'], 'why'), 0, 2));
    $diff = call('cms_change_set_diff', ['change_set_id' => $set]);
    same([['view', 'set-post'], ['view_place', 'set-post']], array_map(fn ($item) => [$item['kind'], $item['code'] ?? $item['view']], $diff['items']));
    ok(str_contains(json_encode(call('cms_change_set_preview', ['change_set_id' => $set])['links']), 'e-first'), 'ссылки — на записи');
    publishSet($set);
    ok(str_starts_with((string) $seen(), '<h3>Первая</h3><p>Текст</p><script'), (string) $seen());
    same(true, $revert($set)['changed']);
    same([null, $before], [$seen(), siteState()], 'возврат первого назначения — штатная страница');
    same(false, $revert($set)['changed'], 'повтор возврата');
});
test('places.set.replace', function () use ($page, $place, $seen, $off, $revert, $revision, $news) {
    $off();
    $place(['view' => 'post', 'revision' => $revision()]);
    $set = newSet();
    $place(['view' => 'post2', 'change_set_id' => $set, 'revision' => $revision()]);
    denied('не такой, какой вы читали', fn () => $place(['is_active' => false, 'change_set_id' => $set, 'revision' => $revision()]));
    same(false, $place(['view' => 'post2', 'change_set_id' => $set, 'revision' => $revision(null, $set)])['changed'], 'повтор черновика');
    // На сайте место тем временем заменили.
    $page('post3', '<h4>{{ item.name }}</h4>');
    $place(['view' => 'post3', 'revision' => $revision()]);
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    ok(!$check['valid'] && str_contains($check['conflicts'][0]['author'], '«post3»') && str_contains($check['conflicts'][0]['author'], 'Испытаний Анна'), json_encode($check['conflicts'], JSON_UNESCAPED_UNICODE));
    denied('на сайте уже изменили', fn () => publishSet($set));
    same('<h4>Первая</h4>', $seen());
    $item = call('cms_change_set_diff', ['change_set_id' => $set])['items'][0];
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item['item'], 'published_revision' => $item['published_revision']]]);
    publishSet($set);
    same('<h2>Первая</h2>', $seen());
    // После публикации место поправили руками: возврат сначала спрашивает.
    $place(['view' => 'post', 'revision' => $revision()]);
    $warned = $revert($set);
    same([false, true], [$warned['changed'], $warned['requires_confirmation']]);
    ok(str_contains(json_encode($warned['later_changes'], JSON_UNESCAPED_UNICODE), '«post»'), 'что изменили');
    same('<h1>Первая</h1>', $seen());
    same(true, $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']])['changed']);
    same('<h4>Первая</h4>', $seen(), 'вернулось то, что было до публикации');
});
test('places.set.errors', function () use ($page, $place, $off, $revision, $news) {
    $off();
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'late', 'purpose' => 'page', 'parts' => ['item' => '{{ item.props.rate }}']]);
    $before = siteState();
    $place(['view' => 'late', 'change_set_id' => $set, 'revision' => $revision()]);
    ok(str_contains(json_encode(call('cms_change_set_validate', ['change_set_id' => $set])['errors'], JSON_UNESCAPED_UNICODE), 'ещё не опубликован'), 'шаблона в наборе нет');
    denied('ещё не опубликован', fn () => publishSet($set));
    call('cms_change_set_save', ['change_set_id' => $set, 'add_view' => ['code' => 'late', 'version' => 1]]);
    same(true, call('cms_change_set_validate', ['change_set_id' => $set])['valid'], 'шаблон в том же наборе');
    // Поле другого вида содержимого: набор сверяет с тем видом, которому назначен.
    $other = new CmsContent(['name' => 'Прочее', 'code' => Fixture::$key.'-misc']);
    Fixture::saved($other);
    $place(['view' => 'late', 'content' => $other->code, 'change_set_id' => $set]);
    denied('field.unknown', fn () => publishSet($set));
    denied('товары', fn () => $place(['view' => 'late', 'content' => CmsContent::findOne(['base_role' => 'products'])->code, 'change_set_id' => $set]));
    same($before, siteState());
});
test('places.idle', function () use ($page, $place, $seen, $off, $revert, $revision, $list, $news) {
    // Шаблон раздела снят, место осталось: штатная страница, и об этом говорят список, проверка набора и возврат.
    $off();
    $place(['view' => 'post', 'revision' => $revision()]);
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'sect', 'purpose' => 'page', 'parts' => ['item' => 'РАЗДЕЛ {{ item.name }}{% part "schema" %}'], 'change_set_id' => $set]);
    publishSet($set);
    $place(['view' => 'sect', 'section' => 'blog', 'revision' => $revision('blog')]);
    ok(str_starts_with((string) $seen(), 'РАЗДЕЛ'), 'раздел');
    $warned = $revert($set);
    ok(($warned['requires_confirmation'] ?? false) && str_contains(implode(' ', $warned['warnings']), 'штатная страница, а не шаблон всего вида'), 'возврат снимает шаблон из-под места: '.json_encode($warned, JSON_UNESCAPED_UNICODE));
    $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']]);
    same([null, '<h1>Третья</h1>'], [$seen(), $seen('third')]);
    $row = array_values(array_filter($list(['content' => $news]), fn ($row) => $row['section'] === 'blog'))[0];
    same([true, false], [$row['is_active'], $row['works']]);
    ok(str_contains($row['warning'], 'не опубликован'), $row['warning']);
    $next = newSet();
    call('cms_tree_update', ['id' => Fixture::$trees[Fixture::$site->id.'/blog']->id, 'description_short' => 'x', 'change_set_id' => $next]);
    ok(str_contains(implode(' ', call('cms_change_set_validate', ['change_set_id' => $next])['warnings']), 'штатная страница'), 'проверка любого набора');
});
test('places.script', function () use ($page, $place, $seen, $off, $revert, $revision, $news) {
    $off();
    $say = 'cms.view.script';
    $js = scripter();
    // 1. Готовый шаблон со скриптом.
    $page('js-page', ['item' => '<h1>{{ item.name }}</h1>', 'js' => 'one()'], null, $js);
    barred($say, fn () => $place(['view' => 'js-page', 'revision' => $revision()]));
    barred($say, fn () => $place(['view' => 'js-page', 'revision' => $revision(), 'check' => true]));
    barred($say, fn () => $place(['view' => 'js-page', 'section' => 'blog/tips']));
    same(null, $seen('second'), 'отказ ничего не оставил');
    same([], array_filter(call('cms_view_place_list', ['content' => $news])['items'], fn ($row) => $row['section'] === 'blog/tips'));
    // 2. Набором: черновик можно, публикация — нет.
    $set = newSet();
    $place(['view' => 'js-page', 'change_set_id' => $set, 'revision' => $revision()]);
    barred($say, fn () => publishSet($set));
    same(true, call('cms_change_set_preview', ['change_set_id' => $set])['sandbox'], 'просмотр — в песочнице');
    call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], $js);
    same('<h1>Первая</h1>', $seen());
    // 3. Возврат, который снимает скрипт, права не требует; возврат, который его ставит, — требует.
    $revert($set);
    same(null, $seen());
    $place(['view' => 'js-page', 'revision' => $revision()], $js);
    $swap = newSet();
    $place(['view' => 'post', 'change_set_id' => $swap, 'revision' => $revision()]);
    publishSet($swap);
    barred($say, fn () => $revert($swap));
    same('<h1>Первая</h1>', $seen());
    // 4. Сначала место на шаблон без скрипта, потом скрипт в шаблон — прямо, набором, фрагментом, карточкой блока.
    $page('quiet', '<h1>{{ item.name }}</h1>');
    $place(['view' => 'quiet', 'revision' => $revision()]);
    barred($say, fn () => $page('quiet', ['js' => 'two()']));
    call('cms_view_draft_save', ['code' => 'js-frag', 'purpose' => 'fragment', 'parts' => ['item' => '<i>{{ t }}</i>', 'js' => 'three()'], 'params' => ['t' => 'string']], $js);
    call('cms_view_publish', ['code' => 'js-frag', 'version' => 1, 'current_version' => 0], $js);
    call('cms_view_draft_save', ['code' => 'js-card', 'source' => 'content', 'parts' => ['item' => '<b>{{ item.name }}</b>', 'js' => 'four()']], $js);
    call('cms_view_publish', ['code' => 'js-card', 'version' => 1, 'current_version' => 0], $js);
    foreach (['{% render "js-frag", t: item.name %}', "<sx-block type=\"content\" content=\"$news\" view=\"js-card\"></sx-block>"] as $i => $item) {
        barred($say, fn () => $page('quiet', $item));
        $set = newSet();
        $version = call('cms_view_draft_save', ['code' => 'quiet', 'parts' => ['item' => $item], 'version' => $i + 1, 'latest_version' => (int) CmsSiteView::findOne(['code' => 'quiet', 'cms_site_id' => Fixture::$site->id])->getVersions()->max('version'), 'change_set_id' => $set]);
        same(true, call('cms_change_set_preview', ['change_set_id' => $set])['sandbox']);
        barred($say, fn () => publishSet($set));
    }
    same('<h1>Первая</h1>', $seen(), 'на сайте прежний шаблон');
    // 5. Выключение места раздела отдаёт его записи общему шаблону со скриптом.
    $place(['view' => 'post', 'section' => 'blog', 'revision' => $revision('blog')], $js);
    $place(['view' => 'js-page', 'revision' => $revision()], $js);
    barred($say, fn () => $place(['is_active' => false, 'section' => 'blog', 'revision' => $revision('blog')]));
    same('<h1>Первая</h1>', $seen());
    // Тот же скрипт записи раздела видят и так: права не нужно.
    $place(['is_active' => false, 'section' => 'blog', 'revision' => $revision('blog')], $js);
    $place(['view' => 'js-page', 'section' => 'blog', 'revision' => $revision('blog')]);
    // 6. Место блоков без view.
    barred($say, fn () => $place(['place' => 'block', 'source' => 'content', 'content' => null, 'view' => 'js-card', 'revision' => array_values(array_filter(call('cms_view_place_list')['items'], fn ($row) => $row['place'] === 'block' && $row['content'] === null))[0]['revision']]));
});
test('places.effect', function () use ($page, $place, $off, $revision, $db, $first) {
    $off();
    $page('text', '<main>{% part "text" %}</main>');
    $db->createCommand()->update('{{%cms_content_element}}', ['description_full' => '<div><button>x</button>'], ['id' => Fixture::$ids['second']])->execute();
    $db->createCommand()->update('{{%cms_content_element}}', ['description_full' => '<p>раз<p>два'], ['id' => Fixture::$ids['third']])->execute();
    $check = $place(['view' => 'text', 'revision' => $revision(), 'check' => true]);
    same([3, ['records' => 1, 'checked' => 3, 'total' => 3, 'ids' => [Fixture::$ids['second']]]], [$check['pages']['records'], $check['pages']['standard']], 'снятые, будущие и чужие записи не считаются');
    $only = $place(['view' => 'text', 'section' => 'blog/tips', 'check' => true]);
    same([1, ['text']], [$only['pages']['records'], $only['pages']['contents'][0]['views']]);
    same(['самый длинный текст'], array_column($only['pages']['examples'], 'why'));
    $place(['view' => 'text', 'revision' => $revision()]);
    // Правка шаблона, который стоит, и карточки в нём.
    $saved = call('cms_view_draft_save', ['code' => 'text', 'version' => 1, 'parts' => ['item' => '<main><h1>{{ item.name }}</h1></main>']]);
    same([3, 0], (fn ($pages) => [$pages['records'], $pages['standard']['total']])(call('cms_view_validate', ['code' => 'text', 'version' => 2])['pages']), 'проверка редакции говорит, кого она заденет');
    same(3, call('cms_view_publish', ['code' => 'text', 'version' => 2, 'current_version' => 1])['pages']['records']);
    // Без права читать записи — только число.
    $blind = $place(['is_active' => false, 'revision' => $revision(), 'check' => true], keyOf(['cms.content.read']));
    same([3, false], [$blind['pages']['records'], isset($blind['pages']['examples']) || isset($blind['pages']['standard']['ids'])]);
    foreach (['second', 'third'] as $key) {
        $db->createCommand()->update('{{%cms_content_element}}', ['description_full' => null], ['id' => Fixture::$ids[$key]])->execute();
    }
});
test('places.preview', function () use ($page, $place, $off, $first, $news) {
    $off();
    call('cms_view_draft_save', ['code' => 'look', 'purpose' => 'page', 'with' => ['content' => $news], 'parts' => ['item' => '{% part "breadcrumbs" %}<h1>{{ item.name }} {{ item.props.city }}</h1>{% part "text" %}', 'css' => '.look{color:red}']]);
    $shown = call('cms_view_preview', ['code' => 'look', 'page' => ['object' => 'cms_content_element', 'id' => $first]]);
    same(['ok', 'draft', $first], [$shown['status'], $shown['state'], $shown['record']['id']]);
    ok(str_contains($shown['html']['text'], '<h1>Первая Химки</h1><p>Текст</p>') && str_contains($shown['html']['text'], '<span itemprop="name">Блог</span>') && $shown['css']['text'] === '.look{color:red}', $shown['html']['text']);
    denied('Странице нужна запись', fn () => call('cms_view_preview', ['code' => 'look']));
    denied('Странице нужна запись', fn () => call('cms_view_preview', ['code' => 'look', 'page' => ['object' => 'cms_tree', 'id' => Fixture::$trees[Fixture::$site->id.'/blog']->id]]));
    foreach (['off', 'future', 'foreign'] as $key) {
        denied('открытой посетителю страницы с таким номером', fn () => call('cms_view_preview', ['code' => 'look', 'page' => ['object' => 'cms_content_element', 'id' => Fixture::$ids[$key]]]));
    }
    call('cms_view_draft_save', ['code' => 'blank', 'purpose' => 'page', 'parts' => ['item' => '{% if item.props.city == "нет" %}x{% endif %}']]);
    $shown = call('cms_view_preview', ['code' => 'blank', 'page' => ['object' => 'cms_content_element', 'id' => $first]]);
    same(['error', 'page.blank'], [$shown['status'], $shown['reason']]);
    ok(str_contains($shown['message'], 'осталась бы штатная страница'), $shown['message']);
    // Черновик проверяется с видом содержимого, советы — отдельно от ошибок.
    $bad = call('cms_view_validate', ['purpose' => 'page', 'with' => ['content' => $news], 'parts' => ['item' => '<div>{{ item.props.nope }}{{ item.text | raw }}']]);
    same([false, ['field.unknown', 'html.open'], ['page.text', 'page.schema']], [$bad['valid'], array_column($bad['issues'], 'code'), array_column($bad['advice'], 'code')]);
    same(null, Yii::$app->siteBlocks->views()->pageFor((int) Fixture::$news->id, []), 'предпросмотр ничего не назначил');
    $source = call('cms_view_source_get', ['source' => 'content']);
    same(['text', 'breadcrumbs', 'schema'], array_keys($source['page']['parts']));
    ok(!isset(call('cms_view_source_get', ['source' => 'menu'])['page']), 'у меню страниц нет');
    same(['page'], array_values(array_unique(array_column(call('cms_view_list', ['purpose' => 'page'])['items'], 'purpose'))));
});
test('places.usage', function () use ($page, $place, $revision, $news) {
    call('cms_view_draft_save', ['code' => 'near', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}']]);
    call('cms_view_publish', ['code' => 'near', 'version' => 1, 'current_version' => 0]);
    call('cms_view_draft_save', ['code' => 'badge', 'purpose' => 'fragment', 'parts' => ['item' => '{{ t }}'], 'params' => ['t' => 'string']]);
    call('cms_view_publish', ['code' => 'badge', 'version' => 1, 'current_version' => 0]);
    $page('uses', "{% render \"badge\", t: item.name %}<sx-block type=\"content\" content=\"$news\" view=\"near\"></sx-block>");
    foreach (['near', 'badge'] as $code) {
        same(['uses'], array_column(array_filter(call('cms_view_usage_list', ['code' => $code])['templates'], fn ($view) => $view['purpose'] === 'page'), 'code'), $code);
    }
    $place(['view' => 'uses', 'section' => 'uslugi']);
    $places = call('cms_view_usage_list', ['code' => 'uses'])['places'];
    same(1, count($places));
    ok(str_contains($places[0]['title'], 'Новости испытаний') && str_contains($places[0]['title'], 'Услуги'), $places[0]['title']);
    // Правка карточки внутри страницы: её записи тоже поменяют вид.
    call('cms_view_draft_save', ['code' => 'near', 'version' => 1, 'parts' => ['item' => '<b>{{ item.name }}</b>']]);
    same(1, call('cms_view_validate', ['code' => 'near', 'version' => 2])['pages']['records']);
});
test('places.queries', function () use ($seen, $page, $place, $off, $revision) {
    $off();
    $page('post', '<h1>{{ item.name }}</h1>');
    $place(['view' => 'post', 'revision' => $revision()]);
    $seen();
    $list = array_filter(queries(fn () => $seen()), fn ($sql) => (bool) preg_match('~FROM `cms_site_view_place`~', $sql));
    same(1, count($list), 'место — один запрос, истории в нём нет: '.implode("\n", $list));
    ok(!str_contains(implode('', $list), 'cms_site_view_place_version'), 'без чтения истории');
});
