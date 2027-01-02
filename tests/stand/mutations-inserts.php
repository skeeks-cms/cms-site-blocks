<?php
/** Намеренные поломки вставок в штатные страницы и перечня своих полей. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$IO = 'services/InsertOptions.php';
$IS = 'source/InsertSource.php';
$PL = 'mcp/PlaceService.php';
$PR = 'source/Properties.php';
$SI = 'shop:blocks/ShopInserts.php';
$PI = 'shop:helpers/PageInserts.php';

return [
    'вставки: сайт без них платит' => [$SB, 'return $has ? \\Yii::$app->get(', 'return true ? \\Yii::$app->get(', 'inserts', 'inserts.none'],
    'вставки: порядок забыт' => [$PS, "usort(\$result, fn (\$a, \$b) => [\$a['options']->order, \$a['id']] <=> [\$b['options']->order, \$b['id']]);", '', 'inserts', 'inserts.order'],
    'вставки: повтор пишет историю' => [$PS, ' && self::optionsOf($place) === $options : !$place', ' && $options === null : !$place', 'inserts', 'inserts.order'],
    'вставки: новые условия приняты за прежние' => [$PS, ' && self::optionsOf($place) === $options : !$place', ' : !$place', 'inserts', 'inserts.when'],
    'вставки: срок не сверяется' => [$SB, '!$options->isOpen($this->at ?? time()) || $isFiltered', '$isFiltered', 'inserts', 'inserts.dates'],
    'вставки: срок по поясу приложения' => [$IO, 'Period::includes($this->from, $this->until, Period::now($now))', "Period::includes(\$this->from, \$this->until, date('Y-m-d H:i', \$now))", 'inserts', 'inserts.dates'],
    'вставки: условие одно из' => [$SI, "            if (!\$isMet) {\n                return false;\n            }\n        }\n\n        return true;", "            if (\$isMet) {\n                return true;\n            }\n        }\n\n        return !\$when;", 'inserts', 'inserts.when'],
    'вставки: раздел без подразделов' => [$SI, "\$tree ? array_map('intval', explode('/', (string)\$tree->pids)) : []", '$tree ? [(int)$tree->id] : []', 'inserts', 'inserts.when'],
    'вставки: бренд не спрошен' => [$SI, 'in_array($this->brand($product, $main, $context), $values, true)', 'true', 'inserts', 'inserts.when'],
    'вставки: наличие не спрошено' => [$SI, "\$name === 'stock' => \$product && in_array(", "\$name === 'stock' => \$product || in_array(", 'inserts', 'inserts.when'],
    'вставки: удалённое поле роняет соседей' => [$SI, '$isMet = false; // поля больше нет', 'throw $error; // поля больше нет', 'inserts', 'inserts.gone'],
    'вставки: об удалённом разделе молчат' => [$SI, "\$problem ??= \$found ? null : 'раздела '", "\$problem ??= true ? null : 'раздела '", 'inserts', 'inserts.gone'],
    'вставки: об удалённом поле молчат' => [$SI, '$problem ??= $error->getMessage();', '', 'inserts', 'inserts.gone'],
    'вставки: выключенный бренд не назван' => [$SI, 'fn ($brand) => $brand->is_active) ? null', 'fn ($brand) => true) ? null', 'inserts', 'inserts.gone'],
    'вставки: опечатка в значении принята' => [$SI, 'if ($code !== false && ', 'if (false && ', 'inserts', 'inserts.refuse'],
    'вставки: значения не в ключе' => [$IS, 'return new CacheRule([], $this->print);', 'return new CacheRule([]);', 'inserts', 'inserts.cache'],
    'вставки: цена одна на всех' => [$IS, 'return new CacheRule([], $this->print);', 'return new CacheRule([]);', 'inserts', 'inserts.price'],
    'вставки: товар один на всех' => [$IS, 'return new CacheRule([], $this->print);', 'return new CacheRule([]);', 'inserts', 'inserts.item'],
    'вставки: отпечаток без полей' => [$SB, "str_starts_with(\$use, 'item'))));\n    }", "str_starts_with(\$use, 'nothing'))));\n    }", 'inserts', 'inserts.cache', ["array_diff(\$uses, \$all) ?" => 'false ?']],
    'вставки: шаблон без полей товара считает цену' => [$SB, "if (\$records && (\$uses = array_values(array_filter(\$facts['uses'], fn (\$use) => str_starts_with(\$use, 'item'))))) {", "if (\$records && (\$uses = ['item.price'])) {", 'inserts', 'inserts.plain'],
    'вставки: незакрытый тег дошёл' => [$SB, "            if (\$problem) {\n                throw new BlockError('insert.html'", "            if (false) {\n                throw new BlockError('insert.html'", 'inserts', 'inserts.broken'],
    'вставки: от сломанной остались стили' => [$SB, "        } catch (\\Throwable \$error) {\n            \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$message =", "        } catch (\\Throwable \$error) {\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$message =", 'inserts', 'inserts.broken'],
    'вставки: счёт блоков общий со страницей' => [$SB, "            \$this->count = 0;\n            \$this->blockLimit = \$this->maxAreaBlocks;\n            if (", '            if (', 'inserts', 'inserts.blocks'],
    'вставки: окно с формой слишком глубоко' => [$SB, "+ \$view, [], '', false, \$context, 0);", "+ \$view, [], '', false, \$context, 1);", 'inserts', 'inserts.blocks'],
    'вставки: ссылка открывается в колонке' => [$SB, "(\$about['isReloaded'] ?? false) ? self::ownLinks(\$html) : \$html", '$html', 'inserts', 'inserts.pjax'],
    'вставки: о новой разметке молчат' => [$SB, "\$shown && (\$about['isReloaded'] ?? false) and", 'false and', 'inserts', 'inserts.pjax'],
    'вставки: скрипт без отметки' => ['js/PageScript.php', 'if(done[$key]){return}', '', 'inserts', 'inserts.pjax'],
    'вставки: реклама при фильтре' => [$SB, '$isFiltered && !$options->withFilter', 'false', 'inserts', 'inserts.catalog'],
    'вставки: порядок принят за фильтр' => [$PI, "['s' => 1, 'a' => 1, ", "['a' => 1, ", 'inserts', 'inserts.catalog'],
    'вставки: пустая цена принята за фильтр' => [$PI, "\$value !== '' && ", '', 'inserts', 'inserts.catalog'],
    'вставки: реклама на второй странице' => [$PI, "foreach (\$isFirst ? SiteBlocks::inserts", 'foreach (true ? SiteBlocks::inserts', 'inserts', 'inserts.catalog'],
    'вставки: карточек меньше — рекламы нет' => [$PI, "min(\$insert['after'], \$count) - 1", "\$insert['after'] - 1", 'inserts', 'inserts.catalog'],
    'вставки: реклама в поиске' => [$PI, '!in_array($controller->route, self::CATALOGS, true)', 'false', 'inserts', 'inserts.catalog'],
    'вставки: у каждого списка свои' => [$PI, "\$view->params['sxInserts'] = true;", '', 'inserts', 'inserts.catalog'],
    'вставки: прежнее забыто' => [$PL, 'InsertOptions::changed($was?->is_active ?', 'InsertOptions::changed(false ?', 'inserts', 'inserts.partial'],
    'вставки: вспомнилось выключенное' => [$PL, 'InsertOptions::changed($was?->is_active ?', 'InsertOptions::changed($was ?', 'inserts', 'inserts.partial'],
    'вставки: возврат без условий' => [$PS, "\$place->hasAttribute('options') and \$place->options = \$version?->options;", "\$place->hasAttribute('options') && \$version?->options && !\$place->options and \$place->options = \$version->options;", 'inserts', 'inserts.set'],
    'вставки: черновик виден на сайте' => [$PS, '"IF(p.id IN ($drafted), d.options, p.options)"', '"p.options"', 'inserts', 'inserts.set'],
    'вставки: права на скрипт не спросили' => [$PS, "if (self::insertOf(\$key) !== null) {\n                \$code =", "if (self::insertOf(\$key) !== null) {\n                \$code = null and", 'inserts', 'inserts.scripts'],
    'вставки: поля товара в каталоге' => [$PS, "\$view->source === '' || \$view->source === \$about['source'] ||", 'true ||', 'inserts', 'inserts.refuse'],
    'вставки: item без записи' => [$SB, "if (\$sourceCode === '' && Pcre::match(", 'if (false && Pcre::match(', 'inserts', 'inserts.check'],
    'вставки: выключены не везде' => [$SB, "['siteBlocks']['inserts'] ??", "['siteBlocks']['nothing'] ??", 'inserts', 'inserts.off'],
    'вставки: точки на телефоне нет' => ['theme:views/modules/cms/content-element/product/mobile.php', "PageInserts::html('product-price', \$model)", "\strval('')", 'inserts', 'inserts.theme'],
    'вставки: рекламы в сетке нет' => ['theme:views/products/product-list.php', "'afterItem'    => \$inserts['after'],", '', 'inserts', 'inserts.theme'],
    'вставки: под списком пусто' => ['theme:views/products/product-list.php', "<?= \$inserts['bottom']; ?>", '', 'inserts', 'inserts.theme'],
    'вставки: реклама считается товаром' => [$PI, "const AD_CLASS = 'sx-insert-card';", "const AD_CLASS = 'sx-insert-card sx-product-card-wrapper';", 'inserts', 'inserts.theme'],
    'вставки: о файле проекта молчат' => [$PI, "if (isset(\$names[\$view]) || ", 'if (false && ', 'inserts', 'inserts.project'],
    'вставки: комментарий принят за вызов' => [$PI, "strpos(php_strip_whitespace(\$path), 'PageInserts')", "strpos(file_get_contents(\$path), 'PageInserts')", 'inserts', 'inserts.project'],
    'вставки: о своей странице бренда молчат' => [$PI, "            if (!preg_match('~PageInserts|", "            if (false && !preg_match('~PageInserts|", 'inserts', 'inserts.project'],
    'поля: чужие типы разделов' => [$PR, "return new self('{{%cms_tree_property}}', '{{%cms_tree_type_property_enum}}', \$fields, \$own);", "return new self('{{%cms_tree_property}}', '{{%cms_tree_type_property_enum}}', \$fields);", 'ownfields', 'own.tree'],
    'поля: чужие виды содержимого' => [$PR, '$own = $contentId !== null ? null : fn', '$own = true ? null : fn', 'ownfields', 'own.content'],
    'поля: чужие в ошибке шаблона' => ['template/liquid/FieldChecker.php', "array_keys(\$type->names())).self::hint", 'array_keys($fields)).self::hint', 'ownfields', 'own.errors'],
    'поля: чужие в ошибке части' => ['page/ListParts.php', '($named = array_intersect_key($fields, $properties->listed()))', '($named = $fields)', 'ownfields', 'own.errors'],
    'поля: прежний шаблон отвергнут' => [$PR, "\$type = Type::object('props', \$types)->about('Дополнительные поля');", "\$type = Type::object('props', array_intersect_key(\$types, \$this->listed()))->about('Дополнительные поля');", 'ownfields', 'own.kept'],
];
