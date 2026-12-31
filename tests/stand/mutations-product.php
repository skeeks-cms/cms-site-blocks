<?php
/** Намеренные поломки товаров в блоках и skip: файл пакета, shop: — skeeks/cms-shop. */
$PS = 'shop:blocks/ProductSource.php';
$SP = 'shop:blocks/ShownProducts.php';
$PC = 'shop:helpers/ProductCard.php';
$PD = 'shop:helpers/ProductCardData.php';
$PR = 'shop:helpers/ProductCardRelations.php';
$LT = 'source/ListTrait.php';
$SB = 'SiteBlocks.php';
$FC = 'template/liquid/FieldChecker.php';

return [
    'товары: правило видимости записей' => [$SP, 'ContentRecords::visible(ShopCmsContentElement::find(), $context, self::contentId($context))', 'ShopCmsContentElement::find()->andWhere([ShopCmsContentElement::tableName().".content_id" => self::contentId($context)])', 'product', 'product.list'],
    'товары: варианты в списке' => [$SP, '\Yii::$app->shop->filterBaseContentElementQuery($query)->filterByQuantityQuery($query);', '\Yii::$app->shop->filterByQuantityQuery($query->joinWith("shopProduct as shopProduct"));', 'product', 'product.list'],
    'товары: только в наличии' => [$SP, '->filterByQuantityQuery($query);', ';', 'product', 'product.stock'],
    'товары: строки размножены' => [$SP, 'return $query->groupBy([ShopCmsContentElement::tableName().\'.id\']);', 'return $query->groupBy([]);', 'product', 'product.stock'],
    'товары: раздел без подразделов' => [$PS, "\$params['subsections'] ?? true", 'false', 'product', 'product.list'],
    'товары: подразделы всегда' => [$PS, "\$params['subsections'] ?? true", 'true', 'product', 'product.list'],
    'товары: бренд не отбирает' => [$PS, "if (isset(\$params['brand'])) {", 'if (false) {', 'product', 'product.list'],
    'товары: коллекция не отбирает' => [$PS, "if (isset(\$params['collection'])) {", 'if (false) {', 'product', 'product.list'],
    'товары: выключенный бренд' => [$SP, "->from(\$class::tableName())->andWhere(['is_active' => 1])", '->from($class::tableName())', 'product', 'product.refusals'],
    'товары: неизвестный бренд — весь каталог' => [$SP, "\$found ? (int)\$found[0]['id'] : throw new BlockError(", "\$found ? (int)\$found[0]['id'] : 0 * strlen(", 'product', 'product.refusals'],
    'товары: первый из одинаковых брендов' => [$SP, 'if (count($found) > 1) {', 'if (false) {', 'product', 'product.refusals'],
    'товары: популярные без номера' => [$PS, "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_DESC]", "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_ASC]", 'product', 'product.ties'],
    'товары: новые без номера' => [$PS, "'new' => [\"\$table.published_at\" => SORT_DESC, \"\$table.id\" => SORT_DESC]", "'new' => [\"\$table.published_at\" => SORT_DESC, \"\$table.id\" => SORT_ASC]", 'product', 'product.ties'],
    'товары: порядок по названию' => [$PS, "'name' => [\"\$table.name\" => SORT_ASC, \"\$table.id\" => SORT_ASC]", "'name' => [\"\$table.id\" => SORT_DESC]", 'product', 'product.ties'],
    'товары: свой порядок' => [$PS, "'own' => [\"\$table.priority\" => SORT_ASC, ", "'own' => [", 'product', 'product.list'],
    'товары: порядок перечня потерян' => [$PS, 'array_map(fn ($id) => $models[$id] ?? null, $ids)', '$models', 'product', 'product.list'],
    'товары: фото привязанного' => [$PS, "['exists', self::mainImage(\$table)]", "['>', \"\$table.main_cce_id\", 0]", 'product', 'product.main'],
    'товары: фото главного варианта' => [$PS, 'IF(mp.product_type = :offer, parent.image_id, m.image_id)', 'IF(mp.product_type = :offer, NULL, m.image_id)', 'product', 'product.main'],
    'товары: свойства не главного' => [$PS, '(int)$card->infoModel->id, $cards', '(int)$card->model->id, $cards', 'product', 'product.main'],
    '18+: фото видно' => [$PS, "\$isClosed || !in_array('image', \$uses, true)", "!in_array('image', \$uses, true)", 'product', 'product.adult'],
    '18+: все фото видны' => [$PS, "\$isClosed || !in_array('images', \$uses, true)", "!in_array('images', \$uses, true)", 'product', 'product.adult'],
    '18+: свойства видны' => [$PS, "\$row['props'] = \$isClosed ? [] : ", "\$row['props'] = ", 'product', 'product.adult'],
    '18+: закрыт и после подтверждения' => [$PS, '\Yii::$app->adult->isBlocked($card->model)', '$card->model->is_adult', 'product', 'product.adult'],
    'товары: цена не нужна, а считается' => [$PS, '$isPrice = (bool)array_diff($fields, self::PLAIN);', '$isPrice = true;', 'product', 'product.need'],
    'товары: отметки читаются' => [$PS, 'ProductCardData::PRICE => $isPrice,', 'ProductCardData::PRICE => $isPrice, ProductCardData::MARKS => true,', 'product', 'product.need'],
    'товары: фото читается всегда' => [$PS, "\$context->uses('image') || \$context->uses('images') ? ['image'] : []", "['image']", 'product', 'product.need'],
    'товары: чужой номер без отказа' => [$PS, "if (\$unknown = array_diff(\$params['ids'], \$known)) {", 'if (false) {', 'product', 'product.refusals'],
    'товары: чужой сайт в проверке номера' => [$PS, "'e.cms_site_id' => \$context->site->id, ", '', 'product', 'product.refusals'],
    'товары: скрытый без совета' => [$PS, 'return $hidden ? ', 'return false ? ', 'product', 'product.refusals'],
    'товары: current сверяется до показа' => [$PS, "\$name === 'exclude' || !in_array('current', (array)\$value, true)", 'true', 'product', 'product.refusals'],
    'товары: сайт без магазина' => [$SP, 'if (!isset(\Yii::$app->skeeks->site->shopSite)) {', 'if (false) {', 'product', 'product.refusals'],
    'товары: выключенная коллекция' => [$PS, "['c.is_active' => 1, ", '[', 'product', 'product.links'],
    'товары: коллекция не первая' => [$PS, "'c.priority' => SORT_ASC, ", "'c.priority' => SORT_DESC, ", 'product', 'product.links'],
    'товары: выключенный бренд в карточке' => [$PS, "ShopBrand::find()->andWhere(['id' => \$ids, 'is_active' => 1])", "ShopBrand::find()->andWhere(['id' => \$ids])", 'product', 'product.links'],
    'товары: цена видна при скрытой' => [$PC, '$isPrice = $this->isPriceVisible && ', '$isPrice = ', 'product', 'product.price'],
    'товары: лишнее из набора' => [$PC, "return \$fields === null ? \$data : array_intersect_key(\$data, array_flip(\$fields));", 'return ["price" => "0"] + ($this->shopProduct ? [] : $data);', 'product', 'product.price'],
    'товары: подсказка к функции' => [$FC, '.($value[0] ? self::hint($value[0]) : \'\')', '', 'product', 'product.hints'],
    'товары: подсказка к виду' => [$FC, "не работает с этим видом: {\$value[0]->label()}\".self::hint(\$value[0])", "не работает с этим видом: {\$value[0]->label()}\"", 'product', 'product.hints'],
    'товары: подсказка к сравнению' => [$FC, '.(self::hint($left) ?: self::hint($right))', '', 'product', 'product.hints'],
    'товары: подсказка к полю' => [$FC, '.self::hint($type, strtolower((string) $name))', '', 'product', 'product.hints'],
    'skip: не пропускает' => [$LT, "->offset((\$params['skip'] ?? 0) ?: null)", '', 'product', 'skip.lists'],
    'skip: лишний один' => [$LT, "(\$params['skip'] ?? 0) ?: null", "((\$params['skip'] ?? 0) + 1) ?: null", 'product', 'skip.lists'],
    'skip: ключ кеша без него другой' => [$LT, 'null, self::SKIP, min: 0', '0, self::SKIP, min: 0', 'product', 'skip.lists'],
    'skip: предел' => [$LT, 'const SKIP = 1000', 'const SKIP = 100000', 'product', 'product.refusals'],
    'skip: total без пропущенных' => [$SB, "? (\$params['skip'] ?? 0) + \$count", '? $count', 'product', 'skip.lists'],
    'skip: total за концом списка' => [$SB, "&& (\$count || !(\$params['skip'] ?? 0))", '', 'product', 'skip.lists'],
    'skip: число без записей' => [$SB, "min(max(0, \$total - (\$params['skip'] ?? 0)), ", 'min($total, ', 'product', 'skip.lists'],
    'просмотр: глазами сотрудника' => ['mcp/ViewService.php', '$user->setIdentity(null);', '', 'product', 'product.preview'],
    'просмотр: сотрудник потерян' => ['mcp/ViewService.php', '$user->setIdentity($identity);', '', 'product', 'product.preview'],
    'образец скидок выводит все' => ['mcp/Examples.php', "is_file(self::folder(\$code).\"/\$file\") ? (string) file_get_contents(self::folder(\$code).\"/\$file\") : ''", "is_file(self::folder(\$code).\"/\$file\") ? str_replace('{% if item.old_price %}', '{% if item.id %}', (string) file_get_contents(self::folder(\$code).\"/\$file\")) : ''", 'product', 'product.examples'],
    'описание без примеров' => [$SB, "(\$field->example === '' ? '' : \", например: {\$field->example}\")", "''", 'product', 'product.examples'],
];
