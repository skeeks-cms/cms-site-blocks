<?php
// Время сайта — пояс форматтера: сроки, просмотр, поиск, админка, даты. Приложение стенда живёт в UTC, как заготовки проектов: перепутанный пояс виден сразу.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsContentElement, CmsTree};
use skeeks\cms\search\services\StorefrontSuggest;
use skeeks\siteblocks\{Period, SiteTime};
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\section\PageState;

$db = Yii::$app->db;
person('Анна');
same('UTC', Yii::$app->timeZone, 'пояс приложения стенда');
$wasZone = Yii::$app->formatter->timeZone;
/** Часы сайта в этом поясе; null — пояс форматтера не задан. */
$zone = function (?string $name): void { Yii::$app->formatter->timeZone = $name; };
/** Момент по часам: смещение названо в самом испытании, а не берётся у проверяемого кода. */
$utc = fn (string $moment): int => (new DateTimeImmutable($moment))->getTimestamp();
$zone('Europe/Moscow');
// Пояс, смещение 1 октября 2026 и 1 января 2027 года.
$zones = ['Europe/Moscow' => ['+03:00', '+03:00'], 'UTC' => ['+00:00', '+00:00'], 'Europe/Kaliningrad' => ['+02:00', '+02:00'], 'Asia/Vladivostok' => ['+10:00', '+10:00'], 'America/New_York' => ['-04:00', '-05:00'], '' => ['+00:00', '+00:00']];
$edges = ['09:59:59' => false, '10:00:00' => true, '11:59:59' => true, '12:00:00' => false];
$n = 0;
$make = function (string $name = 'Время') use (&$n): int {
    $n++;

    return (int) Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "time$n", $name, ['view_file' => PageState::VIEW, 'description_full' => ''])->id;
};
$save = fn (int $tree, string $code, string $html, array $more = []) => call('cms_section_save', $more + ['tree_id' => $tree, 'code' => $code, 'name' => "Имя $code", 'html' => $html]);
view('tm', 'content', '{{ item.name }}');
view('tm-year', 'contacts', '{{ site.year }}');
/** Час назад и через час по московским часам: в UTC этот срок ещё не наступил. */
$hour = fn (int $shift) => gmdate('Y-m-d H:i', time() + 3 * 3600 + $shift * 3600);

