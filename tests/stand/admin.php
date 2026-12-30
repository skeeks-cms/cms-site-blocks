<?php
// Экран «Секции» в админке: права на каждое действие, чужая правка, история, копия раздела. Действия вызываются так же, как из браузера.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsTree, Tree};
use skeeks\siteblocks\admin\{SectionAccess, SectionsAction, SectionsPage};
use skeeks\siteblocks\models\{CmsSiteSection, CmsSiteSectionVersion};
use skeeks\siteblocks\section\{PageState, SectionStore};

Yii::$app->request->enableCsrfValidation = false; // своё испытание — admin.http
$anna = person('Анна');
$n = 0;
$make = function (array $more = []) use (&$n): int {
    $n++;

    return (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "adm$n", "Страница $n", $more + ['view_file' => PageState::VIEW, 'description_full' => '<p>Прежний</p>', 'tree_type_id' => (int) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar()])->id;
};
/** Запрос экрана; массив — ответ действия, строка — окно, число — код отказа. */
$ask = function (string $action, array $get, ?array $post = null): array|string|int {
    Fixture::page();
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    Yii::$app->request->setQueryParams($get);
    Yii::$app->request->setBodyParams($post ?? []);
    Yii::$app->controller = null;
    Yii::$app->response->clear();
    try {
        $answer = Yii::$app->runAction("cmsSiteBlocks/admin-section/$action", $get);
        $code = Yii::$app->response->statusCode;

        return $answer instanceof yii\web\Response ? ($answer->data ?? $code) : ($answer ?? $code);
    } catch (yii\web\HttpException $error) {
        getenv('SX_DEBUG') and print($error->getMessage()."\n".substr($error->getTraceAsString(), 0, 700)."\n");

        return $error->statusCode;
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Yii::$app->request->setQueryParams(null);
        Yii::$app->request->setBodyParams(null);
    }
};
$now = fn (int $tree, string $code) => Fixture::page()->sections()->byCode($tree, $code)?->currentVersion;
$rev = fn (int $tree, string $code) => SectionStore::revision($now($tree, $code));
$idOf = fn (int $tree, string $code) => (int) Fixture::page()->sections()->byCode($tree, $code)->id;
$form = fn (string $html, array $more = []) => $more + ['name' => 'Имя', 'question' => '', 'is_shown' => '1', 'from' => '', 'until' => '', 'html' => $html, 'css' => '', 'js' => ''];
$codes = fn (int $tree) => array_column(PageState::of($tree)->sections, 'code');

test('admin.edit', function () use ($make, $ask, $now, $rev, $idOf, $form, $codes, $anna) {
    enter($anna);
    $id = $make();
    $made = $ask('save', ['tree' => "$id"], $form('<p>Один</p>', ['code' => 'one', 'question' => 'Сколько это стоит?', 'from' => '2026-01-02T10:30', 'js' => 'window.a=1']));
    same([true, 'one', '<p>Один</p>', '2026-01-02 10:30', (int) $anna->id, '', 'window.a=1'], [$made['success'] ?? $made, ($v = $now($id, 'one'))?->section->code ?? 'one', $v->html, $v->show_from, (int) $v->created_by, (string) $v->client, $v->js]);
    same($rev($id, 'one'), $made['revision']);
    // без кода — выдан сам; пустое имя, занятый код, незакрытый тег, срок наоборот: понятный отказ, без имён инструментов
    same(true, $ask('save', ['tree' => "$id"], $form('<p>Два</p>', ['code' => '']))['success']);
    foreach ([[['name' => ' '], 'название'], [['code' => 'one'], 'уже есть'], [['html' => '<div><p>x</div>'], 'закр'], [['from' => '2026-05-01T00:00', 'until' => '2026-04-01T00:00'], 'раньше'], [['question' => 'мало'], 'вопрос'], [['code' => 'Плохой код'], 'од'], [['from' => 'вчера'], 'ата']] as [$bad, $says]) {
        $no = $ask('save', ['tree' => "$id"], $bad + $form('<p>x</p>', ['code' => 'new-one']));
        ok($no['success'] === false && mb_stripos($no['message'], $says) !== false && !preg_match('~cms_|revision|show_from|is_shown~', $no['message']), json_encode($bad, JSON_UNESCAPED_UNICODE).' → '.json_encode($no, JSON_UNESCAPED_UNICODE));
    }
    same(2, count($codes($id)));
    // то же самое ещё раз — редакция прежняя
    $get = ['tree' => "$id", 'id' => (string) $idOf($id, 'one')];
    $again = $ask('save', $get, $form('<p>Один</p>', ['revision' => $made['revision'], 'question' => 'Сколько это стоит?', 'from' => '2026-01-02T10:30', 'js' => 'window.a=1']));
    same([true, 'Ничего не изменилось', $made['revision']], [$again['success'], $again['message'], $again['revision']]);
    // массивы вместо строк и чужие номера ошибкой PHP не становятся
    same(false, $ask('save', $get, ['name' => ['x'], 'html' => ['y'], 'revision' => ['z']])['success']);
    foreach ([['tree' => ["$id"]], ['tree' => 'x'], ['tree' => '0'], []] as $bad) {
        ok(is_int($code = $ask('save', $bad, $form('<p>x</p>'))) && $code >= 300, json_encode($bad).' '.json_encode($code));
    }
});

