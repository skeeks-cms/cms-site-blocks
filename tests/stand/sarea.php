<?php
// Шапка и подвал через API: шаблоны, места, где подействует, набор изменений, право на скрипты по итогу, применение, предпросмотр, строка в настройках темы.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsStorageFile, CmsTheme};
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace};
use skeeks\siteblocks\preview\PreviewLink;

$anna = person('Анна');
$db = Yii::$app->db;
/** Настройки темы сайта; '' — убрать запись темы. */
$theme = function (?array $config) use ($db): ?CmsTheme {
    CmsTheme::deleteAll(['cms_site_id' => Fixture::$site->id]);
    Yii::$app->cache->flush();
    if ($config === null) {
        return null;
    }
    $db->createCommand()->insert('{{%cms_theme}}', ['cms_site_id' => Fixture::$site->id, 'code' => 'unify', 'is_active' => 1, 'priority' => 1, 'config' => serialize($config)])->execute();

    return CmsTheme::findOne((int) $db->lastInsertID);
};
/** Что получит тема от точки ядра на этой странице: null — выводит своё. */
$seen = function (?string $dir = 'blog', string $area = 'header', ?int $element = null): ?string {
    Fixture::page();
    visit($dir, $element);
    $html = Yii::$app->skeeks->siteArea($area);
    visit();

    return $html === null ? null : trim(preg_replace(['~ data-sx-[a-z]+(="[^"]*")?~', '~</?span[^>]*>~'], '', $html));
};
/** Новая редакция; с набором — черновик, без него сразу на сайте. */
$save = function (string $code, string|array $parts, string $purpose = 'header', ?int $set = null, ?TestKey $key = null) {
    $view = CmsSiteView::findOne(['code' => $code, 'cms_site_id' => Fixture::$site->id]);
    $latest = $view ? (int) $view->getVersions()->max('version') : 0;
    $saved = call('cms_view_draft_save', ['code' => $code, 'purpose' => $purpose, 'parts' => is_array($parts) ? $parts : ['item' => $parts]] + (in_array($purpose, ['menu', 'card'], true) ? ['source' => 'menu'] : []) + ($latest ? ['version' => $latest] : []) + ($set ? ['change_set_id' => $set] : []), $key);
    ok($saved['valid'], json_encode($saved['issues'], JSON_UNESCAPED_UNICODE));
    $set or call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => $saved['published_version']], $key);

    return $saved;
};
$revision = function (string $place, ?string $section = null, ?int $set = null): string {
    foreach (call('cms_view_place_list', $set ? ['change_set_id' => $set] : [])['items'] as $row) {
        if ($row['place'] === $place && $row['section'] === $section) {
            return $row['revision'];
        }
    }

    return '';
};
$place = fn (array $arguments, ?TestKey $key = null) => call('cms_view_place_set', $arguments + ['place' => 'header', 'revision' => $revision($arguments['place'] ?? 'header', $arguments['section'] ?? null, $arguments['change_set_id'] ?? null)], $key);
$revert = fn (int $set, array $more = [], ?TestKey $key = null) => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true] + $more, $key);
$publish = fn (int $set, ?TestKey $key = null) => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], $key);
$clean = function () { CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]); CmsSiteView::updateAll(['current_version_id' => null], ['cms_site_id' => Fixture::$site->id]); CmsSiteView::deleteAll(['cms_site_id' => Fixture::$site->id]); Yii::$app->cache->flush(); };
$where = fn (array $answer) => array_map(fn ($row) => implode('|', [$row['area'], $row['where'], $row['view'] ?? '—', $row['published_view'] ?? '—', implode(',', $row['except'])]), $answer['areas'] ?? []);
$theme(['header' => 'v1', 'footer' => 'v1']);

