<?php
// Логотип из настроек темы, год и подсказка о политике: site.logo, site.footer_logo, site.mobile_logo, site.year.
require_once __DIR__.'/key.php';
use skeeks\cms\models\{CmsSite, CmsStorageFile, CmsTheme};
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\theme\{SiteLogos, SiteTheme};

$db = Yii::$app->db;
/** Чем кончился показ последнего блока. */
function res(string $html): skeeks\siteblocks\BlockResult
{
    $page = Fixture::page();
    $page->prepare($html);
    $results = $page->results();

    return end($results);
}
const SKEEKS_LOGO = 'https://skeeks.com/img/logo/logo-no-bg-title-138.png';
$theme = theme();
$site = fn () => CmsSite::findOne((int) Fixture::$site->id);
/** Настройки темы, как их сохраняет форма админки. */
$set = function (array $config) use (&$theme) {
    $theme = CmsTheme::findOne($theme->id);
    $theme->config = $config;
    ok($theme->save(true, ['config']), 'тема не сохранилась');
};
$picture = function (?int $id) use ($site) {
    $record = $site();
    $record->image_id = $id;
    ok($record->save(false, ['image_id']), 'сайт не сохранился');
    Fixture::enter($record);
    Fixture::$site = $record;
};
$logos = function (): array {
    return array_map(fn ($logo) => $logo === null ? null : ($logo['file_id'] ?: '').'|'.$logo['src'], SiteLogos::of(new SourceContext(Fixture::$site, new BlockCache(Yii::$app->cache, 600))));
};
$own = function (string $extension = 'png', ?int $siteId = null) use ($db): CmsStorageFile {
    $db->createCommand()->insert('{{%cms_storage_file}}', ['cms_site_id' => $siteId ?? Fixture::$site->id, 'cluster_id' => 'local', 'cluster_file' => 'stand/'.bin2hex(random_bytes(6)).".$extension", 'size' => 1, 'extension' => $extension, 'image_width' => 480, 'image_height' => 120])->execute();

    return CmsStorageFile::findOne((int) $db->lastInsertID);
};
view('lg', 'contacts', '{% if site.logo %}<img src="{{ site.logo.src }}" alt="{{ site.logo.alt }}" width="{{ site.logo.width }}">{% else %}нет{% endif %}|{{ site.footer_logo.src }}|{{ site.mobile_logo.src }}');

