<?php
// Общие CSS и JS, скрипты шаблонов, палитра, право cms.view.script.
require_once __DIR__.'/key.php';
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\js\{PageMark, PageScript, RegisterFile};
use skeeks\siteblocks\models\{CmsSiteChangeSet, CmsSiteView};
use skeeks\siteblocks\theme\{PageEnd, Palette};
use yii\web\View;

person();
$theme = theme();
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$first = Fixture::$ids['first'];
// Папка файлов — своя: в общую в это же время пишут соседние наборы, а здесь важно, что не появилось ни одного лишнего файла. Для этого у процесса свой
// корень сайта, где всё остальное — ссылки на настоящий; адреса на странице прежние.
$real = Yii::getAlias('@webroot');
$root = sys_get_temp_dir().'/sx-assets-'.getmypid();
mkdir($folder = "$root/uploads/site-blocks", 0777, true);
foreach ([...glob("$real/*"), ...glob("$real/uploads/*")] as $path) {
    in_array($path, ["$real/uploads", "$real/uploads/site-blocks"], true) or symlink($path, $root.substr($path, strlen($real)));
}
Yii::setAlias('@webroot', $root);
register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root))); // ссылки убираются сами, а не то, на что они ведут

/** Страница целиком, как её собирает макет: готовый HTML. $theme — настройки темы. */
$page = function (string $html, array $settings = [], array $config = []): string {
    Fixture::page($config);
    $config || Yii::$app->clear('siteBlocks') || Yii::$app->set('siteBlocks', ['class' => skeeks\siteblocks\SiteBlocks::class]);
    $own = Yii::$app->view;
    Yii::$app->set('view', $view = new View);
    $view->theme = new class($settings) extends yii\base\Theme {
        public function __construct(public array $settings) { parent::__construct(); }
        public function __get($name) { return $this->settings[$name] ?? null; }
        public function __isset($name) { return isset($this->settings[$name]); }
    };
    $finish = new ReflectionMethod(PageEnd::class, 'finish');
    $view->on(View::EVENT_END_BODY, fn () => $finish->invoke(null, Yii::$app, $view));
    $view->registerCssFile('/theme.css', ['depends' => [yii\web\YiiAsset::class], 'appendTimestamp' => false]);
    ob_start();
    $view->beginPage();
    echo '<html><head>';
    $view->head();
    echo '</head><body>';
    $view->beginBody();
    echo Yii::$app->skeeks->trustedHtml($html);
    $view->endBody();
    echo '</body></html>';
    $view->endPage();
    Yii::$app->set('view', $own);

    return (string) ob_get_clean();
};
$links = fn (string $html) => preg_match_all('~(?:href|src)="([^"?]+\.(?:css|js))"~', $html, $m) ? array_map(fn ($link) => preg_replace(['~^/uploads/site-blocks/([a-z0-9-]+?)-\d+-[0-9a-f]{16}\.css$~', '~^/uploads/site-blocks/page-[0-9a-f]{32}\.js$~'], ['$1', 'page.js'], $link), array_values(array_filter($m[1], fn ($link) => !str_contains($link, '/assets/')))) : [];
$js = function (string $html) use ($folder): string {
    return preg_match('~/uploads/site-blocks/(page-[0-9a-f]{32}\.js)~', $html, $m) ? (string) file_get_contents("$folder/$m[1]") : '';
};
$save = fn (string $kind, string $text, array $more = [], ?TestKey $key = null) => call('cms_site_asset_save', $more + ['kind' => $kind, 'text' => $text], $key ?? scripter());