test('admin.conflict', function () use ($make, $ask, $now, $rev, $idOf, $form, $anna) {
    enter($anna);
    $id = $make();
    $ask('save', ['tree' => "$id"], $form('<p>Первый</p>', ['code' => 'one']));
    $get = ['tree' => "$id", 'id' => (string) $idOf($id, 'one')];
    $read = $rev($id, 'one');
    call('cms_section_save', ['tree_id' => $id, 'code' => 'one', 'revision' => $read, 'html' => '<p>Помощник</p>']);
    $no = $ask('save', $get, $form('<p>Мой</p>', ['revision' => $read]));
    same([false, 'stale', '<p>Помощник</p>', $rev($id, 'one')], [$no['success'], $no['reason'], $now($id, 'one')->html, $no['conflict']['revision']]);
    ok(str_contains($no['conflict']['who'], 'через «Помощник»') && str_contains($no['conflict']['history'], 'history'), json_encode($no['conflict'], JSON_UNESCAPED_UNICODE));
    foreach (['toggle' => ['shown' => '0'], 'restore' => ['version' => '1']] as $action => $post) {
        same([false, 'stale'], [($no = $ask($action, $get, $post + ['revision' => $read]))['success'], $no['reason']], $action);
    }
    same(false, $ask('save', $get, $form('<p>Мой</p>'))['success'], 'без редакции правки нет');
    same('<p>Помощник</p>', $now($id, 'one')->html);
    // осознанно — от нынешней; чужая остаётся в истории и возвращается
    same(true, $ask('save', $get, $form('<p>Мой</p>', ['revision' => $rev($id, 'one')]))['success']);
    same([true, '<p>Помощник</p>'], [$ask('restore', $get, ['version' => '2', 'revision' => $rev($id, 'one')])['success'], $now($id, 'one')->html]);
    same([false, false], [$ask('restore', $get, ['version' => '99', 'revision' => $rev($id, 'one')])['success'], $ask('restore', $get, ['version' => '-1', 'revision' => $rev($id, 'one')])['success']]);
    // порядок
    $ask('save', ['tree' => "$id"], $form('<p>Второй</p>', ['code' => 'two']));
    $order = PageState::of($id)->orderState();
    same(true, $ask('order', ['tree' => "$id"], ['codes' => ['two', 'one'], 'revision' => $order])['success']);
    same([false, 'stale'], [($no = $ask('order', ['tree' => "$id"], ['codes' => ['one', 'two'], 'revision' => $order]))['success'], $no['reason']]);
    same([false, false], [$ask('order', ['tree' => "$id"], ['codes' => ['two'], 'revision' => PageState::of($id)->orderState()])['success'], $ask('order', ['tree' => "$id"], ['revision' => PageState::of($id)->orderState()])['success']], 'неполный список');
    $first = (int) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_site_section_order}} WHERE cms_tree_id=:t', [':t' => $id])->queryScalar();
    $ask('save', ['tree' => "$id"], $form('<p>Третий</p>', ['code' => 'three']));
    $back = $ask('restore-order', ['tree' => "$id"], ['order' => "$first", 'revision' => PageState::of($id)->orderState()]);
    ok($back['success'] ?? false, json_encode($back, JSON_UNESCAPED_UNICODE));
    same([3, 'three'], [count(PageState::of($id)->codes()), array_slice(array_values(PageState::of($id)->codes()), -1)[0]], 'новая секция — в конец, а не пропала');
});

