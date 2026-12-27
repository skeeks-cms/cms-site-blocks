<?php
// Набор изменений: публикация и возврат целиком, чужие правки, сбой на каждом предмете, порядок предметов, история под набором.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsSiteRevision, CmsTree};
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteChangeSetItem, CmsSiteView};
use yii\base\Event;
use yii\db\BaseActiveRecord;

$anna = person('Анна');
$theme = theme();
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$first = Fixture::$ids['first'];
$news = Fixture::$news->code;
Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['description_full' => '<h1>Блог</h1>'], ['id' => $blog])->execute();

/** Набор из всех видов предметов: фрагмент, шаблон с ним, тексты раздела и записи, тема. */
$fill = function (string $mark) use ($blog, $first, $theme, $news): int {
    $set = newSet($mark);
    foreach ([['btn', 'fragment', ['item' => "<i>$mark {{ text }}</i>", 'css' => ".b{content:\"$mark\"}"]], ['post', 'card', ['item' => "$mark {% render \"btn\", text: item.name %}"]]] as [$code, $purpose, $parts]) {
        $view = CmsSiteView::findOne(['code' => $code, 'cms_site_id' => Fixture::$site->id]);
        $latest = $view ? (int) $view->getVersions()->max('version') : 0;
        call('cms_view_draft_save', ['code' => $code, 'purpose' => $purpose, 'parts' => $parts, 'change_set_id' => $set] + ($purpose === 'card' ? ['source' => 'content'] : ['params' => ['text' => 'string']]) + ($latest ? ['version' => $latest] : []));
    }
    call('cms_tree_update', ['id' => $blog, 'description_full' => "<h1>$mark</h1>".block("type=\"content\" content=\"$news\" view=\"post\" ids=\"$first\""), 'change_set_id' => $set]);
    call('cms_content_element_update', ['id' => $first, 'description_full' => "<p>$mark</p>", 'change_set_id' => $set]);
    call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => ".a{content:\"$mark\"}", 'header_custom_html' => "<p>$mark</p>"], 'change_set_id' => $set]);

    return $set;
};
$seen = fn () => show((string) stored('cms_tree', $blog, 'description_full'));
$revert = fn (int $set, array $more = []) => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true] + $more);

