<?php
// Шапка и подвал по шаблонам сайта: места, данные, готовые части, пределы, переход на шапку темы. Без HTTP — его проверяет areas.php.
use skeeks\cms\models\{CmsContentElement, CmsTree, CmsUser};
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace, CmsSiteViewPlaceVersion};
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\SiteBlocks;

$db = Yii::$app->db;
$at = fn (string $dir) => Fixture::$trees[Fixture::$site->id.'/'.$dir]->id;
/** Новая редакция шапки или подвала; без публикации — $publish = false. */
function areaView(string $code, string|array $parts, string $purpose = 'header', bool $publish = true): CmsSiteView
{
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, "Шаблон $code", '', $purpose);
    $version = $store->addVersion($view, is_array($parts) ? $parts : ['item' => $parts]);
    $publish and $store->publish($view, $version);

    return $view;
}
/** Новая страница, и на ней — то, что получит тема от точки ядра. */
function area(string $area = 'header', array $config = []): ?string
{
    Fixture::page($config);

    return Yii::$app->skeeks->siteArea($area);
}
function areaWhy(string $area = 'header'): string
{
    $result = Yii::$app->siteBlocks->areaResult($area);

    return $result ? trim("$result->status $result->code") : 'не спрашивали';
}
/** Без служебных признаков и пробелов между тегами. */
function plain(?string $html): ?string
{
    return $html === null ? null : trim(preg_replace(['~ data-sx-[a-z]+(="[^"]*")?~', '~<span style="display:contents">(.*?)</span>~', '~>\s+<~'], ['', '$1', '><'], $html));
}
$store = fn () => Fixture::page()->views();
$off = function () { CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]); Yii::$app->cache->flush(); };
$code = fn (callable $call) => explode(' ', refusal($call))[0];

