<?php
/** Намеренные поломки своей страницы бренда и коллекции. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$VS = 'services/ViewStore.php';
$PE = 'page/PageEffect.php';
$RP = 'shop:blocks/RecordPages.php';
$OP = 'shop:helpers/OwnPages.php';
$TP = 'shop:blocks/ThemePage.php';
$BASE = 'theme:helpers/RecordPage.php';
$BRAND = 'theme:helpers/BrandPage.php';

return [
    'страницы: сайт без мест платит' => [$SB, "return \$blocks?->placeDrafts || PlaceStore::hasPages((int) \$site->id, \\Yii::\$app->cache) ? \\Yii::\$app->get('siteBlocks')->ownPage(\$source, \$model) : null;", "return \\Yii::\$app->get('siteBlocks')->ownPage(\$source, \$model);", 'opages', 'opages.none'],
    'страницы: черновик места не виден' => [$SB, "return \$blocks?->placeDrafts || PlaceStore::hasPages((int) \$site->id, \\Yii::\$app->cache) ? \\Yii::\$app->get('siteBlocks')->ownPage(\$source, \$model) : null;", "return \\Yii::\$app->get('siteBlocks')->ownPage(\$source, \$model, \$blocks?->placeDrafts ? [] : null);", 'opages', 'opages.sets'],
    'страницы: выключатель не действует' => [$SB, "if (!\$site || !self::arePagesEnabled() || !isset(PlaceStore::PAGES[\$source])) {", 'if (!$site) {', 'opages', 'opages.switch'],
    'страницы: общий главнее своего' => [$PS, "if (\$row['scope_type'] === 'record' && \$row['scope_id'] === \$id) {", 'if (false) {', 'opages', 'opages.choose'],
    'страницы: чужая запись' => [$PS, "if (\$row['scope_type'] === 'record' && \$row['scope_id'] === \$id) {", "if (\$row['scope_type'] === 'record') {", 'opages', 'opages.api'],
    'страницы: сломанный заменён общим' => [$PS, "                return \$row['view'];\n            }\n            \$row['scope_type'] === '' and", "                if (\$row['view']['active']) { return \$row['view']; }\n            }\n            \$row['scope_type'] === '' and", 'opages', 'opages.choose'],
    'страницы: все места запросом' => [$PS, "\$this->rows(['and', ['p.place' => self::RECORD.\$source], ['or', ['p.scope_type' => '', 'p.scope_id' => 0], ['p.scope_type' => 'record', 'p.scope_id' => \$id]]])", "\$this->rows(['p.place' => 'page.brand'])", 'opages', 'opages.choose'],
    'страницы: шаблон чужого источника' => [$PS, "\$view->purpose === 'page' && \$view->source === \$page ||", "\$view->purpose === 'page' ||", 'opages', 'opages.refusals'],
    'страницы: шаблон бренда у записей' => [$PS, "            \$view->source === 'content' || throw new BlockError('view.source'", "            true || throw new BlockError('view.source'", 'opages', 'opages.refusals'],
    'страницы: неизвестный источник' => [$PS, "\$owner || throw new BlockError('place.page', self::noPages(\$source));", '', 'opages', 'opages.refusals'],
    'страницы: одинаковые коды' => [$RP, 'if (count($found) > 1) {', 'if (false) {', 'opages', 'opages.refusals'],
    'страницы: номер главнее кода' => [$RP, "mb_strtolower((string)\$row['code']) === mb_strtolower(\$ref)", "(string)\$row['id'] === \$ref", 'opages', 'opages.refusals'],
    'страницы: часть в чужом шаблоне' => ['template/liquid/element/PartTag.php', "'schema' => ['type' => ['article', 'news']]];", "'schema' => ['type' => ['article', 'news']], 'catalog' => []];", 'opages', 'opages.parts'],
    'страницы: каталог в ссылке и форме' => ['template/liquid/element/RecordPartTag.php', "\$this->part === 'catalog' ?", 'false ?', 'opages', 'opages.parts'],
    'страницы: каталог дважды' => ['template/liquid/SafetyPass.php', "\$this->fail(new TemplateError('part.twice'", "\$_ = (new TemplateError('part.twice'", 'opages', 'opages.parts'],
    'страницы: тема без каталога молчит' => [$RP, "return in_array('catalog', \$check->parts, true) && (", 'return false && (', 'opages', 'opages.parts'],
    'страницы: совет о h1' => [$RP, "stripos(\$sample, '<h1') !== false", 'true', 'opages', 'opages.parts'],
    'страницы: совет о разметке' => [$RP, "if (!in_array('schema', \$check->parts, true)) {", 'if (false) {', 'opages', 'opages.parts'],
    'страницы: разметка раньше каталога' => [$BASE, "\$items = (array)ArrayHelper::getValue(\$this->view->params, 'sxCatalogLdItems', []);", '$items = [];', 'opages', 'opages.page'],
    'страницы: метка на странице' => [$SB, '$html = $themed ? strtr($html, $themed) : $html;', '', 'opages', 'opages.page'],
    'страницы: noindex потерян' => [$BRAND, 'if (!$this->totalOffers) {', 'if (false) {', 'opages', 'opages.page'],
    'страницы: крошек нет' => [$TP, '$this->page && $this->page->head();', '$this->page && $this->page->total;', 'opages', 'opages.page'],
    'страницы: товары коллекции не в разметке' => [$BASE, "            \$this->collectItems();\n", '', 'opages', 'opages.page'],
    'страницы: крошки остались' => [$SB, "\$before['path'] === null or \\Yii::\$app->breadcrumbs->parts = \$before['path'];", '', 'opages', 'opages.clean'],
    'страницы: следы остались' => [$SB, "\$before === null or \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$this->recordPage =", "\$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$this->recordPage =", 'opages', 'opages.clean'],
    'страницы: без каталога — пустое место' => [$TP, "throw new BlockError('part.catalog', 'Часть «catalog» не вышла: '", "'' . ('Часть «catalog» не вышла: '", 'opages', 'opages.clean'],
    'страницы: описание с кнопкой чистится' => [$RP, 'return (string)$record->description_full;', "return strip_tags((string)\$record->description_full, '<p>');", 'opages', 'opages.item'],
    'страницы: поле с кнопкой как есть' => [$RP, "\$context->uses('text') ? \$context->html(\$record->description_full) : null", '$record->description_full', 'opages', 'opages.item'],
    'страницы: каталог в общем кеше' => [$SB, "\$themed[\$marks[\$name]] = \$isShown ? \$opened->part(new PagePart(\$name, \$args)) : '';", "\$themed[\$marks[\$name]] = \\Yii::\$app->cache->getOrSet(['op-x', \$name, \$model->id], fn () => \$opened->part(new PagePart(\$name, \$args)));", 'opages', 'opages.private'],
    'страницы: выключенная без предупреждения' => [$RP, 'if ($record && !$record->is_active) {', 'if (false) {', 'opages', 'opages.warnings'],
    'страницы: файл проекта без предупреждения' => [$RP, 'if (($file = OwnPages::projectView($this->code(), $theme)) !== null) {', 'if (false) {', 'opages', 'opages.warnings'],
    'страницы: код проекта без предупреждения' => [$OP, 'return $owner === $standard ? null : $owner;', 'return null;', 'opages', 'opages.warnings'],
    'страницы: свои посчитаны среди общих' => [$PE, "andWhere(['not in', \"\$table.id\", \$own]);", "andWhere([]);", 'opages', 'opages.api'],
    'страницы: чужие записи в счёте' => [$RP, "->andWhere(\$ids ? new Expression(\"\$table.id IN (\".implode(',', \$ids).')') : '0=1')", '', 'opages', 'opages.api'],
    'страницы: просмотр выключенной' => ['mcp/ViewService.php', 'return $record && $record->is_active ? $record', 'return $record ? $record', 'opages', 'opages.api'],
    'страницы: скрипт без права' => [$PS, "            if (\$page !== null) {\n                \$view = \$this->recordPageFor(", "            if (\$page !== null) {\n                \$view = false && \$this->recordPageFor(", 'opages', 'opages.sets'],
];
