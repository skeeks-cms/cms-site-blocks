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
