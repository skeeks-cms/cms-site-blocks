<?php
/** Намеренные поломки своей страницы записи: файл пакета, cms: — ядра. */
$SB = 'SiteBlocks.php';
$VS = 'services/ViewStore.php';
$PP = 'page/PagePart.php';

return [
    // чья страница
    'запись: чужой сайт' => [$SB, '(int) $model->cms_site_id !== (int) $site->id || ', '', 'record', 'record.not.mine'],
    'запись: товар' => [$SB, ' || $model->cmsContent->base_role === CmsContent::ROLE_PRODUCTS', '', 'record', 'record.not.mine'],
    'запись: выключатель не действует' => [$SB, '!$site || !self::arePagesEnabled() ||', '!$site ||', 'record', 'record.not.mine'],
    'запись: быстрый сайт включён сам' => [$SB, "\\Yii::\$app->params['siteBlocks']['pages'] ?? !defined('QUICK_SITE')", "\\Yii::\$app->params['siteBlocks']['pages'] ?? true", 'record', 'record.not.mine'],
    'запись: раздел от открытой страницы' => [$SB, "explode('/', (string) \$model->cmsTree->pids)", "explode('/', (string) \\Yii::\$app->cms->currentTree?->pids)", 'record', 'record.attack'],
    // место
    'место: дальний раздел раньше ближнего' => [$SB, "array_reverse(array_map('intval', explode('/', (string) \$model->cmsTree->pids)))", "array_map('intval', explode('/', (string) \$model->cmsTree->pids))", 'record', 'record.order'],
    'место: вид содержимого раньше раздела' => [$VS, "usort(\$rows, fn (\$a, \$b) => (\$a['scope_type'] === '' ? PHP_INT_MAX : ", "usort(\$rows, fn (\$a, \$b) => (\$a['scope_type'] === '' ? -1 : ", 'record', 'record.order'],
    'место: выключенное действует' => [$VS, "'p.place' => self::PAGE.\$contentId, 'p.is_active' => 1, ", "'p.place' => self::PAGE.\$contentId, ", 'record', 'record.order'],
    'место: чужой шаблон' => [$VS, "->innerJoin(['v' => CmsSiteView::tableName()], 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id')\n            ->andWhere(['p.cms_site_id' => \$this->siteId, 'p.place' => self::PAGE", "->innerJoin(['v' => CmsSiteView::tableName()], 'v.id = p.cms_site_view_id')\n            ->andWhere(['p.cms_site_id' => \$this->siteId, 'p.place' => self::PAGE", 'record', 'record.attack'],
    'место: карточка вместо страницы' => [$VS, "'p.is_active' => 1, 'v.purpose' => 'page']", "'p.is_active' => 1]", 'record', 'record.attack'],
    'место: товарам' => [$VS, '$type->base_role === CmsContent::ROLE_PRODUCTS', 'false', 'record', 'place.refusals'],
    'место: карточке' => [$VS, "if (\$view->purpose !== 'page') {\n            throw", "if (false) {\n            throw", 'record', 'place.refusals'],
    'место: чужому шаблону' => [$VS, '(int) $view->cms_site_id !== $this->siteId || $view->isNewRecord', '$view->isNewRecord', 'record', 'place.refusals'],
    'место: неопубликованному' => [$VS, "if (!\$row->is_active || !\$versionId) {\n                throw", "if (false) {\n                throw", 'record', 'place.refusals'],
    'место: поля другого вида содержимого' => [$VS, "\$this->check(\$row, \$version, ['content' => (string) \$contentId])", '[]', 'record', 'place.refusals'],
    'место: новая редакция без сверки с видом' => [$VS, '$contents ?: [null]', '[null]', 'record', 'place.refusals'],
    'место: сверка только с названным видом' => [$VS, ', ...$this->contentsOf($view)]))', ', ...(isset($params[\'content\']) ? [] : $this->contentsOf($view))]))', 'record', 'place.refusals'],
    'место: назначение без очереди' => [$VS, "                \$this->lock();\n\n                return \$change();", '                return $change();', 'record', 'place.lock'],
    'место: снятый шаблон раздела уступает общему' => [$VS, "\$row = \$rows[0] ?? null;\n\n        return \$row ? ['id'", "\$row = array_values(array_filter(\$rows, fn (\$row) => \$row['is_active'] && \$row['current_version_id']))[0] ?? null;\n\n        return \$row ? ['id'", 'record', 'record.nearest.decides'],
    'место: страница как карточка' => [$VS, "\$view->source !== \$source || \$view->purpose !== 'card'", '$view->source !== $source', 'record', 'place.refusals'],
    'место: обёртка у страницы' => [$VS, "\$view->purpose === 'page' && array_filter(", 'false && array_filter(', 'record', 'place.refusals'],
    'место: свой код проекта молча' => [$VS, '$owner !== ContentElementController::class', 'false', 'record', 'place.refusals'],
    'место: страница у блока без view' => ['changes/Usage.php', "\$view->purpose === 'card' && (\$attributes", '($attributes', 'record', 'record.fragments'],
    'место: фрагмент страницы не найден' => [$VS, "\$view->purpose === 'page');\n    }\n\n    /**\n     * Скрипты", "false);\n    }\n\n    /**\n     * Скрипты", 'record', 'record.fragments'],
    // данные
    'данные: чистый текст вместо части' => [$SB, "\$inner = \\Yii::\$app->skeeks->trustedHtml(\$model->description_full);", "\$inner = (string) \\skeeks\\siteblocks\\html\\HtmlCleaner::clean((string) \$model->description_full);", 'record', 'part.text'],
    'данные: блоки ищутся в готовом выводе' => [$SB, '$blocks->split($own), $model, $view)', "AuthorHtml::split(str_replace(['&lt;', '&gt;', '&quot;'], ['<', '>', '\"'], \$own)), \$model, \$view)", 'record', 'record.attack'],
    'данные: грузится всё' => [$SB, "new SourceContext(\$site, \$cache, \$facts['uses'], \$page, new LinkLimits(\$this->maxLinksInField, \$this->maxLinks, \$this->pageLinks));\n        \$variables = \$this->variables(\$facts, \$page, \$context);\n        if (isset(\$variables['site'])) {\n            \$variables['site']['logo'] = \$context->image(\$site->image, (string) \$site->name);\n        }\n        \$item", "new SourceContext(\$site, \$cache, null, \$page, new LinkLimits(\$this->maxLinksInField, \$this->maxLinks, \$this->pageLinks));\n        \$variables = \$this->variables(\$facts, \$page, \$context);\n        if (isset(\$variables['site'])) {\n            \$variables['site']['logo'] = \$context->image(\$site->image, (string) \$site->name);\n        }\n        \$item", 'record', 'record.only.named'],
    'данные: скрытые вопросы' => ['source/ContentRecords.php', "'l.cms_content_element_id' => \$model->id, 'f.is_active' => 1", "'l.cms_content_element_id' => \$model->id", 'record', 'record.faq'],
    'данные: вопросы не по порядку' => ['source/ContentRecords.php', "'f.priority' => SORT_ASC, ", '', 'record', 'record.faq'],
    'данные: вопрос засчитан по тексту записи' => [$SB, "\$visible = \$item['faq'] ? VisibleText::of(\$own)", "\$visible = \$item['faq'] ? VisibleText::of(\$own.\$model->description_full)", 'record', 'record.faq'],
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
    'страница: пустая показана' => [$SB, "if (SectionHtml::isBlank(\$html)) {\n            throw", "if (false) {\n            throw", 'record', 'record.errors'],
    'переход: следы остаются' => [$SB, '$before === null or $this->restore($before);', '', 'record', 'record.fallback.clean'],
    'переход: следы у страницы сайта' => [$SB, '\Yii::$app->view->$field = $value;', '', 'record', 'record.fallback.clean'],
    'переход: стили подключены заранее' => [$SB, "if (\$this->isAssembling) {\n            return;", "if (false) {\n            return;", 'record', 'record.fallback.clean'],
    'переход: ошибка не помнится' => [$SB, "if (\$fresh) { // предел", "if (false) { // предел", 'record', 'record.errors'],
    'переход: журнал на каждый показ' => [$SB, "\\Yii::\$app->cache->add([self::class, 'page-log', \$site, \$view['code'] ?? '', \$message], 1, 600)", 'true', 'record', 'record.log'],
    'предел: у страницы нет' => [$SB, "                    \$this->page->bytes(strlen(\$inner));\n", '', 'record', 'record.big'],
    'предел: у страницы предел блока' => [$SB, 'return new Limits(...[\'steps\' => $this->pageLimits->steps, \'outputBytes\' => $this->pageLimits->outputBytes, \'seconds\' => $this->pageLimits->seconds] + get_object_vars($this->limits));', 'return new Limits(...[\'steps\' => 5, \'outputBytes\' => 5] + get_object_vars($this->limits));', 'record', 'record.none'],
    // ядро
    'ядро: сбой пакета' => ['cms:Skeeks.php', "            } catch (\\Throwable \$e) {\n                // A broken package does not take the page away.\n                \\Yii::error(\"Page of the record", "            } catch (\\LogicException \$e) {\n                // A broken package does not take the page away.\n                \\Yii::error(\"Page of the record", 'record', 'record.errors'],
];