test('area.none', function () use ($store, $off) {
    visit('blog');
    same([null, null, 'не спрашивали'], [area(), area('footer'), areaWhy('footer')]);
    same(null, area('sidebar'), 'других мест ядро не знает');
    areaView('head', '<header>x</header>');
    same(null, area(), 'шаблон без места ничего не меняет');
    $three = fn () => queries(function () { area(); Yii::$app->skeeks->siteArea('footer'); Yii::$app->skeeks->siteArea('header'); });
    Yii::$app->cache->flush();
    same([1, 0], [count($three()), count($three())], 'мест нет — один короткий запрос, и дальше его помнит кеш');
    Yii::$app->set('siteBlocks', ['class' => SiteBlocks::class]);
    Yii::$app->skeeks->siteArea('header');
    same(false, Yii::$app->has('siteBlocks', true), 'и компонент такой странице не нужен');
    $store()->setAreaPlace($store()->find('head'));
    same('<header>x</header>', area(), 'первое место видно сразу');
    Yii::$app->cache->flush();
    same(1, count(array_filter($three(), fn ($sql) => str_contains($sql, 'cms_site_view_place` `p`'))), 'места шапки и подвала читаются вместе');
    $store()->offAreaPlace('header');
    same(null, area());
    // Черновик места в базе выключен: предпросмотр называет его сам.
    $places = $store()->places();
    [$place, $version] = $places->draft($places->areaKey('footer'), (int) areaView('foot', '<footer>черновик</footer>', 'footer')->id, true);
    same(null, area('footer'), 'на сайте его нет');
    Yii::$app->set('siteBlocks', Fixture::page()->withDrafts([], [(int) $place->id => (int) $version->id]));
    Yii::$app->get('siteBlocks'); // как PagePreview: компонент создан сразу
    same('<footer>черновик</footer>', Yii::$app->skeeks->siteArea('footer'), 'а в предпросмотре есть');
    $off();
});
test('area.order', function () use ($store, $off, $at) {
    foreach (['s' => 'САЙТ', 'b' => 'БЛОГ', 't' => 'СОВЕТЫ'] as $key => $text) {
        areaView("h-$key", "<header>$text</header>");
    }
    areaView('f-s', '<footer>ПОДВАЛ</footer>', 'footer');
    $see = function (?string $dir, ?string $element = null) use ($at): array {
        visit($dir, $element === null ? null : Fixture::$ids[$element]);

        return [strip_tags((string) area()) ?: null, strip_tags((string) Yii::$app->skeeks->siteArea('footer')) ?: null];
    };
    $store()->setAreaPlace($store()->find('h-b'), 'blog');
    same([[null, null], ['БЛОГ', null], ['БЛОГ', null], [null, null]], [$see('uslugi'), $see('blog'), $see('blog/tips'), $see(null)], 'раздел вместе с подразделами; подвал — отдельно');
    $store()->setAreaPlace($store()->find('h-s'));
    $store()->setAreaPlace($store()->find('f-s'));
    same([['САЙТ', 'ПОДВАЛ'], ['БЛОГ', 'ПОДВАЛ'], ['САЙТ', 'ПОДВАЛ']], [$see('uslugi'), $see('blog/tips'), $see(null)], 'без раздела — место сайта');
    $store()->setAreaPlace($store()->find('h-t'), $at('blog/tips'));
    same(['СОВЕТЫ', 'ПОДВАЛ'], $see('blog/tips'), 'ближайшее вверх');
    // Запись: её основной раздел, а не тот, через который её открыли.
    same(['СОВЕТЫ', 'ПОДВАЛ'], $see('uslugi', 'second'));
    same(['БЛОГ', 'ПОДВАЛ'], $see(null, 'first'));
    Fixture::element('alone', ['name' => 'Без раздела', 'tree_id' => null]);
    same(['САЙТ', 'ПОДВАЛ'], $see('blog', 'alone'), 'записи без раздела — место сайта');
    same(['САЙТ', 'ПОДВАЛ'], $see(null, 'foreign'), 'запись другого сайта');
    ok($store()->offAreaPlace('header', 'blog/tips'), 'выключено');
    same(false, $store()->offAreaPlace('header', 'blog/tips'));
    same(['БЛОГ', 'ПОДВАЛ'], $see('blog/tips'), 'выключенного места будто нет');
    // Место решает раньше состояния шаблона: иначе у раздела с короткой шапкой вдруг появилась бы общая.
    $store()->setActive($store()->find('h-b'), false);
    same([[null, 'ПОДВАЛ'], 'error view.off'], [$see('blog'), areaWhy()]);
    $store()->setActive($store()->find('h-b'), true);
    $store()->point($store()->find('h-b'), 0);
    same([[null, 'ПОДВАЛ'], 'error view.draft'], [$see('blog'), areaWhy()]);
    ok(str_contains(implode(' ', $store()->places()->idle()), 'шапка, раздел «Блог»»: шаблон «h-b» не опубликован, шапка — по настройке темы, а не шаблон всего сайта'), implode(' ', $store()->places()->idle()));
    $store()->offAreaPlace('footer');
    same(['САЙТ', null], $see('uslugi'));
    $history = $store()->places()->history($store()->places()->find($store()->places()->areaKey('footer')));
    same([0, 1], array_map(fn ($row) => (int) $row->is_active, $history), 'история места');
    $off();
});
test('area.error.page', function () use ($store, $off) {
    $store()->setAreaPlace(areaView('h-s', '<header>САЙТ {{ page.kind }} {{ section.name }}<sx-block type="content" content="'.Fixture::$news->code.'" section="current" view="mini">нет раздела</sx-block></header>'));
    view('mini', 'content', '<b>{{ item.name }}</b>');
    $store()->setAreaPlace(areaView('h-b', '<header>БЛОГ</header>'), 'blog');
    visit('blog');
    same('<header>БЛОГ</header>', area());
    // Ошибка случилась, когда раздел уже найден: выключенная запись внутри раздела.
    $page = Yii::$app->siteBlocks;
    Yii::$app->errorHandler->exception = new yii\web\NotFoundHttpException('нет');
    same('<header>САЙТ other нет раздела</header>', plain(preg_replace('~\s+~', ' ', (string) Yii::$app->skeeks->siteArea('header'))), 'та же страница, уже с ошибкой');
    Yii::$app->errorHandler->exception = null;
    same('<header>БЛОГ</header>', Yii::$app->skeeks->siteArea('header'));
    same(null, $page->opened, 'страница, которую видят блоки, вернулась');
    $off();
});
test('area.refusals', function () use ($store, $off, $code) {
    $header = areaView('head', '<header>x</header>');
    $footer = areaView('foot', '<footer>x</footer>', 'footer');
    $card = view('mini', 'content', '<b>{{ item.name }}</b>');
    $places = fn () => $store()->places();
    same('view.purpose', $code(fn () => $places()->set($places()->areaKey('header'), $footer)));
    same('view.purpose', $code(fn () => $places()->set($places()->areaKey('footer'), $card)));
    same('place.area', $code(fn () => $store()->setAreaPlace($card)), 'карточка');
    same('place.area', $code(fn () => $places()->areaKey('sidebar')));
    same('view.source', $code(fn () => $store()->setPlace('content', $header)));
    same('error:view.source', reason(block(news('view="head"'))), 'шапка — не карточка блока');
    same('view.unknown', $code(fn () => Fixture::page()->views(Fixture::$other)->setAreaPlace($header)));
    same('view.unknown', $code(function () use ($header) { $places = Fixture::page()->views(Fixture::$other)->places(); $places->set($places->areaKey('header'), $header); }), 'чужой шаблон мимо ViewStore');
    same('section.unknown', $code(fn () => $store()->setAreaPlace($header, Fixture::$trees[Fixture::$other->id.'/blog']->id)), 'раздел чужого сайта');
    same('section.unknown', $code(fn () => $store()->setAreaPlace($header, 'blog/hidden')));
    same('view.draft', $code(fn () => $store()->setAreaPlace(areaView('h-draft', '<header>x</header>', 'header', false))));
    $store()->setActive($header, false);
    same('view.off', $code(fn () => $store()->setAreaPlace($header)));
    $store()->setActive($header, true);
    same('view.source', $code(fn () => $store()->create('h-x', 'x', 'menu', 'header')), 'источника у шапки нет');
    same('view.part', $code(fn () => $store()->addVersion($header, ['item' => 'x', 'wrapper' => '{{ items }}'])));
    same('view.part', $code(fn () => $store()->addVersion($header, ['item' => 'x'], '', ['t' => 'string'])));
    foreach (['<header>' => 'html.open', '</header>' => 'html.close', '<header>{% if page.name %}<div>{% endif %}</header>' => 'html.close', '{{ item.name }}' => 'field.unknown', '{% part "wishlist" %}' => 'part.unknown', '{% part "cart", total: "true" %}' => 'part.argument', '{% part "mobile-menu", root: "net" %}' => 'part.argument', '' => 'view.item',
        '{% part "mobile-menu", root: "blog/hidden" %}' => 'part.argument', '<script>x</script>' => 'html.tag', str_repeat('<sx-block type="menu" view="m"></sx-block>', 21) => 'limit.blocks', '<sx-block type="menu" colour="red"></sx-block>' => 'param.unknown', '<form>{% part "search" %}</form>' => 'html.nested'] as $text => $issue) {
        $says = refusal(fn () => areaView('h-bad', (string) $text));
        ok(str_starts_with($says, 'view.invalid') && in_array($issue, array_map(fn ($i) => $i->code, Fixture::page()->checkArea('header', ['item' => $text])), true), "$text: $says");
    }
    // Выключатель и быстрый сайт.
    $store()->setAreaPlace($header);
    Yii::$app->params['siteBlocks']['areas'] = false;
    same([null, 'не спрашивали'], [area(), areaWhy()]);
    same(['areas_off', 'areas_off'], [$code(fn () => $store()->setAreaPlace($header, 'blog')), $code(fn () => $store()->create('h-new', 'x', '', 'header'))]);
    unset(Yii::$app->params['siteBlocks']['areas']);
    same('<header>x</header>', area());
    $quick = shell_exec('SX_SRC='.escapeshellarg((string) getenv('SX_SRC')).' php -r '.escapeshellarg('define("QUICK_SITE", 1); require "'.__DIR__.'/boot.php"; echo "\nпо умолчанию ", (int) skeeks\siteblocks\SiteBlocks::areAreasEnabled(); Yii::$app->params["siteBlocks"]["areas"] = true; echo (int) skeeks\siteblocks\SiteBlocks::areAreasEnabled();').' 2>&1');
    ok(str_contains((string) $quick, 'по умолчанию 01'), 'быстрый сайт: '.$quick);
    $off();
});
test('area.data', function () use ($store, $off, $db) {
    $db->createCommand()->update('{{%cms_site}}', ['image_id' => Fixture::$image, 'name' => 'Сайт <b>"№1"</b> {{ page.name }}'], ['id' => Fixture::$site->id])->execute();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne(Fixture::$site->id));
    fragment('hint', '<i title="{{ t }}">{{ t }}</i>', ['t' => 'string'], '.hint{color:red}');
    $store()->setAreaPlace(areaView('head', '<header><a href="{{ site.url }}"><img src="{{ site.logo | thumb: 200, 60 }}" alt="{{ site.name }}"></a>{% render "hint", t: section.name %}<u>{{ page.kind }}|{{ page.name }}|{{ page.url }}|{{ section.code }}</u></header>'));
    visit('blog/tips');
    $html = (string) area();
    ok(str_contains($html, 'alt="Сайт &lt;b&gt;&quot;№1&quot;&lt;/b&gt; {{ page.name }}"'), $html);
    ok((bool) preg_match('~<img src="/[^"]+\?w=200&amp;h=60[^"]*"~', $html) && str_contains($html, '<i title="Советы">Советы</i><u>section|Советы|/blog/tips|tips</u>'), $html);
    visit(null, Fixture::$ids['first']);
    ok(str_contains((string) area(), '<u>record|Первая|'), (string) area());
    visit(null);
    ok(str_contains((string) area(), '<i title=""></i><u>other|||</u>'), (string) area());
    $db->createCommand()->update('{{%cms_site}}', ['image_id' => null, 'name' => 'Сайт site'], ['id' => Fixture::$site->id])->execute();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne(Fixture::$site->id));
    DataTags::invalidate([DataTags::site()]);
    $off();
});
test('area.search', function () use ($store, $off) {
    $store()->setAreaPlace(areaView('head', '<header>{% part "search", class: "s", label: \'Найти "всё" & сразу\' %}</header>'));
    visit('blog');
    $form = function (array $query) { Yii::$app->request->setQueryParams($query); $html = (string) area(); Yii::$app->request->setQueryParams([]); return $html; };
    $html = $form([]);
    $action = yii\helpers\Url::to(['/cmsSearch/result/index']);
    ok(str_contains($html, '<form class="sx-part-search sx-search-form s" role="search" action="'.$action.'" method="get">') && str_contains($html, 'name="q" value="" placeholder="Найти &quot;всё&quot; &amp; сразу"'), $html);
    ok(isset(Yii::$app->view->assetBundles[skeeks\cms\search\assets\LiveSearchAsset::class]), 'живой поиск');
    ok(str_contains($form(['q' => 'окна']), 'value="окна"'), 'нынешний запрос');
    $html = $form(['q' => '"><script>alert(1)</script>[sx]w=form[/sx]<sx-block type="menu">']);
    ok(str_contains($html, 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&#91;sx]w=form&#91;/sx]&lt;sx-block type=&quot;menu&quot;&gt;"') && !str_contains($html, '[sx]'), $html);
    ok(str_contains($form(['q' => ['a' => 'b']]), 'value=""'), 'массив вместо строки');
    ok(str_contains($form(['q' => "\xFF\xFEокна"]), 'окна"'), 'не UTF-8');
    ok(strlen($form(['q' => str_repeat('я', 100000)])) < 3000, 'длинный запрос');
    // Поиска на сайте нет.
    $search = Yii::$app->getComponents()['cmsSearch'];
    Yii::$app->set('cmsSearch', null);
    $store()->setAreaPlace(areaView('head', '<header>x{% part "search" %}</header>'));
    same(['<header>x</header>', 'ok', ['part.search']], [area(), areaWhy(), array_column(Yii::$app->siteBlocks->areaResult('header')->notices, 0)]);
    ok(in_array('part.search', array_map(fn ($issue) => $issue->code, Fixture::page()->areaAdvice('header', ['item' => '{% part "search" %}'])), true), 'проверка предупреждает');
    Yii::$app->set('cmsSearch', $search);
    $off();
});
test('area.login', function () use ($store, $off, $db) {
    $store()->setAreaPlace(areaView('head', '<header>{% part "login", class: "l" %}</header>'));
    $store()->setAreaPlace(areaView('foot', '<footer>{% part "login", label: "Кабинет" %}<sx-block type="menu" view="m"></sx-block></footer>', 'footer'));
    view('m', 'menu', ['wrapper' => '<ul>{{ items }}</ul>', 'item' => '<li>{{ item.name }}</li>']);
    $db->createCommand()->insert('{{%cms_user}}', ['auth_key' => bin2hex(random_bytes(16)), 'cms_site_id' => Fixture::$site->id, 'first_name' => 'Иннокентий', 'last_name' => 'Секретов', 'is_active' => 1])->execute();
    $user = CmsUser::findOne((int) $db->lastInsertID);
    visit('blog');
    $both = fn () => area().Yii::$app->skeeks->siteArea('footer');
    $guest = $both();
    ok(str_contains($guest, '<a class="sx-part-login sx-part-login--guest l" href="'.skeeks\cms\helpers\UrlHelper::construct('/cms/auth/login').'" rel="nofollow">Войти</a>') && str_contains($guest, '>Кабинет</a>'), $guest);
    Yii::$app->user->setIdentity($user);
    $own = $both();
    ok(str_contains($own, '<a class="sx-part-login sx-part-login--user l" href="'.htmlspecialchars((string) Yii::$app->cms->afterAuthUrl).'" rel="nofollow">Личный кабинет</a>') && !preg_match('~Иннокентий|Секретов~u', $own), $own);
    // Гость сразу после вошедшего и наоборот, кеш один.
    Yii::$app->user->setIdentity(null);
    same($guest, $both(), 'гость после вошедшего');
    Yii::$app->user->setIdentity($user);
    same($own, $both(), 'вошедший после гостя');
    ok(!str_contains(serialize((fn () => $this->_cache)->call(Yii::$app->cache)), 'sx-part-login'), 'вход попал в общий кеш');
    Yii::$app->user->setIdentity(null);
    // Язык сайта.
    $language = Yii::$app->language;
    foreach (['en' => 'Log in', 'de-DE' => 'Log in', 'ru-RU' => 'Войти'] as $name => $label) {
        Yii::$app->language = $name;
        ok(str_contains((string) area(), ">$label</a>"), $name);
    }
    Yii::$app->language = $language;
    $off();
});
test('area.menu', function () use ($store, $off, $at, $db) {
    $store()->setAreaPlace(areaView('head', '<header>{% part "mobile-menu", class: "m" %}</header>'));
    visit('blog/tips');
    $html = (string) area();
    foreach (['<details class="sx-part-menu m"><summary class="sx-part-menu__button"><span class="sx-part-menu__icon" aria-hidden="true"></span><span class="sx-part-menu__label">Меню</span></summary><nav class="sx-part-menu__panel" aria-label="Меню"><ul class="sx-part-menu__list">',
        '<summary class="sx-part-menu__toggle" aria-label="Подразделы: Услуги"></summary>',
        '<li class="sx-part-menu__item sx-part-menu__item--parent sx-part-menu__item--open"><a class="sx-part-menu__link" href="/blog">Блог</a><details class="sx-part-menu__sub" open>',
        '<a class="sx-part-menu__link" href="/blog/tips" aria-current="page">Советы</a>'] as $piece) {
        ok(str_contains($html, $piece), "$piece\n$html");
    }
    ok(!str_contains($html, 'Скрытый') && isset(Yii::$app->view->assetBundles[skeeks\siteblocks\assets\PartMenuAsset::class]), $html);
    visit('blog');
    ok(str_contains((string) area(), '<li class="sx-part-menu__item sx-part-menu__item--parent"><a class="sx-part-menu__link" href="/uslugi">Услуги</a><details class="sx-part-menu__sub"><summary'), 'отметка — у каждой страницы своя, закрытая ветка свёрнута');
    // Отметок нет ни там ни там: кусок в кеше у каждого корня свой.
    visit(null);
    ok(str_contains((string) area(), '>Блог</a>'), 'всё меню');
    $store()->setAreaPlace(areaView('foot', '<footer>{% part "mobile-menu", root: "uslugi" %}</footer>', 'footer'));
    ok(!str_contains((string) area('footer'), '>Блог</a>') && str_contains((string) area('footer'), '>Дизайн</a>'), 'меню одного раздела');
    // Подразделы одного раздела; раздел выключили уже после публикации — шапка остаётся, меню нет.
    $store()->setAreaPlace(areaView('head', '<header>x{% part "mobile-menu", root: "uslugi", label: "Услуги [sx]w=x[/sx]" %}</header>'));
    $html = (string) area();
    ok(str_contains($html, '>Дизайн</a>') && !str_contains($html, '>Блог</a>') && !str_contains($html, '[sx]'), $html);
    CmsTree::updateAll(['active' => 'N'], ['id' => $at('uslugi')]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    same(['<header>x</header>', 'ok', ['part.menu']], [area(), areaWhy(), array_column(Yii::$app->siteBlocks->areaResult('header')->notices, 0)]);
    CmsTree::updateAll(['active' => 'Y'], ['id' => $at('uslugi')]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    // Новый раздел появляется сам, вредное название кода не выполняет.
    $evil = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], 'evil', '<script>hit()</script>"[sx]w=x[/sx]');
    CmsTree::updateAll(['redirect' => 'javascript:hit()'], ['id' => $evil->id]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    $html = (string) area();
    ok(str_contains($html, '>&lt;script&gt;hit()&lt;/script&gt;&quot;&#91;sx]w=x&#91;/sx]</a>') && !str_contains($html, '"javascript:'), $html);
    CmsTree::deleteAll(['id' => $evil->id]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    $off();
});
test('area.fallback.clean', function () use ($store, $off) {
    // Всё, что могло остаться от неудавшейся шапки: стили, скрипт, вопросы, расход, отметки у страницы, живой поиск, меню.
    view('mini', 'content', ['item' => '<b>{{ item.name }}</b>', 'css' => '.mini{color:red}', 'js' => 'mini()']);
    fragment('hint', '<i>{{ t }}</i>', ['t' => 'string'], '.hint{color:red}');
    $good = '{% render "hint", t: "x" %}'.block(news('view="mini"')).'{% part "search" %}{% part "login" %}{% part "mobile-menu" %}';
    $whole = function (bool $blocks = true): string {
        $own = Yii::$app->view;
        Yii::$app->set('view', $view = new yii\web\View);
        $view->on(yii\web\View::EVENT_END_BODY, fn () => (new ReflectionMethod(skeeks\siteblocks\theme\PageEnd::class, 'finish'))->invoke(null, Yii::$app, $view));
        $view->title = 'Заголовок';
        $content = Fixture::page()->prepare($blocks ? block(news('view="mini" limit="1"')) : '<p>x</p>');
        $header = Yii::$app->skeeks->siteArea('header') ?? 'ШАПКА ТЕМЫ';
        $footer = Yii::$app->skeeks->siteArea('footer') ?? 'ПОДВАЛ ТЕМЫ';
        ob_start();
        $view->beginPage();
        echo "<head><title>$view->title</title>";
        $view->head();
        echo '</head><body>';
        $view->beginBody();
        echo $header.$content.$footer;
        $view->endBody();
        echo '</body>';
        $view->endPage();
        Yii::$app->set('view', $own);

        return preg_replace('~<meta name="csrf[^>]*>\n?~', '', (string) ob_get_clean());
    };
    visit('blog');
    $plain = $whole();
    ok(str_contains($plain, 'ШАПКА ТЕМЫ<b data-') || str_contains($plain, 'ШАПКА ТЕМЫ'), $plain);
    $head = areaView('head', ['item' => "<header>$good</header>", 'css' => '.head{color:red}', 'js' => 'head()']);
    $store()->setAreaPlace($head);
    $html = $whole();
    preg_match_all('~/uploads/site-blocks/([a-z]+)-~', $html, $m);
    same(['hint', 'mini', 'head', 'page'], $m[1], areaWhy().$html);
    ok(str_contains($html, 'live-search') && str_contains($html, 'menu.js') && str_contains($html, '--site-color-primary') && !str_contains($html, 'ШАПКА ТЕМЫ'), $html);
    // На странице ничего, кроме шапки: стили, скрипт и палитру подключает она сама.
    $only = $whole(false);
    ok(preg_match_all('~/uploads/site-blocks/(hint|mini|head|page)-~', $only) === 4 && str_contains($only, '--site-color-primary'), $only);
    // Каждая неудача — та же страница, что без места, байт в байт.
    view('open', 'content', '<div>{{ item.name }}');
    $failures = [
        'page.html' => $good.'<sx-block '.news('view="open"').'><p>запас</div></sx-block>',
        'limit.blocks' => $good.str_repeat(block('type="contacts" view="nope"'), 5),
        'limit.steps' => $good.'{% for i in (1..1000) %}{% for j in (1..1000) %}{% endfor %}{% endfor %}',
    ];
    foreach ($failures as $why => $text) {
        $raw = areaView('head', ['item' => "<header>$good</header>", 'css' => '.head{color:red}', 'js' => 'head()']);
        // Мимо проверки: так выглядит шаблон, который сломался уже после публикации.
        $version = $store()->addVersion($raw, ['item' => $text]);
        Yii::$app->db->createCommand()->update('{{%cms_site_view}}', ['current_version_id' => $version->id], ['id' => $raw->id])->execute();
        $config = Yii::$app->getComponents()['siteBlocks'];
        same([null, "error $why"], [area('header', ['maxAreaBlocks' => 5]), areaWhy()], $text);
        ok(area('header', ['maxAreaBlocks' => 5]) === null && areaWhy() === "error $why", 'ошибка помнится, а не считается заново');
        if ($why !== 'limit.blocks') {
            Yii::$app->cache->flush(); // ошибка помнится, и второй показ до сборки уже не дошёл бы
            same($plain, $whole(), "$why: страница — как без места");
        }
    }
    same([], array_filter(Yii::$app->siteBlocks->results(), fn ($result) => $result->status === 'error'), 'и в результатах страницы следов нет');
    $store()->point($head, 0);
    same($plain, $whole(), 'снят с публикации');
    $off();
    same($plain, $whole());
});
test('area.spare', function () use ($store, $off) {
    // Блок не закрыл тег — вместо него запасной текст, а шапка остаётся.
    view('open', 'content', '<div>{{ item.name }}');
    $store()->setAreaPlace(areaView('head', '<header>x<sx-block '.news('view="open"').'><p>запас</p></sx-block></header>'));
    same(['<header>x<p>запас</p></header>', 'ok'], [area(), areaWhy()]);
    // Обычная ошибка блока шапку не отменяет: вместо него запасной текст, как на любой странице.
    $store()->setAreaPlace(areaView('head', '<header>x<sx-block type="menu" view="nope"><a href="/">Главная</a></sx-block></header>'));
    same('<header>x<a href="/">Главная</a></header>', area());
    same(['view.unknown'], array_map(fn ($issue) => $issue->code, array_values(array_filter(Fixture::page()->areaAdvice('header', ['item' => '<a href="/">x</a><sx-block type="menu" view="nope"></sx-block>{% part "mobile-menu" %}'])))), 'об этом говорит совет');
    // Пустая шапка — не шапка; пустой тег — осознанный выбор.
    $store()->setAreaPlace(areaView('foot', '{% if page.kind == "record" %}<footer>x</footer>{% endif %} <!-- пусто -->', 'footer'));
    same([null, 'error page.blank'], [area('footer'), areaWhy('footer')]);
    $store()->setAreaPlace(areaView('foot', '<footer></footer>', 'footer'));
    same('<footer></footer>', area('footer'));
    $off();
});
test('area.limits', function () use ($store, $off) {
    view('mini', 'content', '<b>{{ item.name }}</b>');
    view('m', 'menu', '<i>{{ item.name }}</i>');
    $store()->setAreaPlace(areaView('head', '<header>{{ site.name }}'.block('type="menu" view="m"').'</header>'));
    $store()->setAreaPlace(areaView('foot', '<footer>'.block('type="menu" view="m"').'</footer>', 'footer'));
    visit('blog');
    $right = [area(), Yii::$app->skeeks->siteArea('footer')];
    ok(str_contains($right[0], '<i data-sx-item') && str_contains($right[1], '<i data-sx-item'), implode('', $right));
    // Страница съела всё: блоки, шаги, время — у шапки своё. Шапка собирается заново: из кеша она предела и не встретила бы.
    Yii::$app->cache->flush();
    $page = Fixture::page(['maxBlocks' => 3, 'pageLimits' => ['steps' => 20, 'outputBytes' => 200, 'seconds' => 3.0], 'cacheDuration' => 0]);
    $page->prepare(str_repeat(block(news('view="mini"')), 6));
    ok((bool) array_filter($page->results(), fn ($result) => str_starts_with($result->code, 'limit.')), 'страница в своих пределах');
    same($right, [Yii::$app->skeeks->siteArea('header'), Yii::$app->skeeks->siteArea('footer')], 'длинная страница шапку не отнимает');
    // И наоборот: шапка не тратит предел страницы, а суммарный предел страницы на месте.
    $count = function (bool $header) { $page = Fixture::page(['maxBlocks' => 3]); $header and Yii::$app->skeeks->siteArea('header'); $page->prepare(str_repeat(block(news('view="mini"')), 4)); return array_count_values(array_map(fn ($result) => "$result->status $result->code", $page->results())); };
    same(['ok ' => 3, 'error limit.blocks' => 1], $count(false));
    same(['ok ' => 4, 'error limit.blocks' => 1], $count(true));
    // Свой предел шапки — свой у каждой области.
    same([null, 'error limit.steps'], [area('header', ['areaLimits' => ['steps' => 1, 'outputBytes' => 100000, 'seconds' => 1.0]]), areaWhy()]);
    $off();
});
test('area.repeat', function () use ($store, $off) {
    view('m', 'menu', '<i>{{ item.name }}</i>');
    $store()->setAreaPlace(areaView('head', '<header>'.block('type="menu" view="m"').'{% part "login" %}</header>'));
    visit('blog');
    $html = area();
    $results = count(Yii::$app->siteBlocks->results());
    same([], queries(function () use ($html) { same($html, Yii::$app->skeeks->siteArea('header')); }), 'второй раз запросов нет');
    same($results, count(Yii::$app->siteBlocks->results()));
    ok(Yii::$app->siteBlocks->hasArea(), 'о своей шапке знает конец страницы');
    $off();
});
test('area.log', function () use ($store, $off) {
    $head = areaView('head', '<header>x</header>');
    $store()->setAreaPlace($head);
    $store()->setActive($head, false);
    $logger = Yii::getLogger();
    $from = count($logger->messages);
    $count = fn () => count(array_filter(array_slice($logger->messages, $from), fn ($message) => $message[2] === SiteBlocks::LOG && $message[1] === yii\log\Logger::LEVEL_ERROR));
    foreach (['blog', 'uslugi', 'blog/tips'] as $dir) {
        visit($dir);
        same(null, area());
    }
    same(1, $count(), 'одна причина — одна запись на все страницы');
    $text = array_values(array_filter(array_slice($logger->messages, $from), fn ($message) => $message[2] === SiteBlocks::LOG))[0][0];
    ok(str_contains($text, '[view.off] Шаблон «head» выключен') && str_contains($text, 'Показано то, что выводит тема. Шапка, шаблон «head»'), $text);
    $store()->setActive($head, true);
    $off();
});
test('area.throws', function () use ($store, $off) {
    $store()->setAreaPlace(areaView('head', '<header>x</header>'));
    // Сбой не в шаблоне, а рядом: база, чужой пакет.
    Yii::$app->set('siteBlocks', new class extends SiteBlocks { public function views(skeeks\cms\models\CmsSite|int|null $site = null): skeeks\siteblocks\services\ViewStore { throw new Error('сбой'); } });
    same([null, 'error internal'], [Yii::$app->skeeks->siteArea('header'), areaWhy()]);
    $off();
});
test('area.attack', function () use ($store, $off, $db) {
    $evil = '<script>hit()</script>"\' onload=hit() <sx-block type="menu" view="m">x</sx-block>{{ site.name }}{% part "login" %}[sx]w=x[/sx]';
    view('phone', 'contacts', '<a href="{{ item.phones[0].url }}">{{ item.phones[0].value }}</a>');
    view('m', 'menu', '<i>{{ item.name }}</i>');
    $store()->setAreaPlace(areaView('head', '<header title="{{ site.name }}">{{ site.name }}{{ section.name }}'.block('type="contacts" view="phone"').'</header>'));
    $db->createCommand()->update('{{%cms_site}}', ['name' => $evil], ['id' => Fixture::$site->id])->execute();
    $db->createCommand()->update('{{%cms_site_phone}}', ['value' => $evil], ['cms_site_id' => Fixture::$site->id])->execute();
    $tree = Fixture::$trees[Fixture::$site->id.'/blog'];
    $db->createCommand()->update('{{%cms_tree}}', ['name' => $evil], ['id' => $tree->id])->execute();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne(Fixture::$site->id));
    Yii::$app->cache->flush();
    visit('blog');
    $html = (string) area();
    same('ok', areaWhy());
    ok(!str_contains($html, '<script') && !str_contains($html, '<sx-block') && !str_contains($html, 'sx-part-login') && substr_count($html, 'data-sx-block') === 1 && substr_count($html, '&lt;script&gt;') === 4, $html);
    // Чужой шаблон, поставленный мимо службы, не показывается.
    $foreign = Fixture::page()->views(Fixture::$other)->create('head', 'x', '', 'header');
    $db->createCommand()->update('{{%cms_site_view_place}}', ['cms_site_view_id' => $foreign->id], ['cms_site_id' => Fixture::$site->id, 'place' => 'header'])->execute();
    same([null, 'none'], [area(), areaWhy()]);
    // Шаблон подвала на месте шапки не становится ни тем ни другим.
    $db->createCommand()->update('{{%cms_site_view_place}}', ['cms_site_view_id' => areaView('foot', '<footer>x</footer>', 'footer')->id], ['cms_site_id' => Fixture::$site->id, 'place' => 'header'])->execute();
    same([null, null], [area(), Yii::$app->skeeks->siteArea('footer')]);
    // И шаблон другого назначения.
    $db->createCommand()->update('{{%cms_site_view_place}}', ['cms_site_view_id' => $store()->find('phone')->id], ['cms_site_id' => Fixture::$site->id, 'place' => 'header'])->execute();
    same([null, 'none'], [area(), areaWhy()]);
    $db->createCommand()->update('{{%cms_site}}', ['name' => 'Сайт site'], ['id' => Fixture::$site->id])->execute();
    $db->createCommand()->update('{{%cms_site_phone}}', ['value' => '+7 (495) 111-22-33'], ['cms_site_id' => Fixture::$site->id])->execute();
    $db->createCommand()->update('{{%cms_tree}}', ['name' => 'Блог'], ['id' => $tree->id])->execute();
    Fixture::enter(skeeks\cms\models\CmsSite::findOne(Fixture::$site->id));
    $off();
});
test('area.script', function () use ($store, $off) {
    // Скрипт, который приносит место, судится по итогу: сам шаблон, готовый фрагмент, карточка блока, раздел, выключение.
    $places = fn () => $store()->places();
    $asked = function (callable $change): string { $seen = ''; $change(function (string $js) use (&$seen) { $seen .= $js; }); return $seen; };
    $quiet = areaView('h-quiet', '<header>тихо</header>');
    $loud = areaView('h-loud', ['item' => '<header>громко</header>', 'js' => 'loud()']);
    $piece = fragment('noisy', '<i>x</i>');
    $store()->publish($piece, $store()->addVersion($piece, ['item' => '<i>x</i>', 'js' => 'noisy()']));
    view('card', 'menu', ['item' => '<i>{{ item.name }}</i>', 'js' => 'card()']);
    $key = fn (?string $section = null) => $places()->areaKey('header', $section);
    same('', $asked(fn ($guard) => $places()->set($key(), $quiet, null, $guard)));
    same('loud()', $asked(fn ($guard) => $places()->set($key('blog'), $loud, null, $guard)), 'раздел');
    same('', $asked(fn ($guard) => $places()->set($key('blog'), $quiet, null, $guard)));
    same('noisy()', $asked(fn ($guard) => $places()->set($key(), areaView('h-piece', '<header>{% render "noisy" %}</header>'), null, $guard)), 'готовый фрагмент');
    same('noisy()', $asked(fn ($guard) => $places()->set($key('blog'), null, null, $guard)), 'раздел выключили — ему досталась общая шапка');
    same('card()', $asked(fn ($guard) => $places()->set($places()->areaKey('footer'), areaView('f-card', '<footer>'.block('type="menu" view="card"').'</footer>', 'footer'), null, $guard)), 'карточка блока');
    $asked(fn ($guard) => $places()->set($key(), $quiet, null, $guard));
    same('noisy()', $asked(function ($guard) use ($store, $quiet) { $store()->publish($quiet, $store()->addVersion($quiet, ['item' => '<header>{% render "noisy" %}</header>']), [], null, fn ($was, $js) => $js === '' ?: $guard($js)); }), 'новая редакция назначенного шаблона');
    $before = $store()->places()->revision($places()->find($key()));
    same('stop', explode(' ', refusal(fn () => $places()->set($key(), $loud, null, function () { throw new skeeks\siteblocks\BlockError('stop', 'нет права'); })))[0]);
    same($before, PlaceStore::revision($places()->find($key())), 'после отказа место прежнее');
    $off();
});
test('area.queries', function () use ($store, $off) {
    view('m', 'menu', ['wrapper' => '<ul>{{ items }}</ul>', 'item' => '<li><a href="{{ item.url }}">{{ item.name }}</a></li>']);
    view('phone', 'contacts', '<b>{{ item.phones[0].value }}</b>');
    $store()->setAreaPlace(areaView('head', '<header><a href="{{ site.url }}">{{ site.name }}</a>'.block('type="menu" view="m"').block('type="contacts" view="phone"').'{% part "search" %}{% part "login" %}{% part "mobile-menu" %}</header>'));
    $store()->setAreaPlace(areaView('foot', '<footer>'.block('type="menu" view="m"').'</footer>', 'footer'));
    visit('blog');
    $both = fn () => queries(function () { area(); Yii::$app->skeeks->siteArea('footer'); });
    $measure = function () use ($both) { Yii::$app->cache->flush(); return [count($both()), count($both())]; };
    $measure(); // память процесса о схеме таблиц
    $few = $measure();
    for ($i = 0; $i < 40; $i++) {
        $parent = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], "many$i", "Раздел $i");
        $i < 10 and Fixture::tree(Fixture::$site, $parent, 'in', "Внутри $i");
    }
    same($few, $measure(), 'запросов столько же, сколько при пяти разделах');
    ok(substr_count((string) area(), 'sx-part-menu__item') > 50, 'разделы вышли');
    echo '  | шапка и подвал, запросов: без кеша '.$few[0].', из кеша '.$few[1]."\n";
    ok($few[1] <= 8, "из кеша $few[1]: ".implode("\n", $both()));
    $off();
});
test('area.advice', function () {
    $codes = fn (string $text, string $area = 'header') => array_values(array_unique(array_map(fn ($issue) => $issue->code, Fixture::page()->areaAdvice($area, ['item' => $text]))));
    view('m', 'menu', '<i>{{ item.name }}</i>');
    $good = '<header class="my-head"><a href="{{ site.url }}">{{ site.name }}</a><sx-block type="menu" view="m"></sx-block>{% part "mobile-menu" %}</header>';
    same([], $codes($good));
    same([], $codes('<footer class="foot">{{ site.name }}<a href="/privacy">x</a></footer>', 'footer'), 'подвалу ссылка на главную и меню не нужны');
    same(['area.h1'], $codes(str_replace('header', 'h1', $good)));
    same(['area.home'], $codes('<header>{{ site.name }}</header>'));
    same([], $codes('<header><a href="/">x</a></header>'), 'короткой шапке меню не нужно');
    same(['area.menu'], $codes('<header><a href="/">x</a><sx-block type="menu" view="m"></sx-block></header>'));
    same([], $codes('<header><a href="/">x</a><sx-block type="menu" view="m"></sx-block><div class="own-phone"><sx-block type="menu" view="m" root="uslugi"></sx-block></div></header>'), 'второе меню — своё, для телефона');
    foreach (['row', 'col-md-6', 'btn btn-primary', 'd-none', 'navbar-nav', 'u-header', 'g-mb-10', 'sx-container', 'x list-inline-item'] as $class) {
        same(['area.classes'], $codes(str_replace('my-head', $class, $good)), $class);
    }
    foreach (['arrow', 'column', 'rows', 'nav', 'sx-part-search', 'head-row', 'mybtn', 'column-2'] as $class) {
        same([], $codes(str_replace('my-head', $class, $good)), $class);
    }
    same(['area.logo'], $codes(str_replace('{{ site.name }}', '<img src="{{ site.logo | thumb: 200, 60 }}" alt="">', $good)));
    same([], $codes('<header>{% if'), 'об ошибке говорит проверка');
});
test('area.project', function () use ($store) {
    // Файл шапки у проекта свой: точку он не спрашивает, пока сам этого не сделает.
    $view = Yii::$app->view;
    $dir = sys_get_temp_dir().'/sx-own-'.getmypid();
    @mkdir("$dir/layouts", 0777, true);
    [$themes, $theme, $force] = [$view->themes, $view->theme, $view->forceThemeId];
    $view->themes = ['own' => ['class' => yii\base\Theme::class, 'pathMap' => ['@app/views' => [$dir, '@skeeks/cms/themes/unify/views']]]] + $themes;
    $view->forceThemeId = 'own';
    $see = fn () => [$store()->places()->projectFile('header'), $store()->places()->projectFile('footer')];
    same([null, null], $see(), 'файлы темы спрашивают');
    same([], $store()->areaWarnings('header'));
    file_put_contents("$dir/header.php", "<?php // \\Yii::\$app->skeeks->siteArea('header')\n?><header>проект</header>");
    ok(str_ends_with((string) $see()[0], '/header.php') && $see()[1] === null, 'упоминание в комментарии — не вызов');
    ok(str_contains($store()->areaWarnings('header')[0], 'Шапку этого сайта выводит файл проекта') && str_contains($store()->areaWarnings('header')[0], "siteArea('header')"), $store()->areaWarnings('header')[0]);
    file_put_contents("$dir/header.php", "<?php echo \\Yii::\$app->skeeks->siteArea('header') ?? 'своя';");
    clearstatcache();
    same([null, null], $see(), 'файл проекта спросил сам');
    unlink("$dir/header.php");
    file_put_contents("$dir/layouts/main.php", '<?= $this->render("@app/views/header"); ?><footer>свой</footer><?= $content ?>');
    same([null, true], [$see()[0], str_ends_with((string) $see()[1], '/layouts/main.php')], 'подвал выводит сам макет');
    exec('rm -rf '.escapeshellarg($dir));
    [$view->themes, $view->theme, $view->forceThemeId] = [$themes, $theme, $force];
});
test('area.race', function () use ($store, $off, $db) {
    // Две шапки публикуют и назначают одновременно: место одно, действует последняя, история целая.
    $views = [areaView('h-one', '<header>один</header>'), areaView('h-two', '<header>два</header>')];
    $script = sys_get_temp_dir().'/race-'.getmypid().'.php';
    file_put_contents($script, '<?php [, $site, $code, $from] = $argv; require "'.__DIR__.'/boot.php"; Yii::$app->skeeks->site = skeeks\cms\models\CmsSite::findOne((int) $site);
        while (microtime(true) < (float) $from) { usleep(500); }
        for ($i = 0, $done = 0; $i < 6; $i++) { try { $store = Yii::$app->siteBlocks->views(); $view = $store->find($code); $store->publish($view, $store->addVersion($view, ["item" => "<header>$code $i</header>"])); $store->setAreaPlace($view); $done++; } catch (skeeks\siteblocks\BlockError $e) { echo $e->issueCode, " "; } }
        echo "сделано $done";');
    $from = microtime(true) + 2.5;
    $running = $pipes = [];
    foreach (['h-one', 'h-two', 'h-one', 'h-two'] as $i => $name) {
        $running[] = proc_open([PHP_BINARY, $script, (string) Fixture::$site->id, $name, (string) $from], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], null, getenv());
    }
    $out = array_map(fn ($pipe) => stream_get_contents($pipe[1]).stream_get_contents($pipe[2]), $pipes);
    array_map(proc_close(...), $running);
    unlink($script);
    foreach ($out as $text) {
        ok((bool) preg_match('~^((busy|view\.stale) )*сделано [1-6]$~u', $text), implode(' / ', $out));
    }
    $places = CmsSiteViewPlace::find()->andWhere(['cms_site_id' => Fixture::$site->id, 'place' => 'header'])->all();
    same(1, count($places), 'место одно');
    $history = CmsSiteViewPlaceVersion::find()->andWhere(['cms_site_view_place_id' => $places[0]->id])->orderBy(['version' => SORT_ASC])->all();
    same(range(1, count($history)), array_map(fn ($row) => (int) $row->version, $history), 'номера в истории без повторов');
    same([(int) end($history)->id, (int) end($history)->cms_site_view_id], [(int) $places[0]->current_version_id, (int) $places[0]->cms_site_view_id], 'действует последняя запись');
    visit('blog');
    ok((bool) preg_match('~^<header>h-(one|two) [0-5]</header>$~', (string) area()), (string) area());
    $off();
});
