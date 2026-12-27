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

    // история мест: прежние места не меняются, у каждого появляется первая запись
    $class = 'm261226_200000__create_tables__cms_site_view';
    $expect($harness->run($db, $class, 'safeUp') === null, 'шаблоны снова');
    $class = 'm261228_100000__create_table__cms_site_view_place_version';
    require_once dirname(__DIR__, 2).'/src/migrations/'.$class.'.php';
    $harness->check($db, $class, ['cms_site_view_place_version', 'cms_site_view_place', 'cms_site_view', 'cms_site', 'cms_user'], $expect);
    $harness->run($db, $class, 'safeDown');
    $db->createCommand()->insert('cms_site_view', ['id' => 1, 'cms_site_id' => 1, 'code' => 'a', 'name' => 'x', 'source' => 'content'])->execute();
    foreach ([[1, 'block.content', '', 0, 1, 100, 200], [2, 'block.content', 'tree', 5, 0, 100, null], [3, 'block.menu', '', 0, 1, null, null]] as [$id, $place, $scope, $scopeId, $active, $created, $updated]) {
        $db->createCommand()->insert('cms_site_view_place', ['id' => $id, 'cms_site_id' => 1, 'place' => $place, 'scope_type' => $scope, 'scope_id' => $scopeId, 'cms_site_view_id' => 1, 'is_active' => $active, 'created_at' => $created, 'updated_at' => $updated])->execute();
    }
    $old = fn () => $db->createCommand('SELECT id, place, scope_type, scope_id, cms_site_view_id, is_active, created_at, updated_at FROM cms_site_view_place ORDER BY id')->queryAll();
    $places = $old();
    $history = fn () => $db->createCommand('SELECT v.cms_site_view_place_id, v.version, v.cms_site_view_id, v.is_active, v.created_at, p.current_version_id = v.id AS now FROM cms_site_view_place_version v JOIN cms_site_view_place p ON p.id = v.cms_site_view_place_id ORDER BY v.cms_site_view_place_id')->queryAll();
    $first = fn () => array_map(fn ($row) => array_map('strval', $row), $history());
    $right = [['cms_site_view_place_id' => '1', 'version' => '1', 'cms_site_view_id' => '1', 'is_active' => '1', 'created_at' => '200', 'now' => '1'], ['cms_site_view_place_id' => '2', 'version' => '1', 'cms_site_view_id' => '1', 'is_active' => '0', 'created_at' => '100', 'now' => '1'],
        ['cms_site_view_place_id' => '3', 'version' => '1', 'cms_site_view_id' => '1', 'is_active' => '1', 'created_at' => '', 'now' => '1']];
    // С данными: обрыв на каждом запросе и повтор.
    $points = 0;
    do {
        $stopped = $harness->run($db, $class, 'safeUp', ++$points) === 'interrupted';
        $error = $stopped ? $harness->run($db, $class, 'safeUp') : null;
        $good = $error === null && $first() === $right && $old() == $places;
        $good or $expect(false, "обрыв на запросе $points с данными: $error ".json_encode($first()));
        if ($stopped) {
            $db->createCommand('UPDATE cms_site_view_place SET current_version_id = NULL')->execute();
            $db->createCommand()->delete('cms_site_view_place_version')->execute();
            $harness->run($db, $class, 'safeDown') === null or $expect(false, 'откат между попытками');
        }
    } while ($stopped);
    $expect($points > 8, "обрывов с данными: $points");
    $expect($old() == $places, 'прежние места не изменились');
    // Черновик набора: место выключено, запись есть, на неё ничто не показывает. Повтор миграции его не включает.
    $db->createCommand()->insert('cms_site_view_place', ['id' => 4, 'cms_site_id' => 1, 'place' => 'page.content.7', 'cms_site_view_id' => 1, 'is_active' => 0])->execute();
    $db->createCommand()->insert('cms_site_view_place_version', ['cms_site_view_place_id' => 4, 'version' => 1, 'cms_site_view_id' => 1, 'is_active' => 1, 'created_at' => 1])->execute();
    $expect($harness->run($db, $class, 'safeUp') === null && count($history()) === 4 && $db->createCommand('SELECT current_version_id FROM cms_site_view_place WHERE id = 4')->queryScalar() === null, 'повтор не трогает черновик');
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && str_contains($error, 'история мест шаблонов: 4') && $db->getTableSchema('cms_site_view_place_version', true) !== null, 'откат с историей запрещён');
    $db->createCommand()->delete('cms_site_view_place')->execute();
    $expect((int) $db->createCommand('SELECT COUNT(*) FROM cms_site_view_place_version')->queryScalar() === 0, 'история уходит с местом');
    $expect($harness->run($db, $class, 'safeDown') === null && !isset($db->getTableSchema('cms_site_view_place', true)->columns['current_version_id']), 'без неё проходит');

    // секции страниц
    $class = 'm261227_200000__create_tables__cms_site_section';
    require_once dirname(__DIR__, 2).'/src/migrations/'.$class.'.php';
    $server->exec("CREATE TABLE `$name`.cms_tree LIKE `skeeks_local`.cms_tree");
    $harness->check($db, $class, ['cms_site_section', 'cms_site_section_version', 'cms_site_section_order', 'cms_site', 'cms_user', 'cms_tree'], $expect);
    $db->createCommand('SET FOREIGN_KEY_CHECKS=0')->execute();
    $db->createCommand()->insert('cms_tree', ['id' => 1, 'cms_site_id' => 1, 'name' => 'x', 'seo_h1' => '', 'level' => 0])->execute();
    $db->createCommand()->insert('cms_site_section', ['id' => 1, 'cms_site_id' => 1, 'cms_tree_id' => 1, 'code' => 'hero'])->execute();
    $db->createCommand('SET FOREIGN_KEY_CHECKS=1')->execute();
    $db->createCommand()->insert('cms_site_section_version', ['created_at' => 1, 'cms_site_section_id' => 1, 'version' => 1, 'name' => 'x 😀', 'html' => str_repeat('я', 262144)])->execute();
    $db->createCommand()->insert('cms_site_section_order', ['created_at' => 1, 'cms_tree_id' => 1, 'sections' => '1'])->execute();
    $expect((int) $db->createCommand('SELECT LENGTH(html) FROM cms_site_section_version')->queryScalar() === 524288, 'предел секции помещается');
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && str_contains($error, 'секции страниц: 1') && $db->getTableSchema('cms_site_section_version', true) !== null, 'откат с секциями запрещён');
    $db->createCommand()->delete('cms_tree', ['id' => 1])->execute();
    $expect((int) $db->createCommand('SELECT (SELECT COUNT(*) FROM cms_site_section) + (SELECT COUNT(*) FROM cms_site_section_version) + (SELECT COUNT(*) FROM cms_site_section_order)')->queryScalar() === 0, 'секции уходят с разделом');
    $expect($harness->run($db, $class, 'safeDown') === null && $db->getTableSchema('cms_site_section', true) === null, 'без них проходит');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo $fail ? "не прошло $fail\n" : "пройдено всё\n";
exit($fail ? 1 : 0);
