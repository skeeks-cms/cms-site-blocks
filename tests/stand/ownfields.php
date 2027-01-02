<?php
// Ответы API называют поля этого сайта, а не всей установки. Шаблон, который берёт поле неиспользованного типа, проверку проходит как прежде.
require_once __DIR__.'/key.php';
$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$add = function (string $table, array $row) use ($db): int { $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute(); return (int) $db->lastInsertID; };
$k = Fixture::$key;
$type = [];
foreach (['own', 'foreign', 'unused'] as $name) {
    $type[$name] = $add('cms_tree_type', ['name' => "Тип $name", 'code' => "$k-$name", 'is_active' => 1]);
    foreach (["{$k}_$name" => "Поле $name", "{$k}_both" => "Общий код у $name"] as $code => $title) {
        if ($code === "{$k}_both" && $name === 'unused') { continue; }
        $id = $add('cms_tree_type_property', ['name' => $title, 'code' => $code, 'property_type' => 'S', 'component' => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', 'is_active' => 1, 'priority' => $name === 'foreign' ? 1 : 500]);
        $add('cms_tree_type_property2type', ['cms_tree_type_property_id' => $id, 'cms_tree_type_id' => $type[$name]]);
    }
}
$db->createCommand()->update('{{%cms_tree}}', ['tree_type_id' => $type['own']], ['id' => Fixture::$trees["$site/blog/hidden"]->id])->execute(); // тип есть только у выключенного раздела
$db->createCommand()->update('{{%cms_tree}}', ['tree_type_id' => $type['foreign']], ['id' => Fixture::$trees[Fixture::$other->id.'/blog']->id])->execute();
$alien = new skeeks\cms\models\CmsContent(['name' => 'Чужой вид', 'code' => "$k-alien"]);
Fixture::saved($alien);
foreach ([["{$k}_alien", $alien->id], ["{$k}_mine", Fixture::$news->id]] as [$code, $content]) {
    foreach ([$code => 'skeeks\cms\relatedProperties\propertyTypes\PropertyTypeText', "{$code}_map" => 'skeeks\cms\ya\map\related\YaMap'] as $name => $component) {
        $id = $add('cms_content_property', ['name' => "Поле $name", 'code' => $name, 'property_type' => 'S', 'component' => $component, 'cms_site_id' => null]);
        $add('cms_content_property2content', ['cms_content_property_id' => $id, 'cms_content_id' => $content]);
    }
}
Yii::$app->cache->flush();
enter(person('Анна'));
$named = fn (mixed $answer, string $name): bool => str_contains(json_encode($answer, JSON_UNESCAPED_UNICODE), $name);
test('own.tree', function () use ($named, $k) {
    foreach (['section', 'menu'] as $source) {
        $answer = call('cms_view_source_get', ['source' => $source]);
        same([true, false, false, true, false], [$named($answer, "{$k}_own"), $named($answer, "{$k}_foreign"), $named($answer, "{$k}_unused"), $named($answer, 'Общий код у own'), $named($answer, 'Общий код у foreign')], "$source: поля и подписи — только своих типов");
        ok(str_contains($answer['fields_message'], 'cms_tree_type_property_list'), 'где поля остальных типов');
    }
});
test('own.errors', function () use ($named, $k) {
    $checks = ['поле' => ['source' => 'section', 'parts' => ['item' => '<b>{{ item.props.net_takogo }}</b>']], 'меню' => ['source' => 'menu', 'parts' => ['item' => '<b>{{ item.props.net_takogo }}</b>']],
        'отбор' => ['source' => 'content', 'parts' => ['item' => '<b>{{ item.name }}</b>', 'wrapper' => '<div>{{ items }}{% part "map", point: "net" %}</div>']]];
    foreach ($checks as $name => $arguments) {
        $answer = call('cms_view_validate', $arguments);
        same([false, false, false], [$answer['valid'], $named($answer, "{$k}_foreign"), $named($answer, "{$k}_alien")], "$name: ".json_encode($answer, JSON_UNESCAPED_UNICODE));
    }
    ok($named(call('cms_view_validate', $checks['поле']), "{$k}_own"), 'своё поле названо');
    view('of-section', 'section', '<b>{{ item.name }}</b>');
    $text = refusal(fn () => throw new skeeks\siteblocks\BlockError('x', reason('<sx-block type="section" view="of-section" filter-net="1"></sx-block>')));
    ok(!str_contains($text, "{$k}_foreign"), $text);
});
test('own.kept', function () use ($k) {
    // Шаблон с полем типа, которого на сайте пока нет, публиковался раньше — публикуется и теперь.
    foreach (["{$k}_unused", "{$k}_foreign"] as $code) {
        same([], call('cms_view_validate', ['source' => 'section', 'parts' => ['item' => "<b>{{ item.props.$code }}</b>"]])['issues'], $code);
    }
    view('kept-field', 'section', "<b>{{ item.props.{$k}_unused }}</b>");
});
test('own.content', function () use ($named, $k) {
    $all = call('cms_view_source_get', ['source' => 'content']);
    same([true, false], [$named($all, "{$k}_mine"), $named($all, "{$k}_alien")], 'вид не назван — поля видов, чьи записи здесь есть');
    ok($named(call('cms_view_source_get', ['source' => 'content', 'with' => ['content' => "$k-alien"]]), "{$k}_alien"), 'вид назван — его поля');
});
test('own.show', function () use ($k) {
    // Показу список названных полей не нужен: лишних запросов нет.
    view('plain-section', 'section', "<b>{{ item.name }}{{ item.props.{$k}_own }}</b>");
    Yii::$app->cache->flush();
    $list = queries(fn () => show('<sx-block type="section" view="plain-section"></sx-block>'));
    same([], array_values(array_filter($list, fn ($sql) => str_contains($sql, 'DISTINCT `tree_type_id`'))), 'запроса о своих типах при показе нет');
});
