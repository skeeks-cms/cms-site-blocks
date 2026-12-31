<?php
/** Намеренные поломки места list: своя карточка товара в списках темы. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$VS = 'services/ViewStore.php';
$PRD = 'shop:blocks/ProductSource.php';
$PLC = 'shop:helpers/ProductListCards.php';

return [
    'списки: лишний запрос на каждой странице' => [$SB, "return \$blocks?->placeDrafts || PlaceStore::hasLists((int) \$site->id, \\Yii::\$app->cache) ? ", 'return true ? ', 'cards', 'cards.none'],
    'списки: на быстром сайте' => [$SB, "if (!\$records || !\$site || !self::areListsEnabled()) {", 'if (!$records || !$site) {', 'cards', 'cards.off'],
    'списки: назначение на быстром сайте' => [$PS, "SiteBlocks::areListsEnabled() || throw new BlockError('lists_off'", "true || throw new BlockError('lists_off'", 'cards', 'cards.off'],
    'списки: поиск в кеше' => [$SB, "\$signed = \$isKept && \$source instanceof SignedSource ? \$source : null;", "\$signed = \$source instanceof SignedSource ? \$source : null;", 'cards', 'cards.kept'],
    'списки: подпись не сверяется' => [$SB, "if (\$entry && \$entry['signature'] !== \$signed->signature(\$ids, [], \$context)) {", 'if (false) {', 'cards', 'cards.kept'],
    'списки: состав не в ключе' => [$SB, "\$facts['fragments'], \$type, \$ids, \$rule->variant, array_diff_key(", "\$facts['fragments'], \$type, \$rule->variant, array_diff_key(", 'cards', 'cards.kept'],
    'списки: набор цен не в ключе' => [$SB, "\$type, \$ids, \$rule->variant, array_diff_key(", "\$type, \$ids, array_diff_key(", 'cards', 'cards.variant'],
    'списки: чужая карточка под подписью' => [$SB, '$signed->loadIds($ids, [], $context), $ids, $variables', '$signed->loadRecords($this->seen, $context), $ids, $variables', 'cards', 'cards.snapshot', ['private function buildCards(string $type, array $view, array $records, CmsSite $site, CurrentPage $page, bool $isKept): array'."\n    {" => 'private array $seen = [];'."\n".'    private function buildCards(string $type, array $view, array $records, CmsSite $site, CurrentPage $page, bool $isKept): array'."\n    {\n        \$this->seen = \$records;"]],
    'списки: места раздела нет' => [$PS, "return self::nearest(array_filter(\$rows, fn (\$row) => \$row['place'] === self::LIST.\$source), \$treeIds, 'card');", "return self::nearest(array_filter(\$rows, fn (\$row) => \$row['place'] === self::LIST.\$source), [], 'card');", 'cards', 'cards.place'],
    'списки: берут место блоков' => [$PS, "\$row['place'] === self::LIST.\$source), \$treeIds, 'card')", "true), \$treeIds, 'card')", 'cards', 'cards.place', ["return [...array_keys(self::AREAS), ...self::lists()];" => "return [...array_keys(self::AREAS), ...self::lists(), 'block.product'];"]],
    'списки: выключенный шаблон — общий' => [$PS, "if (\$row['view']['purpose'] === \$purpose && ", "if (\$row['view']['active'] && \$row['view']['purpose'] === \$purpose && ", 'cards', 'cards.place'],
    'списки: след ошибки' => [$SB, "\$before === null or \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$this->logList(", "\$this->attach();\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$this->logList(", 'cards', 'cards.whole'],
    'списки: стили только показанных фрагментов' => [$SB, "array_map('strval', array_keys(\$facts['fragments'])), \$context->site);", "array_map('strval', array_keys(\$fragments)), \$context->site);", 'cards', 'cards.files'],
    'списки: скрипт обёртки' => [$SB, "\$this->files(\$view, ['js' => ''] + \$parts, ", "\$this->files(\$view, \$parts, ", 'cards', 'cards.files'],
    'списки: карточки нет' => [$SB, "if (trim(\$item) === '') {\n            return [new Issue('list.item'", "if (false) {\n            return [new Issue('list.item'", 'cards', 'cards.check'],
    'списки: блок в карточке' => [$SB, "if (\$blocks->blocks) {\n            return [new Issue('list.block'", "if (false) {\n            return [new Issue('list.block'", 'cards', 'cards.check'],
    'списки: незакрытый тег' => [$SB, "if (\$error = (new SectionHtml(\$sample, false))->error) {", 'if (false) {', 'cards', 'cards.check'],
    'списки: публикация назначенного без проверки' => [$VS, "return \$issues || !\$isListed && !\$this->places()->isListed((int) \$view->id) ? ", 'return $issues || !$isListed ? ', 'cards', 'cards.check'],
    'списки: не тот источник' => [$PS, "\$view->source === \$list && \$view->purpose === 'card' || throw", 'true || throw', 'cards', 'cards.check'],
    'списки: скрипт мимо права' => [$PS, "if (\$content !== null || \$area !== null || \$list !== null) {", 'if ($content !== null || $area !== null) {', 'cards', 'cards.scripts'],
    'списки: скрипт обёртки требует права' => [$PS, '$this->scriptsOf([$code], $list === null)', '$this->scriptsOf([$code])', 'cards', 'cards.scripts'],
    'списки: расход из блоков страницы' => [$SB, '$this->page = $this->lists ??= new Budget($this->listLimits);', '', 'cards', 'cards.budget'],
    'списки: своего предела нет' => [$SB, '$this->page = $this->lists ??= new Budget($this->listLimits);', '$this->page = $this->lists ??= new Budget(new Limits(steps: PHP_INT_MAX));', 'cards', 'cards.budget'],
    'списки: закрытие 18+ потеряно' => [$SB, "\$covered = isset(\$list->covers[\$i]) ? Markup::cover(trim(\$html), \$list->covers[\$i]) : null;", '$covered = null;', 'cards', 'cards.adult'],
    'списки: просмотр кладёт в кеш' => [$SB, '$isKept && !$this->isolated && !$this->drafts && !$this->placeDrafts)', '$isKept)', 'cards', 'cards.preview', ["return \$this->store ??= \$this->isolated || \$this->drafts ? new ArrayCache : \\Yii::\$app->cache;" => "return \$this->store ??= \\Yii::\$app->cache;"]],
    'списки: API не знает места' => ['mcp/PlaceService.php', "(PlaceStore::listOf(\$row) !== null ? 'list' : ", "(false ? 'list' : ", 'cards', 'cards.api'],
    'списки: не видно, где сменится' => ['page/ListEffect.php', "'where' => \$tree ? ", "'where' => true ? ", 'cards', 'cards.api'],
    'списки: ошибка не помнится' => [$SB, "\$cache->set(\$errorKey, [\$error->issueCode, \$error->getMessage()], \$cache->depend([DataTags::schema(), ...\$tags]), null, \$this->errorDuration);\n            throw \$error;\n        }\n        \$drawn", "throw \$error;\n        }\n        \$drawn", 'cards', 'cards.whole'],
    'списки: выключенный товар выпал' => [$PRD, "return new ItemList(\$this->rows(\$models, \$uses, (bool)\$isImage, \$context), array_map(", "\$models = array_values(array_filter(\$models, fn (\$model) => \$model->active === 'Y')); return new ItemList(\$this->rows(\$models, \$uses, (bool)\$isImage, \$context), array_map(", 'cards', 'cards.records'],
    'списки: блок без view берёт их место' => [$PS, "str_starts_with(\$key['place'], self::BLOCK) ? substr", "true ? substr", 'cards', 'cards.api'],
    'списки: файл проекта не главнее' => [$PLC, '|| !self::isStandard($cardFile)', '', 'cards', 'cards.project'],
    'списки: о карточке проекта молчат' => [$PLC, "if (\$path = \$own('products/product-list-item')) {", 'if (false) {', 'cards', 'cards.project'],
    'списки: комментарий принят за вызов' => [$PLC, 'strpos(php_strip_whitespace($path), $text)', 'strpos(file_get_contents($path), $text)', 'cards', 'cards.project'],
    'списки: о слайдере проекта молчат' => [$PLC, "if (basename(\$rail) !== 'products-stick.php' && ", 'if (false && ', 'cards', 'cards.project'],
    'списки: скрипт 18+ пропал' => [$SB, "\$record instanceof CmsContentElement && \\Yii::\$app->has('adult') and", 'false and', 'cards', 'cards.whole'],
    'списки: чужие свойства молча пусты' => [$PRD, "if (in_array('props', \$uses, true) && array_diff(", 'if (false && array_diff(', 'cards', 'cards.content'],
];
