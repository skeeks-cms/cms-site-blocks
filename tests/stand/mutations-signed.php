<?php
/** Намеренные поломки источника с подписью и кеша товаров. */
$SB = 'SiteBlocks.php';
$PS = 'shop:blocks/ProductSource.php';
$SG = 'shop:blocks/ProductSignature.php';
$SET = 'shop:blocks/PriceSet.php';
$PC = 'shop:helpers/PriceCalculation.php';
$hit = '$signature !== null && $signature === $kept->signature';
$SN = 'cache/Snapshot.php';

return [
    'подпись: не сверяется' => [$SB, $hit, '$signature !== null', 'signed', 'signed.hit'],
    'подпись: не хранится' => [$SB, "\$entry['list'] = \$list;", '', 'signed', 'signed.hit'],
    'подпись: список ищется каждый раз' => [$SB, 'if ($kept?->ids && $source->visible($kept->ids, $params, $context) === $kept->ids) {', 'if (false) {', 'signed', 'signed.hit'],
    'подпись: выпавшая запись остаётся' => [$SB, 'if ($kept?->ids && $source->visible($kept->ids, $params, $context) === $kept->ids) {', 'if ($kept?->ids) {', 'signed', 'signed.hit'],
    'подпись: пустой список не ищется' => [$SB, 'if ($kept?->ids && ', 'if ($kept && ', 'product', 'product.kept'],
    'подпись: нет подписи — хранится' => [$SB, 'if (!$isTaken || $list->signature === null) {', 'if (!$isTaken) {', 'signed', 'signed.visitors'],
    'снимок: сборка без него' => [$SN, '$transaction = $db->beginTransaction(Transaction::REPEATABLE_READ);', '$transaction = new class { public function getIsActive() { return false; } };', 'product', 'product.snapshot'],
    'снимок: кеш запросов работает' => [$SN, '[$db->enableQueryCache, false, true]', '[$db->enableQueryCache, true, true]', 'signed', 'signed.snapshot'],
    'снимок: запись в общий кеш' => [$SN, '[$db->enableQueryCache, false, true]', '[$db->enableQueryCache, false, false]', 'signed', 'signed.snapshot'],
    'снимок: ошибка оставляет транзакцию' => [$SN, 'if ($transaction->getIsActive()) {', 'if ($isDone && $transaction->getIsActive()) {', 'signed', 'signed.snapshot'],
    'снимок: чужая транзакция' => [$SN, '$db->getTransaction() !== null || $db->pdo?->inTransaction()', 'false', 'signed', 'signed.snapshot'],
    'снимок: нет снимка — хранится' => [$SB, 'if (!$isTaken || $list->signature === null) {', 'if ($list && $list->signature === null) {', 'signed', 'signed.snapshot'],
    'снимок: вид посетителя не сверен' => [$SB, '$signed->cache($params, $context)?->variant === $rule->variant || ', 'true || ', 'signed', 'signed.race'],
    'подпись: метка прочитана после списка' => [$SB, "                [\$entry, \$until] = \$made ?? \$build();", "                \$rule && (\$dependency = \$depend());\n                [\$entry, \$until] = \$made ?? \$build();", 'signed', 'signed.race'],
    'подпись: срок списка забыт' => [$SB, "\$until = min(\$until ?? PHP_INT_MAX, \$list->until);", '', 'signed', 'signed.duration'],
    'подпись: правка продлевает список' => [$SB, '$kept->total, $kept->until, $isKnown', '$kept->total, $context->now + $this->listDuration, $isKnown', 'signed', 'signed.duration'],
    'подпись: число записей забыто' => [$SB, "(\$params['skip'] ?? 0) + count(\$ids) : \$source->total(\$params, \$context);", "(\$params['skip'] ?? 0) + count(\$ids) : count(\$ids);", 'signed', 'signed.total'],
    'подпись: число без пропущенных' => [$SB, "? (\$params['skip'] ?? 0) + count(\$ids)", '? count($ids)', 'signed', 'signed.total'],
    'подпись: счёт без нужды' => [$SB, "\$total = !\$facts['bare'] && self::isWhole(\$source, \$params, \$facts, count(\$ids)) ||", '$total =', 'signed', 'signed.total'],
    'подпись: обёртка с числом загружает список' => [$SB, "\$ids = \$facts['bare'] ? [] : \$source->ids(\$params, \$context);", '$ids = $source->ids($params, $context);', 'signed', 'signed.total'],
    'ошибка: под общим ключом' => [$SB, '$signed and $errorKey = null;', '', 'signed', 'signed.errors'],
    'ошибка: без вида посетителя' => [$SB, "\$page->key() : '', \$rule->variant, \$list->signature];", "\$page->key() : '', \$list->signature];", 'signed', 'signed.errors'],
    'ошибка: без подписи' => [$SB, '$rule->variant, $list->signature];', '$rule->variant];', 'signed', 'signed.errors'],
    'ошибка: не помнится' => [$SB, "                            \$error = \$cache->get(\$errorKey);\n                            if (\$error !== false) {", "                            \$error = false;\n                            if (\$error !== false) {", 'signed', 'signed.errors'],
    'причина: не сказана' => [$SB, "\$rule ? '' : (\$context->live ?: 'источник не хранится')", "''", 'signed', 'signed.visitors'],
    'журнал: молчит' => [$SB, "        \\Yii::info(\$tag->source.': '", "        \\Yii::info('' && \$tag->source.': '", 'signed', 'signed.about'],
    'товары: описания полей из памяти' => [$PS, 'ShopCmsContentElement::$_relatedProperties = [];', '', 'product', 'product.snapshot'],
    'товары: перечень без вернувшихся' => [$PS, "isset(\$params['ids']) ? \$this->ids(\$params, \$context)", 'false ? []', 'product', 'product.kept'],
    'товары: названные не подписаны' => [$SG, 'array_values(array_unique(array_merge($ids, $named)))', '$ids', 'product', 'product.kept'],
    'товары: настройки из кеша ядра' => [$PS, '$this->isRefreshed || ProductSignature::refreshSettings()', 'true', 'product', 'product.kept'],
    'товары: набор цен не в ключе' => [$PS, '(new ShopCollection)->getTableCacheTag()], $set->key)', "(new ShopCollection)->getTableCacheTag()], '')", 'product', 'product.kept'],
    'товары: доступ по записям' => [$PS, "if (\$tags === null) {", "if (\$tags === null && (\$tags = []) === null) {", 'product', 'product.kept'],
    'товары: купон хранится' => [$SET, 'if ($order->shopDiscountCoupons) {', 'if (false) {', 'product', 'product.kept'],
    'товары: свой расчёт хранится' => [$SET, 'if (!PriceCalculation::isStandard($shop)) {', 'if (false) {', 'product', 'product.kept'],
    'товары: замена класса не видна' => [$PC, '\Yii::$container->has($class) || ', '', 'product', 'product.kept'],
    'товары: свой компонент магазина' => [$PC, 'get_class($shop) !== ShopComponent::class', 'false', 'product', 'product.kept'],
    'товары: чужой обработчик' => [$PC, 'Event::hasHandlers($class, BaseActiveRecord::EVENT_AFTER_FIND)', 'false', 'product', 'product.kept'],
    'товары: настройка состава не в наборе' => [$SET, '(int)$settings->is_show_product_only_quantity, (int)$settings->is_show_product_no_price,', '', 'product', 'product.kept'],
    'товары: 18+ хранится' => [$SG, "if (\$row['is_adult'] && isset(\$shown[\$row['id']])) {", 'if (false) {', 'product', 'product.kept'],
    'товары: 18+ запрещает соседним' => [$SG, "\$why = 'в списке товар 18+';", "\$this->why = \$why = 'в списке товар 18+';", 'product', 'product.kept'],
    'товары: любое условие скидки' => [$SG, '!$this->isConditionSigned($discount->conditions)', '!$this->isConditionSigned($discount->conditions) && false', 'product', 'product.kept'],
    'товары: условие по счётчику' => [$SG, "'updated_at', 'updated_by', 'show_counter', ", "'updated_at', 'updated_by', ", 'product', 'product.kept'],
    'товары: доп. разделы не считаются' => [$SG, "\$name === 'treeIds'", 'false', 'product', 'product.kept'],
    'товары: цены не подписаны' => [$SG, '$chain, $prices, $stock,', '$chain, $stock,', 'product', 'product.kept'],
    'товары: остаток не подписан' => [$SG, '$chain, $prices, $stock,', '$chain, $prices,', 'product', 'product.kept'],
    'товары: варианты не подписаны' => [$SG, ' UNION ALL ($from p.offers_pid IN ($list))', '', 'product', 'product.kept'],
    'товары: раздел не подписан' => [$SG, "'updated_at', 'updated_by', ", "'updated_at', 'updated_by', 'tree_id', ", 'product', 'product.kept'],
    'товары: бренд не подписан' => [$SG, 'if ($isBrand && ', 'if (false && ', 'product', 'product.kept'],
    'товары: валюта сайта не подписана' => [$SG, "\$this->codes = [(string)\$money->currencyCode => true];", '$this->codes = [];', 'product', 'product.kept'],
];
