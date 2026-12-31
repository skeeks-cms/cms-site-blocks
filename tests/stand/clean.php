<?php
/**
 * Убирает из базы стенда то, что оставили испытания: их сайты (Fixture::make()) со всем содержимым, виды содержимого, бренды и коллекции с их ключом,
 * журналы. База в памяти, и без уборки три полных прогона занимают её целиком. Запускать, когда испытания не идут: у идущих сайты пропали бы.
 *   php tests/stand/clean.php [--shrink]   --shrink ещё и отдаёт место базе, это дольше
 *
 * Сайт испытаний — с названием из набора и без домена. У сайтов самого стенда домен есть, и до и после уборки сверяется, что их записи на месте.
 */
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$start = microtime(true);
const SITES = "(s.name IN ('Граница','Сайт other','Сайт site','Сайт новый','Ещё новее') OR s.name LIKE '<script>hit()%') AND NOT EXISTS (SELECT 1 FROM cms_site_domain d WHERE d.cms_site_id = s.id)";
const KEY = "REGEXP '^b[0-9]+[0-9a-f]{4}-'"; // Fixture::$key
$own = fn () => implode(' ', array_map(fn ($table) => $table.'='.$db->query("SELECT COUNT(*) FROM $table t JOIN cms_site s ON s.id = t.cms_site_id WHERE NOT (".SITES.')')->fetchColumn(),
    ['cms_tree', 'cms_content_element', 'cms_site_view', 'cms_site_domain', 'cms_storage_file', 'shop_store', 'shop_type_price', 'cms_user', 'shop_order']))
    .' '.implode(' ', array_map(fn ($table) => $table.'='.$db->query("SELECT COUNT(*) FROM $table WHERE NOT (COALESCE(code, '') ".KEY.')')->fetchColumn(), ['cms_content', 'shop_brand', 'shop_collection']));
$before = $own();
$drop = function (string $table, string $where, int $size = 1000) use ($db): int { // понемногу: отмена большой правки не поместилась бы рядом с данными
    for ($all = 0; $n = $db->exec("DELETE FROM $table WHERE $where LIMIT $size"); $all += $n);

    return $all;
};
// Журнал ошибок сайта — первым и целиком: на полной базе удалять по строке уже негде, а место нужно сразу.
$db->exec('TRUNCATE log_db_target');
$sites = 0;
while ($ids = $db->query('SELECT s.id FROM cms_site s WHERE '.SITES.' ORDER BY s.id LIMIT 400')->fetchAll(PDO::FETCH_COLUMN)) {
    $in = 'cms_site_id IN ('.implode(',', $ids).')';
    // Остальное уходит вместе с сайтом; эти связаны запретом удаления или остались бы без сайта.
    foreach (['cms_saved_filter', 'shop_order', 'cms_content_element', 'cms_content_property'] as $table) {
        $drop($table, $in);
    }
    $db->exec("UPDATE shop_type_price SET base_auto_shop_type_price_id = NULL WHERE $in AND base_auto_shop_type_price_id IS NOT NULL");
    $drop('shop_store', $in);
    $drop('shop_type_price', $in);
    while ($level = $db->query("SELECT MAX(level) FROM cms_tree WHERE $in")->fetchColumn()) { // раздел с подразделами база не отдаст
        $drop('cms_tree', "$in AND level = ".(int) $level);
    }
    foreach (['cms_tree', 'cms_user_universal_property', 'cms_user', 'cms_storage_file'] as $table) {
        $drop($table, $in);
    }
    $sites += $db->exec('DELETE FROM cms_site WHERE id IN ('.implode(',', $ids).')');
}
$more = [];
foreach (['shop_collection', 'shop_brand', 'cms_content'] as $table) {
    $more[] = "$table ".$drop($table, 'code '.KEY);
}
foreach (['CmsContentElement' => 'cms_content_element', 'CmsTree' => 'cms_tree', 'CmsUser' => 'cms_user'] as $class => $table) {
    $drop('cms_log', "model_code = 'skeeks\\\\cms\\\\models\\\\$class' AND NOT EXISTS (SELECT 1 FROM $table t WHERE t.id = cms_log.model_id)");
}
// Удалённое место таблица оставляет себе: следующим испытаниям оно пригодится, но свободным для базы станет только после пересборки. Мелкие — первыми.
if (in_array('--shrink', $argv, true)) {
    foreach ($db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'skeeks_local' AND data_free > 4194304 ORDER BY data_length + index_length")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $db->query("OPTIMIZE TABLE `$table`")->fetchAll();
    }
}
$after = $own();
printf("убрано: сайтов испытаний %d, %s; %.0f с\n", $sites, implode(', ', $more), microtime(true) - $start);
if ($before !== $after) {
    echo "ДАННЫЕ СТЕНДА ИЗМЕНИЛИСЬ:\n  было  $before\n  стало $after\n";
    exit(1);
}
echo "данные стенда на месте: $after\n";
