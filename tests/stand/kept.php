<?php
// Собранная шапка в кеше: на любой странице, у любого посетителя и после любой правки она та же, что без кеша. Главный приём — сверка с показом на пустом кеше.
use skeeks\cms\models\{CmsContentElement, CmsSite, CmsSitePhone, CmsStorageFile, CmsTree, CmsUser};
use skeeks\siteblocks\cache\{BlockCache, DataTags, FixedTagDependency};
use skeeks\siteblocks\models\{CmsSiteView, CmsSiteViewPlace};
use skeeks\siteblocks\page\AreaTrace;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\{CacheRule, ItemList, SourceContext, SourceInterface};
use skeeks\siteblocks\template\Type;

$db = Yii::$app->db;
/** Источник чужого пакета: что внутри, пакету блоков неизвестно. */
final class KeptOwnSource implements SourceInterface
{
    public static int $calls = 0;
    public static ?Closure $on = null;
    public function title(): string { return 'Чужой'; }
    public function params(): array { return []; }
    public function type(?array $params, SourceContext $context): Type { return Type::object('own', ['n' => Type::int()]); }
    public function load(array $params, SourceContext $context): ItemList { self::$calls++; self::$on and (self::$on)(); return new ItemList([['n' => self::$calls]], ['own']); }
    public function cache(array $params, SourceContext $context): ?CacheRule { return null; }
    public function placeScopes(array $params, SourceContext $context): array { return []; }
}
Yii::$app->params['siteBlocks']['sources']['own'] = KeptOwnSource::class;
/** А этот хранить свой вывод разрешает, но зависит от страницы так, как пакет блоков не узнает. */
final class KeptPageSource implements SourceInterface
{
    public function title(): string { return 'По странице'; }
    public function params(): array { return []; }
    public function type(?array $params, SourceContext $context): Type { return Type::object('bypage', ['n' => Type::int()]); }
    public function load(array $params, SourceContext $context): ItemList { return new ItemList([['n' => (int) $context->page->section?->id]], ['bypage']); }
    public function cache(array $params, SourceContext $context): ?CacheRule { return new CacheRule([], (string) $context->page->section?->id); }
    public function placeScopes(array $params, SourceContext $context): array { return []; }
}
Yii::$app->params['siteBlocks']['sources']['bypage'] = KeptPageSource::class;
$store = fn () => Fixture::page()->views();
$area = function (string $code, string|array $parts, string $purpose = 'header') use ($store): CmsSiteView {
    $view = $store()->find($code) ?? $store()->create($code, $code, '', $purpose);
    $store()->publish($view, $store()->addVersion($view, is_array($parts) ? $parts : ['item' => $parts]));
    $store()->setAreaPlace($view);

    return $view;
};
$off = function () { CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$site->id]); Yii::$app->cache->flush(); };
/** Шапка, подвал и всё, что они оставили странице. */
$see = function (array $config = []): array {
    $own = Yii::$app->view;
    Yii::$app->set('view', new yii\web\View);
    $page = Fixture::page($config);
    $html = [Yii::$app->skeeks->siteArea('header'), Yii::$app->skeeks->siteArea('footer')];
    $left = (fn () => [array_map('array_keys', (fn () => $this->files)->call($this->stylesheets)), $this->script->pieces(), $this->questions, array_map(fn ($result) => [$result->status, $result->notices], $this->results), $this->areaResult('header')?->notices])->call($page);
    $left[] = [array_keys(Yii::$app->view->assetBundles), Yii::$app->view->params];
    Yii::$app->set('view', $own);

    return [...$html, ...$left];
};
/** То же на пустом кеше: так шапка выглядела бы без него. */
$fresh = function (array $config = []) use ($see): array {
    $cache = Yii::$app->cache;
    Yii::$app->set('cache', new yii\caching\ArrayCache);
    try {
        return $see($config);
    } finally {
        Yii::$app->set('cache', $cache);
    }
};
$isKept = fn (string $area = 'header') => (bool) Yii::$app->siteBlocks->areaResult($area)?->cached;
/** Сколько собранных шапок лежит в кеше и что в нём. */
$stored = fn () => array_values(array_filter(array_map(fn ($item) => @unserialize($item[0])[0] ?? null, (fn () => $this->_cache)->call(Yii::$app->cache)), fn ($value) => is_array($value) && isset($value['pieces'])));

