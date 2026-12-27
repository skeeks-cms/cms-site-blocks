<?php
/**
 * Один запрос к сайту отдельным процессом PHP: php worker.php <сайт> show|save|transaction …
 * Кеш общий с другими процессами: папка в SX_CACHE.
 */
require __DIR__.'/boot.php';
use skeeks\cms\models\{CmsContentElement, CmsSite};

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
