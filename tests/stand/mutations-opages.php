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
$BS = 'shop:blocks/BrandSections.php';
$CF = 'shop:blocks/CollectionFeatures.php';
$CP = 'shop:blocks/CollectionPages.php';
$SP = 'shop:blocks/ShownProducts.php';
$CUR = 'source/CurrentPage.php';

return [
    'страницы: отбор коллекции теряется в адресе' => ['theme:helpers/CollectionPage.php', "\$canUrl->ADDimportant_pname('f');", '', 'opages', 'opages.filter_address'],
    'страницы: канонический адрес выключен' => ['theme:helpers/CollectionPage.php', 'if ($canUrl = \\Yii::$app->seo->canUrl) {', '$canUrl = \\Yii::$app->seo->canUrl; if (true) {', 'opages', 'opages.filter_address'],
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
    'страницы: каталог проекта без предупреждения' => [$RP, "(\$file = OwnPages::projectView(\$this->code(), \$theme, '_catalog')) !== null", 'false', 'opages', 'opages.warnings'],
    'страницы: образец не назван' => ['mcp/ViewService.php', "SiteBlocks::arePagesEnabled() && \$this->blocks()->pageSource(\$code) ? Examples::pages(\$code) : []", 'false ? [] : []', 'opages', 'opages.examples'],
    'страницы: образец без своих блоков' => ['mcp/Examples.php', "'views' => ['page-collections' => 'collection', 'page-products' => 'product'], 'fragments'", "'views' => ['page-collections' => 'collection'], 'fragments'", 'opages', 'opages.examples'],
    'страницы: код проекта без предупреждения' => [$OP, 'return $owner === $standard ? null : $owner;', 'return null;', 'opages', 'opages.warnings'],
    'страницы: свои посчитаны среди общих' => [$PE, "andWhere(['not in', \"\$table.id\", \$own]);", "andWhere([]);", 'opages', 'opages.api'],
    'страницы: чужие записи в счёте' => [$RP, "->andWhere(\$ids ? new Expression(\"\$table.id IN (\".implode(',', \$ids).')') : '0=1')", '', 'opages', 'opages.api'],
    'страницы: просмотр выключенной' => ['mcp/ViewService.php', 'return $record && $record->is_active ? $record', 'return $record ? $record', 'opages', 'opages.api'],
    'страницы: скрипт без права' => [$PS, "            } elseif (\$page !== null) {\n                \$view = \$this->recordPageFor(", "            } elseif (\$page !== null) {\n                \$view = false && \$this->recordPageFor(", 'opages', 'opages.sets'],
    'поля страницы: просмотр создаёт фильтры' => [$BS, '($isShown ? self::create($brand, $tree) : null)', 'self::create($brand, $tree)', 'opages', 'opages.sections'],
    'поля страницы: фильтры не создаются' => [$BS, '($isShown ? self::create($brand, $tree) : null)', 'null', 'opages', 'opages.sections'],
    'поля страницы: фильтр на раздел отдельным запросом' => [$BS, '$filters[(int)$tree->id] ??', '(self::saved($brand, [(int)$tree->id])[(int)$tree->id] ?? null) ??', 'opages', 'opages.sections'],
    'поля страницы: сбой ссылки роняет страницу' => [$BS, '            $error = $e->getMessage();', '            throw $e;', 'opages', 'opages.sections'],
    'поля страницы: созданный рядом потерян' => [$BS, 'if ($filter = self::saved($brand, [(int)$tree->id])[(int)$tree->id] ?? null) {', 'if (false) {', 'opages', 'opages.sections'],
    'поля страницы: заголовок фильтра забыт' => [$BS, '$title = $filter ? (string)$filter->seoName :', '$title =  false ? "" :', 'opages', 'opages.sections'],
    'поля страницы: картинка фильтра забыта' => [$BS, '$files[(int)$filter?->cms_image_id] ?? $files[(int)$tree->image_id]', '$files[(int)$tree->image_id]', 'opages', 'opages.sections'],
    'поля страницы: неназванное считается' => [$RP, '$item[$name] = $context->uses($name) ? $value() : null;', '$item[$name] = $value();', 'opages', 'opages.sections'],
    'поля страницы: характеристики считаются всегда' => [$RP, '$item[$name] = $context->uses($name) ? $value() : null;', '$item[$name] = $value();', 'opages', 'opages.features'],
    'поля страницы: артикулы выведены' => [$CF, "['collection', 'sku']", "['collection']", 'opages', 'opages.features'],
    'поля страницы: характеристика без значения' => [$CF, '$list && $rows[] =', '$rows[] =', 'opages', 'opages.features'],
    'поля страницы: значение с тегами' => [$CF, "strpbrk((string)\$value, '<&') === false ?", 'true ?', 'opages', 'opages.features'],
    'поля страницы: единица потеряна' => [$CF, "implode(', ', \$list).(\$unit === '' ? '' : \" \$unit\")", "implode(', ', \$list)", 'opages', 'opages.features'],
    'поля страницы: чужие товары в характеристиках' => ['shop:helpers/CatalogProducts.php', "->andWhere(['collections.id' => \$collectionId])", '', 'opages', 'opages.features'],
    'поля страницы: цена без скидки покупателя' => ['shop:helpers/ListSummary.php', '$money = clone $card->getPriceMoney();', '$money = clone ($card->getOldPriceMoney() ?: $card->getPriceMoney());', 'opages', 'opages.min_price'],
    'поля страницы: цена в общем кеше' => [$CP, "'min_price' => fn () => self::minPrice(\$record)", "'min_price' => fn () => \\Yii::\$app->cache->getOrSet(['op-min', \$record->id], fn () => self::minPrice(\$record))", 'opages', 'opages.min_price'],
    'поля страницы: совет о ссылках разделов' => [$RP, 'foreach ($this->moreAdvice() as $name => $text) {', 'foreach ([] as $name => $text) {', 'opages', 'opages.parts'],
    'current: бренд коллекции не назван' => [$CP, "return \$source === 'brand' ?", "return \$source === 'нет' ?", 'opages', 'opages.current'],
    'current: выключенный бренд коллекции' => [$CP, '$record->brand && $record->brand->is_active ?', '$record->brand ?', 'opages', 'opages.current'],
    'current: без бренда — весь магазин' => ['shop:blocks/ProductSource.php', "if (isset(\$params['brand'])) {", "if (!empty(\$params['brand'])) {", 'opages', 'opages.current'],
    'current: у коллекций без бренда — все' => ['shop:blocks/CollectionSource.php', "        if (isset(\$params['brand'])) {\n            \$query", "        if (!empty(\$params['brand'])) {\n            \$query", 'opages', 'opages.current'],
    'current: номер принят за код' => [$SP, 'if (is_int($ref)) {', 'if (false) {', 'opages', 'opages.current'],
    'current: открытая коллекция не исключена' => ['shop:blocks/ReferenceSource.php', "\$id === 'current' ? (int)ShownProducts::opened(\$this->words()[0], \$context) : \$id", "\$id === 'current' ? 0 : \$id", 'opages', 'opages.current'],
    'current: страницы брендов на один ключ' => [$CUR, "(\$this->element ?? \$this->record)?->id", '$this->element?->id', 'opages', 'opages.current'],
    'current: страница неизвестна' => [$CUR, "if (\$kind === 'other' && \$controller) {", 'if (false) {', 'opages', 'opages.current'],
    'current: имени у страницы нет' => [$CUR, "\$record = \$this->record ?? (", '$record = (', 'opages', 'opages.current'],
    'current: на чужой странице без отказа' => [$SB, "\$page->idOf(\$name) ?? throw new BlockError('current.missing', self::notOpened(\$name, \$param))", '$page->idOf($name) ?? 0', 'opages', 'opages.current'],
    'current: бренд и его коллекция — разные куски' => [$SB, "(string) (\$page->section?->id ?? throw new BlockError('current.missing', \"Параметр \$name=\\\"current\\\": на этой странице нет открытого раздела\"));\n            } elseif (", "(string) (\$page->section?->id ?? throw new BlockError('current.missing', \"Параметр \$name=\\\"current\\\": на этой странице нет открытого раздела\"));\n            } elseif ((\$matters = true) && ", 'opages', 'opages.current'],
    'current: просмотр не знает страницы' => ['mcp/ViewService.php', ': CurrentPage::owned($source, $blocks->pageSource($source), $record);', ': null;', 'opages', 'opages.current.places'],
    'current: до публикации не сказано' => [$SB, '!in_array($of, $param->pages, true)) {', 'false) {', 'opages', 'opages.current.places'],
    'current: шапке отказано' => [$SB, "(\$of === null ? null : \$this->currentProblem(\$tag, \$of))", "\$this->currentProblem(\$tag, (string) \$of)", 'opages', 'opages.current.places'],
];