test('logo.order', function () use ($set, $picture, $logos, $own) {
    [$main, $foot, $mobile, $image] = [$own(), $own(), $own(), $own()];
    $s = fn ($f) => "$f->id|$f->src";
    $picture(null);
    $set([]);
    same(['logo' => null, 'footer_logo' => null, 'mobile_logo' => null], $logos(), 'ничего не задано');
    same('нет||', show('<sx-block type="contacts" view="lg"></sx-block>'));
    $picture((int) $image->id);
    same(array_fill_keys(SiteLogos::NAMES, $s($image)), $logos(), 'картинка сайта');
    $set(['logo' => $main->src]);
    same(array_fill_keys(SiteLogos::NAMES, $s($main)), $logos(), 'настройка темы главнее, остальные — как логотип');
    $set(['logo' => $main->src, 'footer_logo' => $foot->src]);
    same(['logo' => $s($main), 'footer_logo' => $s($foot), 'mobile_logo' => $s($main)], $logos());
    $set(['footer_logo' => $foot->src, 'mobile_logo' => $mobile->src]);
    same(['logo' => $s($image), 'footer_logo' => $s($foot), 'mobile_logo' => $s($mobile)], $logos(), 'логотип не задан — картинка сайта');
    same('<img src="'.$image->src.'" alt="Сайт site" width="480">|'.$foot->src.'|'.$mobile->src, show('<sx-block type="contacts" view="lg"></sx-block>'));
    $set(['logo' => '  ', 'footer_logo' => null, 'mobile_logo' => ['x']]);
    same(array_fill_keys(SiteLogos::NAMES, $s($image)), $logos(), 'пустые и чужого вида значения');
});
test('logo.skeeks', function () use ($set, $picture, $logos, $own) {
    // Ловушка: у темы значение по умолчанию — логотип SkeekS, а форма настроек сохраняет его в базу.
    same(SKEEKS_LOGO, (new ReflectionClass(skeeks\cms\themes\unify\UnifyTheme::class))->getDefaultProperties()['logo'], 'умолчание темы сменилось: SiteLogos::STANDARD о нём не знает');
    $picture(null);
    foreach ([[], ['logo' => SKEEKS_LOGO], ['logo' => 'http://www.skeeks.com/img/logo/logo-no-bg-title-138.png'], ['logo' => '//skeeks.com/img/logo/logo-no-bg-title-138.png?v=2'],
        ['logo' => 'https://skeeks.com/assets/5107fcb3/img/logos/logo-no-bg-title-138.png?v=1492117123'], ['footer_logo' => SKEEKS_LOGO, 'mobile_logo' => SKEEKS_LOGO]] as $i => $config) {
        $set($config);
        same(array_fill_keys(SiteLogos::NAMES, null), $logos(), "настройки $i");
    }
    $image = $own();
    $picture((int) $image->id);
    $set(['logo' => SKEEKS_LOGO]);
    same("$image->id|$image->src", $logos()['logo'], 'картинка сайта главнее логотипа по умолчанию');
    $set(['logo' => 'https://example.com/skeeks.com/img/logo/logo-no-bg-title-138.png']);
    same('|https://example.com/skeeks.com/img/logo/logo-no-bg-title-138.png', $logos()['logo'], 'чужой сайт с таким путём — обычный адрес');
});
test('logo.address', function () use ($set, $logos, $own, $picture) {
    $picture(null);
    $file = $own();
    // Полный адрес своего сайта и лишний хвост — тот же файл.
    foreach ([$file->src, $file->src.'?v=3', Fixture::$site->url.$file->src, '//'.preg_replace('~^https?://~', '', Fixture::$site->url).$file->src.'#x'] as $address) {
        $set(['logo' => $address]);
        same("$file->id|$file->src", $logos()['logo'], $address);
    }
    // Файл чужого сайта, файл темы, чужой адрес и файл, которого нет, — как есть, без размеров.
    $foreign = $own('png', (int) Fixture::$other->id);
    foreach ([$foreign->src, '/img/logo.svg', 'https://cdn.example.com/a.png', '/uploads/all/../../x.png', '/uploads/all/no/such.png', Fixture::$site->url.'.evil.test'.$file->src] as $address) {
        $set(['logo' => $address]);
        same("|$address", $logos()['logo'], $address);
        view('raw-logo', 'contacts', '<img src="{{ site.logo | thumb: 200, 60 }}" alt="{{ site.logo.alt }}">{{ site.logo.width }}');
        $result = res('<sx-block type="contacts" view="raw-logo"></sx-block>');
        same('<img src="'.$address.'" alt="Сайт site">', trim(preg_replace('~ data-sx-[a-z]+(="[^"]*")?|</?span[^>]*>~', '', $result->html)), $address);
        ok(in_array('thumb.address', array_column($result->notices, 0), true), 'автору сказано, что уменьшить нельзя');
    }
    foreach (['javascript:alert(1)', "java\nscript:alert(1)", 'data:text/html,<script>', ' vbscript:x'] as $address) {
        $set(['logo' => $address]);
        same(null, $logos()['logo'], $address);
    }
    $set(['logo' => '/x.png" onerror="alert(1)']);
    ok(str_contains(res('<sx-block type="contacts" view="raw-logo"></sx-block>')->html, 'src="/x.png&quot; onerror=&quot;alert(1)"'), 'кавычка из адреса не выходит');
});
test('logo.thumb', function () use ($set, $own) {
    // Настоящая картинка хранилища уменьшается как обычно.
    $file = $own();
    @mkdir(ROOT_DIR.'/frontend/web/uploads/all/stand', 0777, true);
    imagepng(imagecreatetruecolor(480, 120), ROOT_DIR."/frontend/web/uploads/all/$file->cluster_file");
    $set(['logo' => $file->src]);
    view('raw-logo', 'contacts', '<img src="{{ site.logo | thumb: 200, 60 }}" alt="">');
    ok((bool) preg_match('~src="([^"]+sx-filter[^"]+)"~', $html = res('<sx-block type="contacts" view="raw-logo"></sx-block>')->html, $m), $html);
    // Логотип ставят и на тёмный подвал: прозрачный фон закрашивать нельзя, у обычной картинки поля прежние.
    ok(str_contains($m[1], 'ta=0'), $m[1]);
    $context = new SourceContext(Fixture::$site, new BlockCache(Yii::$app->cache, 60));
    ok(!str_contains((new skeeks\siteblocks\BlockHost($context))->thumb($context->image($file, ''), 200, 60), 'ta='), 'обычная картинка');
});
test('logo.same.everywhere', function () use ($set, $own, $logos, $picture) {
    // Предпросмотр, API, админка со своей темой, консоль без тем: значение одно.
    $picture(null);
    $file = $own();
    $set(['logo' => $file->src]);
    $want = array_fill_keys(SiteLogos::NAMES, "$file->id|$file->src");
    $view = Yii::$app->view;
    [$themes, $theme] = [$view->themes, $view->theme];
    $view->theme = null;
    Yii::$app->cache->flush();
    same($want, $logos(), 'темы нет');
    $view->theme = new skeeks\cms\backend\themes\BackendTheme;
    Yii::$app->cache->flush();
    same($want, $logos(), 'тема админки');
    $view->theme = $theme;
    Yii::$app->set('view', new yii\web\View);
    Yii::$app->cache->flush();
    try {
        same($want, $logos(), 'в консоли тем нет вовсе');
        $set(['logo' => SKEEKS_LOGO]);
        same(null, $logos()['logo'], 'и логотип SkeekS там не выходит');
        $set([]);
        same(null, $logos()['logo']);
    } finally {
        Yii::$app->set('view', $view);
    }
    // Тема без такой настройки и тема, у которой логотип задан в коде проекта.
    $available = $view->availableThemes;
    $set(['logo' => $file->src]);
    $view->availableThemes = ['unify' => ['class' => yii\base\Theme::class]];
    same(array_fill_keys(SiteLogos::NAMES, null), $logos(), 'у темы такой настройки нет');
    $set([]);
    $view->availableThemes = ['unify' => ['class' => skeeks\cms\themes\unify\UnifyTheme::class, 'logo' => '/project.svg']];
    same('|/project.svg', $logos()['logo'], 'задан проектом');
    $view->availableThemes = $available;
});
test('logo.fresh', function () use ($set, $own, $picture) {
    // Смена логотипа видна сразу: кеш блока сброшен сохранением темы, файла и сайта.
    $picture(null);
    $see = fn () => explode('|', show('<sx-block type="contacts" view="lg"></sx-block>'))[1];
    [$one, $two] = [$own(), $own()];
    $set(['logo' => $one->src]);
    same($one->src, $see());
    ok(res('<sx-block type="contacts" view="lg"></sx-block>')->cached, 'второй раз из кеша');
    $set(['logo' => $two->src]);
    same($two->src, $see(), 'настройка темы');
    $set([]);
    same('', $see());
    $picture((int) $one->id);
    same($one->src, $see(), 'картинка сайта');
    // Другая тема становится активной.
    $other = new CmsTheme(['cms_site_id' => Fixture::$site->id, 'code' => 'unify_shop', 'config' => ['logo' => $two->src]]);
    ok($other->save(), 'другая тема');
    $other->is_active = 1;
    ok($other->save(), 'другая тема');
    same($two->src, $see(), 'включили другую тему');
    $other->delete();
    CmsTheme::updateAll(['is_active' => 1], ['cms_site_id' => Fixture::$site->id]);
    Yii::$app->cache->flush();
});
test('logo.queries', function () use ($set, $own) {
    $set(['logo' => $own()->src]);
    view('lq0', 'contacts', '{{ site.name }}{{ site.url }}{{ site.year }}');
    view('lq1', 'contacts', '{{ site.logo.src }}{{ site.footer_logo.src }}{{ site.mobile_logo.src }}');
    $asked = function (string $code): string {
        Yii::$app->cache->flush();

        return implode("\n", queries(fn () => show("<sx-block type=\"contacts\" view=\"$code\"></sx-block>")));
    };
    $none = $asked('lq0');
    ok(!str_contains($none, 'cms_theme') && !str_contains($none, 'cms_storage_file'), "логотип не назван — не ищется:\n$none");
    $all = $asked('lq1');
    same([1, 2], [substr_count($all, 'FROM `cms_theme`'), substr_count($all, 'FROM `cms_storage_file`')], "три логотипа:\n$all");
    view('lq2', 'contacts', '{{ site.mobile_logo.src }}');
    ok(show('<sx-block type="contacts" view="lq2"></sx-block>') !== '', 'назван один из трёх');
    show('<sx-block type="contacts" view="lq1"></sx-block>');
    ok(!str_contains(implode("\n", queries(fn () => show('<sx-block type="contacts" view="lq1"></sx-block>'))), 'cms_theme'), 'из кеша — без запроса');
});
test('year', function () {
    view('yr', 'contacts', '<i>{{ site.year }}</i>{{ site.year | plus: 1 }}');
    $zone = Yii::$app->formatter->timeZone;
    $see = function (?string $at, string $timezone) use ($zone): string {
        Yii::$app->formatter->timeZone = $timezone;
        try {
            return show('<sx-block type="contacts" view="yr"></sx-block>', Fixture::page($at === null ? [] : ['at' => strtotime($at)]));
        } finally {
            Yii::$app->formatter->timeZone = $zone;
        }
    };
    $year = (int) (new DateTime('now', new DateTimeZone($zone)))->format('Y'); // год сайта: в новогоднюю ночь у сервера ещё прежний
    same($year.'</i>'.($year + 1), substr($see(null, $zone), 3), 'сейчас, число');
    // Новый год у сайта наступает по его часам. Кеш общий: прежний кусок после полуночи не годится.
    same('<i>2026</i>2027', $see('2026-12-31 20:59:59 UTC', 'Europe/Moscow'));
    same('<i>2027</i>2028', $see('2026-12-31 21:00:00 UTC', 'Europe/Moscow'), 'полночь в Москве');
    same('<i>2026</i>2027', $see('2026-12-31 21:00:00 UTC', 'Europe/Berlin'), 'в Берлине ещё прежний');
    same('<i>2027</i>2028', $see('2026-12-31 21:00:00 UTC', 'Asia/Vladivostok'));
    // Во фрагменте — через параметр.
    fragment('copy', '© {{ y }}', ['y' => 'int']);
    view('yf', 'contacts', '{% render "copy", y: site.year %}');
    same('© 2027', show('<sx-block type="contacts" view="yf"></sx-block>', Fixture::page(['at' => strtotime('2027-05-01')])));
});
test('policy', function () use ($db) {
    $codes = fn (string $text, string $area = 'footer') => array_values(array_filter(array_map(fn ($issue) => $issue->code, Fixture::page()->areaAdvice($area, ['item' => $text])), fn ($code) => $code === 'area.policy'));
    view('m', 'menu', '<i>{{ item.name }}</i>');
    $none = ['<footer>{{ site.name }}</footer>', '<footer><a href="/about">О нас</a> Политика конфиденциальности</footer>', '<footer><a href="/politics-of-price-list"></a></footer>'];
    same(['area.policy'], $codes($none[0]));
    same(['area.policy'], $codes($none[1]), 'слова есть, а ссылки нет');
    same([], $codes($none[0], 'header'), 'шапке не нужна');
    foreach (['<a href="/~legal-privacy-policy">Документы</a>', '<a href="/cms/legal/personal-data">x</a>', '<a href="/docs/politika.pdf">PDF</a>', '<a href="/docs"><span>Политика</span> конфиденциальности</a>', '<a href="/o" title="Обработка персональных данных">§</a>',
        '<a href="/privacy">x</a>', '<a href="/%D0%BF%D0%BE%D0%BB%D0%B8%D1%82%D0%B8%D0%BA%D0%B0">x</a>', '{% if section.id %}<a href="/privacy">x</a>{% endif %}', '<a href="/doc">Как мы обрабатываем персональные&nbsp;данные</a>', '<a href="/pdn">x</a>'] as $link) {
        same([], $codes("<footer>$link</footer>"), $link);
    }
    fragment('link', '<a href="{{ u }}">{{ t }}</a>', ['u' => 'url', 't' => 'string']);
    fragment('docs', '<p><a href="/privacy">x</a></p>', []);
    same([], $codes('<footer>{% render "link", u: "/docs", t: "Политика" %}</footer>'), 'подпись передана во фрагмент');
    same([], $codes('<footer>{% render "docs" %}</footer>'), 'ссылка внутри фрагмента');
    same(['area.policy'], $codes('<footer>{% render "link", u: "/docs", t: "Оплата" %}</footer>'));
    // Своя страница среди разделов.
    $menu = '<footer><sx-block type="menu" view="m"></sx-block></footer>';
    same(['area.policy'], $codes($menu));
    $page = Fixture::tree(Fixture::$site, Fixture::$trees[Fixture::$site->id.'/uslugi'], 'dokumenty', 'Политика конфиденциальности');
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    same([], $codes($menu), 'есть в меню');
    same(['area.policy'], $codes('<footer><sx-block type="menu" root="blog" view="m"></sx-block></footer>'), 'есть, но не в этом меню');
    view('sec', 'section', '<a href="{{ item.url }}">{{ item.name }}</a>');
    same([], $codes('<footer><sx-block type="section" view="sec"></sx-block></footer>'));
    $db->createCommand()->update('{{%cms_tree}}', ['active' => 'N'], ['id' => $page->id])->execute();
    DataTags::invalidate([DataTags::tree((int) Fixture::$site->id)]);
    same(['area.policy'], $codes($menu), 'раздел выключен');
    $text = implode(' ', array_map(fn ($issue) => $issue->message, Fixture::page()->areaAdvice('footer', ['item' => $none[0]])));
    ok(str_contains($text, 'legal-privacy-policy') && str_contains($text, 'legal-personal-data'), $text);
});
