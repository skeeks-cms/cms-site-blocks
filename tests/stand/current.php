<?php
// Открытая страница: значение current, данные page, section, site, сроки показа, min-items, вопросы и ответы.
use skeeks\siteblocks\Period;

view('n', 'content', '<i>{{ item.name }}</i>');
view('s', 'section', '<i>{{ item.name }}</i>');
view('m', 'menu', '<i>{{ item.name }}</i>');
$first = Fixture::$ids['first'];

test('current.section', function () {
    $html = block(news('view="n" section="current"'));
    visit('blog');
    same('<i>Вторая</i> <i>Первая</i>', show($html));
    visit('uslugi');
    same('<i>Третья</i>', show($html));
    same('<i>Ссылка</i> <i>Дизайн</i>', show(block('type="section" parent="current" view="s"')));
    same('<i>Ссылка</i> <i>Дизайн</i>', show(block('type="menu" root="current" view="m"')));
    visit();
    foreach ([$html, block('type="section" parent="current" view="s"'), block('type="menu" root="current" view="m"')] as $html) {
        same('error:current.missing', reason($html), 'нет раздела — запасной текст, а не список без отбора');
        same('ЗАПАСНОЙ', Fixture::page()->prepare($html));
    }
    // раздел чужого сайта открытым не считается
    (function ($tree) { $this->_tree = $tree; })->call(Yii::$app->cms, Fixture::$trees[Fixture::$other->id.'/blog']);
    same('error:current.missing', reason(block(news('view="n" section="current"'))));
});
test('current.missing.forgotten', function () {
    // отказ на посторонней странице не мешает странице, где раздел есть
    $html = block(news('view="n" section="current" limit="5"'));
    visit();
    same('error:current.missing', reason($html));
    visit('uslugi');
    same('<i>Третья</i>', show($html));
});
test('current.exclude', function () use ($first) {
    $html = block(news('view="n" exclude="current"'));
    visit('blog', $first);
    same('<i>Третья</i> <i>Вторая</i>', show($html));
    visit('blog', Fixture::$ids['second']);
    same('<i>Третья</i> <i>Первая</i>', show($html), 'у каждой записи свой список, из кеша чужой не приходит');
    visit('blog');
    same('<i>Третья</i> <i>Вторая</i> <i>Первая</i>', show($html), 'исключать нечего — список целый');
    same('<i>Вторая</i>', show(block(news("view=\"n\" exclude=\"$first, ".Fixture::$ids['third'].'"'))));
    visit('blog', $first);
    same('<i>Вторая</i>', show(block(news('view="n" exclude="'.Fixture::$ids['third'].', current"'))));
    same('error:param.value', reason(block(news('view="n" exclude="current;1"'))));
    same('error:param.value', reason(block(news('view="n" ids="current"'))));
    visit('blog');
    same('<i>Услуги</i>', show(block('type="section" view="s" exclude="current"')));
});
test('current.filter', function () use ($first) {
    Fixture::linkField(Fixture::$news, 'related', Fixture::$news);
    Fixture::linkField(Fixture::$news, 'theme', null);
    Yii::$app->db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => Fixture::$ids['second'], 'property_id' => Fixture::$ids['prop.related'], 'value' => $first, 'value_enum' => $first])->execute();
    $uslugi = Fixture::$trees[Fixture::$site->id.'/uslugi']->id;
    Yii::$app->db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => $first, 'property_id' => Fixture::$ids['prop.theme'], 'value' => $uslugi, 'value_enum' => $uslugi])->execute();
    Yii::$app->cache->flush();
    $html = block(news('view="n" filter-related="current"'));
    visit('blog', $first);
    same('<i>Вторая</i>', show($html));
    visit('blog', Fixture::$ids['third']);
    same('', show($html));
    visit('blog');
    same('error:current.missing', reason($html));
    visit('uslugi');
    same('<i>Первая</i>', show(block(news('view="n" filter-theme="current"'))));
    // открыта запись другого вида
    $alien = Fixture::element('work', ['name' => 'Работа', 'content_id' => 1, 'tree_id' => null]);
    visit('blog', $alien);
    same('error:current.missing', reason($html));
});
test('page.variables', function () use ($first) {
    view('vars', 'content', ['wrapper' => '<b>{{ page.name }}|{{ page.kind }}|{{ section.name }}|{{ site.name }}</b>{{ items }}', 'item' => '<i>{{ item.name }}{% if item.section.id == section.id %}*{% endif %}</i>']);
    $html = block(news('view="vars" limit="2" sort="date-asc"'));
    visit('blog');
    same('<b>Блог|section|Блог|Сайт site</b><i>Первая*</i> <i>Вторая</i>', show($html));
    visit('blog/tips', $first);
    same('<b>Первая|record|Советы|Сайт site</b><i>Первая</i> <i>Вторая*</i>', show($html), 'другая страница — другой кусок');
    visit();
    same('<b>|other||Сайт site</b><i>Первая</i> <i>Вторая</i>', show($html));
    view('urls', 'contacts', '<a href="{{ page.url }}">{{ section.url }}|{{ site.url }}</a><img src="{{ site.logo | thumb: 50, 50 }}">');
    Yii::$app->db->createCommand()->update('{{%cms_site}}', ['image_id' => Fixture::$image], ['id' => Fixture::$site->id])->execute();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne(Fixture::$site->id));
    visit('blog');
    ok((bool) preg_match('~^<a href="[^"]*/blog">[^|]*/blog\|http://blocks\.test</a><img src="/uploads/[^"]+w=50~', $html = show(block('type="contacts" view="urls"'))), $html);
});
test('page.closed', function () {
    foreach (['page.id', 'section.pid', 'section.description_full', 'site.id', 'site.db', 'page.section', 'user', 'request'] as $path) {
        same(['field.unknown'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', ['item' => "{{ $path }}"])), $path);
    }
    same(['variable.taken'], array_map(fn ($issue) => $issue->code, Fixture::page()->checkParts('content', ['item' => '{% assign page = "x" %}1'])), 'только чтение');
});
test('page.key', function () use ($first) {
    // шаблон страницу не называет — кусок один на все; называет — свой у каждой
    $cached = function (string $view) use ($first) {
        $html = block(news("view=\"$view\" limit=\"2\""));
        Yii::$app->cache->flush();
        visit('blog', $first);
        Fixture::page()->prepare($html);
        visit('uslugi');
        $page = Fixture::page();
        $page->prepare($html);

        return $page->results()[0]->cached;
    };
    same([true, false], [$cached('n'), $cached('vars')]);
    // section="current": страницам одного раздела — общий кусок
    $html = block(news('view="n" section="current"'));
    visit('blog', $first);
    Fixture::page()->prepare($html);
    visit('blog', Fixture::$ids['third']);
    $page = Fixture::page();
    $page->prepare($html);
    same(true, $page->results()[0]->cached);
});

// --- сроки
test('period.parse', function () {
    $at = fn (string $text) => (new DateTimeImmutable($text, new DateTimeZone(Yii::$app->timeZone)))->getTimestamp();
    same([false, true, true, false], array_map(fn ($now) => Period::isOpen('2026-10-01', '2026-11-01', $at($now)), ['2026-09-30 23:59:59', '2026-10-01', '2026-10-31 23:59:59', '2026-11-01']), 'until не входит');
    same([false, true], array_map(fn ($now) => Period::isOpen('2026-10-01 12:30', null, $at($now)), ['2026-10-01 12:29:59', '2026-10-01 12:30']));
    same(true, Period::isOpen('2026-10-01T12:30', null, $at('2026-10-01 12:30')));
    foreach (['2026-09-31', '01.10.2026', 'tomorrow', '', '2026-10-01 25:00', '2026-1-1', '2026-10-01 12:30:00'] as $bad) {
        ok(str_starts_with(refusal(fn () => Period::isOpen($bad, null, 0)), 'param.value'), $bad);
    }
    ok(str_starts_with(refusal(fn () => Period::isOpen('2026-10-02', '2026-10-02', 0)), 'param.value'), 'пустой срок');
    // время сайта, а не сервера
    $zone = Yii::$app->timeZone;
    Yii::$app->timeZone = 'Asia/Vladivostok';
    $east = Period::isOpen('2026-10-01', null, strtotime('2026-09-30 14:30:00 UTC'));
    Yii::$app->timeZone = 'Europe/Moscow';
    $west = Period::isOpen('2026-10-01', null, strtotime('2026-09-30 14:30:00 UTC'));
    Yii::$app->timeZone = $zone;
    same([true, false], [$east, $west]);
});
test('period.show', function () {
    $day = fn (int $days) => date('Y-m-d', time() + 86400 * $days);
    foreach (['n' => news('view="n"'), 'm' => 'type="menu" view="m"'] as $attributes) {
        ok(show(block("$attributes from=\"{$day(-1)}\" until=\"{$day(2)}\"")) !== '', 'в срок');
        foreach (["from=\"{$day(1)}\"", "until=\"{$day(0)}\""] as $period) {
            same('<p></p>', Fixture::page()->prepare('<p>'.block("$attributes $period").'</p>'), "вне срока — ничего, и запасного текста тоже: $period");
            same('off:', reason(block("$attributes $period")));
        }
        same('error:param.value', reason(block("$attributes from=\"завтра\"")));
    }
    // граница проходит, пока блок лежит в кеше
    $until = date('Y-m-d H:i', time() + 60 - time() % 60);
    $html = block(news("view=\"n\" until=\"$until\""));
    ok(show($html) !== '', 'ещё идёт');
    ok(!Period::isOpen(null, $until, strtotime($until)), 'срок сверяется до кеша');
});
test('period.nested', function () {
    // блок со сроком внутри другого, взятого из кеша
    $day = fn (int $days) => date('Y-m-d', time() + 86400 * $days);
    view('outer', 'contacts', '<b><sx-block type="menu" view="m" until="'.$day(0).'"></sx-block><sx-block type="menu" view="m" limit="1"></sx-block></b>');
    foreach ([1, 2] as $try) {
        same('<b><i>Услуги</i></b>', show(block('type="contacts" view="outer"')));
    }
});

// --- min-items и пустая секция
test('min-items', function () {
    view('sec', 'content', ['wrapper' => '<section><h2>Новости</h2>{{ items }}</section>', 'item' => '<i>{{ item.name }}</i>']);
    foreach (['min-items="3"' => true, 'min-items="4"' => false, 'min-items="2" limit="2"' => true, 'section="blog" min-items="3"' => false] as $more => $shown) {
        same($shown, show(block(news("view=\"sec\" $more"))) !== '', $more);
        same($shown ? 'ok:' : 'empty:', reason(block(news("view=\"sec\" $more"))));
    }
    same('<p></p>', Fixture::page()->prepare('<p>'.block(news('view="sec" min-items="4"')).'</p>'), 'ни обёртки, ни запасного текста');
    same('error:param.value', reason(block(news('view="sec" min-items="5" limit="4"'))));
    view('sec2', 'content', ['wrapper' => '<section>{{ items }}{{ count }}</section>', 'item' => '1', 'empty' => '<p>мало</p>']);
    same('<section><p>мало</p>0</section>', show(block(news('view="sec2" min-items="4"'))));
});

// --- вопросы и ответы
/** Разметка, которую страница получила перед закрытием. */
function markup(string $html, ?skeeks\siteblocks\SiteBlocks &$page = null, bool $ajax = false): array
{
    Yii::$app->set('view', ['class' => yii\web\View::class]);
    $page = Fixture::page();
    $ajax ? Yii::$app->request->headers->set('X-Requested-With', 'XMLHttpRequest') : Yii::$app->request->headers->remove('X-Requested-With');
    $page->prepare($html);
    ob_start();
    Yii::$app->view->trigger(yii\web\View::EVENT_END_BODY);
    $out = ob_get_clean();
    Yii::$app->request->headers->remove('X-Requested-With');
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $out, $m);

    return array_map(fn ($json) => json_decode($json, true, 64, JSON_THROW_ON_ERROR), $m[1]);
}
test('faq.markup', function () use ($first) {
    Fixture::element('q', ['name' => 'Сколько <b>стоит</b> </script>?', 'description_short' => '<p>Много&nbsp;<i>денег</i></p></script><script>alert(1)</script>', 'tree_id' => null, 'priority' => 1]);
    Yii::$app->cache->flush();
    view('faq', 'content', '<details><summary>{{ item.name }}</summary>{{ item.intro | raw }}</details>');
    $html = block(news('view="faq" schema="faq" ids="'.Fixture::$ids['q'].",$first,".Fixture::$ids['second'].'"'));
    foreach (['первый показ', 'из кеша'] as $try) {
        $all = markup($html, $page);
        same(1, count($all), $try);
        same(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [
            ['@type' => 'Question', 'name' => 'Сколько <b>стоит</b> </script>?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Много денег']],
            ['@type' => 'Question', 'name' => 'Первая', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Кратко о первой']],
        ]], $all[0], "$try: те же записи, без той, у которой нет ответа");
    }
    same('schema.empty', $page->results()[0]->notices[0][0]);
    // два блока — одна разметка, повтор вопроса — один раз
    $all = markup($html.block(news("view=\"faq\" schema=\"faq\" ids=\"$first\"")).block(news('view="faq"')));
    same([1, 2], [count($all), count($all[0]['mainEntity'])]);
    same([], markup(block(news('view="faq"'))), 'не просили — нет');
    same([], markup($html.'<div itemscope itemtype="https://schema.org/FAQPage"></div>'), 'своя разметка автора важнее');
    same([], markup($html, $page, true), 'в подгрузке не нужна');
    same([], markup(block(news("view=\"faq\" schema=\"faq\" ids=\"$first\" min-items=\"2\" limit=\"2\""))), 'блок не выведен — вопросов на странице нет');
    view('faqe', 'content', ['item' => '{{ item.name }}{{ item.intro }}', 'empty' => 'пусто']);
    same([], markup(block(news("view=\"faqe\" schema=\"faq\" ids=\"$first\" min-items=\"2\" limit=\"2\""))), 'выведен только текст о пустом списке');
    same('error:schema.answer', reason(block(news('view="n" schema="faq"'))), 'ответа на странице нет');
    same('error:param.value', reason(block(news('view="faq" schema="howto"'))));
    same('error:param.unknown', reason(block('type="section" view="s" schema="faq"')));
});
