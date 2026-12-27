<?php
/**
 * Один запрос к сайту отдельным процессом PHP: php worker.php <сайт> show|save|transaction …
 * Кеш общий с другими процессами: папка в SX_CACHE.
 */
require __DIR__.'/boot.php';
use skeeks\cms\models\{CmsContentElement, CmsSite, CmsTree, CmsUser};
use skeeks\siteblocks\changes\{Access, ChangeSets};

[, $site, $action] = $argv;
Fixture::enter(CmsSite::findOne((int) $site));
$rename = function (string $id, string $name): void {
    $item = CmsContentElement::findOne((int) $id);
    $item->name = $name;
    Fixture::saved($item);
};
switch ($action) {
    case 'show':
        $page = Fixture::page();
        $html = strip_tags($page->prepare($argv[3]));
        echo json_encode([$html, $page->results()[0]->cached, $page->results()[0]->message], JSON_UNESCAPED_UNICODE);
        break;
    case 'save':
        $rename($argv[3], $argv[4]);
        break;
    case 'publish': // набор: номер, состояние, кто; старт — по файлу, чтобы два процесса начали вместе
    case 'revert':
        Yii::$app->user->setIdentity(CmsUser::findOne((int) $argv[5]));
        $sets = new ChangeSets(Yii::$app->get('siteBlocks'), (int) $site, Access::full(), 'гонка');
        while (!is_file($argv[6])) {
            usleep(500);
            clearstatcache();
        }
        try {
            $action === 'publish' ? $sets->publish((int) $argv[3], (int) $argv[4]) : $sets->revert((int) $argv[3]);
            echo 'ok';
        } catch (yii\base\UserException $error) {
            echo 'refused '.($error->reason ?? '').' '.$error->getMessage();
        }
        break;
    case 'draft': // черновик через API: код, прочитанная редакция, метка, кто, старт
        require __DIR__.'/key.php';
        Yii::$app->user->setIdentity(CmsUser::findOne((int) $argv[6]));
        call('cms_view_list');
        touch("$argv[7].ready.$argv[5]");
        while (!is_file($argv[7])) {
            usleep(200);
            clearstatcache();
        }
        try {
            echo 'ok '.call('cms_view_draft_save', ['code' => $argv[3], 'parts' => ['item' => "<b>{$argv[5]}</b>"]] + ($argv[4] ? ['version' => (int) $argv[4]] : ['source' => 'contacts']))['version'];
        } catch (Throwable $error) {
            echo 'refused '.($error->issueCode ?? $error->reason ?? get_class($error)).' '.$error->getMessage();
        }
        break;
    case 'texts': // обычные сохранения одного раздела подряд: номер, метка, сколько, кто
        Yii::$app->user->setIdentity(CmsUser::findOne((int) $argv[6]));
        while (!is_file($argv[7])) {
            usleep(500);
            clearstatcache();
        }
        for ($i = 0; $i < (int) $argv[5]; $i++) {
            $tree = CmsTree::findOne((int) $argv[3]);
            $tree->description_full = "{$argv[4]} $i";
            ok($tree->save(true, ['description_full']), 'сохранение');
        }
        echo 'ok';
        break;
    case 'tool': // инструмент API: имя, параметры, кто, старт
        require_once __DIR__.'/key.php';
        Yii::$app->user->setIdentity(CmsUser::findOne((int) $argv[5]));
        $arguments = json_decode($argv[4], true, 32, JSON_THROW_ON_ERROR);
        while (!is_file($argv[6])) {
            usleep(500);
            clearstatcache();
        }
        try {
            echo 'ok '.json_encode(call($argv[3], $arguments, scripter()), JSON_UNESCAPED_UNICODE);
        } catch (yii\base\UserException|skeeks\siteblocks\BlockError $error) {
            echo 'refused '.($error->reason ?? $error->issueCode ?? '').' '.$error->getMessage();
        }
        break;
    case 'nomcp': // без cms-mcp: ни один его класс не нужен ни показу, ни набору
        spl_autoload_register(function ($class) { str_starts_with($class, 'skeeks\\cms\\mcp\\') and exit("загружен $class"); }, true, true);
        $html = Fixture::page()->prepare($argv[3]);
        $sets = new ChangeSets(Yii::$app->get('siteBlocks'), (int) $site, Access::full());
        [$set] = $sets->create('без API');
        $sets->put((int) $set->id, 'cms_tree', (int) $argv[4], ['description_short' => 'без API'], null);
        $sets->publish((int) $set->id, 2);
        echo 'ok '.strip_tags($html);
        break;
    case 'deadlock': // держит раздел «Советы», потом хочет «Блог»; тяжёлая транзакция: жертвой база выберет не её
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        $db->createCommand('UPDATE {{%cms_content_element}} SET priority = priority + 1 WHERE cms_site_id = :s', [':s' => $site])->execute();
        $db->createCommand('UPDATE {{%cms_tree}} SET priority = priority + 1 WHERE id = :id', [':id' => $argv[4]])->execute();
        touch($argv[5].'.ready');
        while (!is_file($argv[5])) {
            usleep(500);
            clearstatcache();
        }
        usleep(150000);
        $db->createCommand('UPDATE {{%cms_tree}} SET priority = priority + 1 WHERE id = :id', [':id' => $argv[3]])->execute();
        $transaction->rollBack();
        echo 'ok';
        break;
    case 'output': // быстрый сайт без настройки scriptOutput
        define('QUICK_SITE', ['id' => 1]);
        echo get_class(Yii::$app->get('siteBlocks')->scriptOutput());
        break;
    case 'raw': // мимо моделей
        CmsContentElement::updateAll(['name' => $argv[4]], ['id' => (int) $argv[3]]);
        break;
    case 'transaction': // сохранил, но ещё не завершил: ждёт, пока другие посмотрят страницу
        $transaction = Yii::$app->db->beginTransaction();
        $rename($argv[3], $argv[4]);
        touch($argv[5].'.saved');
        for ($i = 0; $i < 400 && !is_file($argv[5].'.go'); $i++) {
            usleep(25000);
            clearstatcache();
        }
        $argv[6] === 'commit' ? $transaction->commit() : $transaction->rollBack();
        break;
}