test('shared.save', function () use ($save) {
    $both = call('cms_site_asset_get');
    same([['css', 0], ['js', 0], ['css', 'js']], [[$both['css']['kind'], $both['css']['version']], [$both['js']['kind'], $both['js']['version']], array_keys($both)], 'без вида — и то и другое');
    denied('kind', fn () => call('cms_site_asset_get', ['version' => 1]));
    $empty = call('cms_site_asset_get', ['kind' => 'css']);
    same([0, array_keys(Palette::VARIABLES)], [$empty['version'], $empty['variables']]);
    $one = $save('css', '.shared{color:red}');
    same(['published', true, 1], [$one['state'], $one['changed'], $one['version']]);
    same([false, 1], (fn ($r) => [$r['changed'], $r['version']])($save('css', '.shared{color:red}')), 'повтор');
    same(2, $save('css', '.shared{color:blue}', ['version' => 1])['version']);
    denied('появилась редакция 2', fn () => $save('css', '.shared{color:pink}', ['version' => 1]));
    denied('уже есть', fn () => $save('css', '.shared{color:pink}'));
    denied('css.url', fn () => $save('css', '.a{background:url(http://e.vil/x)}', ['version' => 2]));
    $read = call('cms_site_asset_get', ['kind' => 'css']);
    same(['.shared{color:blue}', 2], [$read['text']['text'], $read['published_version']], 'отказ ничего не оставил на сайте');
    same(true, call('cms_site_asset_save', ['kind' => 'css', 'publish_version' => 1, 'version' => 2])['changed']);
    same('.shared{color:red}', call('cms_site_asset_get', ['kind' => 'css'])['text']['text'], 'возврат прежней');
    foreach ([['kind' => 'html', 'text' => 'x'], ['kind' => 'css'], ['kind' => 'css', 'text' => 'x', 'publish_version' => 1], ['kind' => 'css', 'text' => ['x']]] as $wrong) {
        denied('', fn () => call('cms_site_asset_save', $wrong, scripter()));
    }
    // среди шаблонов их нет, и код занят
    same([], array_filter(call('cms_view_list')['items'], fn ($item) => str_starts_with($item['code'], 'shared-')));
    denied('нет шаблона', fn () => call('cms_view_get', ['code' => 'shared-css']));
    denied('заняты', fn () => call('cms_view_draft_save', ['code' => 'shared-js', 'source' => 'content', 'parts' => ['item' => 'x']]));
});
test('shared.page', function () use ($page, $links, $js, $save, $folder) {
    fragment('badge', '<u>{{ text }}</u>', ['text' => 'string'], '.badge{color:red}');
    $store = Fixture::page()->views();
    $badge = $store->find('badge');
    $store->publish($badge, $store->addVersion($badge, ['js' => 'window.log("badge")']));
    view('styled', 'content', ['item' => '<i>{% render "badge", text: item.name %}</i>', 'css' => '.styled{color:red}', 'js' => 'window.log("styled")']);
    $save('js', 'window.log = function (x) {}');
    $html = $page('<main>'.block(news('view="styled"')).block(news('view="styled" limit="1"')).'</main>');
    same(['/theme.css', 'shared-css', 'badge', 'styled', 'page.js'], $links($html), 'тема, общие, фрагменты, шаблоны; скрипт — один файл');
    $text = $js($html);
    same(['shared-js', 'badge', 'styled'], preg_match_all('~^/\* ([a-z-]+) \*/$~m', $text, $m) ? $m[1] : [], 'общий, фрагмент, шаблон — каждый один раз');
    ok(preg_match('~<script src="(/uploads/site-blocks/page-[0-9a-f]+\.js)" integrity="(sha384-[^"]+)"~', $html, $m) && $m[2] === 'sha384-'.base64_encode(hash('sha384', $text, true)), $html);
    ok(strpos($html, 'page-') > strpos($html, '</main>'), 'скрипт внизу страницы');
    same($links($html), $links($page('<main>'.block(news('view="styled"')).'</main>')), 'и из кеша');
    array_map('unlink', glob("$folder/page-*"));
    same($text, $js($page('<main>'.block(news('view="styled"')).'</main>')), 'удалённый файл появляется снова');
    // без блоков — только общие; пустой блок скрипта не ставит
    same(['/theme.css', 'shared-css', 'page.js'], $links($page('<p>x</p>')));
    ok(!str_contains($js($page('<p>x</p>').''), 'styled') && !str_contains($js($page(block(news('view="styled" ids="999999999"')))), 'styled'), 'невыведенное не подключается');
    // выключенный шаблон скрипта не даёт, включённый — снова даёт
    $view = $store->find('styled');
    $store->setActive($view, false);
    ok(!str_contains($js($page(block(news('view="styled"')))), 'styled'), 'выключен');
    $store->setActive($view, true);
    ok(str_contains($js($page(block(news('view="styled"')))), 'styled'), 'включён');
});
test('shared.queries', function () use ($page, $save) {
    // есть ли общие, помнит кеш: запрос делает только первая страница после сброса
    $page('<p>x</p>');
    same([], queries(fn () => $page('<p>x</p>')));
    $save('css', '.shared{color:green}', ['version' => 1, 'latest_version' => 2]);
    ok(str_contains(implode("\n", queries(fn () => $page('<p>x</p>'))), 'cms_site_view'), 'после публикации — заново');
    same([], queries(fn () => $page('<p>x</p>')));
});
test('palette.page', function () use ($page, $save) {
    // переменные — только там, где они нужны; остальные страницы байт в байт
    $css = call('cms_site_asset_get', ['kind' => 'css']);
    $save('css', '', ['version' => $css['version']] + ($css['latest_version'] > $css['version'] ? ['latest_version' => $css['latest_version']] : []));
    $save('js', '', ['version' => call('cms_site_asset_get', ['kind' => 'js'])['version']]);
    $has = fn (string $html) => str_contains($html, ':root{--site-');
    same(false, $has($page('<p>текст</p>')));
    same([true, true, true, false], [$has($page('<p style="color:var(--site-color-primary)">x</p>')), $has($page('<p>x</p>', ['css_code' => '.a{color:var(--site-color-text)}'])), $has($page(block(news('limit="1" view="styled"')))), $has($page('<p>x</p>', ['css_code' => '.a{}']))]);
    $line = fn (array $settings) => Palette::css((object) $settings);
    same(':root{--site-color-primary:#0185c8;--site-color-secondary:#e1082c;--site-color-text:#555;--site-color-bg:#ffffff;--site-color-bg-alt:#fafafa;--site-font-heading:"Open Sans", Helvetica, Arial, sans-serif;--site-font-text:"Open Sans", Helvetica, Arial, sans-serif;--site-radius:1rem;--site-space:2rem;--site-width:1140px}', $line([]), 'имена и значения — договор');
    same($line([]), $line(array_fill_keys(array_keys(Palette::settings()), '')), 'пустая строка — не задано');
    same($line([]), $line(['sx_container_width' => 0, 'main_theme_color1' => 'red;}</style><script>', 'font_text' => 'x', 'font_headers' => 'a";}', 'base_radius' => 'calc(1px)']), 'неверное, которое уже стоит, заменяется');
    ok(str_contains($line(['main_theme_color1' => '#ee4d7d', 'sx_container_width' => '1600px', 'font_texts' => 'Nunito']), '--site-color-primary:#ee4d7d') && str_contains($line(['sx_container_width' => '1600px']), '--site-width:1600px'), 'настройки темы');
});
test('palette.more', function () use ($theme) {
    // вторая пара цветов ходит в наборе, но переменной у неё нет
    $id = $theme->id;
    $set = newSet();
    same('draft', call('cms_theme_update', ['id' => $id, 'config' => ['second_theme_bg_color' => '#eeca80', 'second_theme_text_color' => 'rgb(1, 2, 3)'], 'change_set_id' => $set])['state']);
    denied('second_theme_bg_color — цвет', fn () => call('cms_theme_update', ['id' => $id, 'config' => ['second_theme_bg_color' => 'red;}'], 'change_set_id' => $set]));
    ok(!str_contains(Palette::css((object) ['second_theme_bg_color' => '#eeca80']), 'eeca80') && !isset(Palette::VARIABLES['second_theme_bg_color']), 'переменной нет');
});
test('palette.set', function () use ($theme) {
    $set = newSet();
    $put = fn (array $config) => call('cms_theme_update', ['id' => $theme->id, 'config' => $config, 'change_set_id' => $set]);
    foreach (['main_theme_color1' => ['red', '#12', '#gggggg', 'url(x)', '#fff;}', 'var(--x)', "#fff\n", 'expression(1)'], 'base_radius' => ['1', '-1px', '1rem;}', 'calc(1px)', '99999px'], 'sx_container_width' => ['full', '1px}'], 'font_headers' => ['Open Sans", x', "Roboto'", 'a;b', '</style>', 'a,b', '-x'], 'base_padding' => ['2rem 1rem']] as $field => $values) {
        foreach ($values as $value) {
            denied($field, fn () => $put([$field => $value]));
        }
    }
    same(0, count(CmsSiteChangeSet::findOne($set)->items), 'неверное в черновик не попало');
    $good = ['main_theme_color1' => '#AbC123cc', 'main_theme_color2' => 'rgba(1, 2, 3, 0.5)', 'text_color' => '#111', 'base_radius' => '0', 'base_padding' => '1.5rem', 'sx_container_width' => '1200px', 'font_headers' => 'Playfair Display', 'font_texts' => 'Неизвестный 2'];
    $put($good);
    $check = call('cms_change_set_validate', ['change_set_id' => $set]);
    same([true, 1], [$check['valid'], count($check['warnings'])], json_encode($check, JSON_UNESCAPED_UNICODE));
    ok(str_contains($check['warnings'][0], 'Неизвестный 2') && str_contains($check['warnings'][0], 'font_css'), $check['warnings'][0]);
    $before = siteState();
    publishSet($set);
    foreach ($good as $field => $value) {
        same($value, stored('cms_theme', (int) $theme->id, $field));
    }
    same(true, call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true])['changed']);
    same($before, siteState(), 'возврат вернул и то, что не было задано');
    barred('cms.theme.write', fn () => call('cms_theme_update', ['id' => $theme->id, 'config' => ['text_color' => '#222'], 'change_set_id' => newSet()], keyOf(['cms.theme.write'])));
});
test('script.right.text', function () use ($blog, $theme) {
    byHand('cms_tree', $blog, 'description_full', '<h1>A</h1><script>go(1)</script>');
    $set = newSet();
    $patch = fn (string $old, string $new, ?TestKey $key = null) => call('cms_html_patch', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'description_full', 'edits' => [['old' => $old, 'new' => $new]], 'change_set_id' => $set], $key);
    same('draft', $patch('<h1>A', '<h1>Б')['state'], 'правка рядом со скриптом права не требует');
    foreach ([['go(1)', 'go(2)'], ['</h1>', '</h1><img src=x onerror=a()>'], ['<h1>', '<h1 onclick="a()">'], ['</h1>', '</h1><a href="java&Tab;script:a()">x</a>']] as [$old, $new]) {
        barred('cms.view.script', fn () => $patch($old, $new));
    }
    barred('cms.view.script', fn () => call('cms_tree_update', ['id' => $blog, 'description_full' => 'x<script>new()</script>', 'change_set_id' => $set, 'change_set_state' => setState($set)]));
    barred('cms.view.script', fn () => call('cms_content_element_update', ['id' => Fixture::$ids['first'], 'description_short' => '<iframe srcdoc="x"></iframe>', 'change_set_id' => $set]));
    barred('cms.view.script', fn () => call('cms_theme_update', ['id' => $theme->id, 'config' => ['header_custom_html' => '<script>a()</script>'], 'change_set_id' => $set]));
    barred('cms.view.script', fn () => call('cms_theme_update', ['id' => $theme->id, 'config' => ['css_code' => 'a{}</style><script>a()</script>'], 'change_set_id' => $set]));
    same('draft', $patch('go(1)', 'go(2)', scripter())['state']);
    same('draft', $patch('<h1>Б', '<h1>В')['state'], 'черновик со скриптом другого правится рядом');
    // публикует и возвращает тот, у кого право есть сам
    $before = siteState();
    barred('cms.view.script', fn () => publishSet($set));
    same([$before, 'open'], [siteState(), CmsSiteChangeSet::findOne($set)->status]);
    same(true, call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], scripter())['changed']);
    barred('cms.view.script', fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]));
    same('<h1>В</h1><script>go(2)</script>', stored('cms_tree', $blog, 'description_full'));
    same(true, call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], scripter())['changed']);
    // убрать скрипт можно без права, а возврат его снова ставит
    $away = newSet();
    call('cms_tree_update', ['id' => $blog, 'description_full' => '<h1>Без скрипта</h1>', 'change_set_id' => $away]);
    publishSet($away);
    barred('cms.view.script', fn () => call('cms_change_set_publish', ['change_set_id' => $away, 'revert' => true]));
    // без набора всё как раньше
    same('published', call('cms_tree_update', ['id' => $blog, 'description_full' => '<script>прежний()</script>'])['state']);
});
test('script.right.live', function () use ($blog) {
    // черновик честный, а на сайте скрипт за это время убрали: публикация снова поставила бы его
    byHand('cms_tree', $blog, 'description_full', '<p>1</p><script>go(1)</script>');
    $set = newSet();
    call('cms_html_patch', ['object' => 'cms_tree', 'id' => $blog, 'field' => 'description_full', 'edits' => [['old' => '1</p>', 'new' => '2</p>']], 'change_set_id' => $set]);
    byHand('cms_tree', $blog, 'description_full', '<p>1</p>');
    $item = call('cms_change_set_diff', ['change_set_id' => $set])['items'][0];
    call('cms_change_set_save', ['change_set_id' => $set, 'change_set_state' => setState($set), 'accept' => ['item' => $item['item'], 'published_revision' => $item['published_revision']]]);
    barred('cms.view.script', fn () => publishSet($set));
});
test('script.right.view', function () use ($save) {
    $make = fn (array $more, ?TestKey $key = null) => call('cms_view_draft_save', $more + ['code' => 'js', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}', 'js' => 'one()']], $key);
    barred('cms.view.script', fn () => $make([]));
    same(null, CmsSiteView::findOne(['code' => 'js', 'cms_site_id' => Fixture::$site->id]), 'отказ не оставил шаблона');
    same(1, $make([], scripter())['version']);
    same(2, $make(['version' => 1, 'parts' => ['item' => '<b>{{ item.name }}</b>']])['version'], 'правка вида рядом со скриптом');
    barred('cms.view.script', fn () => $make(['version' => 2, 'parts' => ['js' => 'two()']]));
    same(3, $make(['version' => 2, 'parts' => ['js' => '']])['version'], 'убрать скрипт можно');
    // первая публикация со скриптом
    $publish = fn (int $version, int $current, ?TestKey $key = null) => call('cms_view_publish', ['code' => 'js', 'version' => $version, 'current_version' => $current], $key);
    barred('cms.view.script', fn () => $publish(1, 0));
    same(true, $publish(3, 0)['changed']);
    barred('cms.view.script', fn () => $publish(2, 3));
    same(true, $publish(1, 3, scripter())['changed']);
    same(true, $publish(2, 1)['changed'], 'скрипт тот же, сменился вид');
    // в наборе — то же
    $set = newSet();
    call('cms_view_draft_save', ['code' => 'js', 'version' => 2, 'latest_version' => 3, 'parts' => ['js' => 'three()'], 'change_set_id' => $set], scripter());
    barred('cms.view.script', fn () => publishSet($set));
    call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], scripter());
    barred('cms.view.script', fn () => call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true]));
    // общий скрипт
    barred('cms.view.script', fn () => $save('js', 'evil()', ['version' => call('cms_site_asset_get', ['kind' => 'js'])['latest_version']], keyOf()));
    barred('cms.view.script', fn () => call('cms_site_asset_save', ['kind' => 'js', 'publish_version' => 1, 'version' => call('cms_site_asset_get', ['kind' => 'js'])['published_version']]));
    $one = newSet();
    barred('cms.view.script', fn () => $save('js', 'evil()', ['version' => call('cms_site_asset_get', ['kind' => 'js'])['latest_version'], 'change_set_id' => $one], keyOf()));
    foreach (["x</script>y", "a <!-- b"] as $text) {
        denied('js.html', fn () => call('cms_view_publish', ['code' => 'js', 'version' => $make(['version' => (int) CmsSiteView::findOne(['code' => 'js', 'cms_site_id' => Fixture::$site->id])->getVersions()->max('version'), 'parts' => ['js' => $text]], scripter())['version'], 'current_version' => (int) CmsSiteView::findOne(['code' => 'js', 'cms_site_id' => Fixture::$site->id])->currentVersion->version], scripter()));
    }
});
test('shared.set', function () use ($page, $save, $links, $folder) {
    // общие CSS и JS публикуются и возвращаются вместе с набором
    $now = fn (string $kind) => call('cms_site_asset_get', ['kind' => $kind]);
    $set = newSet();
    $files = glob("$folder/*");
    $draft = $save('css', '.from-set{color:red}', ['version' => $now('css')['latest_version'], 'change_set_id' => $set]);
    same('draft', $draft['state']);
    $save('js', 'window.fromSet = 1', ['version' => $now('js')['latest_version'], 'change_set_id' => $set]);
    ok(!str_contains($page('<p>x</p>'), 'site-blocks'), 'на сайте их ещё нет');
    same($files, glob("$folder/*"), 'и файлов нет');
    same(['общий CSS сайта', 'общий JS сайта'], array_map(fn ($item) => explode(',', $item['title'])[0], call('cms_change_set_diff', ['change_set_id' => $set])['items']));
    call('cms_change_set_publish', ['change_set_id' => $set, 'change_set_state' => setState($set)], scripter());
    same(['/theme.css', 'shared-css', 'page.js'], $links($page('<p>x</p>')));
    call('cms_change_set_publish', ['change_set_id' => $set, 'revert' => true], scripter());
    same(['/theme.css'], $links($page('<p>x</p>')));
});
test('script.output', function () use ($page, $save, $folder) {
    $save('js', 'window.quick = 1', ['version' => call('cms_site_asset_get', ['kind' => 'js'])['published_version'], 'latest_version' => call('cms_site_asset_get', ['kind' => 'js'])['latest_version']]);
    $use = function (mixed $class) { Yii::$app->params['siteBlocks']['scriptOutput'] = $class; };
    try {
        $use(PageMark::class);
        ok(preg_match_all('~<script type="text/sx-page" src="(/uploads/[\w/.-]{1,200}\.js)" integrity="(sha384-[A-Za-z0-9+/]{64})"></script>~', $html = $page('<p>x</p>'), $m) === 1, $html);
        same($m[2][0], 'sha384-'.base64_encode(hash('sha384', file_get_contents(Yii::getAlias('@webroot').$m[1][0]), true)));
        same(1, substr_count($html, 'site-blocks/page-'), 'обычным способом — ни разу');
        // место занято чужими метками
        $mark = fn (string $name) => "<script type=\"text/sx-page\" src=\"/uploads/$name.js\" integrity=\"sha384-".str_repeat('a', 64).'"></script>';
        ok(str_contains($page($mark('a').$mark('b')), 'site-blocks/page-'), 'третий файл ещё помещается');
        $full = $page($mark('a').$mark('b').$mark('c'));
        ok(!str_contains($full, 'site-blocks/page-') && substr_count($full, 'text/sx-page') === 3, 'четвёртый не ставится, чужие целы');
        file_put_contents(Yii::getAlias('@webroot/uploads/sx-big.js'), str_repeat('x', 61400));
        ok(!str_contains($page($mark('sx-big')), 'site-blocks/page-'), 'вместе больше 60 КБ');
        // автор узнаёт об этом до публикации
        $set = newSet();
        $draft = call('cms_view_draft_save', ['code' => 'heavy', 'source' => 'content', 'parts' => ['item' => '{{ item.name }}', 'js' => '/*'.str_repeat('x', 31000).'*/'], 'change_set_id' => $set], scripter());
        call('cms_tree_update', ['id' => Fixture::$trees[Fixture::$site->id.'/uslugi']->id, 'description_full' => block(news('view="heavy"')), 'change_set_id' => $set]);
        $warnings = call('cms_change_set_validate', ['change_set_id' => $set])['warnings'];
        same(2, count(array_filter($warnings, fn ($text) => str_contains($text, 'скрипты на странице не появятся') && str_contains($text, 'КБ'))), implode("\n", $warnings));
        ok(str_contains(implode(' ', call('cms_change_set_preview', ['change_set_id' => $set])['warnings']), 'не появятся'), 'и в предпросмотре');
        // неизвестный способ — скрипта нет вовсе
        foreach (['НетТакого\Класса', skeeks\siteblocks\Period::class, false, 7] as $wrong) {
            $use($wrong);
            ok(!str_contains($page('<p>x</p>'), 'site-blocks/page-'), json_encode($wrong));
        }
        ok(str_contains(implode(' ', call('cms_change_set_validate', ['change_set_id' => $set])['warnings']), 'неверный класс'), 'и это сказано');
        $use(RegisterFile::class);
        same([], array_filter(call('cms_change_set_validate', ['change_set_id' => $set])['warnings'], fn ($text) => str_contains($text, 'не появятся')), 'у обычного сайта этих пределов нет');
    } finally {
        unset(Yii::$app->params['siteBlocks']['scriptOutput']);
        @unlink(Yii::getAlias('@webroot/uploads/sx-big.js'));
    }
    // быстрый сайт, который способа ещё не назвал
    $out = shell_exec(PHP_BINARY.' '.escapeshellarg(__DIR__.'/worker.php').' '.Fixture::$site->id.' output 2>&1');
    same(PageMark::class, trim((string) $out));
});
