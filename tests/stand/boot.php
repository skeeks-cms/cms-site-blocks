<?php
/**
 * Приложение стенда для испытаний и свой сайт с данными. Кеш — в памяти процесса, база — одноразовая.
 * SX_SRC подменяет папку с кодом пакета: так проверяются намеренные поломки.
 */
define('ROOT_DIR', '/app/new');
$_SERVER = ['HTTP_HOST' => 'blocks.test', 'SERVER_NAME' => 'blocks.test', 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php',
    'SCRIPT_FILENAME' => ROOT_DIR.'/frontend/web/index.php', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140'] + $_SERVER;
require ROOT_DIR.'/vendor/skeeks/cms/bootstrap.php';
if ($src = getenv('SX_SRC')) { // последним и в начало очереди: Composer и Yii ставят себя первыми
    spl_autoload_register(function ($class) use ($src) {
        $file = '';
        foreach (['skeeks\\siteblocks\\' => $src, 'skeeks\\cms\\mcp\\' => dirname($src).'/mcp', 'skeeks\\cms\\search\\' => dirname($src).'/search', 'skeeks\\modules\\cms\\form2\\' => dirname($src).'/form2', 'skeeks\\cms\\shop\\' => dirname($src).'/shop', 'skeeks\\cms\\themes\\unifyshop\\' => dirname($src).'/theme-unify-shop', 'skeeks\\cms\\' => dirname($src).'/cms'] as $prefix => $dir) {
            $file = $file === '' && str_starts_with($class, $prefix) ? $dir.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php' : $file;
        }
        $file && is_file($file) and require $file;
    }, true, true);
}

$config = new Yiisoft\Config\Config(new Yiisoft\Config\ConfigPaths(ROOT_DIR, 'config'), null, [Yiisoft\Config\Modifier\RecursiveMerge::groups('web', 'web-dev', 'params', 'params-web-dev')], 'params-web-dev');
$data = $config->get($config->has('web-dev') ? 'web-dev' : 'web');
$data['bootstrap'] = array_filter($data['bootstrap'] ?? [], fn ($item) => $item !== 'debug');
unset($data['modules']['debug']);
$data['runtimePath'] = sys_get_temp_dir().'/sxblk-'.getmypid();
@mkdir($data['runtimePath']);
// Общее хранилище — только испытанию с несколькими процессами: остальным мешали бы соседи.
$data['components']['cache'] = getenv('SX_CACHE') ? ['class' => yii\caching\FileCache::class, 'cachePath' => getenv('SX_CACHE')] : ['class' => yii\caching\ArrayCache::class];
$data['components']['user']['enableSession'] = false;
$data['components']['log'] = ['class' => yii\log\Dispatcher::class, 'targets' => []];
new yii\web\Application($data);
Yii::$app->errorHandler->unregister();
// Виды темы ищут по псевдониму, а не загрузчиком.
$src && is_dir(dirname($src).'/theme-unify-shop') && Yii::setAlias('@skeeks/cms/themes/unifyshop', dirname($src).'/theme-unify-shop');
set_exception_handler(function (Throwable $e) { // без страницы ошибки сайта
    echo 'FAIL '.get_class($e).': '.$e->getMessage().' '.$e->getFile().':'.$e->getLine()."\n".substr($e->getTraceAsString(), 0, 1200)."\n";
    exit(1);
});
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
require_once __DIR__.'/../engine/check.php';

use skeeks\cms\models\{CmsContent, CmsContentElement, CmsContentProperty, CmsContentPropertyEnum, CmsSite, CmsTree};
use skeeks\siteblocks\SiteBlocks;

/** Сайт, созданный для этого процесса: одновременно идущие испытания друг друга не видят. */
final class Fixture
{
    public static CmsSite $site;
    public static CmsSite $other;
    public static string $key;
    public static CmsContent $news;
    /** @var array<string, CmsTree> */
    public static array $trees = [];
    /** @var array<string, int> */
    public static array $ids = [];
    public static int $image;

    /** Каждый набор начинает со своего сайта: порядок наборов на них не влияет. */
    public static function make(): void
    {
        self::$trees = self::$ids = [];
        Yii::$app->cache->flush();
        (function () { $this->_tree = null; })->call(Yii::$app->cms);
        Yii::$app->controller = null;
        self::$key = 'b'.getmypid().dechex(random_int(4096, 65535));
        $db = Yii::$app->db;
        // Замок шаблонов сайта, у которого их ещё нет, база ставит на весь пустой промежуток до соседнего сайта: у процессов, создавших сайты подряд, он был бы
        // общим, и первые же шаблоны встретились бы во взаимной блокировке. Границы с шаблоном по краям оставляют каждому процессу свой промежуток.
        $guard = function () use ($db): void {
            $db->createCommand()->insert('{{%cms_site}}', ['name' => 'Граница', 'is_active' => 0, 'code' => null])->execute();
            $db->createCommand()->insert('{{%cms_site_view}}', ['cms_site_id' => (int) $db->lastInsertID, 'code' => 'guard', 'name' => 'guard', 'source' => 'content', 'purpose' => 'card', 'is_active' => 0])->execute();
        };
        $db->createCommand("SELECT GET_LOCK('sx-fixture', 30)")->queryScalar();
        $guard();
        foreach (['site', 'other'] as $name) {
            $db->createCommand()->insert('{{%cms_site}}', ['name' => "Сайт $name", 'is_active' => 1, 'code' => null, 'work_time' => '[{"day":["1","2","3","4","5"],"startHour":"09","startMinutes":"00","endHour":"18","endMinutes":"30"},{"day":["7"],"startHour":"10","startMinutes":"0","endHour":"15","endMinutes":"0"}]'])->execute();
            self::${$name} = CmsSite::findOne((int) $db->lastInsertID);
        }
        $guard();
        $db->createCommand("SELECT RELEASE_LOCK('sx-fixture')")->queryScalar();
        self::enter(self::$site);
        self::$image = (int) $db->createCommand("SELECT id FROM {{%cms_storage_file}} WHERE cluster_id='local' AND image_width > 700 AND extension IN ('jpg','png','webp') ORDER BY id LIMIT 1")->queryScalar();

        // Разделы: blog (blog/tips, blog/hidden — выключен), uslugi (seo — ссылка на blog/tips)
        foreach (['site' => self::$site, 'other' => self::$other] as $prefix => $site) {
            $root = self::tree($site, null, '', 'Главная');
            $blog = self::tree($site, $root, 'blog', 'Блог', ['priority' => 20, 'image_id' => self::$image]);
            self::tree($site, $blog, 'tips', 'Советы', ['priority' => 1]);
            $hidden = self::tree($site, $blog, 'hidden', 'Скрытый', ['active' => 'N']);
            self::tree($site, $hidden, 'deep', 'Под скрытым');
            $services = self::tree($site, $root, 'uslugi', 'Услуги', ['priority' => 10]);
            self::tree($site, $services, 'seo', 'Ссылка', ['redirect_tree_id' => self::$trees["$site->id/blog/tips"]->id]);
            self::tree($site, $services, 'design', 'Дизайн');
        }

        self::$news = new CmsContent(['name' => 'Новости испытаний', 'code' => self::$key.'-news']);
        self::saved(self::$news);
        foreach ([['city', 'S', 'propertyTypes\PropertyTypeText', 0], ['rate', 'N', 'propertyTypes\PropertyTypeNumber', 0], ['kind', 'L', 'propertyTypes\PropertyTypeList', 1], ['isTop', 'B', 'propertyTypes\PropertyTypeBool', 0],
            ['photo', 'A', 'propertyTypes\PropertyTypeStorageFile', 0], ['body', 'S', 'userPropertyTypes\UserPropertyTypeComboText', 0], ['client', 'E', 'propertyTypes\PropertyTypeElement', 0]] as [$code, $type, $class, $multiple]) {
            $db->createCommand()->insert('{{%cms_content_property}}', ['name' => "Поле $code", 'code' => $code, 'property_type' => $type, 'component' => 'skeeks\cms\relatedProperties\\'.$class, 'is_multiple' => $multiple, 'cms_site_id' => self::$site->id])->execute();
            self::$ids["prop.$code"] = (int) $db->lastInsertID;
            $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => self::$ids["prop.$code"], 'cms_content_id' => self::$news->id])->execute();
        }
        foreach (['new' => 'Новинка', 'hit' => 'Хит'] as $code => $value) {
            $db->createCommand()->insert('{{%cms_content_property_enum}}', ['property_id' => self::$ids['prop.kind'], 'code' => $code, 'value' => $value])->execute();
            self::$ids["enum.$code"] = (int) $db->lastInsertID;
        }
        $blog = self::$trees[self::$site->id.'/blog']->id;
        $tips = self::$trees[self::$site->id.'/blog/tips']->id;
        self::element('first', ['name' => 'Первая', 'published_at' => time() - 3000, 'priority' => 30, 'show_counter' => 5, 'tree_id' => $blog, 'image_id' => self::$image, 'description_short' => '<p>Кратко <b>о первой</p>', 'description_full' => '<p>Полный текст'],
            ['city' => 'Химки', 'rate' => 4.5, 'kind' => ['new', 'hit'], 'isTop' => 1, 'photo' => self::$image, 'body' => '<i>тело', 'client' => 1]);
        self::element('second', ['name' => 'Вторая', 'published_at' => time() - 2000, 'priority' => 20, 'show_counter' => 50, 'tree_id' => $tips], ['city' => 'Тверь', 'kind' => ['hit']]);
        self::element('third', ['name' => 'Третья', 'published_at' => time() - 1000, 'priority' => 10, 'show_counter' => 5, 'tree_id' => self::$trees[self::$site->id.'/uslugi']->id], ['city' => 'Химки']);
        self::element('off', ['name' => 'НЕЛЬЗЯ выключена', 'active' => 'N', 'tree_id' => $blog]);
        self::element('future', ['name' => 'НЕЛЬЗЯ будущая', 'published_at' => time() + 5000, 'tree_id' => $blog]);
        self::element('past', ['name' => 'НЕЛЬЗЯ снятая', 'published_at' => time() - 5000, 'published_to' => time() - 10, 'tree_id' => $blog]);
        self::element('foreign', ['name' => 'НЕЛЬЗЯ чужая', 'cms_site_id' => self::$other->id, 'tree_id' => self::$trees[self::$other->id.'/blog']->id]);
        foreach ([[self::$site, '+7 (495) 111-22-33', 'mail@blocks.test'], [self::$other, '+7 999 НЕЛЬЗЯ', 'foreign@blocks.test']] as [$site, $phone, $mail]) {
            $db->createCommand()->insert('{{%cms_site_phone}}', ['cms_site_id' => $site->id, 'value' => $phone, 'name' => 'Отдел продаж'])->execute();
            $db->createCommand()->insert('{{%cms_site_email}}', ['cms_site_id' => $site->id, 'value' => $mail])->execute();
            $db->createCommand()->insert('{{%cms_site_social}}', ['cms_site_id' => $site->id, 'social_type' => 'telegram', 'url' => 'https://t.me/x'.$site->id])->execute();
            $db->createCommand()->insert('{{%cms_site_address}}', ['cms_site_id' => $site->id, 'value' => 'Москва, д. '.$site->id, 'latitude' => 55.7, 'longitude' => 37.6])->execute();
        }
    }

    public static function enter(CmsSite $site): void
    {
        Yii::$app->skeeks->site = $site;
    }

    public static function tree(CmsSite $site, ?CmsTree $parent, string $code, string $name, array $more = []): CmsTree
    {
        $row = $more + ['cms_site_id' => $site->id, 'name' => $name, 'code' => $code ?: null, 'pid' => $parent?->id, 'level' => $parent ? $parent->level + 1 : 0, 'active' => 'Y', 'seo_h1' => '',
            'dir' => $parent ? ltrim($parent->dir."/$code", '/') : null, 'priority' => 100];
        Yii::$app->db->createCommand()->insert('{{%cms_tree}}', $row)->execute();
        $id = (int) Yii::$app->db->lastInsertID;
        Yii::$app->db->createCommand()->update('{{%cms_tree}}', ['pids' => ltrim(($parent->pids ?? '')."/$id", '/')], ['id' => $id])->execute();

        return self::$trees[$site->id.'/'.($row['dir'] ?? '')] = CmsTree::findOne($id);
    }

    public static function element(string $key, array $row, array $props = []): int
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('{{%cms_content_element}}', $row + ['content_id' => self::$news->id, 'cms_site_id' => self::$site->id, 'code' => 'e-'.$key, 'active' => 'Y', 'priority' => 500, 'published_at' => time() - 100, 'meta_title' => '', 'seo_h1' => ''])->execute();
        $id = self::$ids[$key] = (int) $db->lastInsertID;
        foreach ($props as $code => $values) {
            foreach ((array) $values as $value) {
                $value = $code === 'kind' ? self::$ids["enum.$value"] : $value;
                $db->createCommand()->insert('{{%cms_content_element_property}}', ['element_id' => $id, 'property_id' => self::$ids["prop.$code"], 'value' => (string) $value, 'value_string' => (string) $value,
                    'value_enum' => (int) $value, 'value_num' => (float) $value, 'value_bool' => (int) (bool) $value])->execute();
            }
        }

        return $id;
    }

    /** Поле-ссылка: на записи вида $target или на раздел. */
    public static function linkField(CmsContent $content, string $code, ?CmsContent $target, bool $multiple = false): void
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('{{%cms_content_property}}', ['name' => "Связь $code", 'code' => $code, 'property_type' => $target ? 'E' : 'T', 'is_multiple' => (int) $multiple, 'cms_site_id' => self::$site->id,
            'component' => 'skeeks\\cms\\relatedProperties\\propertyTypes\\PropertyType'.($target ? 'Element' : 'Tree'), 'component_settings' => serialize(['content_id' => (string) $target?->id])])->execute();
        self::$ids["prop.$code"] = (int) $db->lastInsertID;
        $db->createCommand()->insert('{{%cms_content_property2content}}', ['cms_content_property_id' => self::$ids["prop.$code"], 'cms_content_id' => $content->id])->execute();
    }

    public static function saved(yii\db\ActiveRecord $record): void
    {
        ok($record->save(), get_class($record).': '.implode(' ', $record->getFirstErrors()));
    }

    /** Новый запрос к сайту: память процесса о прежнем сброшена, кеш остаётся. */
    public static function page(array $config = []): SiteBlocks
    {
        Yii::$app->set('siteBlocks', $config + ['class' => SiteBlocks::class]);

        return Yii::$app->get('siteBlocks');
    }
}

