<?php
// Точки ядра, на которых стоит набор (Revisions::together, set), и показ черновика без следов.
require_once __DIR__.'/key.php';
use skeeks\cms\models\CmsTree;
use skeeks\cms\revision\RevisionException;

person();
$theme = theme();
$blog = Fixture::$trees[Fixture::$site->id.'/blog']->id;
$revisions = Yii::$app->siteRevisions;
/** Старая база: второй GET_LOCK отпускает первый. */
final class OneLockCommand extends yii\db\Command
{
    public function queryScalar() { return str_contains((string) $this->getSql(), 'IS_USED_LOCK') ? 0 : parent::queryScalar(); }
}
$stop = function (string $reason, callable $do) {
    try {
        $do();
    } catch (RevisionException $error) {
        same($reason, $error->reason, $error->getMessage());

        return;
    }
    throw new Exception("не отказано: $reason");
};
test('core.set', function () use ($revisions, $blog, $theme, $stop) {
    $tree = CmsTree::findOne($blog);
    $state = $revisions->state($tree)['description_full']['revision'];
    $done = $revisions->set($tree, 'description_full', 'Один', $state);
    same([true, 'Один', '', 'change', 'initial'], [$done['changed'], stored('cms_tree', $blog, 'description_full'), $done['before']->getText(), $done['after']->kind, $done['before']->kind]);
    same(false, $revisions->set($tree, 'description_full', 'Один', $state)['changed'], 'то же самое');
    $stop('stale', fn () => $revisions->set($tree, 'description_full', 'Два', $state));
    $stop('no_field', fn () => $revisions->set($tree, 'name', 'Два', $state));
    // у темы значение можно убрать, и это тоже возвращается
    $was = $revisions->state($theme)['css_code']['revision'];
    $done = $revisions->set($theme, 'css_code', null, $was);
    same([null, '.a{color:red}'], [stored('cms_theme', $theme->id, 'css_code'), $done['before']->getText()]);
    $revisions->restore($done['before']);
    same('.a{color:red}', stored('cms_theme', $theme->id, 'css_code'));
});
test('core.together', function () use ($revisions, $blog, $theme, $stop) {
    $tree = CmsTree::findOne($blog);
    $seen = $revisions->together([$tree, $theme, $tree], fn (array $models) => array_keys($models));
    same(["cms_theme:{$theme->id}", "cms_tree:$blog"], $seen, 'один порядок, без повторов');
    // страница, показанная между записью и завершением, положила прежнее в кеш: после завершения его там нет
    $cached = fn () => array_map(fn ($record) => Yii::$app->cache->get('page:'.$record::tableName()), [$tree, $theme]);
    Yii::$app->db->on(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $page = function () use ($tree, $theme) {
        foreach ([$tree, $theme] as $record) {
            Yii::$app->cache->set('page:'.$record::tableName(), 'прежнее', 600, new yii\caching\TagDependency(['tags' => [$record->getTableCacheTag()]]));
        }
    });
    $during = null;
    Yii::$app->db->on(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $look = function () use (&$during, $cached) { $during = $cached(); });
    $revisions->together([$tree, $theme], fn () => 1);
    Yii::$app->db->off(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $page);
    Yii::$app->db->off(yii\db\Connection::EVENT_COMMIT_TRANSACTION, $look);
    same([['прежнее', 'прежнее'], [false, false]], [$during, $cached()], 'кеш записей сброшен после завершения');

    $transaction = Yii::$app->db->beginTransaction();
    try {
        $revisions->together([$tree], fn () => 1);
        throw new Exception('внутри чужой транзакции не отказано');
    } catch (yii\base\InvalidCallException) {
    } finally {
        $transaction->rollBack();
    }
    // занято другим соединением — отказ, а не публикация без замка
    $other = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
    $other->createCommand('SELECT GET_LOCK(:n, 1)', [':n' => 'sx-rev-'.md5(Yii::$app->db->dsn.'|'.Yii::$app->db->tablePrefix.'|cms_tree|'.$blog)])->queryScalar();
    $called = false;
    $stop('busy', function () use ($revisions, $theme, $tree, &$called) { $revisions->together([$theme, $tree], function () use (&$called) { $called = true; }); });
    same([false, null], [$called, Yii::$app->db->getTransaction()]);
    same(1, (int) $other->createCommand('SELECT IS_FREE_LOCK(:n)', [':n' => 'sx-rev-'.md5(Yii::$app->db->dsn.'|'.Yii::$app->db->tablePrefix.'|cms_theme|'.$theme->id)])->queryScalar(), 'взятое до отказа отпущено');
    $other->close();
    // обычное сохранение без замка идёт дальше, набор — отказывает; сбой внутри возвращает все взятые замки
    $names = array_map(fn ($key) => 'sx-rev-'.md5(Yii::$app->db->dsn.'|'.Yii::$app->db->tablePrefix.'|'.$key), ["cms_tree|$blog", "cms_theme|{$theme->id}"]);
    $free = function () use ($names) {
        $look = new yii\db\Connection(['dsn' => Yii::$app->db->dsn, 'username' => Yii::$app->db->username, 'password' => Yii::$app->db->password]);
        $result = array_map(fn ($name) => (int) $look->createCommand('SELECT IS_FREE_LOCK(:n)', [':n' => $name])->queryScalar(), $names);
        $look->close();

        return $result;
    };
    try {
        $revisions->together([$theme, $tree], function () use ($revisions, $tree, $blog, $free) {
            $revisions->set($tree, 'description_full', 'Внутри', $revisions->state(CmsTree::findOne($blog))['description_full']['revision']);
            same([0, 0], $free(), 'после вложенной правки замки ещё наши');
            $broken = CmsTree::findOne($blog);
            $broken->on(CmsTree::EVENT_AFTER_UPDATE, function () { throw new LogicException('обработчик'); });
            $broken->description_full = 'Сбой';
            $broken->save();
        });
        throw new Exception('сбой не дошёл');
    } catch (LogicException) {
    }
    same([[1, 1], 0, 'Один'], [$free(), count((fn () => $this->_held)->call($revisions)), stored('cms_tree', $blog, 'description_full')], 'отпущено столько же, сколько взято, сайт прежний');
    // база, которая держит один именованный замок
    Yii::$app->db->commandClass = OneLockCommand::class;
    try {
        $stop('not_supported', fn () => $revisions->together([$theme, $tree], fn () => 1));
    } finally {
        Yii::$app->db->commandClass = yii\db\Command::class;
    }
    same([1, 1], $free());
});
test('core.fields', function () use ($revisions, $blog, $stop) {
    // поле истории, которое добавил пакет: целиком, не кусками; «не задано» остаётся NULL; проверка пакета — под замком и до записи
    $tree = fn () => CmsTree::findOne($blog);
    $guards = $revisions->guards;
    $asked = [];
    $revisions->guards = ['x' => function ($model, $field, $value) use (&$asked) {
        $asked[] = [$field, $value, Yii::$app->db->getTransaction() !== null];
        if ($value === 'home') {
            throw new skeeks\cms\revision\RevisionException('no', 'нельзя');
        }
    }, 'off' => null];
    try {
        $state = fn () => $revisions->state($tree())['view_file']['revision'];
        $was = $tree()->view_file;
        $set = $revisions->set($tree(), 'view_file', 'text', $state());
        same([true, 'text', [['view_file', 'text', true]]], [$set['changed'], $tree()->view_file, $asked]);
        $stop('no', fn () => $revisions->set($tree(), 'view_file', 'home', $state()));
        same('text', $tree()->view_file);
        $revisions->restore($set['before'], $state(), true);
        same([$was, null], [$tree()->view_file, stored('cms_tree', $blog, 'view_file')], 'снова NULL, а не пустая строка');
        $stop('no_field', fn () => $revisions->replace($tree(), 'view_file', [['old' => 'a', 'new' => 'b']]));
    } finally {
        $revisions->guards = $guards;
    }
    // без пакета у раздела — только тексты
    same(['description_short', 'description_full'], (new skeeks\cms\revision\Revisions)->fields('cms_tree'));
    same(['description_short', 'description_full', 'meta_title', 'meta_description'], $revisions->fields('cms_content_element'), 'с пакетом — ещё заголовок и описание');
    same(['description_short', 'description_full'], (new skeeks\cms\revision\Revisions)->fields('cms_content_element'));
});
test('core.views', function () {
    // виды пакетов: предлагаются любой теме, свои у темы — важнее
    $skeeks = Yii::$app->skeeks;
    $was = $skeeks->treeViews;
    $skeeks->treeViews = ['one' => ['name' => 'Один', 'viewFile' => '@vendor/x/views/one'], 'two' => ['name' => 'Два', 'viewFile' => '@vendor/x/views/two', 'isOffered' => fn () => false], 'home' => ['name' => 'Чужая главная', 'viewFile' => '@vendor/x/views/home'], 'off' => null];
    try {
        same(['one' => ['name' => 'Один', 'description' => ''], 'home' => ['name' => 'Чужая главная', 'description' => '']], $skeeks->offeredTreeViews());
        $views = (new class extends skeeks\cms\base\Theme {})->getTreeViews();
        same(['Один', 'Главная страница', false], [$views['one']['name'], $views['home']['name'], isset($views['two'])]);
        same(['@vendor/x/views/one.php', null, null, null], [$skeeks->treeViewFile('one'), $skeeks->treeViewFile('off'), $skeeks->treeViewFile('нет'), $skeeks->treeViewFile(null)]);
        $skeeks->treeViews = ['bad' => ['viewFile' => '@app/../../etc/passwd']];
        $refused = false;
        try {
            $skeeks->treeViewFile('bad');
        } catch (yii\base\InvalidConfigException) {
            $refused = true;
        }
        ok($refused, 'путь наружу');
    } finally {
        $skeeks->treeViews = $was;
    }
});
test('core.themes', function () {
    // «есть ли вид» отвечает то же, что показ страницы, в каждой теме стенда: и в той, что наследует другую и добавляет свои пути
    $module = Yii::$app->getModule('cms');
    $was = Yii::$app->view;
    $checked = [];
    foreach ($was->themes as $code => $config) {
        try {
            $theme = Yii::createObject($config);
        } catch (Throwable) {
            continue;
        }
        $names = ['net-takogo', 'folder/net', '@app/views/net', '@app/views/modules/cms/tree/net', 'default', 'text', 'site-sections'];
        $folders = [...array_map(fn ($folder) => "$folder/modules/cms/tree", (array) ($theme->pathMap['@app/views'] ?? [])), '@skeeks/cms/views/tree'];
        foreach ($folders as $folder) {
            foreach (glob(Yii::getAlias($folder, false).'/*.php') ?: [] as $file) {
                array_push($names, basename($file, '.php'), '@app/views/modules/cms/tree/'.basename($file, '.php'));
            }
        }
        $found = 0;
        foreach (array_unique($names) as $name) {
            $view = new class extends yii\web\View {
                public ?string $file = null;
                public function renderPhpFile($_file_, $_params_ = []) { $this->file = $_file_; return ''; }
            };
            $view->theme = clone $theme;
            Yii::$app->set('view', $view);
            $controller = $module->createControllerByID('tree');
            $controller->setView($view);
            $controller->layout = false;
            $file = skeeks\cms\validators\ViewNameValidator::forRender($name);
            $says = (fn () => $this->hasView($file))->call($controller);
            $view->theme = clone $theme; // показ начинает с нетронутой темы, как на странице без этой проверки
            try {
                $controller->render($file);
                $shows = $view->file;
            } catch (yii\base\ViewNotFoundException) {
                $shows = null;
            }
            same($shows !== null, $says, "$code: $name");
            // и проверка не меняет того, что показ потом возьмёт
            (fn () => $this->hasView($file))->call($controller);
            if ($shows !== null) {
                $view->file = null;
                $controller->render($file);
                same($shows, $view->file, "$code: $name после проверки");
                $found++;
            }
        }
        $checked[$code] = $found;
    }
    Yii::$app->set('view', $was);
    echo '  | видов найдено по темам: '.json_encode($checked)."\n";
    ok(count($checked) >= 2 && isset($checked['unify_shop']) && min($checked) >= 5, json_encode($checked));
});
test('core.isolated', function () {
    // показ черновика ничего не оставляет ни в общем кеше, ни в файлах
    $view = view('iso', 'content', ['item' => 'x{{ item.name }}', 'css' => '.iso{color:red}'], false);
    $keys = fn () => array_keys((fn () => $this->_cache)->call(Yii::$app->cache));
    $page = Fixture::page()->withDrafts([(int) $view->id => (int) $view->getVersions()->one()->id]);
    $before = $keys();
    $folder = Yii::getAlias($page->cssPath);
    $html = $page->prepare(block(news('view="iso" ids="'.Fixture::$ids['third'].'"')));
    ok(str_contains($html, 'xТретья'), $html);
    same('.iso{color:red}', $page->takeCss());
    same([], array_values(array_filter(array_diff($keys(), $before), fn ($key) => str_contains(serialize(Yii::$app->cache->get($key)), 'xТретья'))));
    same([], glob("$folder/iso-*") ?: [], 'файла стилей нет');
    same([], array_diff($keys(), $before), 'в общем кеше ничего нового');
    same('ЗАПАСНОЙ', show(block(news('view="iso"'))), 'посетителю шаблон не виден');
});
test('core.nomcp', function () use ($blog) {
    view('line', 'content', '{{ item.name }}');
    $out = shell_exec(PHP_BINARY.' '.escapeshellarg(__DIR__.'/worker.php').' '.Fixture::$site->id.' nomcp '.escapeshellarg(block(news('view="line" ids="'.Fixture::$ids['third'].'"')))." $blog 2>&1");
    same(['ok Третья', 'без API'], [trim((string) $out), stored('cms_tree', $blog, 'description_short')]);
});
