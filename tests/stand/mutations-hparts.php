<?php
/** Намеренные поломки частей другого пакета и корзины, избранного, сравнения в своей шапке: файл пакета, shop: — skeeks/cms-shop. */
$MP = 'page/MoreParts.php';
$HP = 'shop:blocks/HeaderParts.php';
$PT = 'template/liquid/element/PartTag.php';
$AT = 'template/liquid/element/AreaPartTag.php';

return [
    'части: чужая занимает имя' => [$MP, 'array_diff_key($class::parts(), AreaPartTag::PARTS)', '$class::parts()', 'hparts', 'hparts.point'],
    'части: сбой роняет шапку' => [$MP, '} catch (\Throwable $error) {', '} catch (\TypeError $error) {', 'hparts', 'hparts.point'],
    'части: сбой молча' => [$MP, "\$context->notice(\"part.\$name\", \"Часть «{\$name}» не выведена: \".get_class(\$error).': '.\$error->getMessage());", '', 'hparts', 'hparts.point'],
    'части: повтор запрещён' => ['template/liquid/SafetyPass.php', '&& !isset(MoreParts::all()[$node->part])', '', 'hparts', 'hparts.point'],
    'части: и свои повторяются' => ['template/liquid/SafetyPass.php', '|| isset($seen[$node->part]) && !isset(MoreParts::all()[$node->part])', '', 'hparts', 'hparts.point'],
    'части: в цикле' => ['template/liquid/SafetyPass.php', 'if ($inLoop || ', 'if (', 'hparts', 'hparts.point'],
    'части: параметры первого места у всех' => ['page/PageHost.php', 'new PagePart(...$this->parts[(int) $piece])', 'new PagePart($this->parts[(int) $piece][0], array_column(array_reverse($this->parts), 1, 0)[$this->parts[(int) $piece][0]])', 'hparts', 'hparts.point'],
    'части: флаг строкой' => [$PT, '$values === self::FLAG ? !is_bool($value) : ', '', 'hparts', 'hparts.point'],
    'части: место не названо' => [$PT, '(isset(MoreParts::all()[$name]) ? self::AREA : null)', 'null', 'hparts', 'hparts.point'],
    'части: привычное имя без подсказки' => [$AT, "\$right && isset(self::parts()[\$right]) ?", 'false ?', 'hparts', 'hparts.point'],
    'части: совет до публикации' => ['page/AreaAdvice.php', '$problem === null or $say("part.$name"', '$problem === null or false && $say("part.$name"', 'hparts', 'hparts.point'],
    'части: вывод попал в кеш' => ['SiteBlocks.php', "                \$keep[] = \$piece;\n                if (\$piece instanceof PagePart) {", "                \$keep[] = \$piece instanceof PagePart ? (new AreaPart(\$piece->name, \$piece->args, \$context, \$cache, self::address(), \$this->isolated))->html() : \$piece;\n                if (\$piece instanceof PagePart) {", 'hparts', 'hparts.foreign'],
    'корзина: покупатель заводится' => [$HP, '\Yii::$app->shop->findShopUser();', '\Yii::$app->shop->shopUser;', 'hparts', 'hparts.nobody'],
    'корзина: заказ заводится' => [$HP, '$user->shop_order_id ? $user->shopOrder : null', '$user->shopOrder', 'hparts', 'hparts.nobody'],
    'корзина: число позиций вместо товаров' => [$HP, '(float)$order->quantity', '(float)$order->countShopOrderItems', 'hparts', 'hparts.same'],
    'корзина: сумма без скидки' => [$HP, '$order->calcMoney : null', '$order->calcMoneyItems : null', 'hparts', 'hparts.same'],
    'корзина: полметра — ноль' => [$HP, 'max(1, (int)$quantity)', '(int)$quantity', 'hparts', 'hparts.same'],
    'избранное и сравнение перепутаны' => [$HP, "self::marks(\$user)[\$name]", "self::marks(\$user)[\$name === 'favorites' ? 'compare' : 'favorites']", 'hparts', 'hparts.same'],
    'корзина: скрытая корзина видна' => [$HP, "if (\$name === 'cart' && !\$settings->is_show_cart) {", 'if (false) {', 'hparts', 'hparts.settings'],
    'корзина: сумма при скрытых ценах' => [$HP, " && \\Yii::\$app->skeeks->site->shopSite->is_show_prices;", ';', 'hparts', 'hparts.settings'],
    'корзина: сайт без магазина молча' => [$HP, "return 'на этом сайте нет магазина';", 'return null;', 'hparts', 'hparts.settings'],
    'избранное и сравнение: числа читаются дважды' => [$HP, '$view instanceof View and $view->params[$key] = $marks;', '', 'hparts', 'hparts.queries'],
    'корзина: ноль виден' => [$HP, "(\$count ? '' : ' hidden').\">\$count</span>\"", "''.\">\$count</span>\"", 'hparts', 'hparts.html'],
    'корзина: имя без числа' => [$HP, "return \$label.(\$count ? \": \$count\" : '')", 'return $label.""', 'hparts', 'hparts.html'],
    'корзина: подпись без экранирования' => [$HP, "return str_replace('[', '&#91;', Html::encode(\$text));", 'return $text;', 'hparts', 'hparts.html'],
    'корзина: разметка [sx]' => [$HP, "str_replace('[', '&#91;', Html::encode(\$text))", 'Html::encode($text)', 'hparts', 'hparts.html'],
    'корзина: язык' => [$HP, "strtolower(substr((string)\\Yii::\$app->language, 0, 2))", "'ru'", 'hparts', 'hparts.html'],
    'просмотр: числа сотрудника' => [$HP, "\$isPreview ? [0, ''] : ", '', 'hparts', 'hparts.preview'],
    'просмотр: часть живая' => [$HP, "(\$isPreview ? '' : \" data-sx-part", "(false ? '' : \" data-sx-part", 'hparts', 'hparts.preview'],
    'корзина: запросы у гостя' => [$HP, "        if (!\$user) {\n            return [0, ''];", "        \\Yii::\$app->db->createCommand('SELECT COUNT(*) FROM shop_order')->queryScalar();\n        if (!\$user) {\n            return [0, ''];", 'hparts', 'hparts.queries'],
    'образцы: без магазина предлагаются' => ['mcp/Examples.php', "!array_diff(\$area['needs'], array_keys(AreaPartTag::parts()))", 'true', 'hparts', 'hparts.examples'],
    'образцы: подвал отдельно' => ['mcp/Examples.php', "'also' => array_combine(\$others, array_map(\$one, \$others)),", "'also' => [],", 'hparts', 'hparts.examples'],
];