function view(string $code, string $source, string|array $parts, bool $publish = true): skeeks\siteblocks\models\CmsSiteView
{
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, $code, $source);
    $version = $store->addVersion($view, is_array($parts) ? $parts + ['wrapper' => '', 'empty' => ''] : ['item' => $parts, 'wrapper' => '', 'empty' => '']);
    $publish and $store->publish($view, $version);

    return $view;
}
function fragment(string $code, string $text, array $params = [], string $css = ''): skeeks\siteblocks\models\CmsSiteView
{
    $store = Fixture::page()->views();
    $view = $store->find($code) ?? $store->create($code, $code, '', 'fragment');
    $store->publish($view, $store->addVersion($view, ['item' => $text, 'css' => $css], '', $params));

    return $view;
}
/**
 * Виды содержимого общие на всю базу, и соседний процесс как раз проверяет доступ к своим. Связь без указанного вида из-за них
 * честно не кешируется, поэтому такому испытанию чужие закрытые виды не показываются.
 */
function withoutForeignAccess(): void
{
    $cache = new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 600);
    $context = new skeeks\siteblocks\source\SourceContext(Fixture::$site, $cache);
    $types = array_map(fn ($type) => ['restricted' => false] + $type, skeeks\siteblocks\source\ContentTypes::all($context));
    $cache->set(['content-types'], $types, $cache->depend([skeeks\siteblocks\cache\DataTags::schema()]));
}
/** Код отказа службы. */
function refusal(callable $call): string
{
    try {
        $call();
    } catch (skeeks\siteblocks\BlockError $error) {
        return $error->issueCode.' '.$error->getMessage();
    }

    return 'не отказано';
}
/** Открывает страницу раздела или записи так, как это делает контроллер сайта; null — посторонняя страница. */
function visit(?string $dir = null, ?int $element = null): void
{
    (function ($tree) { $this->_tree = $tree; })->call(Yii::$app->cms, $dir === null ? null : skeeks\cms\models\CmsTree::findOne(Fixture::$trees[Fixture::$site->id.'/'.$dir]->id));
    if ($dir === null && !$element) {
        Yii::$app->controller = null;

        return;
    }
    $class = $element ? skeeks\cms\controllers\ContentElementController::class : skeeks\cms\controllers\TreeController::class;
    $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $controller->id = $element ? 'content-element' : 'tree';
    $controller->_model = $element ? CmsContentElement::findOne($element) : Yii::$app->cms->currentTree;
    $controller->action = new yii\base\InlineAction('view', $controller, 'actionView');
    Yii::$app->controller = $controller;
}

