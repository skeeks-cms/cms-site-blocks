<?php
// Инструменты cms_view_* и прежние инструменты с change_set_id: черновики, повтор, чужая правка, права, чужой сайт.
require_once __DIR__.'/key.php';
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteChangeSetItem, CmsSiteView, CmsSiteViewVersion};

person();
$theme = theme();
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$first = Fixture::$ids['first'];
Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['description_full' => "<h1>Блог</h1>\n<p>Цена: 100</p>"], ['id' => $blog])->execute();
$card = fn (array $more = []) => $more + ['code' => 'post', 'source' => 'content', 'with' => ['content' => Fixture::$news->code], 'parts' => ['item' => '<li>{{ item.name }}</li>', 'wrapper' => '<ul>{{ items }}</ul>']];

test('api.tools', function () {
    $tools = Yii::$app->cmsMcp->getTools();
    foreach (['cms_view_source_list', 'cms_view_source_get', 'cms_view_list', 'cms_view_get', 'cms_view_version_list', 'cms_view_draft_save', 'cms_view_validate', 'cms_view_preview', 'cms_view_publish', 'cms_view_usage_list', 'cms_site_asset_get', 'cms_site_asset_save',
        'cms_change_set_list', 'cms_change_set_save', 'cms_change_set_diff', 'cms_change_set_validate', 'cms_change_set_preview', 'cms_change_set_publish'] as $name) {
        ok(isset($tools[$name]), "есть $name");
    }
    same([], preg_grep('~(view|change_set).*(delete|remove)|(delete|remove).*(view|change_set)~', array_keys($tools)), 'удаления нет');
    foreach (['cms-mcp', 'cms-rest-api'] as $resource) {
        same([], array_diff(['cms.view.read', 'cms.view.write', 'cms.view.script'], Yii::$app->oauth2Server->resources[$resource]['scopes']), "права объявлены в $resource");
    }
});
test('api.sources', function () {
    same([], array_diff(['content', 'section', 'menu', 'contacts'], array_column(call('cms_view_source_list')['items'], 'source')));
    $source = call('cms_view_source_get', ['source' => 'content', 'with' => ['content' => Fixture::$news->code]]);
    ok(isset($source['fields']['item.name'], $source['fields']['item.props.city'], $source['params']['limit'], $source['functions']['thumb']), 'поля, параметры и функции');
    denied('content, section, menu, contacts', fn () => call('cms_view_source_get', ['source' => 'users']));
});
test('api.draft', function () use ($card) {
    $before = siteState();
    $made = call('cms_view_draft_save', $card());
    same(['draft', 1, 0, true, false], [$made['state'], $made['version'], $made['published_version'], $made['valid'], $made['already_saved']]);
    $again = call('cms_view_draft_save', $card());
    same([1, true], [$again['version'], $again['already_saved']], 'повтор создания');
    denied('уже есть, последняя редакция — 1', fn () => call('cms_view_draft_save', $card(['parts' => ['item' => 'другое']])));
    $edit = ['code' => 'post', 'version' => 1, 'parts' => ['item' => '<li><b>{{ item.name }}</b></li>'], 'note' => 'жирнее'];
    same(2, call('cms_view_draft_save', $edit)['version']);
    same([2, true], (fn ($r) => [$r['version'], $r['already_saved']])(call('cms_view_draft_save', $edit)), 'повтор правки редакций не плодит');
    same('<ul>{{ items }}</ul>', call('cms_view_get', ['code' => 'post', 'version' => 2])['parts']['wrapper'], 'часть, которой нет в вызове, осталась');
    denied('появилась редакция 2', fn () => call('cms_view_draft_save', ['parts' => ['item' => 'x']] + $edit));
    same(3, call('cms_view_draft_save', ['parts' => ['item' => '<li>{{ item.url }}</li>'], 'latest_version' => 2] + $edit)['version'], 'о ней знают и идут мимо');
    same(3, (int) CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => CmsSiteView::find()->select('id')->andWhere(['code' => 'post', 'cms_site_id' => Fixture::$site->id])])->count());
    ok(siteState() !== $before, 'шаблон появился');
    same(null, CmsSiteView::findOne(['code' => 'post', 'cms_site_id' => Fixture::$site->id])->current_version_id, 'но не опубликован');
    same([3, 2, 1], array_column(call('cms_view_version_list', ['code' => 'post'])['items'], 'version'));
});
test('api.draft.refusals', function () use ($card) {
    barred('cms.view.script', fn () => call('cms_view_draft_save', $card(['code' => 'js', 'parts' => ['item' => 'x', 'js' => 'alert(1)']])));
    foreach (['header' => 'шапка', 'footer' => 'подвал'] as $purpose => $name) {
        denied("«{$name}» нет источника данных", fn () => call('cms_view_draft_save', $card(['code' => 'p', 'purpose' => $purpose])));
    }
    denied('purpose: card', fn () => call('cms_view_draft_save', $card(['code' => 'p', 'purpose' => 'shared'])));
    denied('Нет таких параметров: verson', fn () => call('cms_view_draft_save', $card(['verson' => 1])));
    denied('Нет такой части', fn () => call('cms_view_draft_save', $card(['code' => 'p', 'parts' => ['itme' => 'x']])));
    denied('больше', fn () => call('cms_view_draft_save', $card(['code' => 'p', 'parts' => ['item' => str_repeat('x', 65537)]])));
    denied('источник — content', fn () => call('cms_view_draft_save', ['code' => 'post', 'source' => 'menu', 'version' => 3, 'parts' => ['item' => 'x']]));
    same(0, (int) CmsSiteView::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'code' => ['p', 'js']])->count(), 'отказ ничего не оставил');
});
test('api.validate', function () use ($card) {
    // все ошибки сразу, у каждой часть, строка и совет
    $item = "<p onclick=\"x()\">{{ item.nmae }}</p>\n<a href=\"javascript:1\">x</a>\n{% capture a %}1{% endcapture %}\n<div style=\"{{ item.name }}\">\n{{ item.name | shout }}</div>\n<script>if (a<b) {}</script>";
    $result = call('cms_view_validate', $card(['parts' => ['item' => $item, 'wrapper' => '<ul></ul>', 'css' => "@import 'x';\n.a{background:url(http://e.vil/x)}"]]));
    same(false, $result['valid']);
    $found = array_map(fn ($issue) => "{$issue['part']}:{$issue['line']} {$issue['code']}", $result['issues']);
    sort($found);
    same(['css:1 css.import', 'css:2 css.url', 'item:1 field.unknown', 'item:1 html.handler', 'item:2 html.url', 'item:3 tag.forbidden', 'item:4 output.style', 'item:5 filter.unknown', 'item:6 html.tag', 'wrapper: view.items'], $found);
    ok(count(array_filter($result['issues'], fn ($issue) => isset($issue['advice']))) >= 7, 'советы');
    same(true, call('cms_view_validate', ['code' => 'post', 'version' => 1])['valid']);
    same(false, call('cms_view_draft_save', $card(['code' => 'bad', 'parts' => ['item' => '{{ item.no }}']]))['valid'], 'черновик с ошибкой сохраняется и говорит о ней');
    denied('не опубликована', fn () => call('cms_view_publish', ['code' => 'bad', 'version' => 1, 'current_version' => 0]));
});
test('api.publish', function () {
    denied('Нужен параметр current_version', fn () => call('cms_view_publish', ['code' => 'post', 'version' => 1]));
    $done = call('cms_view_publish', ['code' => 'post', 'version' => 1, 'current_version' => 0]);
    same(['published', true], [$done['state'], $done['changed']]);
    same('<ul><li>Третья</li></ul>', show(block(news('view="post" ids="'.Fixture::$ids['third'].'"'))));
    same(false, call('cms_view_publish', ['code' => 'post', 'version' => 1, 'current_version' => 0])['changed'], 'повтор');
    denied('уже другая редакция', fn () => call('cms_view_publish', ['code' => 'post', 'version' => 2, 'current_version' => 0]));
    same(1, call('cms_view_get', ['code' => 'post'])['version'], 'без номера — та, что на сайте');
});
test('api.preview', function () {
    $before = siteState();
    $with = ['content' => Fixture::$news->code, 'ids' => (string) Fixture::$ids['first']];
    $shown = call('cms_view_preview', ['code' => 'post', 'version' => 2, 'with' => $with]);
    ok($shown['status'] === 'ok' && str_contains($shown['html']['text'], '<b>Первая</b>'), 'черновик: '.$shown['html']['text']);
    same('empty', call('cms_view_preview', ['code' => 'post', 'version' => 2, 'with' => ['limit' => '1', 'section' => 'uslugi/design', 'content' => Fixture::$news->code]])['status']);
    same(['field.unknown'], array_column(call('cms_view_preview', ['code' => 'bad', 'version' => 1, 'with' => $with])['issues'], 'code'), 'показ опечатку в поле не видит, проверка — да');
    call('cms_view_draft_save', ['code' => 'bad', 'version' => 1, 'parts' => ['item' => '<script>{{ item.name }}']]);
    $error = call('cms_view_preview', ['code' => 'bad', 'version' => 2, 'with' => $with]);
    same(['error', 'html.tag', ''], [$error['status'], $error['reason'], $error['html']['text']]);
    same(['off', 'ok'], [call('cms_view_preview', ['code' => 'post', 'version' => 2, 'with' => $with + ['from' => '2040-01-01']])['status'], call('cms_view_preview', ['code' => 'post', 'version' => 2, 'at' => '2040-01-02', 'with' => $with + ['from' => '2040-01-01']])['status']]);
    same($before, siteState());
});
test('api.fragment', function () use ($card) {
    $made = call('cms_view_draft_save', ['code' => 'btn', 'purpose' => 'fragment', 'parts' => ['item' => '<i class="btn">{{ text }}</i>', 'css' => '.btn{color:red}'], 'params' => ['text' => 'string']]);
    same([true, 'fragment'], [$made['valid'], $made['purpose']]);
    $shown = call('cms_view_preview', ['code' => 'btn', 'values' => ['text' => '<b>']]);
    same('<i class="btn">&lt;b&gt;</i>', $shown['html']['text']);
    call('cms_view_publish', ['code' => 'btn', 'version' => 1, 'current_version' => 0]);
    call('cms_view_draft_save', $card(['code' => 'withbtn', 'parts' => ['item' => '{% render "btn", text: item.name %}']]));
    call('cms_view_publish', ['code' => 'withbtn', 'version' => 1, 'current_version' => 0]);
    call('cms_view_draft_save', ['code' => 'btn', 'version' => 1, 'parts' => [], 'params' => ['label' => 'string'], 'parts' => ['item' => '{{ label }}']]);
    denied('сломались бы шаблоны: «withbtn»', fn () => call('cms_view_publish', ['code' => 'btn', 'version' => 2, 'current_version' => 1]));
});
test('api.usage', function () use ($blog, $theme) {
    byHand('cms_tree', $blog, 'description_short', '<!-- <sx-block view="withbtn"> --> слово withbtn <sx-block type="content" view="withbtn"></sx-block>');
    $usage = call('cms_view_usage_list', ['code' => 'btn']);
    same(['withbtn'], array_column($usage['templates'], 'code'));
    same([[$blog, 'description_short', 1]], array_map(fn ($page) => [$page['id'], $page['field'], $page['blocks']], $usage['pages']), 'комментарий и слово — не блок');
    same([[], 1], (fn ($r) => [$r['pages'], $r['hidden_pages']])(call('cms_view_usage_list', ['code' => 'btn'], keyOf(['cms.tree.read']))), 'без права на разделы их названий нет');
});
test('api.draftset', function () use ($blog, $first, $theme) {
    // прежние инструменты с change_set_id меняют черновик, без него — сайт
    $before = siteState();
    $set = newSet();
    $patch = ['object' => 'cms_tree', 'id' => $blog, 'field' => 'description_full', 'edits' => [['old' => 'Цена: 100', 'new' => 'Цена: 120']], 'change_set_id' => $set];
    $one = call('cms_html_patch', $patch);
    same(['draft', true, false], [$one['state'], $one['changed'], $one['already_applied']]);
    same([true, 2], [call('cms_html_patch', $patch)['already_applied'], setState($set)], 'повтор ничего не меняет');
    call('cms_html_patch', ['edits' => [['old' => 'Цена: 120', 'new' => 'Цена: 130']], 'revision' => $one['items'][0]['revision']] + $patch);
    denied('черновик этого текста, и он не такой', fn () => call('cms_html_patch', ['edits' => [['old' => 'Цена', 'new' => 'Стоимость']], 'revision' => $one['items'][0]['revision']] + $patch));
    denied('такого куска в тексте нет', fn () => call('cms_html_patch', ['edits' => [['old' => 'Цена: 100', 'new' => 'x']]] + $patch));
    same('draft', call('cms_content_element_update', ['id' => $first, 'attributes' => ['description_short' => 'Новый анонс'], 'change_set_id' => $set])['state']);
    same('draft', call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => '.a{color:blue}'], 'unset' => ['footer_custom_html'], 'change_set_id' => $set])['state']);
    denied('change_set_state не передан', fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => 'целиком', 'change_set_id' => $set]));
    same('draft', call('cms_tree_update', ['id' => $blog, 'description_full' => 'целиком', 'change_set_id' => $set, 'change_set_state' => setState($set)])['state']);
    same($before, siteState(), 'сайт прежний');
    same('published', call('cms_html_patch', array_diff_key($patch, ['change_set_id' => 1]))['state'], 'без набора — сразу на сайте');
    same('published', call('cms_tree_update', ['id' => $blog, 'description_short' => 'x'])['state']);
    same('published', call('cms_content_element_update', ['id' => $first, 'description_short' => 'x'])['state']);
    same('published', call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => '.a{color:red}']])['state']);
});
test('api.draftset.fields', function () use ($blog, $first, $theme) {
    $before = siteState();
    $set = newSet();
    foreach ([
        ['cms_tree_update', ['id' => $blog, 'description_full' => 'a', 'name' => 'Имя'], 'name'],
        ['cms_tree_update', ['id' => $blog, 'description_full' => 'a', 'publish' => false], 'publish'],
        ['cms_tree_update', ['id' => $blog, 'attributes' => ['description_full' => 'a', 'view_file' => 'x']], 'Шаблона страницы «x»'],
        ['cms_content_element_update', ['id' => $first, 'description_full' => 'a', 'properties' => ['city' => 'x']], 'properties'],
        ['cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => 'a', 'header' => 'v1']], 'header'],
        ['cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => 'a'], 'unset' => ['footer_bg_color']], 'footer_bg_color'],
        ['cms_html_patch', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'description_full', 'edits' => [['old' => 'а', 'new' => 'б']], 'publish' => true], 'publish'],
    ] as [$tool, $arguments, $field]) {
        denied($field, fn () => call($tool, $arguments + ['change_set_id' => $set]));
    }
    denied('в набор не входит', fn () => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'name', 'edits' => [['old' => 'Блог', 'new' => 'x']], 'change_set_id' => $set]));
    same([0, $before], [(int) CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set])->count(), siteState()], 'ничего не записано ни в набор, ни на сайт');
});
test('api.unknown', function () {
    // каждый инструмент, который change_set_id не знает, отказывает до выполнения
    $before = siteState();
    $set = newSet();
    $every = new class { public $client_id = 7; public $client; public function hasScope($scope) { return true; } };
    $known = ['cms_html_patch', 'cms_tree_update', 'cms_content_element_update', 'cms_theme_update', 'cms_view_draft_save', 'cms_view_validate', 'cms_view_preview', 'cms_site_asset_save', 'cms_change_set_save', 'cms_change_set_diff', 'cms_change_set_validate', 'cms_change_set_preview', 'cms_change_set_publish',
        'cms_section_list', 'cms_section_get', 'cms_section_save', 'cms_section_order', 'cms_section_split', 'cms_view_place_list', 'cms_view_place_set'];
    $refused = 0;
    foreach (Yii::$app->cmsMcp->getTools() as $name => $tool) {
        $knows = isset(((array) $tool->getInputSchema()['properties'])['change_set_id']);
        same(in_array($name, $known, true), $knows, "$name: change_set_id в схеме");
        if (!$knows) {
            denied('не работает с набором изменений', fn () => Yii::$app->cmsMcp->executeTool($name, ['id' => 1, 'change_set_id' => $set], $every));
            $refused++;
        }
    }
    ok($refused > 100, "проверено $refused");
    foreach ([['changeSetId' => $set], ['CHANGE_SET_ID' => $set], ['attributes' => ['change_set_id' => $set]], ['change-set-id' => $set]] as $wrong) {
        denied('только на верхнем уровне', fn () => call('cms_tree_update', ['id' => 1, 'description_full' => 'x'] + $wrong));
    }
    foreach ([null, 0, '', '0', 'x', [], true, -1] as $empty) {
        denied('номер набора', fn () => call('cms_tree_update', ['id' => 1, 'description_full' => 'x', 'change_set_id' => $empty]));
    }
    same($before, siteState());
});
test('api.unknown.without', function () {
    // без пакета блоков параметра в схеме нет, а переданный — отказ
    $mcp = new skeeks\cms\mcp\McpComponent(['toolProviders' => Yii::$app->cmsMcp->toolProviders, 'paramsKey' => 'нет', 'enableApiLogging' => false]);
    ok(!isset($mcp->getTools()['cms_view_list']) && !isset($mcp->getTool('cms_tree_update')->getInputSchema()['properties']['change_set_id']), 'нет ни инструментов, ни параметра');
    denied('не работает с набором изменений', fn () => $mcp->executeTool('cms_tree_update', ['id' => 1, 'change_set_id' => 1], keyOf()));
});
test('api.rights', function () use ($blog, $first, $theme) {
    $set = newSet();
    $draft = [
        'cms.view.write' => fn ($key) => call('cms_view_draft_save', ['code' => 'post', 'version' => 1, 'latest_version' => 3, 'parts' => ['item' => '<li>{{ item.id }}</li>'], 'change_set_id' => $set], $key),
        'cms.tree.write' => fn ($key) => call('cms_tree_update', ['id' => $blog, 'description_full' => 'права', 'change_set_id' => $set], $key),
        'cms.content.write' => fn ($key) => call('cms_html_patch', ['object' => 'cms_content_element', 'id' => $first, 'field' => 'description_full', 'edits' => [['old' => 'Полный', 'new' => 'Весь']], 'change_set_id' => $set], $key),
        'cms.theme.write' => fn ($key) => call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => '.r{color:red}'], 'change_set_id' => $set], $key),
    ];
    $forbidden = function (string $right, callable $do) {
        try {
            $do();
        } catch (yii\web\ForbiddenHttpException $error) {
            ok(str_contains($error->getMessage(), $right), $error->getMessage());

            return;
        }
        throw new Exception("пропустило без $right");
    };
    foreach ($draft as $right => $do) {
        $forbidden($right, fn () => $do(keyOf([$right])));
    }
    same(0, (int) CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set])->count());
    // И сама служба: её зовут не только через API.
    $sets = new skeeks\siteblocks\changes\ChangeSets(Fixture::page(), (int) Fixture::$site->id, new skeeks\siteblocks\changes\Access(fn (string $right) => $right !== 'cms.tree.write'));
    $forbidden('cms.tree.write', fn () => $sets->put($set, 'cms_tree', $blog, ['description_full' => 'мимо API'], null));
    foreach ($draft as $do) {
        $do(keyOf());
    }
    $before = siteState();
    foreach (array_keys($draft) as $right) {
        $forbidden($right, fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], keyOf([$right])));
        $forbidden($right, fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'close' => true], keyOf([$right])));
        $read = str_replace('write', 'read', $right);
        $forbidden($read, fn () => call('cms_change_set_preview', ['change_set_id' => $set], keyOf([$read])));
        $forbidden($read, fn () => call('cms_change_set_validate', ['change_set_id' => $set], keyOf([$read])));
        $items = call('cms_change_set_diff', ['change_set_id' => $set], keyOf([$read]))['items'];
        $hidden = array_values(array_filter($items, fn ($item) => !empty($item['hidden'])));
        ok(count($items) === 4 && count($hidden) === 1 && !isset($hidden[0]['title'], $hidden[0]['changes']), "$read: предмет скрыт");
        $forbidden($read, fn () => call('cms_change_set_diff', ['change_set_id' => $set, 'item' => $hidden[0]['item']], keyOf([$read])));
    }
    same($before, siteState());
    publishSet($set);
    foreach (array_keys($draft) as $right) {
        $forbidden($right, fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], keyOf([$right])));
    }
    same(true, call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true])['changed']);
});
test('api.names', function () use ($blog, $first, $theme) {
    // ключ, которому предмет читать нельзя, не узнаёт о нём ни из одного отказа и ответа
    Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['name' => 'ТАЙНА'], ['id' => $blog])->execute();
    $hidden = function (string $text): void {
        ok(!str_contains($text, 'ТАЙНА') && !str_contains($text, 'description_full') && !preg_match('~#'.Fixture::$trees[Fixture::$site->id.'/blog']->id.'\\b~', $text) && !str_contains($text, 'Испытаний'), $text);
    };
    $blind = keyOf(['cms.tree.read']); // менять может, читать — нет
    $set = newSet();
    $state = setState($set);
    call('cms_tree_update', ['id' => $blog, 'description_full' => 'черновик', 'change_set_id' => $set]);
    foreach ([$blind, new TestKey(['cms.view.read', 'cms.view.write'])] as $key) {
        $hidden(denied('изменили после того', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => $state, 'name' => 'x'], $key)));
    }
    ok(str_contains(denied('изменили после того', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => $state, 'name' => 'x'])), 'ТАЙНА'), 'а с правом — узнаёт');
    try {
        call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], new TestKey(['cms.view.read', 'cms.view.write']));
        throw new Exception('опубликовано без права');
    } catch (yii\web\ForbiddenHttpException $error) {
        $hidden($error->getMessage());
    }
    byHand('cms_tree', $blog, 'description_full', 'чужая правка');
    $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set])->id;
    $hidden(denied('не опубликован', fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], $blind)));
    $hidden(denied('ещё раз', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item, 'published_revision' => 'x']], $blind)));
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item, 'published_revision' => Yii::$app->siteRevisions->state(skeeks\cms\models\CmsTree::findOne($blog))['description_full']['revision']]]);
    publishSet($set);
    byHand('cms_tree', $blog, 'description_full', 'ещё правка');
    $answer = call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], $blind);
    same(1, count($answer['later_changes']));
    $hidden(json_encode($answer['later_changes'], JSON_UNESCAPED_UNICODE));
    // страница вне набора, где стоит снимаемый шаблон
    $fresh = newSet();
    call('cms_view_draft_save', ['code' => 'fresh', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}'], 'change_set_id' => $fresh]);
    publishSet($fresh);
    byHand('cms_tree', $blog, 'description_full', block(news('view="fresh"')));
    $answer = call('cms_change_set_publish', ['change_set_id' => $fresh, 'revert' => true], $blind);
    same(1, count($answer['warnings']));
    $hidden($answer['warnings'][0]);
    // ошибки шаблонов — тому, кто может их читать
    $bad = newSet();
    call('cms_view_draft_save', ['code' => 'secret-code', 'source' => 'content', 'parts' => ['item' => '{{ item.no }}'], 'change_set_id' => $bad]);
    ok(!str_contains(denied('Ошибки в шаблонах', fn () => call('cms_change_set_publish', ['change_set_id' => $bad, 'change_set_state' => setState($bad)], keyOf(['cms.view.read']))), 'secret-code'), 'код шаблона');
});
test('api.foreign', function () use ($blog) {
    $set = newSet();
    call('cms_tree_update', ['id' => $blog, 'description_full' => 'свой черновик', 'change_set_id' => $set]);
    $alien = Fixture::$trees[Fixture::$other->id.'/blog']->id;
    denied('такого номера нет', fn () => call('cms_tree_update', ['id' => $alien, 'description_full' => 'x', 'change_set_id' => $set]));
    denied('такого номера нет', fn () => call('cms_content_element_update', ['id' => Fixture::$ids['foreign'], 'description_full' => 'x', 'change_set_id' => $set]));
    denied('только с сайтом, к которому обращён', fn () => call('cms_view_list', ['cms_site_id' => Fixture::$other->id]));
    Fixture::enter(Fixture::$other);
    try {
        foreach (['cms_view_get', 'cms_view_version_list', 'cms_view_usage_list', 'cms_view_preview', 'cms_view_validate'] as $tool) {
            denied('нет шаблона', fn () => call($tool, ['code' => 'post']));
        }
        denied('нет шаблона', fn () => call('cms_view_publish', ['code' => 'post', 'version' => 1, 'current_version' => 1]));
        same([0, 0], [call('cms_view_list')['total'], call('cms_change_set_list')['total']]);
        foreach ([['cms_change_set_diff', []], ['cms_change_set_validate', []], ['cms_change_set_preview', []], ['cms_change_set_publish', ['change_set_state' => 2]], ['cms_change_set_publish', ['revert' => true]], ['cms_change_set_save', ['change_set_state' => 2, 'close' => true]],
            ['cms_tree_update', ['id' => $alien, 'description_full' => 'x']]] as [$tool, $arguments]) {
            denied('на этом сайте нет', fn () => call($tool, ['change_set_id' => $set] + $arguments));
        }
    } finally {
        Fixture::enter(Fixture::$site);
    }
    ok(!str_contains(json_encode(call('cms_change_set_diff', ['change_set_id' => $set])), CmsSiteChangeSet::findOne($set)->preview_key) && !isset(CmsSiteChangeSet::findOne($set)->toArray()['preview_key']), 'секрет ссылки наружу не выходит');
});
test('api.size', function () {
    $big = str_repeat('я', 100000);
    $set = newSet();
    $tree = Fixture::$trees[Fixture::$site->id.'/uslugi']->id;
    $item = call('cms_tree_update', ['id' => $tree, 'description_full' => $big, 'change_set_id' => $set])['items'][0]['item'];
    $text = '';
    $offset = 0;
    do {
        $part = call('cms_change_set_diff', ['change_set_id' => $set, 'item' => $item, 'text_offset' => $offset])['draft'];
        ok(strlen($part['text']) <= 131072, 'предел ответа');
        $text .= $part['text'];
        $offset = $part['next_offset'] ?? 0;
    } while ($offset);
    ok($text === $big, 'по частям — весь текст, знаки не разрезаны');
    $wide = str_repeat('<!-- x -->', 6500);
    call('cms_view_draft_save', ['code' => 'wide', 'source' => 'content', 'parts' => ['item' => "$wide{{ item.name }}", 'wrapper' => "$wide{{ items }}", 'empty' => $wide]]);
    same(['empty'], call('cms_view_get', ['code' => 'wide'])['omitted_parts']);
});