test('sarea.views', function () use ($save, $seen) {
    $about = call('cms_view_source_list')['areas'];
    same([['search', 'login', 'mobile-menu', 'cart', 'favorites', 'compare'], true, true], [array_keys($about['parts']), in_array('site.footer_logo', $about['fields'], true), in_array('site.year', $about['fields'], true)]);
    same([], call('cms_view_validate', ['purpose' => 'header', 'parts' => ['item' => str_replace('<sx-block type="menu" view="КОД"></sx-block>', '', $about['example']['item'])]])['issues'], 'пример из ответа верен');
    $saved = $save('head', ['item' => '<header><a href="{{ site.url }}">{{ site.name }}</a></header>', 'css' => '.h{color:red}'], 'header');
    same(['header', 1], [$saved['purpose'], $saved['version']]);
    [$row] = call('cms_view_list', ['purpose' => 'header'])['items'];
    same(['head', 'header', null, 1], [$row['code'], $row['purpose'], $row['source'], $row['published_version']]);
    same('.h{color:red}', call('cms_view_get', ['code' => 'head'])['parts']['css']);
    same(null, $seen(), 'опубликован, но не назначен');
    $codes = fn (array $answer, string $key = 'issues') => array_column($answer[$key] ?? [], 'code');
    $check = fn (string $item, string $purpose = 'header') => call('cms_view_validate', ['purpose' => $purpose, 'parts' => ['item' => $item]]);
    same(['html.open'], $codes($check('<header><div>x</div>')));
    same(['part.unknown'], $codes($check('<header>{% part "basket" %}</header>')));
    same(['area.home'], $codes($check('<header>x</header>'), 'advice'));
    same(['area.policy'], $codes($check('<footer>x</footer>', 'footer'), 'advice'));
    ok(str_contains($check('<header>{% part "text" %}</header>')['issues'][0]['advice'], 'cms_view_source_list'), 'совет ведёт туда, где части названы');
    denied('У шапки и подвала один текст', fn () => call('cms_view_validate', ['purpose' => 'footer', 'parts' => ['item' => 'x', 'wrapper' => 'y']]));
    denied('нет источника', fn () => call('cms_view_validate', ['purpose' => 'header', 'source' => 'menu', 'parts' => ['item' => 'x']]));
    denied('Параметры бывают только у фрагмента', fn () => call('cms_view_validate', ['purpose' => 'header', 'params' => ['a' => 'string'], 'parts' => ['item' => 'x']]));
    denied('назначение — header', fn () => call('cms_view_draft_save', ['code' => 'head', 'purpose' => 'footer', 'version' => 1, 'parts' => ['item' => 'x']]));
    barred('cms.view.script', fn () => call('cms_view_draft_save', ['code' => 'js', 'purpose' => 'header', 'parts' => ['item' => 'x', 'js' => 'alert(1)']]));
});
test('sarea.place', function () use ($save, $place, $seen, $where, $revision, $anna) {
    $before = siteState();
    $check = $place(['view' => 'head', 'check' => true]);
    same(['check', false, ['header|весь сайт|head|—|']], [$check['state'], $check['changed'], $where($check)]);
    same(['главная', 'внутренняя страница', 'страница записи', 'страница без раздела: поиск'], array_column($check['look'], 'why'));
    ok(!array_filter($check['look'], fn ($page) => isset($page['preview']) || !str_starts_with($page['url'], 'http')), 'без набора — обычные адреса');
    ok(str_contains($check['message'], 'cms_change_set_preview'), $check['message']);
    same([null, $before], [$seen(), siteState()], 'проверка ничего не оставила');
    $done = $place(['view' => 'head']);
    same(['published', true, 'шапка всего сайта'], [$done['state'], $done['changed'], $done['title']]);
    ok(str_contains((string) $seen(), '>Сайт site</a></header>'), (string) $seen());
    [$row] = call('cms_view_place_list')['items'];
    same(['header', null, null, null, 'head', true, true, $anna->id], [$row['place'], $row['content'], $row['source'], $row['section'], $row['view'], $row['is_active'], $row['works'], $row['changed_by']['id']]);
    same(false, $place(['view' => 'head'])['changed'], 'повтор');
    // Раздел с подразделами, и в нём — ещё один со своей.
    $save('short', '<header>short <a href="/">x</a></header>');
    $done = $place(['view' => 'short', 'section' => 'blog']);
    same(['header|раздел «Блог» с подразделами|short|head|'], $where($done));
    same(['сам раздел', 'подраздел', 'страница записи'], array_column($done['look'], 'why'));
    same(['Блог', 'Советы'], array_slice(array_column($done['look'], 'name'), 0, 2));
    same([true, true, false], array_map(fn ($dir) => str_contains((string) $seen($dir), 'short'), ['blog', 'blog/tips', 'uslugi']));
    $save('head2', '<header>2 <a href="/">x</a></header>');
    $done = $place(['view' => 'head2']);
    same(['header|весь сайт|head2|head|Блог'], $where($done), 'раздел со своей шапкой назван исключением');
    ok(!array_intersect(['Блог', 'Советы', 'Первая', 'Вторая'], array_column($done['look'], 'name')), json_encode($done['look'], JSON_UNESCAPED_UNICODE));
    $place(['is_active' => false, 'section' => 'blog']);
    same('<header>2 <a href="/">x</a></header>', $seen());
    // Подвал отдельно.
    $save('foot', '<footer>f</footer>', 'footer');
    same(['footer|весь сайт|foot|—|'], $where($place(['place' => 'footer', 'view' => 'foot'])));
    same(['<footer>f</footer>', '<header>2 <a href="/">x</a></header>'], [$seen('blog', 'footer'), $seen()]);
    $place(['is_active' => false]);
    same([null, '<footer>f</footer>'], [$seen(), $seen('blog', 'footer')]);
    $history = call('cms_view_place_list', ['place_id' => $row['id']])['items'];
    same([[3, null], [2, 'head2'], [1, 'head']], array_map(fn ($item) => [$item['version'], $item['view']], $history));
    // «Услуги» — первые по порядку: без исключения на просмотр предложили бы их, а там своя шапка.
    $place(['view' => 'short', 'section' => 'uslugi']);
    $done = $place(['view' => 'head2']);
    ok(!array_intersect(['Услуги', 'Дизайн', 'Третья'], array_column($done['look'], 'name')), json_encode($done['look'], JSON_UNESCAPED_UNICODE));
    foreach ([[], ['section' => 'uslugi']] as $where) { $place($where + ['is_active' => false]); }
});
test('sarea.refusals', function () use ($place, $save, $clean, $seen) {
    $save('head', '<header>h <a href="/">x</a></header>');
    call('cms_view_draft_save', ['code' => 'raw', 'purpose' => 'header', 'parts' => ['item' => 'x']]);
    $save('m', '<i>{{ item.name }}</i>', 'card');
    $before = siteState();
    denied('не шапка', fn () => $place(['view' => 'foot']));
    denied('не подвал', fn () => $place(['view' => 'head', 'place' => 'footer']));
    denied('не шапка', fn () => $place(['view' => 'm']));
    denied('ещё не опубликован', fn () => $place(['view' => 'raw']));
    denied('нет шаблона «net»', fn () => $place(['view' => 'net']));
    denied('У place=header нет ни content, ни source', fn () => $place(['view' => 'head', 'content' => 'news']));
    denied('нет ни content, ни source', fn () => $place(['view' => 'head', 'source' => 'menu']));
    denied('place: page', fn () => $place(['view' => 'head', 'place' => 'sidebar']));
    denied('раздел', fn () => $place(['view' => 'head', 'section' => (string) Fixture::$trees[Fixture::$other->id.'/blog']->id]));
    denied('изменили после того', fn () => call('cms_view_place_set', ['place' => 'header', 'view' => 'head', 'revision' => '9-9']));
    barred('cms.view.write', fn () => $place(['view' => 'head'], keyOf(['cms.view.write'])));
    same($before, siteState(), 'ничего не изменено');
    Yii::$app->params['siteBlocks']['areas'] = false;
    try {
        denied('не включены', fn () => $place(['view' => 'head']));
        denied('не включены', fn () => call('cms_view_draft_save', ['code' => 'new', 'purpose' => 'header', 'parts' => ['item' => 'x']]));
        same(null, call('cms_view_source_list')['areas']);
        denied('не включены', fn () => call('cms_view_preview', ['code' => 'head']));
    } finally {
        unset(Yii::$app->params['siteBlocks']['areas']);
    }
    // Чужой сайт не видит и не назначает.
    $place(['view' => 'head']);
    Fixture::enter(Fixture::$other);
    try {
        same([], call('cms_view_place_list')['items']);
        denied('нет шаблона «head»', fn () => call('cms_view_place_set', ['place' => 'header', 'view' => 'head']));
    } finally {
        Fixture::enter(Fixture::$site);
    }
    $clean();
});
test('sarea.rights', function () use ($place, $save, $clean) {
    // Без права читать записи и разделы их названий и адресов в ответе нет.
    $save('head', '<header>h <a href="/">x</a></header>');
    $names = fn (array $answer) => array_column($answer['look'], 'object');
    same(['cms_tree', 'cms_tree', 'cms_content_element', null], $names($place(['view' => 'head', 'check' => true])));
    same(['cms_tree', 'cms_tree', null], $names($place(['view' => 'head', 'check' => true], keyOf(['cms.content.read']))));
    same([null], $names($place(['view' => 'head', 'check' => true], keyOf(['cms.content.read', 'cms.tree.read']))));
    // Ссылка с черновиками — только тому, кто вправе читать весь набор.
    $set = newSet();
    call('cms_tree_update', ['id' => (int) Fixture::$trees[Fixture::$site->id.'/blog']->id, 'description_full' => 'секрет', 'change_set_id' => $set]);
    $links = fn (array $answer) => array_filter($answer['look'], fn ($page) => isset($page['preview']));
    ok(count($links($place(['view' => 'head', 'change_set_id' => $set]))) === 4, 'ссылки на все страницы');
    $weak = $place(['view' => 'head', 'section' => 'uslugi', 'change_set_id' => $set], keyOf(['cms.tree.read']));
    same([], $links($weak), 'раздел из набора ему не виден — нет и ссылки');
    $clean();
});
test('sarea.set', function () use ($save, $place, $seen, $where, $publish, $revert, $clean) {
    $set = newSet('Шапка');
    $save('sm', '<i>{{ item.name }}</i>', 'card', $set);
    $save('sh', ['item' => '<header><a href="/">1</a><sx-block type="menu" view="sm" limit="1"></sx-block>{% part "mobile-menu" %}</header>', 'css' => '.sh{color:red}'], 'header', $set);
    $save('sf', '<footer><a href="/privacy">1</a></footer>', 'footer', $set);
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, []], [$check['valid'], $check['areas'] ?? []]);
    ok(count(array_filter($check['warnings'], fn ($text) => str_contains($text, 'никуда не назначен'))) === 2, implode("\n", $check['warnings']));
    $before = siteState();
    $draft = $place(['view' => 'sh', 'change_set_id' => $set]);
    same(['draft', true, ['header|весь сайт|sh|—|']], [$draft['state'], $draft['changed'], $where($draft)]);
    ok(str_contains($draft['look'][0]['preview'], PreviewLink::PARAM.'='), 'сразу ссылка с черновиком');
    $place(['view' => 'sh', 'section' => 'blog', 'change_set_id' => $set]);
    $place(['place' => 'footer', 'view' => 'sf', 'change_set_id' => $set]);
    $place(['section' => 'blog', 'is_active' => false, 'change_set_id' => $set]);
    same([$before, null], [siteState(), $seen()], 'сайт прежний');
    same([], call('cms_view_place_list')['items'], 'на сайте мест ещё нет');
    same([['footer', 'sf', true], ['header', 'sh', true], ['header', null, true]], array_map(fn ($row) => [$row['place'], $row['view'], $row['is_draft']], call('cms_view_place_list', ['change_set_id' => $set])['items']));
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, [], ['header|весь сайт|sh|—|', 'footer|весь сайт|sf|—|']], [$check['valid'], $check['warnings'], $where($check)]);
    $links = call('cms_change_set_preview', ['change_set_id' => $set])['links'];
    same(4, count($links), 'главная, внутренняя, запись, поиск');
    ok(str_contains(end($links)['url'], '/~search?') && end($links)['title'] === 'страница без раздела: поиск', json_encode($links, JSON_UNESCAPED_UNICODE));
    $publish($set);
    ok(str_contains((string) $seen(), '<i>') && $seen('blog', 'footer') === '<footer><a href="/privacy">1</a></footer>', (string) $seen());
    $revert($set);
    same([$before, null, null], [siteState(), $seen(), $seen('blog', 'footer')], 'возврат');
    // Без шаблона на сайте и в наборе назначение не выходит.
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'lonely', 'purpose' => 'header', 'parts' => ['item' => '<header>x</header>']]);
    $place(['view' => 'lonely', 'change_set_id' => $set]);
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    ok(!$check['valid'] && str_contains($check['errors'][0]['message'], 'ещё не опубликован'), json_encode($check, JSON_UNESCAPED_UNICODE));
    denied('ещё не опубликован', fn () => $publish($set));
    // Ошибка в шаблоне и чужая правка места.
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'bad', 'purpose' => 'header', 'parts' => ['item' => '<header>'], 'change_set_id' => $set]);
    $place(['view' => 'bad', 'change_set_id' => $set]);
    denied('Ошибки в шаблонах', fn () => $publish($set));
    $save('ok1', '<header>ok1 <a href="/">x</a></header>');
    $set = newSet();
    $place(['view' => 'ok1', 'change_set_id' => $set]);
    $save('ok2', '<header>ok2 <a href="/">x</a></header>');
    $place(['view' => 'ok2']);
    ok(str_contains(denied('уже изменили то', fn () => $publish($set)), 'Анна'), 'назван автор');
    same('<header>ok2 <a href="/">x</a></header>', $seen());
    $clean();
});
test('sarea.effect', function () use ($save, $place, $where, $clean) {
    // Меняется карточка меню или фрагмент, а сменится шапка — ответ это видит.
    $save('m', '<i>{{ item.name }}</i>', 'card');
    call('cms_view_draft_save', ['code' => 'fr', 'purpose' => 'fragment', 'parts' => ['item' => 'f']]);
    call('cms_view_publish', ['code' => 'fr', 'version' => 1, 'current_version' => 0]);
    $save('head', '<header><a href="/">x</a>{% render "fr" %}<sx-block type="menu" view="m"></sx-block>{% part "mobile-menu" %}</header>');
    $place(['view' => 'head']);
    $change = function (string $code, string $purpose, string $text) use ($where) {
        $saved = call('cms_view_draft_save', ['code' => $code, 'purpose' => $purpose, 'version' => 1, 'parts' => ['item' => $text]]);
        $check = call('cms_view_validate', ['code' => $code, 'version' => $saved['version']]);
        $done = call('cms_view_publish', ['code' => $code, 'version' => $saved['version'], 'current_version' => 1]);

        return [$where($check), $where($done)];
    };
    same(array_fill(0, 2, ['header|весь сайт|head|head|']), $change('m', 'card', '<b>{{ item.name }}</b>'), 'карточка меню');
    same(array_fill(0, 2, ['header|весь сайт|head|head|']), $change('fr', 'fragment', 'f2'), 'фрагмент');
    $save('other', '<i>{{ item.name }}</i>', 'card');
    same([], $where(call('cms_view_place_set', ['place' => 'block', 'source' => 'menu', 'view' => 'other'])), 'к шапке не относится');
    // Где стоят шаблоны.
    $usage = fn (string $code) => (fn ($answer) => [array_column($answer['templates'], 'code'), array_column($answer['places'], 'title')])(call('cms_view_usage_list', ['code' => $code]));
    same([['head'], []], $usage('m'), 'карточка — в шапке');
    same([['head'], ['шапка всего сайта']], $usage('fr'), 'фрагмент — и место, до которого он доходит');
    same([[], ['шапка всего сайта']], $usage('head'));
    denied('стоит в шаблонах', fn () => Fixture::page()->views()->setActive(Fixture::page()->views()->find('fr'), false));
    $clean();
});
test('sarea.scripts', function () use ($save, $place, $seen, $publish, $revert, $clean, $theme, $db) {
    $js = scripter();
    $plain = '<header>plain <a href="/">x</a></header>';
    $setup = function () use ($save, $clean, $js, $plain) {
        $clean();
        $save('plain', $plain);
        $save('js', ['item' => $plain, 'js' => 'one()'], 'header', null, $js);
        call('cms_view_draft_save', ['code' => 'frjs', 'purpose' => 'fragment', 'parts' => ['item' => 'f', 'js' => 'two()']], $js);
        call('cms_view_publish', ['code' => 'frjs', 'version' => 1, 'current_version' => 0], $js);
        $save('cardjs', ['item' => '<i>{{ item.name }}</i>', 'js' => 'three()'], 'card', null, $js);
        $save('card', '<i>{{ item.name }}</i>', 'card');
    };
    $setup();
    $before = siteState();
    // Готовый шаблон, фрагмент, карточка, место раздела.
    barred('cms.view.script', fn () => $place(['view' => 'js']));
    barred('cms.view.script', fn () => $place(['view' => 'js', 'section' => 'blog']));
    foreach (['{% render "frjs" %}', '<sx-block type="menu" view="cardjs"></sx-block>'] as $i => $piece) {
        $save("via$i", str_replace('plain', "via$i $piece", $plain));
        barred('cms.view.script', fn () => $place(['view' => "via$i"]));
        $set = newSet();
        $place(['view' => "via$i", 'change_set_id' => $set]);
        barred('cms.view.script', fn () => $publish($set));
        // Тот, что уже стоит, получает скрипт новой редакцией.
        $place(['view' => 'plain', 'section' => 'uslugi']);
        $saved = call('cms_view_draft_save', ['code' => 'plain', 'purpose' => 'header', 'version' => (int) CmsSiteView::findOne(['code' => 'plain', 'cms_site_id' => Fixture::$site->id])->getVersions()->max('version'), 'parts' => ['item' => str_replace('plain', $piece, $plain)]]);
        barred('cms.view.script', fn () => call('cms_view_publish', ['code' => 'plain', 'version' => $saved['version'], 'current_version' => $saved['published_version']]));
        $place(['is_active' => false, 'section' => 'uslugi']);
    }
    same(null, $seen(), 'ничего не вышло');
    ok($place(['view' => 'js'], $js)['changed'], 'с правом можно');
    // Раздел без скрипта прикрывал общий шаблон со скриптом: выключить его — открыть скрипт.
    $setup();
    $place(['view' => 'plain', 'section' => 'blog']);
    $place(['view' => 'js'], $js);
    barred('cms.view.script', fn () => $place(['is_active' => false, 'section' => 'blog']));
    $set = newSet();
    $place(['is_active' => false, 'section' => 'blog', 'change_set_id' => $set]);
    barred('cms.view.script', fn () => $publish($set));
    ok($place(['view' => 'plain'])['changed'], 'убрать скрипт можно без права');
    $place(['is_active' => false, 'section' => 'blog']);
    // Возврат набора, который убрал скрипт.
    $setup();
    $place(['view' => 'js'], $js);
    $set = newSet();
    $place(['view' => 'plain', 'change_set_id' => $set]);
    $publish($set);
    barred('cms.view.script', fn () => $revert($set));
    ok($revert($set, [], $js)['changed'], 'с правом возвращается');
});
test('sarea.custom', function () use ($save, $place, $seen, $publish, $revert, $clean, $theme) {
    // Свой HTML темы и шаблон — разные места: пока стоит шаблон, скрипт в HTML темы скрыт.
    $js = scripter();
    $plain = '<header>plain <a href="/">x</a></header>';
    foreach (['<p>тема</p><script>old()</script>' => true, '<p onclick="old()">тема</p>' => true, '<sx-block type="menu" view="cardjs"></sx-block>' => true, '<p>тема</p>' => false] as $html => $runs) {
        foreach (['header', 'footer'] as $area) {
            $clean();
            $theme([$area => 'custom', "{$area}_custom_html" => $html]);
            $save('cardjs', ['item' => '<i>{{ item.name }}</i>', 'js' => 'three()'], 'card', null, $js);
            $save('plain', $plain, $area);
            $of = ['place' => $area];
            $try = function (callable $do, string $what) use ($runs, $html) {
                $runs ? barred('cms.view.script', $do) : ok((bool) $do(), "$what: $html");
            };
            ok($place($of + ['view' => 'plain'])['changed'], 'спрятать скрипт темы можно без права');
            $try(fn () => $place($of + ['is_active' => false]), 'выключить место');
            // То же набором и возвратом.
            $place($of + ['view' => 'plain'], $js);
            $set = newSet();
            $place($of + ['is_active' => false, 'change_set_id' => $set]);
            $try(fn () => $publish($set), 'набор');
            $clean();
            $save('cardjs', ['item' => '<i>{{ item.name }}</i>', 'js' => 'three()'], 'card', null, $js);
            $set = newSet();
            $save('plain', $plain, $area, $set);
            $place($of + ['view' => 'plain', 'change_set_id' => $set]);
            $publish($set);
            $try(fn () => $revert($set), 'возврат');
            // Место раздела, а у сайта места нет: под ним тоже HTML темы.
            $clean();
            $save('cardjs', ['item' => '<i>{{ item.name }}</i>', 'js' => 'three()'], 'card', null, $js);
            $save('plain', $plain, $area, null, $js);
            $place($of + ['view' => 'plain', 'section' => 'blog'], $js);
            $try(fn () => $place($of + ['section' => 'blog', 'is_active' => false]), 'раздел');
        }
    }
    // Блок в HTML темы без view: карточку даёт место, и скрипт у неё тот же.
    $clean();
    $theme(['header' => 'custom', 'header_custom_html' => '<sx-block type="menu"></sx-block>']);
    $save('cardjs', ['item' => '<i>{{ item.name }}</i>', 'js' => 'three()'], 'card', null, $js);
    call('cms_view_place_set', ['place' => 'block', 'source' => 'menu', 'view' => 'cardjs'], $js);
    $save('plain', $plain);
    $place(['view' => 'plain']);
    barred('cms.view.script', fn () => $place(['is_active' => false]));
    // В обратную сторону: HTML темы со скриптом, шаблон — с другим.
    $clean();
    $theme(['header' => 'custom', 'header_custom_html' => '<script>old()</script>']);
    $save('js', ['item' => $plain, 'js' => 'new()'], 'header', null, $js);
    barred('cms.view.script', fn () => $place(['view' => 'js']));
    // Не custom: HTML остался в настройках, но его никто не выводит.
    $clean();
    $theme(['header' => 'v1', 'header_custom_html' => '<script>old()</script>']);
    $save('plain', $plain);
    $place(['view' => 'plain']);
    ok($place(['is_active' => false])['changed'], 'HTML не выводится');
    // Набор сам чистит HTML темы: судим о том, что получится.
    $record = $theme(['header' => 'custom', 'header_custom_html' => '<script>old()</script><p>x</p>']);
    $place(['view' => 'plain']);
    $set = newSet();
    call('cms_theme_update', ['id' => (int) $record->id, 'config' => ['header_custom_html' => '<p>x</p>'], 'change_set_id' => $set]);
    $place(['is_active' => false, 'change_set_id' => $set]);
    ok($publish($set)['changed'], 'скрипта на странице не появится');
    barred('cms.view.script', fn () => $revert($set, ['except' => []]));
    same('<p>x</p>', stored('cms_theme', (int) $record->id, 'header_custom_html'));
    $clean();
    $theme(['header' => 'v1', 'footer' => 'v1']);
});
test('sarea.preview', function () use ($save, $clean, $anna) {
    $save('m', '<i>{{ item.name }}</i>', 'card');
    $save('head', ['item' => '<header><b>{{ section.name }}|{{ page.kind }}</b>{% part "login" %}{% part "search" %}<sx-block type="menu" view="m"></sx-block></header>', 'css' => '.h{color:red}']);
    $clear = fn (array $answer) => preg_replace(['~ data-sx-[a-z]+(="[^"]*")?~', '~</?span[^>]*>~'], '', $answer['html']['text']);
    $state = siteState();
    Yii::$app->user->setIdentity($anna);
    $shown = call('cms_view_preview', ['code' => 'head']);
    same(['ok', null, '.h{color:red}'], [$shown['status'], $shown['page'], trim($shown['css']['text'])]);
    ok(str_contains($clear($shown), '<b>|other</b>') && str_contains($clear($shown), 'sx-part-login--guest') && !str_contains($clear($shown), 'login--user'), $clear($shown));
    // И без API: просмотр шапки гостевой сам по себе, кто бы ни вошёл.
    $view = Fixture::page()->views()->find('head');
    $direct = Fixture::page()->withDrafts([(int) $view->id => (int) $view->getVersions()->max('id')])->areaPreview('header', ['id' => (int) $view->id, 'code' => 'head', 'source' => '', 'purpose' => 'header', 'version' => (int) $view->getVersions()->max('id'), 'active' => true]);
    ok(str_contains($direct->html, 'sx-part-login--guest'), $direct->message.$direct->html);
    $tree = Fixture::$trees[Fixture::$site->id.'/blog'];
    $shown = call('cms_view_preview', ['code' => 'head', 'page' => ['object' => 'cms_tree', 'id' => (int) $tree->id]]);
    ok(str_contains($clear($shown), '<b>Блог|section</b>') && $shown['page']['name'] === 'Блог', $clear($shown));
    $shown = call('cms_view_preview', ['code' => 'head', 'page' => ['object' => 'cms_content_element', 'id' => Fixture::$ids['first']]]);
    ok(str_contains($clear($shown), '<b>Блог|record</b>'), $clear($shown));
    denied('открытой посетителю', fn () => call('cms_view_preview', ['code' => 'head', 'page' => ['object' => 'cms_tree', 'id' => (int) Fixture::$trees[Fixture::$site->id.'/blog/hidden']->id]]));
    // Черновик с ошибкой: на сайте осталась бы шапка темы.
    $saved = call('cms_view_draft_save', ['code' => 'head', 'purpose' => 'header', 'version' => 1, 'parts' => ['item' => '<header><div>']]);
    $shown = call('cms_view_preview', ['code' => 'head', 'version' => $saved['version']]);
    same(['error', 'page.html', '', ['html.open']], [$shown['status'], $shown['reason'], $shown['html']['text'], array_values(array_unique(array_column($shown['issues'], 'code')))]);
    ok(str_contains($shown['message'], 'то, что выводит тема'), $shown['message']);
    same($state, siteState(), 'сайт прежний');
    // Шаблон набора вместе с его карточкой.
    $set = newSet();
    $save('m2', '<u>{{ item.name }}</u>', 'card', $set);
    $save('head2', '<header><a href="/">x</a><sx-block type="menu" view="m2"></sx-block></header>', 'header', $set);
    ok(str_contains($clear(call('cms_view_preview', ['code' => 'head2', 'change_set_id' => $set])), '<u>Услуги</u>'), 'карточка из набора');
    $clean();
});
test('sarea.links', function () use ($save, $place) {
    // Любая страница сайта по ссылке просмотра; чужой адрес — отказ.
    $save('head', '<header>h <a href="/">x</a></header>');
    $set = newSet();
    $place(['view' => 'head', 'change_set_id' => $set]);
    $url = Fixture::$site->url;
    $link = fn (string $address, array $more = []) => call('cms_change_set_preview', ['change_set_id' => $set, 'url' => $address] + $more)['links'];
    foreach (['/~search?q=%D0%BE%D0%BA%D0%BD%D0%B0' => '/~search?q=%D0%BE%D0%BA%D0%BD%D0%B0&', '/~login' => '/~login?', "$url/net-takoy#низ" => '/net-takoy?', '/' => '/?'] as $address => $start) {
        [$one] = $links = $link($address);
        same(1, count($links));
        ok(str_starts_with($one['url'], $url.$start.PreviewLink::PARAM.'='), $one['url']);
        parse_str((string) parse_url($one['url'], PHP_URL_QUERY), $query);
        ok(PreviewLink::verify($query[PreviewLink::PARAM], explode($url, $one['url'])[1], (int) Fixture::$site->id) !== null, 'подпись подходит этой странице');
    }
    foreach (['//evil.test/', '/\\evil.test', 'https://evil.test/', "$url.evil.test/", 'uslugi', "/a\nb", '/a b', 'javascript:alert(1)', '/\\/evil.test', "/x\x00"] as $address) {
        denied('страница этого сайта', fn () => $link($address));
    }
    denied('а не ссылка просмотра', fn () => $link('/?'.PreviewLink::PARAM.'=1'));
    denied('Или url, или object', fn () => $link('/', ['object' => 'cms_tree', 'id' => 1]));
});
test('sarea.project', function () use ($save, $place, $clean, $where) {
    // Шапку выводит файл проекта: и назначение, и проверка набора говорят это прямо.
    $clean();
    $save('head', '<header>h <a href="/">x</a></header>');
    $view = Yii::$app->view;
    $dir = sys_get_temp_dir().'/sx-api-'.getmypid();
    @mkdir($dir, 0777, true);
    file_put_contents("$dir/header.php", '<header>проект</header>');
    [$themes, $theme, $force] = [$view->themes, $view->theme, $view->forceThemeId];
    $view->themes = ['own' => ['class' => yii\base\Theme::class, 'pathMap' => ['@app/views' => [$dir, '@skeeks/cms/themes/unify/views']]]] + $themes;
    $view->forceThemeId = 'own';
    try {
        foreach ([$place(['view' => 'head', 'check' => true]), $place(['view' => 'head'])] as $answer) {
            ok(str_contains($answer['warnings'][0] ?? '', 'выводит файл проекта') && str_contains($answer['warnings'][0], "siteArea('header')"), json_encode($answer, JSON_UNESCAPED_UNICODE));
        }
        ok(str_contains(skeeks\siteblocks\services\PlaceStore::areaNote('header'), 'выводит файл проекта'), 'и строка в настройках');
        $place(['is_active' => false]);
        $set = newSet();
        ok(str_contains($place(['view' => 'head', 'change_set_id' => $set])['warnings'][0] ?? '', 'выводит файл проекта'), 'черновик');
        $check = call('cms_change_set_validate', ['change_set_id' => $set]);
        ok($check['valid'] && str_contains(implode(' ', $check['warnings']), 'выводит файл проекта'), json_encode($check, JSON_UNESCAPED_UNICODE));
        ok(!isset($place(['place' => 'footer', 'view' => null, 'is_active' => false, 'change_set_id' => $set])['warnings']), 'выключенному месту предупреждение ни к чему');
    } finally {
        [$view->themes, $view->theme, $view->forceThemeId] = [$themes, $theme, $force];
        exec('rm -rf '.escapeshellarg($dir));
    }
    $clean();
});
test('sarea.note', function () use ($save, $place, $clean, $theme) {
    $theme(['header' => 'v1', 'footer' => 'v1']);
    $hint = fn (string $area) => skeeks\cms\models\CmsTheme::findActiveForSite(Fixture::$site->id)->objectTheme->getConfigFormModelData()['attributeHints'][$area] ?? null;
    Fixture::page();
    same([null, 'Нижняя часть сайта'], [$hint('header'), $hint('footer')], 'мест нет — форма прежняя');
    $save('head', '<header>h <a href="/">x</a></header>');
    CmsSiteView::updateAll(['name' => 'Летняя <b>шапка</b>'], ['code' => 'head', 'cms_site_id' => Fixture::$site->id]);
    $place(['view' => 'head']);
    Fixture::page();
    same('Шапку выводит шаблон сайта «Летняя &lt;b&gt;шапка&lt;/b&gt;».', $hint('header'));
    $save('foot', '<footer>f</footer>', 'footer');
    $place(['place' => 'footer', 'view' => 'foot', 'section' => 'blog']);
    Fixture::page();
    same('Нижняя часть сайта. Подвал выводит тема, в разделе «Блог» — шаблон сайта «foot».', $hint('footer'));
    CmsSiteView::updateAll(['is_active' => 0], ['code' => 'foot', 'cms_site_id' => Fixture::$site->id]);
    Fixture::page();
    ok(str_contains($hint('footer'), 'тема (шаблон «foot» не работает)'), $hint('footer'));
    $clean();
});