test('time.zones', function () use ($zones, $edges, $zone, $utc) {
    foreach ($zones as $name => [$autumn, $winter]) {
        $zone($name ?: null);
        foreach (['2026-10-01' => $autumn, '2027-01-01' => $winter] as $day => $offset) {
            foreach ($edges as $clock => $isShown) {
                $at = $utc("$day $clock$offset");
                same([$isShown, $isShown], [Period::isOpen("$day 10:00", "$day 12:00", $at), Period::includes("$day 10:00", "$day 12:00", Period::now($at))], "$name $day $clock: блок и секция");
            }
        }
    }
    // Хранятся слова автора: пояс на них не влияет ни при каком поясе сайта.
    foreach (array_keys($zones) as $name) {
        $zone($name ?: null);
        same(['2026-10-01 10:00', '2026-10-01 00:00', '2026-03-08 02:30'], [Period::stored('from', '2026-10-01T10:00'), Period::stored('from', '2026-10-01'), Period::stored('from', '2026-03-08 02:30')], $name);
    }
    $zone('Europe/Moscow');
});
test('time.clock.change', function () use ($zone, $utc) {
    // Нью-Йорк: 8 марта часа 02 нет, 1 ноября час 01 идёт дважды. Блок и секция отвечают одинаково каждую минуту, вышедший срок второй раз не открывается.
    $zone('America/New_York');
    foreach (['2026-03-08' => ['01:30', '02:00', '02:30', '03:00', '03:30'], '2026-11-01' => ['00:30', '01:00', '01:30', '01:59', '02:00', '02:30']] as $day => $times) {
        foreach ($times as $time) {
            $opened = $closed = 0;
            [$from, $until] = [["$day $time", null], [null, "$day $time"]];
            for ($at = $utc("$day 00:00:00-0400") - 3600, $last = null; $at < $utc("$day 06:00:00-0400"); $at += 60) {
                $now = Period::now($at);
                same([Period::isOpen(...[...$from, $at]), Period::isOpen(...[...$until, $at])], [Period::includes(...[...$from, $now]), Period::includes(...[...$until, $now])], "$day с $time, до $time, на часах ".SiteTime::format($at, 'H:i T'));
                ok($last === null || $last <= $now, "$day: минута не идёт назад: $last, $now");
                $opened += Period::includes("$day $time", null, $now) !== ($last !== null && Period::includes("$day $time", null, $last));
                $last = $now;
            }
            same(1, $opened, "$day с $time: открылся один раз");
        }
    }
    same([$utc('2026-03-08 03:00-0400'), $utc('2026-11-01 01:30-0400')], [Period::moment('from', '2026-03-08 02:30'), Period::moment('from', '2026-11-01 01:30')]);
    $zone('Europe/Moscow');
});
test('time.section', function () use ($make, $save, $edges, $utc) {
    $id = $make();
    $save($id, 'aa', '<p>Срочно</p>', ['from' => '2026-10-01 10:00', 'until' => '2026-10-01 12:00']);
    $save($id, 'bb', '<p>Всегда</p>');
    foreach ([1, 2] as $pass) { // и на прогретом кеше
        foreach ($edges as $clock => $isShown) {
            same($isShown, str_contains((string) Fixture::page(['at' => $utc("2026-10-01 $clock+03:00")])->sectionsPage(CmsTree::findOne($id)), 'Срочно'), "$clock, проход $pass");
        }
    }
});
test('time.block', function () use ($edges, $utc) {
    $html = block(news('view="tm" limit="1" from="2026-10-01 10:00" until="2026-10-01 12:00"'));
    foreach ([1, 2] as $pass) {
        foreach ($edges as $clock => $isShown) {
            same($isShown, show($html, Fixture::page(['at' => $utc("2026-10-01 $clock+03:00")])) !== '', "$clock, проход $pass");
        }
    }
});
test('time.area', function () use ($edges, $utc, $db) {
    foreach (['header' => 'tm-head', 'footer' => 'tm-foot'] as $place => $code) {
        $store = Fixture::page()->views();
        $view = $store->create($code, $code, '', $place);
        $store->publish($view, $store->addVersion($view, ['item' => "<$place>{{ site.year }}".block(news('view="tm" limit="1" from="2026-10-01 10:00" until="2026-10-01 12:00"'))."</$place>"]));
        call('cms_view_place_set', ['place' => $place, 'view' => $code]);
        foreach ([1, 2] as $pass) {
            foreach ($edges as $clock => $isShown) {
                Fixture::page(['at' => $utc("2026-10-01 $clock+03:00")]);
                same($isShown, str_contains((string) Yii::$app->skeeks->siteArea($place), 'data-sx-block'), "$place $clock, проход $pass");
            }
        }
        // Новый год: у сайта он уже наступил, в UTC ещё нет.
        foreach (['2026-12-31 23:59:59' => '2026', '2027-01-01 00:00:00' => '2027'] as $moment => $year) {
            Fixture::page(['at' => $utc("$moment+03:00")]);
            ok(str_contains((string) Yii::$app->skeeks->siteArea($place), "<$place>$year") || str_contains(strip_tags((string) Yii::$app->skeeks->siteArea($place)), $year), "$place: $moment");
        }
    }
    $db->createCommand()->update('{{%cms_site_view_place}}', ['is_active' => 0], ['cms_site_id' => Fixture::$site->id])->execute();
    skeeks\siteblocks\cache\DataTags::invalidate([skeeks\siteblocks\cache\DataTags::schema()]);
});
test('time.year', function () use ($utc) {
    foreach (['2026-12-31 23:59:59' => '2026', '2027-01-01 00:00:00' => '2027'] as $moment => $year) {
        same($year, strip_tags(show('<sx-block type="contacts" view="tm-year"></sx-block>', Fixture::page(['at' => $utc("$moment+03:00")]))), $moment);
    }
});
test('time.preview.block', function () {
    $status = fn (string $at) => call('cms_view_preview', ['code' => 'tm', 'at' => $at, 'with' => ['content' => Fixture::$news->code, 'from' => '2026-10-01 10:00', 'until' => '2026-10-01 12:00']])['status'];
    same(['off', 'ok', 'ok', 'off'], array_map($status, ['2026-10-01 09:59', '2026-10-01 10:00', '2026-10-01 11:59', '2026-10-01 12:00']));
});
test('time.preview.set', function () use ($make, $save, $utc) {
    $id = $make();
    $set = newSet();
    $save($id, 'aa', '<p>Срочно</p>', ['from' => '2026-10-01 10:00', 'change_set_id' => $set]);
    $url = call('cms_change_set_preview', ['change_set_id' => $set, 'at' => '2026-10-01 10:00'])['links'][0]['url'];
    ok(preg_match('~sx-preview=\d+\.\d+\.(\d+)\.~', rawurldecode($url), $m) === 1, $url);
    same($utc('2026-10-01 10:00+03:00'), (int) $m[1]);
});
test('time.search', function () use ($make, $save, $hour) {
    $id = $make('Поиск по времени');
    $save($id, 'aa', '<p>Идущаясейчас</p>', ['from' => $hour(-1), 'until' => $hour(1)]);
    $save($id, 'bb', '<p>Ужезакончилась</p>', ['from' => $hour(-5), 'until' => $hour(-1)]);
    $found = fn (string $text) => array_column((new StorefrontSuggest)->page($text, 'pages', 1)['items'], 'id');
    same([[$id], []], [$found('Идущаясейчас'), $found('Ужезакончилась')]);
});
test('time.admin', function () use ($make, $save, $hour) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['from' => $hour(-1), 'until' => $hour(1)]);
    $save($id, 'bb', '<p>2</p>', ['from' => $hour(-5), 'until' => $hour(-1)]);
    $save($id, 'cc', '<p>3</p>', ['from' => '2090-10-01 10:00']);
    $page = new SectionsPage(CmsTree::findOne($id));
    same(['shown', 'expired', 'waiting'], array_column($page->rows(), 'status'));
    ok(str_contains($html = SectionsPage::render('list', ['page' => $page]), 'Появится 01.10.2090 10:00'), 'срок — тот, что ввели');
});
test('time.admin.row', function () use ($make, $save, $zone) {
    // Дата в строке списка — слова автора, пояс приложения и сервера её не меняет. 8 марта 02:30 в Нью-Йорке не бывает, но записали именно так.
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['from' => '2076-03-08 02:30']);
    Yii::$app->timeZone = 'America/New_York';
    try {
        ok(str_contains(SectionsPage::render('list', ['page' => new SectionsPage(CmsTree::findOne($id))]), 'Появится 08.03.2076 02:30'), 'срок сдвинулся');
    } finally {
        Yii::$app->timeZone = 'UTC';
    }
});
test('time.api', function () use ($make, $save, $hour) {
    $id = $make();
    $save($id, 'aa', '<p>1</p>', ['from' => $hour(-1), 'until' => $hour(1)]);
    $list = call('cms_section_list', ['tree_id' => $id]);
    same(['shown', $hour(-1), $hour(1)], [$list['items'][0]['status'], $list['items'][0]['from'], $list['items'][0]['until']]);
    // Единственная секция идёт: предупреждения «посетитель увидит пустое место» быть не должно.
    ok(!str_contains(implode(' ', $list['warnings']), 'вне срока'), implode(' ', $list['warnings']));
    $edited = call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $list['items'][0]['revision'], 'from' => $hour(-5), 'until' => $hour(-1)]);
    same('expired', $edited['status']);
    ok(str_contains(implode(' ', $edited['warnings']), 'вне срока'), 'а закончилась — предупреждает');
});
test('time.script.right', function () use ($make, $save, $hour) {
    // Срок секции со скриптом вышел час назад: посетитель кода уже не видит, поэтому вернуть её на страницу может только ключ с правом на скрипты.
    $id = $make();
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'name' => 'Имя', 'html' => '<p>1</p><script>a()</script>', 'from' => $hour(-5), 'until' => $hour(-1)], scripter());
    $revision = fn () => call('cms_section_get', ['tree_id' => $id, 'code' => 'aa'])['revision'];
    barred('cms.view.script', fn () => call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision(), 'until' => $hour(5)]));
    // А идёт — продлить может любой, у кого есть право на раздел.
    call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision(), 'until' => $hour(1)], scripter());
    same('shown', call('cms_section_save', ['tree_id' => $id, 'code' => 'aa', 'revision' => $revision(), 'until' => $hour(5)])['status']);
});
test('time.author', function () use ($utc) {
    ok(str_contains(skeeks\siteblocks\services\ViewStore::author($utc('2026-10-01 00:30+03:00'), null), '01.10.2026 00:30'), 'время редакции');
});
test('time.dates', function () use ($zones, $zone, $utc) {
    // День и час в блоке — те же, что печатает страница записи. Кеш общий: пояс сменился — прежней даты нет.
    view('tm-date', 'content', '{{ item.date | date: "%d.%m.%Y %H:%M" }} {{ item.date }}');
    foreach (['23:59' => '2026-09-30', '00:00' => '2026-10-01', '02:59' => '2026-10-01', '03:00' => '2026-10-01'] as $clock => $day) {
        $id = Fixture::element("tm$clock", ['name' => "В $clock", 'published_at' => $time = $utc("$day $clock+03:00")]);
        foreach (['Europe/Moscow', ...array_keys($zones), 'Europe/Moscow'] as $name) {
            $zone($name ?: null);
            $right = Yii::$app->formatter->asDatetime($time, 'php:d.m.Y H:i').' '.Yii::$app->formatter->asDatetime($time, 'php:Y-m-d\TH:i:sP');
            foreach ([1, 2] as $pass) {
                same($right, show(block(news("view=\"tm-date\" ids=\"$id\""))), "$clock в поясе «{$name}», проход $pass");
            }
        }
    }
    $zone('Europe/Moscow');
    $id = Fixture::element('tm-one', ['name' => 'Одна', 'published_at' => $utc('2026-10-01 02:59+03:00')]);
    ok(str_starts_with(show(block(news("view=\"tm-date\" ids=\"$id\""))), '01.10.2026 02:59'), 'московская ночь — уже новый день');
});
test('time.schema', function () use ($utc) {
    $id = Fixture::element('tm-schema', ['name' => 'Статья', 'published_at' => $utc('2026-10-01 00:30+03:00'), 'tree_id' => Fixture::$trees[Fixture::$site->id.'/blog']->id]);
    $html = (new ReflectionMethod(skeeks\siteblocks\page\PagePart::class, 'article'))->invoke(null, CmsContentElement::findOne($id), 'article');
    ok(str_contains($html, '"datePublished":"2026-10-01T00:30:00+03:00"'), $html);
});
test('time.fields', function () use ($zones, $zone, $utc, $db) {
    foreach (['tmDay' => 'date', 'tmMoment' => 'datetime'] as $code => $type) {
        $db->createCommand()->insert('{{%cms_content_property}}', ['name' => $code, 'code' => $code, 'property_type' => 'N', 'component' => 'skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeDate', 'component_settings' => serialize(['type' => $type]), 'is_multiple' => 0, 'cms_site_id' => Fixture::$site->id])->execute();
        Fixture::$ids["prop.$code"] = (int) $db->lastInsertID;
        $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => Fixture::$ids["prop.$code"], 'cms_content_id' => Fixture::$news->id])->execute();
    }
    skeeks\siteblocks\cache\DataTags::invalidate([skeeks\siteblocks\cache\DataTags::schema()]);
    view('tm-day', 'content', '{{ item.props.tmDay | date: "%d.%m.%Y %H:%M" }}');
    view('tm-moment', 'content', '{{ item.props.tmMoment | date: "%d.%m.%Y %H:%M" }}');
    foreach ($zones as $name => [$autumn]) {
        $zone($name ?: null);
        $of = function (string $code, string $value) use ($name): string {
            static $k = 0;
            $id = Fixture::element('tmf'.md5($name).++$k, ['name' => 'Поле'], [$code => $value]);

            return show(block(news('view="'.($code === 'tmDay' ? 'tm-day' : 'tm-moment')."\" ids=\"$id\"")));
        };
        // Только дата: полночь приложения (прежний календарь), полночь сайта (нынешний), строка из обмена — всё это один и тот же день.
        foreach ([(string) $utc('2026-10-01 00:00Z'), (string) $utc("2026-10-01 00:00$autumn"), '2026-10-01', '01.10.2026'] as $value) {
            same('01.10.2026 00:00', $of('tmDay', $value), "$name: день из «{$value}»");
        }
        same('31.12.1965 00:00', $of('tmDay', (string) $utc('1965-12-31 00:00Z')), "$name: до 1970 года");
        // Дата и время: как на странице записи, строка без времени — тот же день.
        foreach ([(string) $utc('2026-10-01 00:30+03:00'), '2026-10-01 12:30', '2026-10-01T12:30:00+03:00'] as $value) {
            same(Yii::$app->formatter->asDatetime($value, 'php:d.m.Y H:i'), $of('tmMoment', $value), "$name: время из «{$value}»");
        }
        same('01.10.2026 00:00', $of('tmMoment', '2026-10-01'), "$name: строка без времени");
        foreach (['не дата', '2026-13-45', ''] as $value) {
            same('', $of('tmMoment', $value), "не дата: $value");
        }
    }
    $zone('Europe/Moscow');
});
test('time.two.sites', function () use ($zone, $utc) {
    // Два сайта подряд в одном процессе: часы у каждого свои.
    $at = $utc('2026-10-01 10:30+03:00');
    $html = block(news('view="tm" limit="1" until="2026-10-01 12:00"'));
    foreach ([1, 2] as $pass) {
        $zone('Europe/Moscow');
        ok(show($html, Fixture::page(['at' => $at])) !== '', "Москва, проход $pass");
        $zone('Asia/Vladivostok');
        same('', show($html, Fixture::page(['at' => $at])), "Владивосток, проход $pass");
    }
    $zone('Europe/Moscow');
});
$zone($wasZone);
