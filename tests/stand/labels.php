<?php
// Метки карточек списка: одно поле без описаний остальных обязано дать то же, что все поля товара.
use skeeks\cms\shop\helpers\{ProductCard, ProductCardData};
use skeeks\cms\shop\models\ShopCmsContentElement;

$db = Yii::$app->db;
$site = (int) Fixture::$site->id;
$content = (int) Yii::$app->shop->contentProducts->id;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert('{{%'.$table.'}}', $row)->execute();

    return (int) $db->lastInsertID;
};
$trees = [];
for ($i = 0; $i < 6; $i++) {
    $trees[] = (int) Fixture::tree(Fixture::$site, Fixture::$trees["$site/"], "lab$i", "Раздел $i")->id;
}
$k = 'lb'.substr(md5(Fixture::$key), 0, 8);
$multi = serialize(['fieldElement' => 'selectMulti']);
$other = (int) Fixture::$news->id;
/** [код, вид, настройки, сайт, виды содержимого, разделы] */
$fields = [
    'много' => ["{$k}Many", 'L', $multi, null, [$content], []],
    'одно' => ["{$k}One", 'L', null, $site, [$content], []],
    'двух разделов' => ["{$k}Two", 'L', $multi, $site, [$content, $other], [$trees[1], $trees[3]]],
    'чужого сайта' => ["{$k}Alien", 'L', $multi, (int) Fixture::$other->id, [$content], []],
    'другого содержимого' => ["{$k}News", 'L', $multi, $site, [$other], []],
    'не список' => ["{$k}Text", 'S', null, $site, [$content], []],
    'двойник общий' => ["{$k}Twin", 'L', $multi, null, [$content], [], 100],
    'двойник раздела' => ["{$k}Twin", 'L', $multi, $site, [$content], [$trees[1]], 200],
    'другой регистр' => ["{$k}MANY", 'L', $multi, $site, [$content], [], 300],
    'без значений списка' => ["{$k}Empty", 'L', $multi, $site, [$content], []],
];
$props = $enums = [];
foreach ($fields as $name => $field) {
    [$code, $type, $settings, $own, $contents, $in] = $field;
    $class = $type === 'L' ? 'PropertyTypeList' : 'PropertyTypeText';
    $props[$name] = $add('cms_content_property', ['name' => $name, 'code' => $code, 'property_type' => $type, 'component' => 'skeeks\cms\relatedProperties\propertyTypes\\'.$class, 'component_settings' => $settings, 'is_multiple' => (int) ($settings !== null), 'cms_site_id' => $own, 'priority' => $field[6] ?? 500]);
    foreach ($contents as $id) {
        $add('cms_content_property2content', ['cms_content_property_id' => $props[$name], 'cms_content_id' => $id]);
    }
    foreach ($in as $id) {
        $add('cms_content_property2tree', ['cms_content_property_id' => $props[$name], 'cms_tree_id' => $id]);
    }
    foreach ($type === 'L' && $name !== 'без значений списка' ? ['b' => 20, 'a' => 10, 'c' => 30] : [] as $value => $priority) {
        $enums[$name][] = $add('cms_content_property_enum', ['property_id' => $props[$name], 'code' => $value, 'value' => "$name $value", 'priority' => $priority, 'color' => '#'.$value]);
    }
}
// Товары: в каждом разделе — без единого значения, с одним и со всеми; ещё один без раздела.
$ids = [];
foreach ([...$trees, null] as $n => $tree) {
    foreach (['пусто', 'одно', 'все'] as $how) {
        $id = $ids[] = $add('cms_content_element', ['content_id' => $content, 'cms_site_id' => $site, 'tree_id' => $tree, 'code' => "$k-$n-".count($ids), 'name' => "Товар $n $how", 'active' => 'Y', 'published_at' => time() - 1000, 'show_counter' => 1, 'meta_title' => '', 'seo_h1' => '']);
        $add('shop_product', ['id' => $id, 'quantity' => 5, 'measure_code' => '796', 'product_type' => 'simple']);
        foreach ($how === 'пусто' ? [] : $props as $name => $property) {
            foreach ($how === 'одно' ? array_slice($enums[$name] ?? ['текст'], 0, 1) : ($enums[$name] ?? ['текст', 99999999]) as $value) {
                $add('cms_content_element_property', ['element_id' => $id, 'property_id' => $property, 'value' => (string) $value, 'value_enum' => (int) $value, 'value_enum_id' => is_int($value) && $value < 99999999 ? $value : null]);
            }
        }
    }
}
$models = function () use ($ids): array {
    ShopCmsContentElement::$_relatedProperties = [];

    return array_values(ShopCmsContentElement::find()->andWhere([ShopCmsContentElement::tableName().'.id' => $ids])->orderBy([ShopCmsContentElement::tableName().'.id' => SORT_ASC])->all());
};
$plain = fn ($value) => is_array($value) ? array_map(fn ($one) => $one->toArray(), $value) : (is_object($value) ? $value->toArray() : $value);
$codes = array_values(array_unique([...array_column($fields, 0), "{$k}None"]));
test('labels.same', function () use ($models, $plain, $codes) {
    $shared = new ArrayObject();
    $seen = [];
    [$new, $old] = [$models(), $models()];
    foreach ($new as $i => $model) {
        $model->shareCardProperties($shared);
        foreach ($codes as $code) {
            $value = $old[$i]->relatedPropertiesModel->getEnumByAttribute($code);
            same($plain($value), $plain($model->getCardEnum($code)), "$model->name, поле $code");
            $seen[] = is_array($value) ? count($value) : ($value === '' ? 'пусто' : ($value === null ? 'нет' : 'одно'));
        }
    }
    $seen = array_count_values(array_map('strval', $seen));
    ok(!array_diff(['3', '1', '0', 'нет', 'пусто', 'одно'], array_map('strval', array_keys($seen))), 'встретились все виды ответов: '.json_encode($seen, JSON_UNESCAPED_UNICODE));
});
test('labels.known', function () use ($models, $fields, $trees) {
    $shared = new ArrayObject();
    $codes = [];
    foreach ($models() as $model) {
        $model->shareCardProperties($shared);
        $value = $model->getCardEnum($fields['двух разделов'][0]);
        str_ends_with($model->name, 'все') and $codes[] = $value === null ? null : implode(',', array_keys($value));
    }
    same([null, 'b,a,c', null, 'b,a,c', null, null, null], $codes, 'поле двух разделов: остальным разделам и товару без раздела не принадлежит');
});
test('labels.queries', function () use ($models, $fields, $db) {
    // Раздел прибавился — запросов столько же.
    $count = function (int $take) use ($models, $fields): int {
        $list = array_slice($models(), 0, $take);
        $shared = new ArrayObject();
        foreach ($list as $model) {
            $model->shareCardProperties($shared);
            $model->relatedElementProperties;
        }
        $before = count(Yii::getLogger()->messages);
        foreach ($list as $model) {
            $model->getCardEnum($fields['много'][0]);
        }

        return count(array_filter(array_slice(Yii::getLogger()->messages, $before), fn ($message) => $message[1] === yii\log\Logger::LEVEL_PROFILE_BEGIN && str_starts_with($message[2], 'yii\db\Command')));
    };
    Yii::getLogger()->flushInterval = 100000;
    $count(1); // описания таблиц
    same([$first = $count(1), $first], [$count(3), $count(21)], 'один раздел и семь');
    ok($first > 0 && $first <= 3, "запросов $first");
});
test('labels.clean', function () use ($models, $fields, $plain) {
    // Карточка проекта после меток читает все поля того же товара.
    $model = $models()[5];
    $model->shareCardProperties(new ArrayObject());
    $model->getCardEnum($fields['много'][0]);
    $fresh = $models()[5];
    same(array_keys($fresh->relatedPropertiesModel->properties), array_keys($model->relatedPropertiesModel->properties), 'поля');
    same($fresh->relatedPropertiesModel->toArray(), $model->relatedPropertiesModel->toArray(), 'значения');
});
foreach ($props as $id) {
    $db->createCommand()->delete('{{%cms_content_property}}', ['id' => $id])->execute();
}
