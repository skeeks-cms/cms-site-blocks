<?php
// Миграция на отдельной базе: обрыв на любом запросе, повтор, откат с данными и без них.
$root = '/app/new';
require $root.'/vendor/autoload.php';
require $root.'/vendor/yiisoft/yii2/Yii.php';
spl_autoload_register(function ($class) use ($root) {
    str_starts_with($class, 'skeeks\\cms\\db\\') and require $root.'/vendor/skeeks/cms/src/db/'.substr($class, 14).'.php';
}, true, true);
$harness = require '/wt/cms/tests/support/migration-interrupt.php';
$name = 'sxblk_migration';
$class = 'm261226_200000__create_tables__cms_site_view';
$tables = ['cms_site_view', 'cms_site_view_version', 'cms_site_view_place'];
$server = new PDO('mysql:host=db', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$name`; CREATE DATABASE `$name` CHARACTER SET utf8");
$fail = 0;
$expect = static function (bool $ok, string $what) use (&$fail) { $fail += $ok ? 0 : 1; echo ($ok ? 'ok    ' : 'FAIL  ').$what."\n"; };
try {
    foreach (['cms_site', 'cms_user'] as $table) {
        $server->exec("CREATE TABLE `$name`.`$table` LIKE `skeeks_local`.`$table`");
    }
    new yii\console\Application(['id' => 'm', 'basePath' => $root, 'components' => ['db' => ['class' => yii\db\Connection::class, 'dsn' => "mysql:host=db;dbname=$name", 'username' => 'root', 'password' => 'root', 'charset' => 'utf8mb4']]]);
    $db = Yii::$app->db;
    require_once dirname(__DIR__, 2).'/src/migrations/'.$class.'.php';
    $harness->check($db, $class, [...$tables, 'cms_site', 'cms_user'], $expect);
    $expect((int) $db->createCommand("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'cms_site_view%' AND TABLE_COLLATION = 'utf8mb4_unicode_ci'")->queryScalar() === 3, 'utf8mb4 при любой кодировке базы');
    $server->exec("INSERT INTO `$name`.cms_site (id, name) VALUES (1, 'x')");
    $db->createCommand()->insert('cms_site_view', ['cms_site_id' => 1, 'code' => 'a', 'name' => 'x', 'source' => 'content'])->execute();
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && str_contains($error, 'шаблоны вида сайта: 1') && $db->getTableSchema('cms_site_view', true) !== null, 'откат с шаблонами запрещён');
    $db->createCommand()->delete('cms_site_view')->execute();
    $expect($harness->run($db, $class, 'safeDown') === null && $db->getTableSchema('cms_site_view', true) === null, 'без них проходит');

    // наборы изменений
    $class = 'm261227_100000__create_tables__cms_site_change_set';
    require_once dirname(__DIR__, 2).'/src/migrations/'.$class.'.php';
    $harness->check($db, $class, ['cms_site_change_set', 'cms_site_change_set_item', 'cms_site', 'cms_user'], $expect);
    $db->createCommand()->insert('cms_site_change_set', ['cms_site_id' => 1, 'name' => 'x', 'preview_key' => str_repeat('a', 64)])->execute();
    $set = (int) $db->lastInsertID;
    $db->createCommand()->insert('cms_site_change_set_item', ['cms_site_change_set_id' => $set, 'kind' => 'text', 'object_type' => 'cms_tree', 'object_id' => 1, 'field' => 'a', 'base_state' => '0-x', 'content' => 'Привет 😀'])->execute();
    $expect($db->createCommand('SELECT content FROM cms_site_change_set_item')->queryScalar() === 'Привет 😀', 'черновик хранит и эмодзи');
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && str_contains($error, 'наборы изменений сайта: 1') && $db->getTableSchema('cms_site_change_set_item', true) !== null, 'откат с наборами запрещён');
    $db->createCommand()->delete('cms_site_change_set')->execute();
    $expect((int) $db->createCommand('SELECT COUNT(*) FROM cms_site_change_set_item')->queryScalar() === 0, 'состав уходит с набором');
    $expect($harness->run($db, $class, 'safeDown') === null && $db->getTableSchema('cms_site_change_set', true) === null, 'без них проходит');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo $fail ? "не прошло $fail\n" : "пройдено всё\n";
exit($fail ? 1 : 0);