test('sets.publish', function () use ($fill, $seen, $theme, $first, $blog, $revert) {
    $set = $fill('Раз');
    same('<h1>Блог</h1>', stored('cms_tree', $blog, 'description_full'), 'до публикации сайт прежний');
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, [], [], []], [$check['valid'], $check['errors'], $check['conflicts'], $check['warnings']], 'фрагмент и шаблон набора видят друг друга');
    $done = publishSet($set);
    same(['published', true, 'published'], [$done['state'], $done['changed'], $done['change_set']['status']]);
    same('<h1>Раз</h1>Раз <i>Раз Первая</i>', $seen());
    same(['<p>Раз</p>', '.a{content:"Раз"}', '<p>Раз</p>'], [stored('cms_content_element', $first, 'description_full'), stored('cms_theme', $theme->id, 'css_code'), stored('cms_theme', $theme->id, 'header_custom_html')]);
    same(false, publishSet($set)['changed'], 'повтор публикации');
    foreach ([fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => 'x', 'change_set_id' => $set]), fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'name' => 'x']), fn () => call('cms_view_draft_save', ['code' => 'post', 'version' => 1, 'parts' => ['item' => 'x'], 'change_set_id' => $set])] as $edit) {
        denied('менять его нельзя', $edit);
    }
    same(1, (int) CmsSiteView::findOne(['code' => 'post', 'cms_site_id' => Fixture::$site->id])->getVersions()->max('version'), 'отказ набора не оставил лишней редакции');
    $back = $revert($set);
    same([true, 'returned'], [$back['changed'], $back['change_set']['status']], json_encode($back, JSON_UNESCAPED_UNICODE));
    same('<h1>Блог</h1>', stored('cms_tree', $blog, 'description_full'));
    same(['<p>Полный текст', '.a{color:red}', '<p>Шапка</p>', null], [stored('cms_content_element', $first, 'description_full'), stored('cms_theme', $theme->id, 'css_code'), stored('cms_theme', $theme->id, 'header_custom_html'), CmsSiteView::findOne(['code' => 'post', 'cms_site_id' => Fixture::$site->id])->current_version_id]);
    same(false, $revert($set)['changed'], 'повтор возврата');
    denied('менять его нельзя', fn () => publishSet($set));
});
test('sets.order', function () use ($blog, $news) {
    // шаблон раньше фрагмента и наоборот: итог один
    foreach (['a', 'b'] as $i => $name) {
        $set = newSet();
        $steps = [
            fn () => call('cms_view_draft_save', ['code' => "f-$name", 'purpose' => 'fragment', 'parts' => ['item' => '{{ text }}!'], 'params' => ['text' => 'string'], 'change_set_id' => $set]),
            fn () => call('cms_view_draft_save', ['code' => "v-$name", 'source' => 'content', 'parts' => ['item' => "{% render \"f-$name\", text: item.name %}"], 'change_set_id' => $set]),
        ];
        foreach ($i ? array_reverse($steps) : $steps as $step) {
            $step();
        }
        same(true, publishSet($set)['changed']);
        same('Третья!', show(block(news("view=\"v-$name\" ids=\"".Fixture::$ids['third'].'"'))));
    }
    // у фрагмента другие параметры: вместе с шаблоном — можно, без него — нет
    $both = newSet();
    call('cms_view_draft_save', ['code' => 'f-a', 'version' => 1, 'parts' => ['item' => '{{ label }}?'], 'params' => ['label' => 'string'], 'change_set_id' => $both]);
    denied('«v-a» — ', fn () => publishSet($both));
    call('cms_view_draft_save', ['code' => 'v-a', 'version' => 1, 'parts' => ['item' => '{% render "f-a", label: item.name %}'], 'change_set_id' => $both]);
    publishSet($both);
    same('Третья?', show(block(news('view="v-a" ids="'.Fixture::$ids['third'].'"'))));
    // вне набора появился шаблон, которому нужна новая редакция фрагмента: возврат его сломал бы
    call('cms_view_draft_save', ['code' => 'v-out', 'source' => 'content', 'parts' => ['item' => '{% render "f-a", label: item.name %}']]);
    call('cms_view_publish', ['code' => 'v-out', 'version' => 1, 'current_version' => 0]);
    $before = siteState();
    denied('v-out', fn () => call('cms_change_set_publish', ['change_set_id' => $both, 'revert' => true]));
    same($before, siteState());
});
test('sets.conflict', function () use ($fill, $blog, $first, $theme) {
    $change = [
        'раздел' => fn () => byHand('cms_tree', $blog, 'description_full', 'чужая правка раздела'),
        'запись' => fn () => byHand('cms_content_element', $first, 'description_full', 'чужая правка записи'),
        'тема' => fn () => byHand('cms_theme', $theme->id, 'css_code', '.other{}'),
        'мимо истории' => fn () => CmsTree::updateAll(['description_full' => 'мимо'], ['id' => $blog]),
        'шаблон' => function () {
            $view = CmsSiteView::findOne(['code' => 'post', 'cms_site_id' => Fixture::$site->id]);
            call('cms_view_draft_save', ['code' => 'post', 'version' => (int) $view->getVersions()->max('version'), 'parts' => ['item' => 'чужой {{ item.name }}']]);
            call('cms_view_publish', ['code' => 'post', 'version' => (int) $view->getVersions()->max('version'), 'current_version' => (int) $view->currentVersion?->version]);
        },
    ];
    $borya = null;
    foreach ($change as $what => $edit) {
        $set = $fill("Спор $what");
        $borya ??= person('Борис');
        Yii::$app->user->setIdentity($borya);
        $edit();
        $before = siteState();
        same(1, count(call('cms_change_set_validate', ['change_set_id' => $set])['conflicts']), $what);
        $text = denied('не опубликован', fn () => publishSet($set));
        ok(str_contains($text, $what === 'мимо истории' ? 'в обход истории' : 'Борис'), "$what: кто — $text");
        ok($what === 'мимо истории' || array_filter([date('d.m.Y'), Yii::$app->formatter->asDate(time(), 'php:d.m.Y'), (new DateTime('now', new DateTimeZone('Europe/Moscow')))->format('d.m.Y')], fn ($day) => str_contains($text, $day)), "$what: когда — $text");
        same([$before, 'open'], [siteState(), CmsSiteChangeSet::findOne($set)->status], "$what: сайт прежний");
        // посмотрели и согласились
        $item = array_values(array_filter(call('cms_change_set_diff', ['change_set_id' => $set])['items'], fn ($item) => isset($item['conflict'])))[0];
        denied('изменили ещё раз', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item['item'], 'published_revision' => 'другая']]));
        call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item['item'], 'published_revision' => $item['published_revision']]]);
        same(true, publishSet($set)['changed'], "$what: после подтверждения");
    }
});
test('sets.two', function () use ($blog) {
    // два помощника в одном наборе
    $set = newSet();
    $state = setState($set);
    $one = keyOf([], 'Первый');
    $two = keyOf([], 'Второй');
    call('cms_tree_update', ['id' => $blog, 'description_full' => 'первый', 'change_set_id' => $set], $one);
    denied('change_set_state старый', fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => 'второй', 'change_set_id' => $set, 'change_set_state' => $state], $two));
    $text = denied('изменили после того', fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => $state], $two));
    ok(str_contains($text, 'Первый'), $text);
    foreach ([['name' => 'Имя'], ['close' => true], ['remove_item' => 1]] as $action) {
        denied('изменили после того', fn () => call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => $state] + $action, $two));
    }
    same('первый', CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set])->content);
    $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set])->id;
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'remove_item' => $item]);
    denied('ничего нет', fn () => publishSet($set));
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'close' => true]);
    denied('закрыт без публикации', fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => 'x', 'change_set_id' => $set]));
});
test('sets.revert', function () use ($fill, $blog, $theme, $revert, $seen) {
    byHand('cms_tree', $blog, 'description_full', 'До');
    $set = $fill('Возврат');
    publishSet($set);
    byHand('cms_tree', $blog, 'description_full', 'Рукой');
    $before = siteState();
    $warned = $revert($set);
    same([false, true, 1], [$warned['changed'], $warned['requires_confirmation'], count($warned['later_changes'])], json_encode($warned, JSON_UNESCAPED_UNICODE));
    same($before, siteState(), 'ничего не изменено');
    ok(str_contains($warned['later_changes'][0]['changes'][0], 'Испытаний'), 'кто менял');
    same(false, $revert($set, ['confirm' => true])['changed'], 'одного confirm мало');
    byHand('cms_theme', $theme->id, 'css_code', '.hand{}');
    $stale = $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']]);
    same([false, 2], [$stale['changed'], count($stale['later_changes'])], 'подтверждали другое состояние');
    // оставить ручную правку темы
    $keep = $stale['later_changes'][1]['title'];
    $item = array_values(array_filter($stale['later_changes'], fn ($change) => str_contains($change['title'], 'css_code')))[0]['item'];
    $partly = $revert($set, ['except' => [$item]]);
    same([false, 1], [$partly['changed'], count($partly['later_changes'])], $keep);
    same(true, $revert($set, ['except' => [$item], 'confirm' => true, 'return_state' => $partly['return_state']])['changed']);
    same(['До', '.hand{}'], [stored('cms_tree', $blog, 'description_full'), stored('cms_theme', $theme->id, 'css_code')]);
    $last = CmsSiteRevision::find()->andWhere(['object_type' => 'cms_tree', 'object_id' => $blog, 'field' => 'description_full'])->orderBy(['id' => SORT_DESC])->limit(2)->all();
    same(['restore', 'Рукой'], [$last[0]->kind, $last[1]->getText()], 'состояние перед возвратом осталось в истории');
});
test('sets.revert.gone', function () use ($blog, $revert) {
    // шаблона до набора не было, а его уже поставили на страницу вне набора
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'fresh', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}'], 'change_set_id' => $set]);
    publishSet($set);
    byHand('cms_tree', Fixture::$trees[Fixture::$site->id.'/uslugi']->id, 'description_full', block(news('view="fresh"')));
    $warned = $revert($set);
    same([false, 1], [$warned['changed'], count($warned['warnings'])], json_encode($warned, JSON_UNESCAPED_UNICODE));
    ok(str_contains($warned['warnings'][0], 'Услуги'), $warned['warnings'][0]);
    same(true, $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']])['changed']);
});
test('sets.failure', function () use ($fill, $revert) {
    // сбой при записи каждого предмета: сайт остаётся прежним, набор — открытым, и потом публикуется
    $set = $fill('Сбой');
    foreach (['publish', 'revert'] as $step) {
        $before = siteState();
        $history = (int) CmsSiteRevision::find()->andWhere(['cms_site_id' => Fixture::$site->id])->max('id');
        $fails = 0;
        for ($n = 1; $n <= 20; $n++) {
            $count = 0;
            $break = function (Event $event) use (&$count, $n) {
                if (in_array($event->sender::tableName(), ['{{%cms_tree}}', '{{%cms_content_element}}', '{{%cms_theme}}', '{{%cms_site_view}}', '{{%cms_site_change_set_item}}', '{{%cms_site_change_set}}'], true) && ++$count === $n) {
                    throw new RuntimeException("сбой $n");
                }
            };
            Event::on(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_UPDATE, $break);
            try {
                $step === 'publish' ? publishSet($set) : $revert($set);
                break;
            } catch (RuntimeException $error) {
                same("сбой $n", $error->getMessage());
                $fails++;
                same($before, siteState(), "$step, сбой $n");
                same($step === 'publish' ? 'open' : 'published', CmsSiteChangeSet::findOne($set)->status);
                same([null, $history], [Yii::$app->db->getTransaction(), (int) CmsSiteRevision::find()->andWhere(['cms_site_id' => Fixture::$site->id])->max('id')], 'и история прежняя');
            } finally {
                Event::off(BaseActiveRecord::class, BaseActiveRecord::EVENT_AFTER_UPDATE, $break);
            }
        }
        ok($fails >= 7, "$step: проверено мест сбоя $fails");
        ok($before !== siteState(), "$step прошёл, когда сбоя нет");
    }
});
test('sets.locks', function () use ($fill, $blog) {
    // замки всех предметов держатся до завершения общей транзакции
    $set = $fill('Замки');
    $free = null;
    $other = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
    $name = 'sx-rev-'.md5(Yii::$app->db->dsn.'|'.Yii::$app->db->tablePrefix.'|cms_tree|'.$blog);
    $watch = function () use (&$free, $other, $name) {
        $free = (int) $other->createCommand('SELECT IS_FREE_LOCK(:n)', [':n' => $name])->queryScalar();
    };
    Yii::$app->db->on(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $watch); // транзакция только что завершена
    try {
        publishSet($set);
    } finally {
        Yii::$app->db->off(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $watch);
    }
    same(0, $free, 'замок раздела ещё занят');
    same(1, (int) $other->createCommand('SELECT IS_FREE_LOCK(:n)', [':n' => $name])->queryScalar(), 'после — свободен');
});
test('sets.locks.order', function () use ($first, $theme) {
    // встречные наборы не ждут друг друга: замки берутся в одном порядке, в каком бы порядке предметы ни добавляли
    $trees = [];
    for ($i = 0; $i < 4; $i++) {
        $trees[] = (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "lock$i", "Замок $i")->id;
    }
    $steps = array_map(fn ($id) => fn ($set) => call('cms_tree_update', ['id' => $id, 'description_full' => "замок $set", 'change_set_id' => $set]), $trees);
    $steps[] = fn ($set) => call('cms_content_element_update', ['id' => $first, 'description_full' => "замок $set", 'change_set_id' => $set]);
    $steps[] = fn ($set) => call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => ".z$set{}"], 'change_set_id' => $set]);
    $taken = [];
    foreach ([$steps, array_reverse($steps), [$steps[3], $steps[5], $steps[0], $steps[4], $steps[2], $steps[1]]] as $n => $order) {
        foreach ($order as $step) {
            $step($set ??= newSet());
        }
        foreach (queries(fn () => publishSet($set)) as $sql) {
            preg_match("~GET_LOCK\\('(sx-rev-\\w+)'~", $sql, $m) and $taken[$n]['names'][] = $m[1];
            preg_match('~FROM `?\\w*(cms_tree|cms_content_element|cms_theme)`? WHERE `id` = (\\d+) FOR UPDATE~', $sql, $m) and $taken[$n]['rows'][] = "$m[1]:$m[2]";
        }
        $set = null;
    }
    ok(count(array_unique($taken[0]['names'])) === 6 && count(array_unique($taken[0]['rows'])) === 6, json_encode($taken));
    // дальше замки берутся повторно, внутри уже взятых: порядок решают первые шесть
    $order = fn (array $one) => [array_slice($one['names'], 0, 6), array_slice($one['rows'], 0, 6)];
    same($order($taken[0]), $order($taken[1]), 'обратный порядок предметов');
    same($order($taken[0]), $order($taken[2]), 'и вперемешку');
});
test('sets.prune', function () use ($blog, $revert) {
    // редакции, к которым набор вернёт сайт, пределом не удаляются; наборы прежних испытаний держат свои
    CmsSiteChangeSet::updateAll(['status' => 'closed'], ['cms_site_id' => Fixture::$site->id]);
    byHand('cms_tree', $blog, 'description_full', 'Под набором');
    $set = newSet();
    call('cms_tree_update', ['id' => $blog, 'description_full' => 'Опубликовано', 'change_set_id' => $set]);
    publishSet($set);
    $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set]);
    $revisions = Yii::$app->siteRevisions;
    // Только свой текст: общая чистка cleanup() задела бы соседние процессы; что она спрашивает keepers, проверяет набор ядра.
    $prune = fn () => (function () use ($blog) { $this->prune('cms_tree', $blog, 'description_full'); })->call($revisions);
    $limit = $revisions->limit;
    $revisions->limit = 3;
    try {
        for ($i = 0; $i < 8; $i++) {
            byHand('cms_tree', $blog, 'description_full', "Правка $i");
        }
        $prune();
        $left = CmsSiteRevision::find()->select('id')->andWhere(['object_type' => 'cms_tree', 'object_id' => $blog, 'field' => 'description_full'])->column();
        ok(in_array($item->before_id, $left) && in_array($item->after_id, $left) && count($left) === 5, 'осталось '.count($left));
        $warned = $revert($set);
        same(true, $revert($set, ['confirm' => true, 'return_state' => $warned['return_state']])['changed']);
        same('Под набором', stored('cms_tree', $blog, 'description_full'));
        byHand('cms_tree', $blog, 'description_full', 'Ещё');
        $prune();
        same(3, (int) CmsSiteRevision::find()->andWhere(['object_type' => 'cms_tree', 'object_id' => $blog, 'field' => 'description_full'])->count(), 'после возврата предел прежний');
    } finally {
        $revisions->limit = $limit;
    }
});
test('sets.gone', function () use ($revert) {
    // раздел или запись удалили: до публикации — отказ, после неё остальное возвращается с except
    $keep = Fixture::$trees[Fixture::$site->id.'/uslugi/design']->id;
    byHand('cms_tree', $keep, 'description_full', 'Было');
    foreach (['cms_tree' => 'раздел', 'cms_content_element' => 'запись'] as $type => $name) {
        $make = fn (int $i): int => $type === 'cms_tree' ? (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "gone$i", 'Удалят')->id : Fixture::element("gone$i", ['name' => 'Удалят']);
        $delete = fn (int $id) => Yii::$app->db->createCommand()->delete("{{%$type}}", ['id' => $id])->execute();
        $tool = $type.'_update';
        $id = $make(1);
        $set = newSet();
        $item = call($tool, ['id' => $id, 'description_full' => 'Стало', 'change_set_id' => $set])['items'][0]['item'];
        call('cms_tree_update', ['id' => $keep, 'description_full' => "Стало $name", 'change_set_id' => $set]);
        $delete($id);
        $before = siteState();
        $text = denied('remove_item', fn () => publishSet($set));
        ok(str_contains($text, "item $item") && str_contains($text, "$name «удалён» (#$id)"), $text);
        same($before, siteState());
        call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'remove_item' => $item]);
        $id = $make(2);
        $item = call($tool, ['id' => $id, 'description_full' => 'Стало', 'change_set_id' => $set])['items'][0]['item'];
        publishSet($set);
        $delete($id);
        $before = siteState();
        $text = denied('перечислите их в except', fn () => $revert($set));
        ok(str_contains($text, "item $item") && str_contains($text, "$name «удалён» (#$id)"), $text);
        same([$before, 'published'], [siteState(), CmsSiteChangeSet::findOne($set)->status]);
        same(true, $revert($set, ['except' => [$item]])['changed'], 'остальное возвращается');
        same('Было', stored('cms_tree', $keep, 'description_full'));
    }
});
test('sets.overflow', function () use ($theme) {
    // шапка, подвал и CSS темы — в одном поле базы: не помещаются — отказ, а не обрезанные настройки
    $set = newSet();
    foreach (['css_code', 'footer_custom_html'] as $field) {
        call('cms_theme_update', ['id' => $theme->id, 'config' => [$field => str_repeat('я', 20000)], 'change_set_id' => $set]);
    }
    $before = siteState();
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([false, 1], [$check['valid'], count($check['errors'])]);
    denied('место есть на 63 КБ', fn () => call('cms_change_set_preview', ['change_set_id' => $set]));
    denied('не поместятся в базе', fn () => publishSet($set));
    same($before, siteState());
});
test('sets.cache', function () use ($fill, $seen, $blog) {
    // кеш сайта сброшен после завершения, а не до
    $tag = Yii::$app->skeeks->site->cacheTag;
    $set = $fill('Кеш');
    Yii::$app->cache->set('site-page', 'прежняя', 600, new yii\caching\TagDependency(['tags' => [$tag]]));
    $during = null;
    Yii::$app->db->on(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $watch = function () use (&$during) { $during ??= Yii::$app->cache->get('site-page'); });
    publishSet($set);
    Yii::$app->db->off(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $watch);
    same(['прежняя', false], [$during, Yii::$app->cache->get('site-page')]);
    same('<h1>Кеш</h1>Кеш <i>Кеш Первая</i>', $seen());
});