Fixture::saved($form = new skeeks\modules\cms\form2\models\Form2Form(['name' => 'Заявка', 'code' => Fixture::$key.'-form', 'cms_site_id' => Fixture::$site->id, 'is_add_legal_checkbox' => 1]));
Fixture::saved(new skeeks\modules\cms\form2\models\Form2FormProperty(['form_id' => $form->id, 'name' => 'Имя', 'code' => 'name', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'property_type' => 'S', 'cms_site_id' => $form->cms_site_id]));
$formTag = '<sx-block type="form" form="'.Fixture::$key.'-form">x</sx-block>';
fragment('sign', '<i>{{ t }}</i>', ['t' => 'string'], '.sign{color:red}');
view('m', 'menu', ['wrapper' => '<ul>{{ items }}</ul>', 'item' => '<li{% if item.open %} class="on"{% endif %}><a href="{{ item.url }}">{{ item.name }}</a></li>', 'css' => '.m{color:red}']);
view('tel', 'contacts', ['item' => '<a href="{{ item.phones[0].url }}">{{ item.phones[0].value }}</a>{% render "sign", t: "x" %}', 'js' => 'tel()']);

view('own', 'own', '<s>{{ item.n }}</s>');
view('bypage', 'bypage', '<s>{{ item.n }}</s>');
view('pm', 'menu', '<i>{{ item.name }}</i>');
view('here', 'content', '<u>{{ item.name }} {{ page.name }}</u>');
view('line', 'content', '<u>{{ item.name }}</u>');
view('mini', 'content', ['item' => '<b>{{ item.name }}</b>', 'css' => '.mini{color:red}', 'js' => 'mini()']);
view('faq', 'content', '<div>{{ item.name }} {{ item.intro | raw }}</div>');
view('thumb', 'content', '<img src="{{ item.image | thumb: 90, 90 }}" alt="">');
view('nest', 'section', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{{ items }}<sx-block type="contacts" view="tel"></sx-block></div>']);
view('nestlive', 'section', ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{{ items }}'.$formTag.'</div>']);
$menu = block('type="menu" view="m"');
$tel = block('type="contacts" view="tel"');
$first = Fixture::$ids['first'];
$user = function (string $name) use ($db): CmsUser {
    $db->createCommand()->insert('{{%cms_user}}', ['auth_key' => bin2hex(random_bytes(16)), 'cms_site_id' => Fixture::$site->id, 'first_name' => $name, 'last_name' => 'Секретов', 'is_active' => 1])->execute();

    return CmsUser::findOne((int) $db->lastInsertID);
};

test('kept.hit', function () use ($store, $db, $area, $see, $fresh, $isKept, $stored, $off, $menu, $tel) {
    $area('head', '<header>просто текст</header>');
    visit('blog');
    $see();
    $see();
    same(true, $isKept(), 'и без единого блока');
    same(['а&lt;б', ['css' => []], 'в<'], skeeks\siteblocks\page\AreaCache::glue(['а<', 'б', ['css' => []], 'в<']), 'стык кусков тега не образует');
    Yii::$app->cache->flush();
    $area('head', ['item' => "<header>{{ site.name }}$menu$tel".block('type="section" parent="uslugi" view="nest"').'<span>конец</span></header>', 'css' => '.head{color:red}', 'js' => 'head()']);
    $area('foot', "<footer>$tel<</footer>", 'footer');
    $seam = $store()->find('foot'); // «<» прямо перед блоком: на стыке не должен выйти тег
    $db->createCommand()->update('{{%cms_site_view}}', ['current_version_id' => $store()->addVersion($seam, ['item' => '<footer>1 <'.block('type="menu" view="pm"').'</footer>'])->id], ['id' => $seam->id])->execute();
    visit('blog');
    $first = $see();
    same(false, $isKept());
    same($first, $see(), 'из кеша — всё то же: HTML, стили, скрипты, результаты и замечания');
    same([true, true], [$isKept(), $isKept('footer')]);
    same($first, $fresh());
    ok(str_contains((string) $first[1], '1 &lt;<'), (string) $first[1]);
    $see();
    same([true, true, []], (fn () => [$this->engine === null, $this->areaEngine === null, array_keys($this->texts)])->call(Yii::$app->siteBlocks), 'движок и тексты шаблонов не нужны');
    $sql = queries(fn () => $see());
    same(1, count($sql), 'места и шаблоны — один запрос на шапку, подвал и текст: '.implode("\n", $sql));
    $whole = function () { $page = Fixture::page(); $page->prepare(block(news('view="mini"'))); Yii::$app->skeeks->siteArea('header'); Yii::$app->skeeks->siteArea('footer'); };
    $whole();
    same(1, count(queries($whole)), 'вместе с текстом страницы — тоже один');
    // Страницы одной ветки меню и страницы без раздела делят копии: их столько, сколько разных отметок.
    foreach (['blog', 'blog/tips', 'uslugi', 'uslugi/design', null] as $dir) {
        visit($dir);
        $see();
    }
    same(6, count($stored()), 'подвал отметок не берёт — он один, шапок — по веткам');
    foreach ([null, null, null] as $n => $dir) { // случайные адреса: страница ошибки
        Yii::$app->errorHandler->exception = new yii\web\NotFoundHttpException("нет $n");
        $_SERVER['REQUEST_URI'] = '/x'.random_int(1, 1e9);
        $see();
        Yii::$app->errorHandler->exception = null;
    }
    same(6, count($stored()), 'случайный адрес кеш не раздувает');
    $_SERVER['REQUEST_URI'] = '/';
    $off();
});
foreach (['page', 'plain'] as $kind) test("kept.oracle.$kind", function () use ($kind, $area, $see, $fresh, $off, $menu, $tel, $user, $formTag, $isKept, $db) {
    // Всё, что бывает у шапки, сразу; страницы, посетители, языки, адреса и телефон с компьютером — вперемешку на одном кеше.
    $first = Fixture::$ids['first'];
    $area('head', ['item' => "<header>{{ site.name }}|".($kind === 'page' ? '{{ page.kind }}|{% if page.kind == "record" %}{{ page.name }}'.block(news('view="thumb" ids="'.$first.'"')).'{% endif %}' : '')."$menu{% part \"search\" %}{% part \"login\" %}{% part \"mobile-menu\" %}"
        .block(news('view="line" exclude="current"')).block(news('view="here" limit="1"')).block('type="bypage" view="bypage"').block(news('view="mini" limit="1" from="2020-01-01"')).block('type="section" parent="uslugi" view="nestlive"').'</header>', 'css' => '.head{color:red}']);
    $area('foot', ['item' => "<footer>{{ site.year }}{{ section.name }}$tel".block(news('view="thumb" limit="1" has="image"')).block('type="menu" root="uslugi" view="m"').block('type="menu" items="blog|uslugi/design" view="m"').$formTag.'</footer>', 'js' => 'foot()'], 'footer');
    $people = [null, $user('Анна'), $user('Борис')];
    $pages = [['blog', null], ['blog/tips', null], ['uslugi', null], [null, null], [null, Fixture::$ids['first']], ['blog', Fixture::$ids['second']], ['blog', 'error'], ['search', null]];
    $form = fn (string $html) => preg_replace(['~(name="[^"]*csrf[^"]*" value=")[^"]*~', '~\b((?:sx|w|form|field|dynamic|skeeks)[\w-]*?)\d+\b~', '~[0-9a-f]{32}~'], ['$1', '$1N', 'H'], $html); // номера виджетов и метка защиты новые у каждого показа
    $language = Yii::$app->language;
    mt_srand(7);
    $hits = 0;
    for ($i = 0; $i < 60; $i++) {
        [$dir, $element] = $pages[mt_rand(0, 7)];
        visit($dir === 'search' ? null : $dir, is_int($element) ? $element : null);
        Yii::$app->errorHandler->exception = $element === 'error' ? new yii\web\NotFoundHttpException('x') : null;
        Yii::$app->request->setQueryParams($dir === 'search' ? ['q' => 'запрос '.mt_rand(1, 3)] : []);
        Yii::$app->user->setIdentity($people[mt_rand(0, 2)]);
        Yii::$app->language = mt_rand(0, 3) ? $language : 'en';
        Yii::$app->urlManager->hostInfo = mt_rand(0, 3) ? 'http://blocks.test' : 'https://www.blocks.test';
        Yii::$app->seo->is_webp = mt_rand(0, 1);
        $ways = [$see(), $fresh()];
        foreach ($ways as $n => $way) {
            $ways[$n] = $form(json_encode($way, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
        }
        $at = strspn($ways[0] ^ $ways[1], "\0");
        ok($ways[0] === $ways[1], "показ $i: ".json_encode([$dir, $element, Yii::$app->language, Yii::$app->user->isGuest])."\n из кеша:  ".substr($ways[0], max(0, $at - 200), 400)."\n без кеша: ".substr($ways[1], max(0, $at - 200), 400));
        $see();
        $hits += $isKept() && $isKept('footer');
    }
    same(60, $hits, 'второй показ всегда из кеша');
    Yii::$app->errorHandler->exception = null;
    Yii::$app->request->setQueryParams([]);
    Yii::$app->user->setIdentity(null);
    Yii::$app->language = $language;
    Yii::$app->urlManager->hostInfo = 'http://blocks.test';
    Yii::$app->seo->is_webp = 0;
    $off();
});
test('kept.private', function () use ($area, $see, $off, $menu, $formTag, $stored, $user, $isKept, $db) {
    // То, что у каждого своё, в кеше не лежит ни куском.
    $area('head', "<header>$menu{% part \"search\" %}{% part \"login\" %}$formTag".block('type="own" view="own"')."</header>");
    Yii::$app->request->setQueryParams(['q' => 'тайный-запрос']);
    Yii::$app->user->setIdentity($user('Анна'));
    visit('blog');
    $html = (string) $see()[0];
    ok(str_contains($html, 'тайный-запрос') && str_contains($html, 'sx-part-login--user') && str_contains($html, '<form') && preg_match('~<s[^>]*>(\d+)</s>~', $html, $m), $html);
    $cache = serialize((fn () => $this->_cache)->call(Yii::$app->cache));
    foreach (['тайный-запрос', 'sx-part-login', 'sx-part-search', '-form"', 'csrf', 'Секретов'] as $piece) {
        $where = array_filter($stored(), fn ($entry) => str_contains(serialize(array_filter($entry['pieces'], 'is_string')), $piece));
        ok(!$where, "в шапке из кеша: $piece");
    }
    ok(!str_contains($cache, 'тайный-запрос') && !str_contains($cache, 'sx-part-login'), 'и нигде больше');
    preg_match('~<s[^>]*>(\d+)</s>~', (string) $see()[0], $next);
    same([true, $m[1] + 1], [$isKept(), (int) $next[1]], 'чужой источник выполняется при каждом показе');
    Yii::$app->request->setQueryParams([]);
    Yii::$app->user->setIdentity(null);
    // Записи с собственным доступом: их видит только тот, кому он выдан.
    $area('head', '<header>x'.block(news('view="mini" sort="date"')).'</header>');
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 1], ['id' => Fixture::$news->id])->execute();
    DataTags::invalidate([DataTags::schema()]);
    $see();
    ok(!str_contains(serialize(array_column($stored(), 'pieces')), 'Третья'), 'закрытые записи в шапку не легли');
    $db->createCommand()->update('{{%cms_content}}', ['is_access_check_element' => 0], ['id' => Fixture::$news->id])->execute();
    DataTags::invalidate([DataTags::schema()]);
    $off();
});
test('kept.sites', function () use ($area, $see, $off, $tel, $menu) {
    $area('head', "<header>{{ site.name }}$menu$tel</header>");
    visit('blog');
    $own = $see()[0];
    $site = Fixture::$site;
    // У второго сайта шаблоны с теми же кодами, и даже редакция одна на двоих видна быть не должна.
    Fixture::enter(Fixture::$site = Fixture::$other);
    try {
        visit(null);
        same(null, $see()[0], 'у соседа шапки нет');
        view('m', 'menu', '<li>{{ item.name }}</li>');
        fragment('sign', '<i>{{ t }}</i>', ['t' => 'string']);
        view('tel', 'contacts', '{{ item.phones[0].value }}');
        $area('head', "<header>{{ site.name }}$menu$tel</header>");
        $see();
        $html = (string) $see()[0];
        ok(str_contains($html, 'НЕЛЬЗЯ') && !str_contains($html, '111-22-33') && str_contains($html, 'Сайт other'), $html);
        $area('head', '<header>СОСЕД</header>');
        Yii::$app->cache->flush();
        $see();
        Fixture::enter(Fixture::$site = $site);
        $area('head', '<header>СВОЯ</header>');
        same('<header>СВОЯ</header>', $see()[0], 'шаблон без блоков, код тот же');
        Fixture::enter(Fixture::$site = Fixture::$other);
        $off();
    } finally {
        Fixture::enter(Fixture::$site = $site);
    }
});
test('kept.fresh', function () use ($area, $see, $fresh, $off, $menu, $tel, $isKept, $store, $db) {
    $first = Fixture::$ids['first'];
    $item = fn (string $more = '') => '<header>{{ site.name }}<img src="{{ site.logo | thumb: 50, 50 }}" alt="">'.$menu.$tel.block('type="section" parent="uslugi" view="nest"').block(news('view="mini" sort="date"')).block(news('view="thumb" ids="'.$first.'"')).$more.'</header>';
    $area('head', $item());
    visit('blog');
    $saved = function (yii\db\ActiveRecord $record, array $values): void { $record->setAttributes($values, false); ok($record->save(false), get_class($record)); };
    $phone = fn () => CmsSitePhone::findOne(['cms_site_id' => Fixture::$site->id]);
    $uslugi = Fixture::$trees[Fixture::$site->id.'/uslugi']->id;
    $steps = [
        'раздел переименован' => [fn () => $saved(CmsTree::findOne($uslugi), ['name' => 'Работы']), '>Работы<'],
        'раздел выключен' => [fn () => $saved(CmsTree::findOne(Fixture::$trees[Fixture::$site->id.'/uslugi/design']->id), ['active' => 'N']), null],
        'телефон' => [fn () => $db->createCommand()->update('{{%cms_site_phone}}', ['value' => '+7 495 999-88-77'], ['id' => $phone()->id])->execute() && $phone()->trigger('afterUpdate', new yii\db\AfterSaveEvent(['changedAttributes' => []])), '999-88-77'],
        'запись' => [fn () => $saved(CmsContentElement::findOne($first), ['name' => 'Первая новая']), 'Первая новая'],
        'файл картинки' => [fn () => $saved(CmsStorageFile::findOne(Fixture::$image), ['original_name' => 'x'.random_int(1, 1e6)]), null],
        'сайт' => [function () use ($saved) { $saved($site = CmsSite::findOne(Fixture::$site->id), ['name' => 'Сайт новый']); Fixture::enter($site); }, 'Сайт новый'],
        'карточка блока' => [fn () => view('mini', 'content', '<em>{{ item.name }}</em>'), '<em'],
        'фрагмент карточки' => [fn () => fragment('sign', '<q>{{ t }}</q>', ['t' => 'string']), '<q>x</q>'],
        'карточка вложенного блока' => [fn () => view('tel', 'contacts', '<kbd>{{ item.phones[0].value }}</kbd>'), '<kbd'],
        'шаблон шапки' => [fn () => $area('head', $item('<var>новое</var>')), '<var>новое</var>'],
        'карточку выключили' => [fn () => $store()->setActive($store()->find('mini'), false), null],
        'и включили' => [fn () => $store()->setActive($store()->find('mini'), true), '<em'],
        'место раздела' => [function () use ($store, $area) { $view = $store()->create('head-blog', 'x', '', 'header'); $store()->publish($view, $store()->addVersion($view, ['item' => '<header>БЛОГ</header>'])); $store()->setAreaPlace($view, 'blog'); }, 'БЛОГ'],
        'место раздела снято' => [fn () => $store()->offAreaPlace('header', 'blog'), '<var>новое</var>'],
    ];
    foreach ($steps as $name => [$change, $piece]) {
        $see();
        $was = $see();
        same(true, $isKept(), "$name: до правки — из кеша");
        $change();
        $now = $see();
        same($fresh(), $now, "$name: видно сразу");
        ok($piece === null || str_contains((string) $now[0], $piece), "$name: ".$now[0]);
        ok($name === 'файл картинки' || $was[0] !== $now[0], "$name: шапка изменилась");
    }
    // Срок и дата. Блок со сроком — место; запись с будущей датой выйдет в свою секунду.
    $area('head', '<header>x'.block(news('view="mini" sort="date"')).block(news('view="mini" limit="1" from="2030-01-01 10:00" until="2030-01-01 12:00"')).'</header>');
    $at = fn (string $time) => ['at' => (new DateTimeImmutable($time, new DateTimeZone(Yii::$app->formatter->timeZone)))->getTimestamp()];
    $counts = array_map(fn ($time) => substr_count((string) $see($at("2030-01-01 $time"))[0], 'data-sx-block='), ['09:59', '10:00', '11:59', '12:00', '10:30', '09:00']);
    same([1, 2, 2, 1, 2, 1], $counts, 'сроки from и until');
    $soon = Fixture::element('soon', ['name' => 'Скоро', 'published_at' => time() + 2, 'tree_id' => null]);
    DataTags::invalidate([DataTags::content((int) Fixture::$site->id, (int) Fixture::$news->id)]);
    ok(!str_contains((string) $see()[0], 'Скоро') && !str_contains((string) $see()[0], 'Скоро') && $isKept(), 'ещё рано');
    sleep(3);
    ok(str_contains((string) $see()[0], 'Скоро'), 'вышла без ручной чистки');
    CmsContentElement::deleteAll(['id' => $soon]);
    $db->createCommand()->update('{{%cms_site_phone}}', ['value' => '+7 (495) 111-22-33'], ['cms_site_id' => Fixture::$site->id])->execute();
    CmsTree::updateAll(['active' => 'Y'], ['id' => Fixture::$trees[Fixture::$site->id.'/uslugi/design']->id]);
    CmsTree::updateAll(['name' => 'Услуги'], ['id' => $uslugi]);
    fragment('sign', '<i>{{ t }}</i>', ['t' => 'string'], '.sign{color:red}');
    $off();
});
test('kept.age', function () use ($area, $see, $off, $stored, $db) {
    // Правку мимо моделей шапка показывает не позже, чем показал бы сам блок: её срок не прибавляется к его сроку.
    $area('head', '<header>x'.block(news('view="mini" sort="date" limit="1"')).'</header>');
    visit('blog');
    $see(['cacheDuration' => 3]);
    $db->createCommand()->update('{{%cms_content_element}}', ['name' => 'Мимо моделей'], ['id' => Fixture::$ids['third']])->execute();
    sleep(2);
    $view = Fixture::page()->views()->find('head');
    Fixture::page()->views()->publish($view, Fixture::page()->views()->addVersion($view, ['item' => '<header>y'.block(news('view="mini" sort="date" limit="1"')).'</header>']));
    ok(str_contains((string) $see(['cacheDuration' => 3])[0], 'Третья'), 'новая шапка из прежнего куска');
    sleep(2);
    ok(str_contains((string) $see(['cacheDuration' => 3])[0], 'Мимо моделей'), 'кусок устарел — устарела и шапка');
    $db->createCommand()->update('{{%cms_content_element}}', ['name' => 'Третья'], ['id' => Fixture::$ids['third']])->execute();
    $off();
});
test('kept.race', function () use ($area, $see, $off, $tel, $isKept, $db) {
    // Телефон сменили, пока шапка собиралась: половина старая, половина новая.
    $change = function (string $phone) use ($db) { $db->createCommand()->update('{{%cms_site_phone}}', ['value' => $phone], ['cms_site_id' => Fixture::$site->id])->execute(); DataTags::invalidate([DataTags::contacts((int) Fixture::$site->id)]); };
    view('mail', 'contacts', '<a>{{ item.phones[0].value }}</a>');
    foreach ([["$tel".block('type="own" view="own"').block('type="contacts" view="mail"'), '+7 495 000-00-01'], [$tel.block('type="own" view="own"'), '+7 495 000-00-02']] as [$item, $phone]) {
        $area('head', "<header>$item</header>");
        visit('blog');
        KeptOwnSource::$on = function () use ($change, $phone) { KeptOwnSource::$on = null; usleep(2000); $change($phone); };
        $see();
        $next = (string) $see()[0];
        same(substr_count($item, 'type="contacts"'), substr_count($next, substr($phone, -9)), 'следующий показ — весь новый: '.$next);
    }
    $trace = new AreaTrace;
    $trace->depend(new FixedTagDependency(['tags' => ['a', 'b'], 'data' => ['ka' => 1, 'kb' => 1]]));
    $trace->depend(new FixedTagDependency(['tags' => ['b', 'c'], 'data' => ['kb' => 1, 'kc' => 2]]));
    same([false, ['a', 'b', 'c'], ['ka' => 1, 'kb' => 1, 'kc' => 2]], [$trace->isLive, $trace->dependency()->tags, $trace->dependency()->data]);
    $trace->depend(new FixedTagDependency(['tags' => ['a'], 'data' => ['ka' => 3]]));
    same(true, $trace->isLive, 'одна метка в двух временах');
    $change('+7 (495) 111-22-33');
    $off();
});
test('kept.draft', function () use ($area, $see, $off, $menu, $store, $stored, $isKept) {
    $view = $area('head', "<header>НА САЙТЕ$menu</header>");
    visit('blog');
    $see();
    $visitor = $see();
    $keys = fn () => array_keys((fn () => $this->_cache)->call(Yii::$app->cache));
    $before = $keys();
    $draft = $store()->addVersion($view, ['item' => "<header>ЧЕРНОВИК$menu</header>"]);
    $card = $store()->addVersion($store()->find('m'), ['item' => '<li>КАРТОЧКА</li>']);
    foreach ([[(int) $view->id => (int) $draft->id], [(int) $card->cms_site_view_id => (int) $card->id]] as $n => $drafts) {
        $own = Yii::$app->get('siteBlocks')->withDrafts($drafts);
        Yii::$app->set('siteBlocks', $own);
        foreach ([1, 2] as $time) {
            $html = (string) (fn () => $this->showArea('header'))->call($own)->html;
            ok(str_contains($html, ['ЧЕРНОВИК', 'КАРТОЧКА'][$n]) && str_contains($html, 'НА САЙТЕ') === (bool) $n, $html);
        }
        same($visitor, $see(), 'посетитель рядом видит своё');
        same(true, $isKept());
    }
    same($before, $keys(), 'просмотр в кеш посетителей ничего не положил');
    $off();
});
test('kept.broken', function () use ($area, $see, $fresh, $off, $isKept, $menu, $db) {
    // Блок с ошибкой, не закрывший тег и упёршийся в предел: как без кеша, а поправили — видно сразу.
    view('open', 'content', '<div>{{ item.name }}');
    visit('blog');
    foreach (["<header>$menu".block('type="menu" view="nope"', '<a href="/">Главная</a>').'</header>', "<header>$menu<sx-block ".news('view="open"').'><p>запас</p></sx-block></header>'] as $item) {
        $area('head', $item);
        $was = $see();
        same($was, $see());
        same($fresh(), $see(), $item);
    }
    // Шаблона карточки не было — появился.
    $area('head', '<header>x'.block('type="menu" view="nope"').'</header>');
    Yii::$app->cache->flush();
    $see();
    $see();
    view('nope', 'menu', '<i>{{ item.name }}</i>');
    ok(str_contains((string) $see()[0], '>Блог</i>'), 'шаблон карточки появился');
    // Блок-место закрывал теги, а на другой странице перестал.
    view('here', 'content', '{% if page.kind == "record" %}<div>{% else %}<p>{{ item.name }}</p>{% endif %}');
    $area('head', "<header>$menu".block(news('view="here" limit="1"'), '<p>запас</p>').'</header>');
    foreach ([null, Fixture::$ids['first'], null, Fixture::$ids['first']] as $element) {
        visit('blog', $element); // ветка меню та же, и шапка в кеше одна на обе страницы
        same($fresh(), $see(), 'запись '.(int) $element);
        ok(str_contains((string) Yii::$app->siteBlocks->areaResult('header')->html, $element ? '<p>запас</p>' : 'Третья'), 'запись '.(int) $element);
    }
    // Предел другой — и ответ другой.
    $area('head', "<header>$menu$menu</header>");
    $see();
    $see();
    same([true, null], [$isKept(), $see(['maxAreaBlocks' => 1])[0]], 'предел входит в ключ');
    Yii::$app->cache->flush(); // ошибка помнится минуту
    // Шапка из одной готовой части, а разделов не стало.
    $area('head', '{% part "mobile-menu", root: "uslugi" %}');
    $see();
    $see();
    CmsTree::updateAll(['active' => 'N'], ['id' => Fixture::$trees[Fixture::$site->id.'/uslugi']->id]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    same(['', 'page.blank'], [(string) $see()[0], Yii::$app->siteBlocks->areaResult('header')->code]);
    CmsTree::updateAll(['active' => 'Y'], ['id' => Fixture::$trees[Fixture::$site->id.'/uslugi']->id]);
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    $off();
});
test('kept.log', function () use ($area, $see, $off, $menu) {
    // Замечание блока, который лежит в шапке, доходит до журнала и результатов и из кеша.
    $area('head', '<header>x'.block('type="menu" limit="1" view="m"').'</header>');
    visit('blog');
    $see();
    $kept = $see();
    ok(str_contains(json_encode($kept[5], JSON_UNESCAPED_UNICODE), 'limit.items'), json_encode($kept[5], JSON_UNESCAPED_UNICODE));
    Yii::$app->cache->delete('nothing');
    $logger = Yii::getLogger();
    $from = count($logger->messages);
    (function () { foreach ($this->_cache as $key => $item) { $value = @unserialize($item[0]); if (($value[0] ?? null) === 1) { unset($this->_cache[$key]); } } })->call(Yii::$app->cache); // прошло 10 минут: журнал снова пишет
    $see();
    ok((bool) array_filter(array_slice($logger->messages, $from), fn ($message) => $message[2] === SiteBlocks::LOG && str_contains((string) $message[0], 'limit.items')), 'запись в журнале');
    $off();
});
test('kept.nocache', function () use ($area, $see, $off, $menu, $tel) {
    $area('head', "<header>$menu$tel{% part \"login\" %}</header>");
    visit('blog');
    $right = $see();
    $cache = Yii::$app->cache;
    foreach ([new yii\caching\DummyCache, new yii\caching\FileCache(['cachePath' => '/proc/nowhere'])] as $broken) {
        Yii::$app->set('cache', $broken);
        same([$right, $right], [@$see(), @$see()], get_class($broken));
    }
    Yii::$app->set('cache', $cache);
    $off();
});
test('kept.year', function () use ($area, $see, $off, $isKept) {
    view('y', 'contacts', '<b>{{ site.year }}</b>');
    $at = fn (int $year, string $time = '12:00') => ['at' => (new DateTimeImmutable("$year-06-01 $time"))->getTimestamp()];
    foreach (['<header>© {{ site.year }}</header>', '<header>x'.block('type="contacts" view="y"').'</header>'] as $item) { // год в самой шапке и в карточке блока
        $area('head', $item);
        visit('blog');
        same([true, true, true], array_map(fn ($year) => str_contains((string) $see($at($year))[0], (string) $year), [2030, 2031, 2030]), $item);
        $see($at(2030, '12:01'));
        same(true, $isKept(), 'от минуты шапка не зависит');
    }
    $off();
});
test('kept.items', function () use ($area, $see, $off) {
    // Только меню из выбранных разделов: отметка у каждой страницы своя.
    $area('head', '<header>x'.block('type="menu" items="uslugi/design|blog/tips" view="m"').'</header>');
    $on = function (?string $dir) use ($see) { visit($dir); return substr_count((string) $see()[0], 'class="on"'); };
    same([1, 0, 1, 0, 1], array_map($on, ['blog/tips', 'uslugi', 'uslugi/design', null, 'blog/tips']));
    visit('uslugi/design');
    ok(preg_match('~class="on"><a href="/uslugi/design"~', (string) $see()[0]) === 1, $see()[0]);
    // Раздел пятого уровня: в обычном меню нет ни его, ни раздела над ним, а здесь он пункт.
    $made = [$tree = Fixture::$trees[Fixture::$site->id.'/blog/tips']];
    foreach (['a', 'b', 'c'] as $code) {
        array_unshift($made, $tree = Fixture::tree(Fixture::$site, $tree, $code, $code));
    }
    $area('head', '<header>x'.block('type="menu" items="blog/tips/a/b/c" view="m"').'</header>');
    Yii::$app->cache->flush();
    same([0, 1, 0], array_map($on, ['blog/tips/a/b', 'blog/tips/a/b/c', 'blog/tips/a/b']));
    foreach (array_slice($made, 0, 3) as $tree) {
        CmsTree::deleteAll(['id' => $tree->id]);
    }
    $off();
});
test('kept.language', function () use ($area, $see, $off) {
    view('work', 'contacts', '<i>{{ item.hours }}</i>');
    $area('head', '<header>x'.block('type="contacts" view="work"').'</header>');
    visit('blog');
    $language = Yii::$app->language;
    foreach (['ru' => 'Пн–пт', 'en' => 'Mon–Fri', 'ru-RU' => 'Пн–пт'] as $name => $days) {
        Yii::$app->language = $name;
        $see();
        ok(str_contains((string) $see()[0], $days), "$name: ".$see()[0]);
    }
    Yii::$app->language = $language;
    $off();
});
test('kept.union', function () use ($area, $see, $off, $isKept) {
    // На странице записи шапка выводит ещё один блок: страницы не вытесняют шапки друг друга из кеша.
    $area('head', '<header>{{ page.kind }}{% if page.kind == "record" %}'.block(news('view="line"')).'{% endif %}</header>');
    $kept = function (?int $element) use ($see, $isKept) { visit('blog', $element); $see(); return $isKept(); };
    foreach ([null, Fixture::$ids['first'], null, Fixture::$ids['first']] as $element) {
        $kept($element);
    }
    same([true, true, true, true], array_map($kept, [null, Fixture::$ids['first'], null, Fixture::$ids['first']]));
    $off();
});
test('kept.address', function () use ($area, $see, $off) {
    view('abs', 'section', '<a href="{{ item.url }}">{{ item.name }}</a>');
    $area('head', '<header>x'.block('type="section" view="abs"').'</header>');
    visit('blog');
    $was = Yii::$app->urlManager->baseUrl;
    foreach (['', '/papka', ''] as $base) { // сайт открыт из папки: другие адреса у тех же разделов
        Yii::$app->urlManager->baseUrl = $base;
        ok(str_contains((string) $see()[0], "href=\"$base/blog\""), "$base: ".$see()[0]);
    }
    Yii::$app->urlManager->baseUrl = $was;
    $off();
});
test('kept.site', function () use ($area, $see, $off) {
    // Название сайта в шапке без единого блока.
    $area('head', '<header>{{ site.name }}</header>');
    visit('blog');
    $see();
    $see();
    $site = CmsSite::findOne(Fixture::$site->id);
    $site->name = 'Другое имя';
    ok($site->save(false), 'сайт');
    Fixture::enter($site);
    same('<header>Другое имя</header>', $see()[0]);
    // Показ начался до правки: запись сайта у него прежняя, а сброс кеша уже случился. Своё он выведет, но следующим не оставит.
    $old = CmsSite::findOne(Fixture::$site->id);
    $site->name = 'Ещё новее';
    ok($site->save(false), 'сайт');
    Fixture::enter($old);
    same('<header>Другое имя</header>', $see()[0]);
    Fixture::enter($site);
    same('<header>Ещё новее</header>', $see()[0]);
    $off();
});
test('kept.tags', function () use ($area, $see, $off, $isKept) {
    // Шапка без блоков: её сбрасывают кнопка админки, настройки сайта, описание полей, а с логотипом — ещё тема и файлы.
    $id = (int) Fixture::$site->id;
    foreach (['<header>x</header>' => [true, true, true, false, false], '<header><img src="{{ site.logo | thumb: 50, 50 }}" alt="">x</header>' => [true, true, true, true, true]] as $item => $right) {
        $area('head', $item);
        visit('blog');
        $see();
        same($right, array_map(function (string $tag) use ($see, $isKept) {
            $see();
            usleep(1000);
            DataTags::invalidate([$tag]);
            $see();

            return !$isKept();
        }, [Fixture::$site->getCacheTag(), DataTags::site(), DataTags::schema(), DataTags::theme($id), DataTags::files()]), $item);
    }
    $off();
});
test('kept.shown', function () use ($area, $see, $off, $store, $stored) {
    $view = $area('head', '<header>x</header>');
    visit('blog');
    $see();
    $draft = $store()->addVersion($view, ['item' => '<header>ЧЕРНОВИК</header>']);
    $page = Fixture::page();
    $result = $page->areaPreview('header', ['id' => (int) $view->id, 'code' => 'head', 'source' => '', 'purpose' => 'header', 'version' => (int) $draft->id, 'active' => true]);
    same(['<header>ЧЕРНОВИК</header>', 1], [$result->html, count($stored())], 'названный шаблон показан, но не сохранён');
    $off();
});
test('kept.places', function () use ($area, $see, $off, $db) {
    // Строка места соседа, которая указывает на мой шаблон, шапки мне не даёт.
    $view = $area('head', '<header>x</header>');
    $off();
    $row = ['place' => 'header', 'scope_type' => '', 'scope_id' => 0, 'is_active' => 1];
    $db->createCommand()->insert('{{%cms_site_view_place}}', $row + ['cms_site_id' => Fixture::$other->id, 'cms_site_view_id' => $view->id])->execute();
    $area('foot', '<footer>x</footer>', 'footer');
    visit('blog');
    same([null, '<footer>x</footer>'], array_slice($see(), 0, 2));
    CmsSiteViewPlace::deleteAll(['cms_site_id' => Fixture::$other->id]);
    $off();
});
