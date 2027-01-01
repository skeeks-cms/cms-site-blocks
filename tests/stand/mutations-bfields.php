<?php
/** Намеренные поломки полей «Бренд» и «Коллекция» и обязательных полей в API: файл пакета, shop: — skeeks/cms-shop, mcp: — skeeks/cms-mcp. */
$P = 'source/Properties.php';
$RP = 'shop:properties/ReferencePropertyType.php';
$RL = 'shop:blocks/ReferenceLinks.php';
$MR = 'mcp:services/RecordProperties.php';
$MT = 'mcp:services/CmsTreeService.php';
$ME = 'mcp:services/CmsContentElementService.php';

return [
    // значение
    'поле: порядок списка теряется' => [$RP, 'ksort($values);', 'sort($values);', 'bfields', 'bfields.api'],
    'поле: буква записи вместо своей' => ['shop:properties/BrandPropertyType.php', "const CODE = 'V';", "const CODE = 'E';", 'bfields', 'bfields.api'],
    'поле: повтор остаётся' => [$RP, '$ids = array_values(array_unique($ids));', '', 'bfields', 'bfields.api'],
    'поле: два значения в одном' => [$RP, 'if (!$this->isMultiple && count($ids) > 1) {', 'if (false) {', 'bfields', 'bfields.api'],
    'поле: код различает регистр' => [$RP, 'mb_strtolower(trim((string)$row[$column])) === mb_strtolower($ref)', 'trim((string)$row[$column]) === $ref', 'bfields', 'bfields.api'],
    'поле: спорный код угадан' => [$RP, 'if (count($found) > 1) {', 'if (false) {', 'bfields', 'bfields.api'],
    'поле: номер числом принят за код' => [$RP, 'is_string($ref) ? self::matches(', 'true ? self::matches(', 'bfields', 'bfields.api'],
    'поле: отказ без похожих' => [$RP, '$scores ? ', 'false ? ', 'bfields', 'bfields.api'],
    'поле: удалённый бренд не даёт сохранить' => [$RP, ' || in_array($number, $known, true)', '', 'bfields', 'bfields.core'],
    'поле: названия через запятую не читаются' => [$RP, "array_map('trim', explode(',', \$refs[0]))", '[$refs[0]]', 'bfields', 'bfields.core'],
    'поле: запятая в названии' => [$RP, ' && $refs && !self::find($refs)', ' && $refs', 'bfields', 'bfields.core'],
    'поле: название не раскодировано' => [$RP, 'trim(Html::decode((string)$one))', 'trim((string)$one)', 'bfields', 'bfields.core'],
    'поле: выключенный виден посетителю' => [$RP, "(\$isVisitor ? ['is_active' => 1] : [])", '[]', 'bfields', 'bfields.core'],
    'поле: название без экранирования' => [$RP, 'return Html::encode($this->getAsText($relatedPropertiesModel));', 'return $this->getAsText($relatedPropertiesModel);', 'bfields', 'bfields.core'],
    'поле: ноль — это бренд' => [$RP, "[null, '', 0, '0'], true)", "[null, ''], true)", 'bfields', 'bfields.required'],
    'поле: подсказка вида без списка' => [$RP, '. Несколько значений — component_settings {"fieldElement": "selectMulti"}', '', 'bfields', 'bfields.api'],
    // блоки
    'связь: удалённый и выключенный выводятся' => [$RL, "'is_active' => 1])->column", "])->column", 'bfields', 'bfields.truth'],
    'связь: отпечаток по чужим полям' => [$P, "->from(\$this->valueTable)->where(['property_id' => \$field['ids']])->andWhere(['>', 'value_enum', 0])", "->from(\$this->valueTable)->where('0=1')", 'bfields', 'bfields.fresh'],
    'связь: отпечаток не входит в ключ' => [$P, '$rule and $context->vary($rule->variant);', '', 'bfields', 'bfields.fresh'],
    'связь: отпечаток без имени' => [$RL, "['is_active', 'code', 'name', ...", "['is_active', 'code', ...", 'bfields', 'bfields.fresh'],
    'связь: отпечаток без названных полей' => [$RL, ', ...array_merge(...array_values(array_filter(static::columns(), $uses, ARRAY_FILTER_USE_KEY)))', '', 'bfields', 'bfields.fresh'],
    'связь: отпечаток без связанных таблиц' => [$RL, ', ...$this->more($uses, $named)];', '];', 'bfields', 'bfields.fresh'],
    'связь: отпечаток без номера' => [$RL, "CONCAT_WS('|', id, ", "CONCAT_WS('|', ", 'bfields', 'bfields.swap'],
    'связь: шапка хранится со старым именем' => ['SiteBlocks.php', '!$rule || $context->isVaried() || $facts', '!$rule || $facts', 'bfields', 'bfields.area'],
    'связь: правило прежнего блока' => ['source/SourceContext.php', '$this->variants = [];', '', 'bfields', 'bfields.midway'],
    'связь: перемена посреди сборки' => ['SiteBlocks.php', 'if ($rule && !$signed && $context->isVaried() &&', 'if (false &&', 'bfields', 'bfields.midway'],
    'связь: страницы брендов неразличимы' => ['SiteBlocks.php', "\$context->page->key().':'.MoreLinks::page(\$context)", "'x'", 'bfields', 'bfields.page'],
    'связь: открытый бренд выключен' => ['shop:helpers/OwnPages.php', 'return $model && $model->is_active ?', 'return $model ?', 'bfields', 'bfields.page'],
    'связь: страница бренда за коллекцию' => ['shop:helpers/OwnPages.php', 'self::COLLECTION => CollectionController::class]', 'self::COLLECTION => BrandController::class]', 'bfields', 'bfields.page'],
    'связь: same с выключенным' => [$P, "'link' => \$numbers ? \$context->linkSource(\$field['target'])?->visible(\$numbers, \$context) ?? [] : [],", "'link' => \$numbers,", 'bfields', 'bfields.same'],
    'связь: опечатка в отборе до публикации' => [$P, "['current', 'same']));\n        if (\$field && \$field['kind'] === 'link' && \$values) {", "['current', 'same']));\n        if (false) {", 'bfields', 'bfields.check'],
    'связь: отбор по прежнему коду' => ['source/ContentSource.php', '$this->markFilters($params, Properties::content((int) $context->site->id, $contentId, $context), $context);', '', 'bfields', 'bfields.filter'],
    'связь: бренд коллекции только с товарами' => ['shop:blocks/CollectionSource.php', "\$ids = \$path === '' ? ", '$ids = true ? ', 'bfields', 'bfields.fresh'],
    'связь: число товаров без пересчёта' => ['shop:blocks/BrandSource.php', "\$path === '' || \$uses('products_count')", "\$path === ''", 'bfields', 'bfields.counts'],
    'связь: другой вид поля за бренд' => [$P, "['property_id' => \$field['ids']]);\n        switch", "['property_id' => (new Query)->select('id')->from('{{%cms_content_property}}')]);\n        switch", 'bfields', 'bfields.truth'],
    'связь: запрос на каждый бренд' => ['shop:blocks/BrandSource.php', "'name' => (string)\$model->name, 'url'", "'name' => (string)(new Query)->select('name')->from('shop_brand')->where(['id' => \$model->id])->scalar(), 'url'", 'bfields', 'bfields.limits'],
    'связь: описание полей без состава пакетов' => [$P, '(int) $contentId, MoreLinks::names()]', '(int) $contentId]', 'bfields', 'bfields.absent'],
    // обязательные поля
    'обязательные: создание без ключа properties' => [$MR, 'if (!$given && !array_filter($active,', 'if (!$given || !array_filter($active,', 'bfields', 'bfields.required'],
    'обязательные: правка проверяет все' => [$MR, "if (!\$isNew) {\n            return \$named;", "if (false) {\n            return \$named;", 'bfields', 'bfields.required'],
    'обязательные: пустой список очищает' => [$MR, "trim((string)\$one) !== '' && (string)\$one !== '0'", 'true', 'bfields', 'bfields.required'],
    'обязательные: выключенное поле требуется' => [$MR, 'return (bool)$property->is_active; });', 'return true; });', 'bfields', 'bfields.required'],
    'обязательные: проверка отвечает не то' => [$ME, '$this->recordPropertyErrors($model, $arguments, $model->isNewRecord)', '$this->validateProperties($model, $arguments)', 'bfields', 'bfields.required'],
    'обязательные: запись не проверена' => [$ME, '$this->assertRecordProperties($model, $arguments, true);', '', 'bfields', 'bfields.required'],
    'обязательные: правка записи не проверена' => [$ME, '$this->assertRecordProperties($model, $arguments, false);', '', 'bfields', 'bfields.required'],
    'обязательные: умолчание не сохранено' => [$ME, '$this->saveRecordProperties($model, $arguments, true);', "isset(\$arguments['properties']) && \$this->saveRecordProperties(\$model, \$arguments, true);", 'bfields', 'bfields.required.section'],
    'обязательные: раздел сохраняется до отказа' => [$MT, "        \$this->assertRecordProperties(\$model, \$arguments, false);\n        \$held = \$this->holdPage(\$model);\n", "        \$held = \$this->holdPage(\$model);\n        \$model->save();\n        \$this->assertRecordProperties(\$model, \$arguments, false);\n", 'bfields', 'bfields.required.tree'],
    'обязательные: тип раздела неизвестен' => [$MT, '$model->tree_type_id = $model->tree_type_id ?: $this->defaultTypeId($parent);', '', 'bfields', 'bfields.required.tree'],
    'обязательные: проверка без типа раздела' => [$MT, '$this->recordPropertyErrors($this->typed($model, $parent),', '$this->recordPropertyErrors($model,', 'bfields', 'bfields.required.tree'],
    'обязательные: товары по новому правилу' => ['mcp:services/ShopProductService.php', '            $this->saveProperties($element, $a);', "            if (empty(\$a['properties'])) { throw new Exception('Не заполнены обязательные поля'); }\n            \$this->saveProperties(\$element, \$a);", 'bfields', 'bfields.product'],
];
