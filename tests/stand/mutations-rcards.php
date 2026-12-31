<?php
/** Намеренные поломки места list у брендов, коллекций и разделов. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$SS = 'source/SectionSource.php';
$REF = 'shop:blocks/ReferenceSource.php';
$LC = 'shop:helpers/ListCards.php';
$SUB = 'theme:views/modules/cms/tree/_sub-catalog.php';
$MAIN = 'theme:views/modules/cms/tree/_main-catalog.php';
$COL = 'theme:views/collections/collection-list.php';
$HOME = 'theme:helpers/HomeCollections.php';

return [
    'карточки: у бренда есть раздел' => [$PS, '$section !== null && isset(self::WHOLE[$source]) and throw', 'false and throw', 'rcards', 'rcards.scope'],
    'карточки: вопрос до готового HTML стоит запроса' => [$SB, "        if (!self::hasLists()) {\n            return false;\n        }\n", '', 'rcards', 'rcards.none'],
    'карточки: раздел с фильтром в кеше' => [$SB, '$rule = $isKept ? $context->ruleOf($source, []) : null;', '$rule = $context->ruleOf($source, []);', 'rcards', 'rcards.fresh'],
    'карточки: состав не в ключе' => [$SB, "\$facts['fragments'], \$type, \$ids, \$rule->variant, array_diff_key(", "\$facts['fragments'], \$type, \$rule->variant, array_diff_key(", 'rcards', 'rcards.fresh'],
    'карточки: разделы не хранятся' => [$SB, '$rule = $isKept ? $context->ruleOf($source, []) : null;', '$rule = $isKept && $signed ? $context->ruleOf($source, []) : null;', 'rcards', 'rcards.fresh'],
    'карточки: число товаров живёт вечно' => [$SB, "\$cache->set(\$key, \$entry, \$dependency, \$entry['until']);", '$cache->set($key, $entry, $dependency);', 'rcards', 'rcards.until'],
    'карточки: срок только у списка' => [$SB, "\$until = min(\$list->until ?? PHP_INT_MAX, \$context->until() ?? PHP_INT_MAX);", '$until = PHP_INT_MAX;', 'rcards', 'rcards.until'],
    'карточки: метки разделов потеряны' => [$SB, "\$dependency = \$cache->depend([...\$rule->tags, ...\$tags, ...(\$facts['logo'] ? [DataTags::files(), DataTags::theme((int) \$site->id)] : [])]);\n                if (\$signed) {", "\$dependency = \$cache->depend(\$tags);\n                if (\$signed) {", 'rcards', 'rcards.fresh'],
    'карточки: разделы — из памяти темы' => [$SS, "\$trees = CmsTree::find()->andWhere([CmsTree::tableName().'.id' => \$ids])->select(SectionRecords::columns(\$context, self::PATHS))->indexBy('id')->all();", '$trees = array_combine($ids, $records);', 'rcards', 'rcards.fresh'],
    'карточки: порядок разделов — из базы' => [$SS, 'array_values(array_filter(array_map(fn ($id) => $trees[$id] ?? null, $ids)))', 'array_values($trees)', 'rcards', 'rcards.same'],
    'карточки: вложенные разделы потеряны' => [$SS, "if (!\$level || \$depth >= self::LEVELS ||", 'if (true || !$level || $depth >= self::LEVELS ||', 'rcards', 'rcards.same'],
    'карточки: разделы без магазина молчат' => [$SS, "?? ['off' => 'тема этого сайта разделы карточками не выводит', 'partly' => []]", "?? ['off' => null, 'partly' => []]", 'rcards', 'rcards.project'],
    'карточки: выключенный бренд выпал' => [$REF, '$ids = array_map(fn ($model) => (int)$model->id, $models);', '$models = array_values(array_filter($models, fn ($model) => $model->is_active)); $ids = array_map(fn ($model) => (int)$model->id, $models);', 'rcards', 'rcards.records'],
    'карточки: бренды читаются дважды' => ['shop:blocks/BrandSource.php', '$models ??= ShopBrand::find()->andWhere([\'id\' => $ids])->indexBy(\'id\')->all();', '$models = array_map(fn ($id) => ShopBrand::findOne($id), array_combine($ids, $ids));', 'rcards', 'rcards.queries'],
    'карточки: файл проекта не главнее' => [$LC, " && self::isStandard(\$cardFile) && SiteBlocks::hasListCard(\$source)", ' && SiteBlocks::hasListCard($source)', 'rcards', 'rcards.project'],
    'карточки: страница брендов проекта' => [$LC, "'off' => \$name ? \"страницу всех брендов выводит файл проекта \$name\" : null", "'off' => null", 'rcards', 'rcards.project'],
    'карточки: карточка напрямую принята за список' => [$LC, "'(?![\\w-])~'", "'~'", 'rcards', 'rcards.project'],
    'карточки: о сравнении проекта молчат' => [$LC, "if (\$name = \$own('modules/shop/compare/index')) {", 'if (false) {', 'rcards', 'rcards.project'],
    'карточки: о подразделах проекта молчат' => [$LC, "\$pages(\$views, 'Разделы', null);", '', 'rcards', 'rcards.project'],
    'карточки: нечего посмотреть' => ['shop:blocks/SectionLists.php', "COALESCE(NULLIF(t.view_file, ''), NULLIF(type.view_file, ''), type.code)", 'type.code', 'rcards', 'rcards.api'],
    'карточки: зовут к бренду без коллекций' => ['shop:blocks/CollectionSource.php', '->andWhere(["$element.tree_id" => (new Query)', '->andWhere(["not in", "$element.tree_id", (new Query)', 'rcards', 'rcards.api'],
    'карточки: сверяется весь справочник' => [$REF, "\$params ? \$this->directory(\$params) : ''", '$this->directory($params)', 'rcards', 'rcards.queries'],
    'карточки: о прежней теме молчат' => [$LC, "strpos(php_strip_whitespace(\$path), 'ListCards') === false) {\n            return ['off'", "false) {\n            return ['off'", 'rcards', 'rcards.project'],
    'карточки: подразделы внутри готового HTML' => [$SUB, '<?php if ($cards !== null) : ?>', '<?php if ($cards !== null && !\Yii::$app->cache->get("x") && \Yii::$app->cache->set("x", 1)) : ?>', 'rcards', 'rcards.theme'],
    'карточки: главная каталога без стилей' => [$MAIN, '<?php \skeeks\cms\themes\unifyshop\helpers\OwnCards::register($this); ?>', '', 'rcards', 'rcards.theme'],
    'карточки: состав подразделов застрял' => ['theme:helpers/SectionList.php', '(new CmsTree())->getTableCacheTagCmsSite(),', '', 'rcards', 'rcards.order'],
    'карточки: выключенный подраздел' => ['theme:helpers/SectionList.php', '$tree->getActiveChildren()', '$tree->getChildren()', 'rcards', 'rcards.theme'],
    'карточки: коллекции без обёртки подгрузки' => [$COL, "(\$cards === null ? '' : ' '.\\skeeks\\cms\\themes\\unifyshop\\helpers\\OwnCards::CSS_CLASS)", "''", 'rcards', 'rcards.collections'],
    'карточки: главная берёт коллекции без товаров' => [$HOME, "->andWhere(['exists',", "->andWhere(['not exists',", 'rcards', 'rcards.home'],
    'карточки: новые вместо популярных' => [$HOME, "->orderBy(['c.'.\$order => SORT_DESC])", "->orderBy(['c.created_at' => SORT_ASC, 'c.id' => SORT_ASC])", 'rcards', 'rcards.home'],
    'карточки: на главной не спросили о своей' => [$HOME, '$cards = ListCards::of(ListCards::COLLECTION, array_values($models), $cardFile);', '$cards = ListCards::of(ListCards::COLLECTION, array_values($models), $cardFile) ?? [];', 'rcards', 'rcards.home'],
];
