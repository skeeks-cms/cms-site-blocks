<?php
/** Намеренные поломки своей страницы записи: файл пакета, cms: — ядра. */
$SB = 'SiteBlocks.php';
$VS = 'services/ViewStore.php';
$PS = 'services/PlaceStore.php';
$PK = 'changes/PlaceKind.php';
$CS = 'changes/ChangeSets.php';
$PV = 'mcp/PlaceService.php';
$PR = 'source/Properties.php';
$CO = 'source/ContentSource.php';
$PE = 'page/PageEffect.php';
$PP = 'page/PagePart.php';

return [
    // чья страница
    'запись: чужой сайт' => [$SB, '(int) $model->cms_site_id !== (int) $site->id || ', '', 'record', 'record.not.mine'],
    'запись: товар' => [$SB, ' || $model->cmsContent->base_role === CmsContent::ROLE_PRODUCTS', '', 'record', 'record.not.mine'],
    'запись: выключатель не действует' => [$SB, '!$site || !self::arePagesEnabled() || (int) $model->cms_site_id', '!$site || (int) $model->cms_site_id', 'record', 'record.not.mine'],
    'запись: быстрый сайт включён сам' => [$SB, "\\Yii::\$app->params['siteBlocks']['pages'] ?? !defined('QUICK_SITE')", "\\Yii::\$app->params['siteBlocks']['pages'] ?? true", 'record', 'record.not.mine'],
    // место
    // Чужой шаблон не пускают две независимые проверки, поэтому поломка одной из них ничего не меняет и здесь её нет.
    'место: назначение без очереди' => [$VS, "                \$this->lock();\n\n                return \$change();", '                return $change();', 'record', 'place.lock'],
    'место: страница как карточка' => [$VS, "\$view->source !== \$source || \$view->purpose !== 'card'", '$view->source !== $source', 'record', 'place.refusals'],
    'место: обёртка у страницы' => [$VS, "\$view->purpose === 'page' && array_filter(", 'false && array_filter(', 'record', 'place.refusals'],
    'место: страница у блока без view' => ['changes/Usage.php', "\$view->purpose === 'card' && (\$attributes", '($attributes', 'record', 'record.fragments', ['PlaceStore::sourceOf($place) !== null' => 'true']],
    'место: фрагмент страницы не найден' => [$VS, ", \$view->purpose);", ", 'card');", 'record', 'record.fragments'],
    'запись: раздел от открытой страницы' => [$SB, 'PlaceStore::above($model->cmsTree)', 'PlaceStore::above(\Yii::$app->cms->currentTree)', 'record', 'record.attack'],
    'место: дальний раздел раньше ближнего' => [$PS, "array_reverse(array_map('intval', explode('/', (string) \$tree->pids)))", "array_map('intval', explode('/', (string) \$tree->pids))", 'record', 'record.order'],
    'место: вид содержимого раньше раздела' => [$PS, "\$row['scope_type'] === '' ? PHP_INT_MAX : null", "\$row['scope_type'] === '' ? -1 : null", 'record', 'record.order'],
    'место: выключенное действует' => [$PS, "\$all or \$query->andWhere(['p.is_active' => 1]);", '$all = true;', 'record', 'record.order'],
    'место: чужой шаблон' => [$PS, "'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id'", "'v.id = p.cms_site_view_id'", 'record', 'record.attack'],
    'место: карточка вместо страницы' => [$PS, "\$row['view']['purpose'] === \$purpose && \$rank", '$rank', 'record', 'record.attack'],
    'место: товарам' => [$PS, '$type->base_role !== CmsContent::ROLE_PRODUCTS || throw', 'true || throw', 'record', 'place.refusals'],
    'место: карточке' => [$PS, "\$view->purpose === 'page' || throw", 'true || throw', 'record', 'place.refusals'],
    'место: неопубликованному' => [$PS, "if (!\$row->is_active || !\$versionId) {", 'if (false) {', 'record', 'place.refusals'],
    'место: поля другого вида содержимого' => [$PS, 'if ($issues = $this->views->check($row, $version, $with, self::listOf($key) !== null)) {', 'if (false) {', 'record', 'place.refusals'],
    'место: сверка только с названным видом' => [$VS, ', ...$this->places()->contentsOf((int) $view->id)]))', ', ...(isset($params[\'content\']) ? [] : $this->places()->contentsOf((int) $view->id))]))', 'record', 'place.refusals'],
    'место: новая редакция без сверки с видом' => [$VS, '$contents ?: [null]', '[null]', 'record', 'place.refusals'],
    'место: снятый шаблон раздела уступает общему' => [$PS, "\$row['view']['purpose'] === \$purpose && \$rank !== null", "\$row['view']['purpose'] === \$purpose && \$row['view']['active'] && \$row['view']['version'] && \$rank !== null", 'record', 'record.nearest.decides'],
    'место: свой код проекта молча' => ['source/ContentPages.php', '$owner !== ContentElementController::class', 'false', 'record', 'place.refusals'],

    // данные
    'данные: чистый текст вместо части' => [$SB, "\$inner = \\Yii::\$app->skeeks->trustedHtml(\$text);", "\$inner = (string) \\skeeks\\siteblocks\\html\\HtmlCleaner::clean(\$text);", 'record', 'part.text'],
    'данные: блоки ищутся в готовом выводе' => [$SB, '$blocks->split($own), $owner->pageText($model)', "AuthorHtml::split(str_replace(['&lt;', '&gt;', '&quot;'], ['<', '>', '\"'], \$own)), \$owner->pageText(\$model)", 'record', 'record.attack'],
    'данные: грузится всё' => [$SB, "new SourceContext(\$site, \$cache, \$facts['uses'], \$page, new LinkLimits(\$this->maxLinksInField, \$this->maxLinks, \$this->pageLinks));\n        \$variables = \$this->variables(\$facts, \$page, \$context);\n        \$variables = self::withLogos(\$variables, \$facts, \$context);\n        \$item", "new SourceContext(\$site, \$cache, null, \$page, new LinkLimits(\$this->maxLinksInField, \$this->maxLinks, \$this->pageLinks));\n        \$variables = \$this->variables(\$facts, \$page, \$context);\n        \$variables = self::withLogos(\$variables, \$facts, \$context);\n        \$item", 'record', 'record.only.named'],
    'данные: скрытые вопросы' => ['source/ContentRecords.php', "'l.cms_content_element_id' => \$model->id, 'f.is_active' => 1", "'l.cms_content_element_id' => \$model->id", 'record', 'record.faq'],
    'данные: вопросы не по порядку' => ['source/ContentRecords.php', "'f.priority' => SORT_ASC, ", '', 'record', 'record.faq'],
    'данные: вопрос засчитан по тексту записи' => [$SB, "\$visible = (\$item['faq'] ?? []) ? VisibleText::of(\$own)", "\$visible = (\$item['faq'] ?? []) ? VisibleText::of(\$own.\$model->description_full)", 'record', 'record.faq'],
    // части
    'крошки: название без экранирования' => [$PP, "'<span itemprop=\"name\">'.self::encode((string) (\$item['name'] ?? ''))", "'<span itemprop=\"name\">'.((string) (\$item['name'] ?? ''))", 'record', 'part.breadcrumbs'],
    'крошки: любой адрес' => [$PP, ' || !OutputNode::isSafeUrl($url)', '', 'record', 'part.breadcrumbs'],
    'разметка: </script> из названия' => [$PP, 'JSON_HEX_TAG | JSON_HEX_AMP | ', '', 'record', 'part.schema'],
    'разметка: логин вместо имени' => [$PP, 'trim((string) $author->name)', 'trim((string) $author->displayName)', 'record', 'part.schema'],
    'советы молчат' => [$SB, "in_array('item.text', \$check->raw, true)", 'false', 'record', 'part.schema'],
    // законченность и переход на штатную страницу
    'страница: незакрытое выводится' => [$SB, 'return [$html, (new SectionHtml($html, false))->error];', 'return [$html, null];', 'record', 'text.not.closed'],
    'страница: незакрытая длинная помнится целой' => [$SB, '$error or $cache->set($key, true,', '$cache->set($key, true,', 'record', 'record.big'],
    'страница: текст закрыт с потерей' => ['page/ClosedText.php', "(\$kept[\$tag] ?? 0) < \$count", 'false', 'record', 'text.not.closed'],
    'страница: незакрытый тег шаблона опубликован' => [$SB, "\$error and \$issues[] = new Issue(\$error[0], \$error[1], 'item', \$error[2]);", '', 'record', 'page.not.closed'],
    'страница: карточка ломает всё' => [$SB, 'foreach ([$texts, $spare, $texts + $spare] as', 'foreach ([$texts] as', 'record', 'page.not.closed'],
    'страница: «<» срастается' => [$SB, "implode('', array_map(AuthorHtml::seal(...), \$pieces))", "implode('', \$pieces)", 'record', 'part.text'],
    'страница: пустая показана' => [$SB, "if (!array_filter(\$themed) && SectionHtml::isBlank(\$html)) {\n            throw new BlockError('page.blank', \"", "if (false) {\n            throw new BlockError('page.blank', \"", 'record', 'record.errors'],
    'переход: следы остаются' => [$SB, "\$this->isAssembling = false;\n            \$before === null or \$this->restore(\$before);", '$this->isAssembling = false;', 'record', 'record.fallback.clean'],
    'переход: следы у страницы сайта' => [$SB, '\Yii::$app->view->$field = $value;', '', 'cards', 'cards.whole'],
    'переход: стили подключены заранее' => [$SB, "if (\$this->isAssembling) {\n            return;", "if (false) {\n            return;", 'record', 'record.fallback.clean'],
    'переход: ошибка не помнится' => [$SB, "if (\$fresh) { // предел", "if (false) { // предел", 'record', 'record.errors'],
    'переход: журнал на каждый показ' => [$SB, "\\Yii::\$app->cache->add([self::class, 'page-log', \$site, \$view['code'] ?? '', \$message], 1, 600)", 'true', 'record', 'record.log'],
    'предел: у страницы нет' => [$SB, "if (\$inner !== '') {\n                    \$this->page->bytes(strlen(\$inner));\n", "if (\$inner !== '') {\n", 'record', 'record.big'],
    'предел: у страницы предел блока' => [$SB, 'return new Limits(...[\'steps\' => $limits->steps, \'outputBytes\' => $limits->outputBytes, \'seconds\' => $limits->seconds] + get_object_vars($this->limits));', 'return new Limits(...[\'steps\' => 5, \'outputBytes\' => 5] + get_object_vars($this->limits));', 'record', 'record.none'],
    // отбор «как у открытой записи»
    'same: пустое поле — все записи' => [$PR, "            \$query->andWhere('0=1');\n\n            return;", '            return;', 'same', 'same.empty'],
    'same: закрытая связь участвует' => [$PR, "\$numbers ? ContentRecords::visible(CmsContentElement::find(), \$context, \$field['target'])->andWhere([CmsContentElement::tableName().'.id' => \$numbers])->select(CmsContentElement::tableName().'.id')->column() : []", '$numbers', 'same', 'same.closed'],
    'same: закрытый раздел участвует' => [$PR, "\$numbers ? SectionRecords::visible(\$context)->andWhere([CmsTree::tableName().'.id' => \$numbers])->select(CmsTree::tableName().'.id')->column() : []", '$numbers', 'same', 'same.closed'],
    'same: ссылки на разные виды' => [$PR, " || \$other['target'] !== \$field['target']", '', 'same', 'same.refused'],
    'same: строка и ссылка' => [$PR, "\$other['kind'] !== \$field['kind'] || ", '', 'same', 'same.refused'],
    'same: список по номеру' => [$PR, "(new Query)->select('value')->from(\$this->enumTable)->andWhere(['id' => \$numbers])->column(\\Yii::\$app->db)", '$numbers', 'same', 'same.kinds'],
    'same: вместе с другими значениями' => ['source/Param.php', '!$this->same || count($values) > 1', '!$this->same', 'same', 'same.refused'],
    'same: у разделов' => ['source/Param.php', '!$this->same || count($values) > 1', 'count($values) > 1', 'same', 'same.refused'],
    'same: страница в ключе вместо значений' => [$SB, '$source instanceof PageParams ? $source->resolve($params, $context) : $params, $pageKey]', '$source instanceof PageParams ? $source->resolve($params, $context) + ["x" => $context->page->key()] : $params, $pageKey]', 'same', 'same.cache'],
    'same: проверка шаблона не смотрит на вид' => [$SB, 'foreach ($source instanceof PageParams ? $contentIds : [] as $contentId) {', 'foreach ([] as $contentId) {', 'same', 'same.check'],
    'same: открыта не запись' => [$CO, "\$context->page->element ?? throw new BlockError('same.missing', array_values(\$fields)[0].'=\"same\" берёт значение у открытой записи, а на этой странице открыта не запись');\n", "\$context->page->element;\n        if (!\$element) {\n            return array_diff_key(\$params, array_flip(\$fields));\n        }\n", 'same', 'same.refused'],
    // история и наборы
    'места: чужая правка не видна' => [$PS, '$seen !== null && $seen !== self::revision($place)', 'false', 'places', 'places.set'],
    'места: сверка после старого снимка' => [$PV, "            \$this->blocks()->views()->lock();\n            \$worked", '            $worked', 'prace', 'prace.snapshot'],
    'места: чужое место по номеру' => [$PS, "->andWhere(['id' => \$id, 'cms_site_id' => \$this->siteId])->one()", "->andWhere(['id' => \$id])->one()", 'places', 'places.refusals'],
    'места: проверка сохраняет' => [$PV, '$check ? $transaction->rollBack() : $transaction->commit();', '$transaction->commit();', 'places', 'places.set'],
    'места: прежнее без истории потеряно' => [$PS, "        \$this->baseline(\$place);\n\n        return [\$place, \$this->insert(\$place, \$viewId, \$active, null, \$options)];", '        return [$place, $this->insert($place, $viewId, $active, null, $options)];', 'places', 'places.old'],
    'места: черновик виден сразу' => [$PS, "'cms_site_view_id' => \$viewId, 'is_active' => 0]", "'cms_site_view_id' => \$viewId, 'is_active' => 1]", 'places', 'places.in.set'],
    'места: набор не видит чужой правки' => [$PK, 'return $this->state($item) === $item->base_state;', 'return true;', 'places', 'places.set.replace'],
    'места: возврат молча поверх правки' => [$PK, "(int) \$this->place(\$item)->current_version_id === (int) \$item->after_id ? [] : [\$this->author(\$item)]", 'true ? [] : [$this->author($item)]', 'places', 'places.set.replace'],
    'места: возврат первого оставляет место' => [$PS, "\$place->is_active = (int) (bool) \$version?->is_active;\n        \$place->has", "\$place->is_active = (int) (\$version ? \$version->is_active : 1);\n        \$place->has", 'places', 'places.in.set'],
    'места: в наборе не проверяются' => [$CS, 'if ($errors = $this->placeErrors($views, $places)) {', 'if (false) {', 'places', 'places.set.errors'],
    'места: поля вида содержимого из набора' => [$CS, '$after = $this->blocks->withDrafts($drafts, $places)->views($this->siteId);', '$after = $this->blocks->withDrafts($drafts)->views($this->siteId);', 'places', 'places.set.errors'],
    'места: снятый шаблон молча' => [$CS, '$result = $this->access->has(\'cms.view.read\') ? array_values($idle) :', '$result = $this->access->has(\'cms.view.read\') ? [] :', 'places', 'places.idle'],
    'места: список молчит о снятом шаблоне' => [$PS, "            !\$view['version'] => \"шаблон «{\$view['code']}» не опубликован\",\n", '', 'places', 'places.idle'],
    'места: чужой сайт в списке' => [$PS, "->andWhere(['p.cms_site_id' => \$this->siteId])->andWhere(\$where)", '->andWhere($where)', 'places', 'places.refusals'],
    // скрипты
    'скрипт: место на готовый шаблон' => [$PS, '$guard and $this->judge($before, $guard);', '', 'places', 'places.script'],
    'скрипт: набор с местом' => [$CS, "if (\$this->placeScripts(\$items, \$return)) {", 'if (false) {', 'places', 'places.script'],
    'скрипт: возврат места' => [$CS, "if (\$this->placeScripts(\$items, \$return)) {", 'if (!$return && $this->placeScripts($items, $return)) {', 'places', 'places.script'],
    'скрипт: фрагмент и карточка в шаблоне места' => [$VS, "\$guard and \$this->places()->judge(\$before, fn (string \$js) => \$guard('', \$js));", '', 'places', 'places.script'],
    'скрипт: карточка блока не считается' => [$VS, "                \$codes[] = \$tag->attributes['view'];\n", '', 'places', 'places.script'],
    'скрипт: просмотр без песочницы' => [$CS, 'return (bool) $this->placeScripts($set->items, false);', 'return false;', 'places', 'places.script'],
    'скрипт: выключенное место не отдаёт записи общему' => [$PS, "default => \$this->pageFor(\$content, \$above),", "default => (CmsSiteViewPlace::find()->andWhere(['cms_site_id' => \$this->siteId, 'is_active' => 1] + array_intersect_key(\$key, ['place' => 1, 'scope_type' => 1, 'scope_id' => 1]))->exists() ? \$this->pageFor(\$content, \$above) : null),", 'places', 'places.script'],
    // применение
    'применение: скрытые записи посчитаны' => [$PE, 'return ContentRecords::visible(CmsContentElement::find(), $this->context, $contentId);', "return CmsContentElement::find()->andWhere(['content_id' => \$contentId]);", 'places', 'places.effect'],
    'применение: без права видны записи' => ['mcp/Service.php', "unset(\$pages['examples'], \$pages['standard']['ids'], \$pages['look']);", '', 'places', 'places.effect'],
    'применение: карточка внутри не считается' => ['services/ViewStore.php', '$this->reach([$view[\'code\']])', 'array_slice($this->reach([$view[\'code\']]), 0, 1)', 'places', 'places.usage'],
    'предпросмотр: закрытая запись' => ['mcp/ViewService.php', "'cms_content_element' => ContentRecords::visible(CmsContentElement::find(), \$context, null),", "'cms_content_element' => CmsContentElement::find(),", 'places', 'places.preview'],
    // ядро
    'ядро: сбой пакета' => ['cms:Skeeks.php', "            } catch (\\Throwable \$e) {\n                // A broken package does not take the page away.\n                \\Yii::error(\"Page of the record", "            } catch (\\LogicException \$e) {\n                // A broken package does not take the page away.\n                \\Yii::error(\"Page of the record", 'record', 'record.errors'],
];
