<?php
/** Намеренные поломки рабочих кнопок и закрытия 18+: файл пакета, shop: — skeeks/cms-shop. */
$PS = 'shop:blocks/ProductSource.php';
$PB = 'shop:blocks/ProductButtons.php';
$PD = 'shop:helpers/ProductCardData.php';
$SC = 'shop:components/ShopComponent.php';
$SB = 'SiteBlocks.php';
$BH = 'BlockHost.php';

return [
    'кнопки: чужой вид записи' => ['template/liquid/FieldChecker.php', "!(\$type->kind === 'object' && \$type->name === \$node::RECORD)", 'false', 'product', 'buttons.check'],
    'кнопки: без подсказки о теге' => [$SB, "in_array(\$issue->code, ['html.handler', 'element.record'], true)", 'false', 'product', 'buttons.check'],
    'кнопки: своя кнопка молча' => [$SB, 'foreach ($isScript ? [] : HtmlLexer::tokens($text) as $token)', 'foreach ([] as $token)', 'product', 'buttons.check'],
    'кнопки: своя кнопка со скриптом — ошибка' => [$SB, 'foreach ($isScript ? [] : HtmlLexer::tokens($text) as $token)', 'foreach (HtmlLexer::tokens($text) as $token)', 'product', 'buttons.check'],
    'кнопки: внутри ссылки' => [$SB, "\$token['type'] === 'open' && \$open) {", "\$token['type'] === 'open' && false) {", 'product', 'buttons.check'],
    'кнопки: фрагмент не проверен' => [$SB, '...$this->elementIssues($text, $parts, $check, ...array_map(fn (Type $type) => $type->name, array_values($types)))', '...$check->issues', 'product', 'buttons.check'],
    'кнопки: лишние поля в хранимом' => ['template/liquid/element/ElementTag.php', 'static::FIELDS === null ? $record : array_intersect_key($record, array_flip(static::FIELDS))', '$record + ["x" => mt_rand()]', 'product', 'buttons.kept'],
    'кнопки: грузится вся запись' => ['template/liquid/FieldChecker.php', "(\$node::FIELDS ?? ['*'])", "['*']", 'product', 'buttons.queries'],
    'кнопки: признак можно написать' => ['html/AuthorHtml.php', "'data-sx-element' => 1, ", '', 'product', 'buttons.escape'],
    'кнопки: не на своих местах' => [$SB, 'array_combine(array_keys($places), array_values($html))', 'array_combine(array_keys($places), array_reverse(array_values($html)))', 'product', 'buttons.html'],
    'кнопки: место осталось меткой' => [$SB, 'is_string($part) ? $host->split($part) : [$part]', '[$part]', 'product', 'buttons.html'],
    'отметки: рисуются при сборке' => [$BH, '$this->places[] = new ElementPlace($name, $record, $args);', '$this->places[] = new ElementPlace($name, $record + ["seen" => mt_rand()], $args);', 'product', 'buttons.kept'],
    'отметки: избранное вместо сравнения' => [$PD, "'compare'  => \$shopUser ? array_fill_keys(self::compareQuery(", "'compare'  => \$shopUser ? array_fill_keys(self::favoriteQuery(", 'product', 'buttons.marks'],
    'отметки: всем одни' => [$PS, '$this->marks ??= ProductCardData::visitorMarks(\Yii::$app->shop)', '$this->marks ??= (static function () { static $all; return $all ??= ProductCardData::visitorMarks(\Yii::$app->shop); })()', 'product', 'buttons.marks'],
    'отметки: запрос на каждый блок' => [$PS, '$this->marks ??= ProductCardData', '$this->marks = ProductCardData', 'product', 'buttons.queries'],
    'отметки: гостю без корзины — запрос' => [$SC, 'return $this->_shopUser->isNewRecord ? null : $this->_shopUser;', 'return $this->_shopUser;', 'product', 'buttons.queries'],
    'отметки: вошедшему заводят корзину' => [$SC, "return \$id ? \$this->getShopUser() : \$this->_shopUser = ShopUser::findOne(['cms_user_id' => \\Yii::\$app->user->id, 'cms_site_id' => \\Yii::\$app->skeeks->site->id]);", 'return $this->getShopUser();', 'product', 'buttons.queries'],
    'отметки: с другого сайта' => [$SC, ", 'cms_site_id' => \\Yii::\$app->skeeks->site->id]);", ']);', 'product', 'buttons.queries'],
    'кнопка: корзина там, где «подробнее»' => [$PB, "\$isCart = \$item['action'] === ProductCard::ACTION_CART;", '$isCart = true;', 'product', 'buttons.html'],
    'кнопка: адрес не товара' => [$PB, "'href'       => \$item['url'],", "'href'       => '#',", 'product', 'buttons.html'],
    'кнопка: подпись без экранирования' => [$PB, "return str_replace('[', '&#91;', Html::encode(\$text));", 'return $text;', 'product', 'buttons.escape'],
    'кнопка: прежняя разметка в подписи' => [$PB, "return str_replace('[', '&#91;', Html::encode(\$text));", 'return Html::encode($text);', 'product', 'buttons.escape'],
    'кнопка: состояние без aria' => [$PB, "'aria-pressed' => \$isOn ? 'true' : 'false',", "'aria-pressed' => 'false',", 'product', 'buttons.marks'],
    'просмотр: кнопки живые' => [$PB, 'return $isPreview ? [', 'return false ? [', 'product', 'buttons.preview'],
    'просмотр: отметки сотрудника' => [$PS, '$isMark && $preview === null ? ', '$isMark ? ', 'product', 'buttons.preview'],
    'просмотр: скрипт подключён' => [$PS, 'if ($preview === null && ($view', 'if (($view', 'product', 'buttons.preview'],
    'просмотр через API: не назван' => [$SB, '($this->isolated ? self::PREVIEW : null)', 'null', 'product', 'buttons.preview'],
    'скрипт: не подключён' => [$PB, 'ProductButtonsAsset::register($view);', '', 'product', 'buttons.script'],
    'скрипт: магазин остался без своего' => [$PB, 'isset($view->assetBundles[ProductButtonsAsset::class]) && ShopGlobalWidget::widget();', 'ShopGlobalWidget::widget();', 'product', 'buttons.script'],
    'скрипт: без темы магазина страница падает' => ['shop:models/ShopOrder.php', 'catch (\yii\base\ViewNotFoundException $e)', 'catch (\yii\base\InvalidRouteException $e)', 'product', 'buttons.script'],
    '18+: закрытия нет' => [$PS, "if (\$html = \\Yii::\$app->adult->renderBlocked(\$model)) {", 'if (false) {', 'product', 'buttons.closed'],
    '18+: закрытие на соседнем товаре' => [$PS, '$covers[$i] = ', '$covers[$i + 1] = ', 'product', 'buttons.closed'],
    '18+: закрытие в строке таблицы' => ['html/Markup.php', 'if ($roots && !array_diff_key(array_flip(array_column($roots, 0)), self::NO_WRAP)) {', 'if (false) {', 'product', 'buttons.closed'],
    '18+: закрытие внутри картинки' => ['html/Markup.php', '&& !$roots[0][2] && ', '&& ', 'product', 'buttons.closed'],
    '18+: признак можно написать' => ['html/AuthorHtml.php', ", 'data-sx-closed' => 1]", ']', 'product', 'buttons.closed'],
];