/** Текст страницы с блоком: без служебной разметки, чтобы сравнивать содержание. */
function show(string $html, ?SiteBlocks $page = null): string
{
    $page ??= Fixture::page();

    return trim(preg_replace(['~ data-sx-(block|list|item)(="[^"]*")?~', '~</?span[^>]*>~', '~\s+~'], ['', '', ' '], $page->prepare($html)));
}
function block(string $attributes, string $fallback = 'ЗАПАСНОЙ'): string
{
    return "<sx-block $attributes>$fallback</sx-block>";
}
/** Код причины последнего блока. */
function reason(string $html, array $config = []): string
{
    $page = Fixture::page($config);
    $page->prepare($html);
    $results = $page->results();

    return $results ? end($results)->status.':'.end($results)->code : 'нет блока';
}
function news(string $more = ''): string
{
    return 'type="content" content="'.Fixture::$news->code.'" '.$more;
}
/** Запросы к базе за вызов, по журналу Yii: без схемы таблиц — её Yii держит в своём кеше. */
function queries(callable $call): array
{
    $logger = Yii::getLogger();
    $from = count($logger->messages);
    $logger->flushInterval = PHP_INT_MAX;
    $call();
    $list = [];
    foreach (array_slice($logger->messages, $from) as $message) {
        if ($message[1] === yii\log\Logger::LEVEL_INFO && str_starts_with($message[2], 'yii\db\Command::') && !preg_match('~^\s*(SHOW|.*information_schema)~is', $message[0])) {
            $list[] = $message[0];
        }
    }

    return $list;
}