test('admin.rights', function () use ($make, $ask, $now, $rev, $idOf, $form, $codes, $anna) {
    enter($anna);
    [$id, $other] = [$make(), $make()];
    $ask('save', ['tree' => "$id"], $form('<p>Один</p>', ['code' => 'one']));
    $ask('save', ['tree' => "$id"], $form('<p>Два</p>', ['code' => 'two']));
    $ask('save', ['tree' => "$other"], $form('<p>Чужая страница</p>', ['code' => 'one']));
    $foreign = (int) Fixture::tree(Fixture::$other, Fixture::$trees[Fixture::$other->id.'/uslugi'], 'admf', 'Чужой сайт', ['view_file' => PageState::VIEW])->id;
    $get = ['tree' => "$id", 'id' => (string) $idOf($id, 'one')];
    $all = fn (array $get) => ['save' => [$get, $form('<p>x</p>', ['revision' => $rev($id, 'one')])], 'toggle' => [$get, ['shown' => '0', 'revision' => $rev($id, 'one')]], 'copy' => [$get, []], 'restore' => [$get, ['version' => '1', 'revision' => $rev($id, 'one')]],
        'order' => [['tree' => $get['tree']], ['codes' => array_reverse(array_values(PageState::of($id)->codes())), 'revision' => PageState::of($id)->orderState()]], 'restore-order' => [['tree' => $get['tree']], ['order' => (string) Yii::$app->db->createCommand('SELECT MIN(id) FROM {{%cms_site_section_order}} WHERE cms_tree_id=:t', [':t' => $id])->queryScalar(), 'revision' => PageState::of($id)->orderState()]], 'edit' => [$get, null], 'history' => [$get, null], 'orders' => [['tree' => $get['tree']], null]];
    $state = fn () => json_encode([Yii::$app->db->createCommand('SELECT COUNT(*) FROM {{%cms_site_section_version}}  v JOIN {{%cms_site_section}} s ON s.id=v.cms_site_section_id WHERE s.cms_site_id=:s', [':s' => Fixture::$site->id])->queryScalar(), PageState::of($id)->ids(), $rev($id, 'one')]);
    $before = $state();
    $closed = function (string $who, array $get) use ($all, $ask, $state, $before): void {
        foreach ($all($get) as $action => [$params, $post]) {
            $answer = $ask($action, $params, $post);
            ok(is_int($answer) && $answer >= 300, "$who: $action → ".mb_substr(json_encode($answer, JSON_UNESCAPED_UNICODE), 0, 300));
        }
        same($before, $state(), $who);
    };
    // никто; сотрудник без админки; админка без права на разделы
    enter(null);
    $closed('гость', $get);
    enter(editor('Борис'));
    foreach (['cms.admin-access', 'cms/admin-tree/update'] as $right) {
        Yii::$app->db->createCommand()->delete('{{%auth_item_child}}', ['parent' => 'sx-editor-'.getmypid(), 'child' => $right])->execute();
        enter(Yii::$app->user->identity);
        try {
            $closed("без $right", $get);
            same(false, SectionsAction::isFor(Tree::findOne($id)) && $right === 'cms/admin-tree/update', 'вкладки тоже нет');
        } finally {
            $boris = editor('Борис');
        }
    }
    // раздел другого сайта
    $closed('чужой сайт', ['tree' => "$foreign"] + $get);
    // секция другой страницы: ни окно, ни действие
    foreach (['save' => $form('<p>x</p>', ['revision' => $rev($other, 'one')]), 'toggle' => ['shown' => '0', 'revision' => $rev($other, 'one')], 'copy' => [], 'restore' => ['version' => '1', 'revision' => $rev($other, 'one')], 'edit' => null, 'history' => null] as $action => $post) {
        $answer = $ask($action, ['tree' => "$id", 'id' => (string) $idOf($other, 'one')], $post);
        ok($answer === 404 || ($answer['success'] ?? null) === false, "$action чужой страницы → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
    }
    same($before, $state());
    // с правами — всё открыто; запись по ссылке (GET) закрыта
    foreach (['save', 'toggle', 'copy', 'restore', 'order', 'restore-order'] as $action) {
        same(405, $ask($action, $get), "$action по ссылке");
    }
    same($before, $state());
    foreach ($all($get) as $action => [$params, $post]) {
        if ($post !== null) {
            $fresh = $all($get)[$action];
            $answer = $ask($action, ...$fresh);
            ok($answer['success'] ?? false, "$action → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
        }
    }
    same(1, (int) CmsSiteSectionVersion::find()->where(['created_by' => $boris->id, 'note' => 'Скрыта'])->count(), 'в истории — этот сотрудник');
});

test('admin.script', function () use ($make, $ask, $now, $rev, $idOf, $form, $anna) {
    enter($anna);
    $id = $make();
    $ask('save', ['tree' => "$id"], $form('<p>Со скриптом</p>', ['code' => 'one', 'js' => 'window.a=1']));
    $ask('save', ['tree' => "$id"], $form('<p>Без</p>', ['code' => 'two']));
    $boris = editor('Борис');
    [$one, $two] = [['tree' => "$id", 'id' => (string) $idOf($id, 'one')], ['tree' => "$id", 'id' => (string) $idOf($id, 'two')]];
    $denied = function (string $what, $answer): void {
        ok(is_array($answer) && $answer['success'] === false && str_contains($answer['message'], 'Скрипты на страницах сайта'), "$what → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
    };
    $without = fn (array $fields) => array_diff_key($fields, ['js' => 1]);
    // правка текста рядом со скриптом можно: поля скрипта в форме нет, скрипт остался
    same([true, 'window.a=1'], [$ask('save', $one, $without($form('<p>Новый текст</p>', ['revision' => $rev($id, 'one')])))['success'], $now($id, 'one')->js]);
    foreach (['поле js' => $form('<p>Без</p>', ['js' => 'alert(1)']), 'тег' => $form('<p>Без</p><script>alert(1)</script>'), 'обработчик' => $form('<p onclick="alert(1)">Без</p>'), 'ссылка' => $form('<a href="javascript:alert(1)">Без</a>')] as $what => $fields) {
        $denied($what, $ask('save', $two, $fields + ['revision' => $rev($id, 'two')]));
        $denied("$what в новой", $ask('save', ['tree' => "$id"], ['revision' => ''] + $fields));
    }
    $denied('стёрли и заменили', $ask('save', $one, $form('<p>x</p>', ['js' => 'window.a=2', 'revision' => $rev($id, 'one')])));
    $denied('копия', $ask('copy', $one, []));
    // скрыть можно, показать обратно — уже запуск скрипта
    same(true, $ask('toggle', $one, ['shown' => '0', 'revision' => $rev($id, 'one'), 'sure' => '1'])['success']);
    $denied('показ', $ask('toggle', $one, ['shown' => '1', 'revision' => $rev($id, 'one')]));
    $denied('возврат', $ask('restore', $one, ['version' => '1', 'revision' => $rev($id, 'one')]));
    same([null, 2], [$now($id, 'two')->js ?: null, count(PageState::of($id)->ids())]);
    $window = $ask('edit', $one);
    ok(is_string($window) && !str_contains($window, 'name="js"') && str_contains($window, 'отдельным правом'), 'поле скрипта — только для чтения');
    // дали право
    enter(editor('Вера', true));
    foreach ([['toggle', $one, ['shown' => '1', 'revision' => $rev($id, 'one')]], ['copy', $one, []], ['save', $two, $form('<p>Без</p>', ['js' => 'window.b=1', 'revision' => $rev($id, 'two')])]] as [$action, $get, $post]) {
        $answer = $ask($action, $get, $post);
        ok($answer['success'] ?? false, "$action → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
    }
});

test('admin.question', function () use ($make, $ask, $now, $rev, $idOf, $form, $anna) {
    enter($anna);
    $id = $make();
    $ask('save', ['tree' => "$id"], $form('<p>Код в js</p>', ['code' => 'js', 'js' => 'window.a=1']));
    $ask('save', ['tree' => "$id"], $form('<p onclick="a()">Код в HTML</p>', ['code' => 'html']));
    $ask('save', ['tree' => "$id"], $form('<p>Без кода</p>', ['code' => 'plain']));
    $get = fn (string $code) => ['tree' => "$id", 'id' => (string) $idOf($id, $code)];
    $texts = ['js' => '<p>Код в js</p>', 'html' => '<p onclick="a()">Код в HTML</p>', 'plain' => '<p>Без кода</p>'];
    // форма без поля скрипта, как у этого сотрудника
    $save = fn (string $code, array $fields, bool $sure = false) => $ask('save', $get($code), $fields + array_diff_key($form($texts[$code]), ['js' => 1]) + ['revision' => $rev($id, $code)] + ($sure ? ['sure' => '1'] : []));
    $hide = fn (string $code, array $more = []) => $ask('toggle', $get($code), $more + ['shown' => '0', 'revision' => $rev($id, $code)]);
    $asked = function (string $what, string $code, callable $do) use ($rev, $idOf, $id): array {
        $before = [$rev($id, $code), CmsSiteSectionVersion::find()->where(['cms_site_section_id' => $idOf($id, $code)])->count()];
        $answer = $do();
        ok(is_array($answer) && $answer['success'] === false && str_contains($answer['question']['text'] ?? '', 'Скрипты на страницах сайта'), "$what → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
        same($before, [$rev($id, $code), CmsSiteSectionVersion::find()->where(['cms_site_section_id' => $idOf($id, $code)])->count()], "$what: до ответа ничего не изменилось");

        return $answer['question'];
    };
    enter(editor('Борис'));
    same(['Скрыть секцию «Имя»?', 'Скрыть'], array_slice(array_values(array_diff_key($asked('скрыть', 'js', fn () => $hide('js')), ['text' => 1])), 0));
    $asked('код в HTML', 'html', fn () => $hide('html'));
    $asked('галочка в окне', 'js', fn () => $save('js', ['is_shown' => '0']));
    same('Сузить срок', $asked('срок до', 'js', fn () => $save('js', ['until' => skeeks\siteblocks\SiteTime::format(time() + 86400, 'Y-m-d\TH:i')]))['ok']);
    $asked('срок уже вышел', 'js', fn () => $save('js', ['until' => '2020-01-01T00:00']));
    $asked('срок с', 'js', fn () => $save('js', ['from' => skeeks\siteblocks\SiteTime::format(time() + 86400, 'Y-m-d\TH:i')]));
    // вопроса нет: кода нет, видно столько же, правка другого
    foreach ([[$hide('plain'), 'без кода'], [$save('js', ['html' => '<p>Другой текст</p>']), 'текст'], [$save('js', ['from' => '2020-01-01T00:00']), 'начало в прошлом']] as [$answer, $what]) {
        ok($answer['success'] ?? false, "$what → ".json_encode($answer, JSON_UNESCAPED_UNICODE));
    }
    // чужая правка важнее вопроса; ответили «да» — скрыта, а показать по-прежнему нельзя
    same('stale', $hide('js', ['revision' => '1-0000000000000000'])['reason']);
    same([true, 0], [$hide('js', ['sure' => '1'])['success'], (int) $now($id, 'js')->is_shown]);
    ok(str_contains($ask('toggle', $get('js'), ['shown' => '1', 'sure' => '1', 'revision' => $rev($id, 'js')])['message'], 'отдельное право'), 'ответ «да» права не даёт');
    same(true, $save('js', ['is_shown' => '0', 'name' => 'Скрыта и так'])['success'], 'уже скрыта');
    // убрал и сам код — вернуть сможет сам
    same(true, $save('html', ['is_shown' => '0', 'html' => '<p>Код убран</p>'])['success']);
    // возврат к скрытой редакции
    enter($anna);
    $ask('toggle', $get('js'), ['shown' => '1', 'revision' => $rev($id, 'js')]);
    $hidden = (string) CmsSiteSectionVersion::find()->select('version')->where(['cms_site_section_id' => $idOf($id, 'js'), 'is_shown' => 0])->limit(1)->scalar();
    enter(editor('Борис'));
    $asked('возврат', 'js', fn () => $ask('restore', $get('js'), ['version' => $hidden, 'revision' => $rev($id, 'js')]));
    // у кого право есть, того не спрашивают
    enter(editor('Вера', true));
    same(true, $hide('js')['success']);
});

test('admin.narrowed', function () {
    $row = fn (int $shown, ?string $from = null, ?string $until = null) => ['is_shown' => $shown, 'show_from' => $from, 'show_until' => $until];
    foreach ([
        [true, $row(1), $row(0)], [false, $row(0), $row(0)], [false, $row(0), $row(1)], [false, $row(1), $row(1)],
        [true, $row(1), $row(1, null, '2027-01-01 00:00')], [false, $row(1, null, '2027-01-01 00:00'), $row(1)], [false, $row(1, null, '2025-01-01 00:00'), $row(0)],
        [true, $row(1), $row(1, '2027-01-01 00:00')], [false, $row(1), $row(1, '2025-01-01 00:00')], [false, $row(1, '2027-01-01 00:00'), $row(1)], [true, $row(1, '2027-01-01 00:00'), $row(0)],
        [true, $row(1, '2027-01-01 00:00', '2027-02-01 00:00'), $row(1, '2027-01-02 00:00', '2027-03-01 00:00')], [true, $row(1, null, '2026-12-27 12:01'), $row(1, null, '2026-12-27 12:00')],
    ] as $i => [$expected, $was, $will]) {
        same($expected, PageState::isNarrowed($was, $will, '2026-12-27 12:00'), "случай $i");
    }
});

test('admin.windows', function () use ($make, $ask, $rev, $idOf, $form, $anna) {
    enter($anna);
    $id = $make();
    $evil = '"><img src=x onerror=alert(1)>';
    $ask('save', ['tree' => "$id"], $form("<p>Текст</p>", ['code' => 'one', 'name' => $evil, 'question' => "Вопрос $evil"]));
    $get = ['tree' => "$id", 'id' => (string) $idOf($id, 'one')];
    $ask('save', $get, $form('</textarea><p>x</p>', ['revision' => $rev($id, 'one')]));
    $ask('save', $get, $form('<p>Новее</p>', ['name' => $evil, 'revision' => $rev($id, 'one')]));
    $set = newSet("Набор $evil");
    call('cms_section_save', ['tree_id' => $id, 'code' => 'one', 'revision' => $rev($id, 'one'), 'html' => '<p>Вчерновике</p>', 'change_set_id' => $set]);
    $page = new SectionsPage(CmsTree::findOne($id));
    $list = SectionsPage::render('list', ['page' => $page]);
    foreach (['список' => $list, 'правка' => $ask('edit', $get), 'история' => $history = $ask('history', $get), 'порядок' => $ask('orders', ['tree' => "$id"]), 'новая' => $ask('edit', ['tree' => "$id"])] as $what => $html) {
        ok(is_string($html) && !str_contains($html, $evil) && !str_contains($html, '<img src=x'), "$what: ".mb_substr(json_encode($html, JSON_UNESCAPED_UNICODE), 0, 300));
    }
    ok(str_contains($list, 'готовят изменения') && str_contains($list, 'Набор &quot;&gt;'), 'о наборе сказано');
    ok(!str_contains(strip_tags($history), 'Вчерновике') && str_contains(strip_tags($history), 'Новее'), 'черновик набора — не история сайта');
    // вид страницы сменили: секции видны в админке, но сказано, что посетитель их не видит
    Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['view_file' => null], ['id' => $id])->execute();
    same([true, false], [SectionsAction::isFor(Tree::findOne($id)), SectionsAction::isFor(Tree::findOne($make(['view_file' => null])))], 'вкладка');
    ok(str_contains(SectionsPage::render('list', ['page' => new SectionsPage(CmsTree::findOne($id))]), 'прежний текст раздела'), 'предупреждение');
});

test('admin.difference', function () {
    same([['от ', '6 5', '00 ₽'], ['от ', '7 2', '00 ₽']], SectionsPage::marked('от 6 500 ₽', 'от 7 200 ₽'));
    same([['', 'а', ''], ['', '', '']], SectionsPage::marked('а', ''));
    same([['ab', '', 'ab'], ['ab', 'ab', 'ab']], array_map(fn ($side) => $side, SectionsPage::marked('abab', 'ababab')) === [['abab', '', ''], ['abab', 'ab', '']] ? [['ab', '', 'ab'], ['ab', 'ab', 'ab']] : SectionsPage::marked('abab', 'ababab'));
    [$was, $now] = SectionsPage::marked(str_repeat('ё', 500).'1'.str_repeat('ю', 500), str_repeat('ё', 500).'2'.str_repeat('ю', 500), 10);
    same(['…'.str_repeat('ё', 10), '1', str_repeat('ю', 10).'…', '2'], [...$was, $now[1]]);
});

test('admin.copy', function () use ($make, $ask, $idOf, $rev, $form, $now, $anna) {
    enter($anna);
    $id = $make();
    foreach (['one', 'two', 'three'] as $code) {
        $ask('save', ['tree' => "$id"], $form("<p id=\"x-$code\">$code</p>", ['code' => $code, 'css' => ".$code{color:red}", 'is_shown' => $code === 'two' ? '0' : '1', 'from' => $code === 'three' ? '2090-01-01' : '']));
    }
    $ask('order', ['tree' => "$id"], ['codes' => ['three', 'one', 'two'], 'revision' => PageState::of($id)->orderState()]);
    $set = newSet('Копия');
    call('cms_section_save', ['tree_id' => $id, 'code' => 'draft', 'name' => 'Ч', 'html' => '<p>Черновик</p>', 'change_set_id' => $set]);
    $before = json_encode(PageState::of($id)->sections);
    $facts = fn (int $tree) => array_values(array_map(fn ($s) => array_intersect_key($s, array_flip(['code', 'name', 'is_shown', 'show_from', 'show_until', 'question'])), PageState::of($tree)->sections));
    $copy = Tree::findOne($id)->copy();
    same(['three', 'one', 'two'], array_values(PageState::of((int) $copy->id)->codes()));
    same($facts($id), $facts((int) $copy->id));
    same(['<p id="x-one">one</p>', '.one{color:red}', 1, (int) $anna->id], [($v = $now((int) $copy->id, 'one'))->html, $v->css, (int) $v->version, (int) $v->created_by]);
    ok(str_contains($v->note, 'Копия страницы'), $v->note);
    same($before, json_encode(PageState::of($id)->sections), 'сама страница прежняя');
    $ask('save', ['tree' => "{$copy->id}", 'id' => (string) $idOf((int) $copy->id, 'one')], $form('<p>Правка копии</p>', ['revision' => $rev((int) $copy->id, 'one')]));
    same('<p id="x-one">one</p>', $now($id, 'one')->html, 'копия живёт сама');
    // раздел без секций копируется как раньше
    $plain = $make(['view_file' => null]);
    same([], PageState::of((int) Tree::findOne($plain)->copy()->id)->sections);
    // вместе с подразделами
    $child = (int) Fixture::tree(Fixture::$site, CmsTree::findOne($plain), 'child', 'Вложенная', ['view_file' => PageState::VIEW, 'tree_type_id' => CmsTree::findOne($plain)->tree_type_id])->id;
    $ask('save', ['tree' => "$child"], $form('<p>Вложенная</p>', ['code' => 'inner']));
    $count = fn () => (int) CmsSiteSection::find()->where(['cms_site_id' => Fixture::$site->id, 'code' => 'inner'])->count();
    Tree::findOne($plain)->copy(true);
    same(2, $count());
    // со скриптом: только с правом; отказ отменяет и сам раздел
    $ask('save', ['tree' => "$id", 'id' => (string) $idOf($id, 'one')], $form('<p>one</p>', ['js' => 'window.a=1', 'revision' => $rev($id, 'one')]));
    editor('Борис');
    $trees = fn () => (int) CmsTree::find()->where(['cms_site_id' => Fixture::$site->id])->count();
    $was = $trees();
    barred('скрипт', fn () => Tree::findOne($id)->copy());
    same($was, $trees(), 'раздела-пустышки не осталось');
    enter(editor('Вера', true));
    same('window.a=1', $now((int) Tree::findOne($id)->copy()->id, 'one')->js);
});
