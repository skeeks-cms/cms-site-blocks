<?php
/** Намеренные поломки шапки и подвала: файл пакета, cms: — ядра. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$VS = 'services/ViewStore.php';
$AP = 'page/AreaPart.php';
$AA = 'page/AreaAdvice.php';

return [
    // место
    'шапка: выключатель не действует' => [$SB, '!$site || !self::areAreasEnabled()) {', '!$site) {', 'area', 'area.refusals'],
    'шапка: быстрый сайт включён сам' => [$SB, "\\Yii::\$app->params['siteBlocks']['areas'] ?? !defined('QUICK_SITE')", "\\Yii::\$app->params['siteBlocks']['areas'] ?? true", 'area', 'area.refusals'],
    'шапка: раздел открытой страницы вместо раздела записи' => [$SB, '$opened->element ? $opened->element->cmsTree : $opened->section', '$opened->section', 'area', 'area.order'],
    'шапка: раздел чужого сайта' => [$SB, '$above = $tree && (int) $tree->cms_site_id === (int) $site->id ? PlaceStore::above($tree) : [];', '$above = $tree ? [] : [];', 'area', 'area.order'],
    'шапка: ошибка 404 — по разделу' => [$SB, '$opened = $this->opened ?? (self::isErrorPage() ? CurrentPage::none() : CurrentPage::detect((int) $site->id));', '$opened = $this->opened ?? CurrentPage::detect((int) $site->id);', 'area', 'area.error.page'],
    'шапка: ответ прежней страницы на странице ошибки' => [$SB, "\$key = \$area.(self::isErrorPage() ? ' error' : '');", '$key = $area;', 'area', 'area.error.page'],
    'шапка: блоки видят не ту страницу' => [$SB, '            $this->opened = $opened;'."\n".'            $this->isAssembling = true;', '            $this->isAssembling = true;', 'area', 'area.error.page'],
    'шапка: два запроса мест' => [$VS, "        if (\$this->fragments !== null) {\n            return;\n        }\n", '', 'area', 'area.none'],
    'шапка: подвал вместо шапки' => [$PS, "array_filter(\$rows, fn (\$row) => \$row['place'] === \$area)", '$rows', 'area', 'area.attack'],
    'шапка: назначение не сверяется' => [$PS, '$view->purpose === $area || throw', 'true || throw', 'area', 'area.refusals'],
    'шапка: шаблон другого назначения показан' => [$PS, "\$row['view']['purpose'] === \$purpose && ", '', 'area', 'area.attack'],
    'шапка: чужой шаблон показан' => [$VS, "->andWhere(['v.cms_site_id' => \$this->siteId])->all(", '->all(', 'area', 'area.attack'],
    'шапка: выключенная назначается' => [$PS, "SiteBlocks::areAreasEnabled() || throw new BlockError('areas_off'", "true || throw new BlockError('areas_off'", 'area', 'area.refusals'],
    'шапка: выключенная создаётся' => [$VS, "SiteBlocks::areAreasEnabled() || throw new BlockError('areas_off'", "true || throw new BlockError('areas_off'", 'area', 'area.refusals'],
    'шапка: у шаблона есть обёртка' => [$VS, "isset(PlaceStore::AREAS[\$view->purpose]) && array_filter(", 'false && array_filter(', 'area', 'area.refusals'],
    'шапка: места без причины простоя' => [$PS, "['p.place' => self::shared()]]) as \$row) {\n            if (\$why", "['p.place' => []]]) as \$row) {\n            if (\$why", 'area', 'area.order'],
    'шапка: файл проекта не замечен' => [$PS, 'return $file && !$asks($file) ? $short($file) : null;', 'return null;', 'area', 'area.project'],
    'шапка: вызов в комментарии' => [$PS, "php_strip_whitespace(\$file));", "(string) file_get_contents(\$file));", 'area', 'area.project'],
    'шапка: макет проекта не замечен' => [$PS, 'if ($layout && !$asks($layout) &&', 'if (false && !$asks($layout) &&', 'area', 'area.project'],
    'шапка: обычная страница создаёт компонент' => [$SB, "\$blocks?->placeDrafts || PlaceStore::hasAreas((int) \$site->id, \\Yii::\$app->cache) ?", 'true ?', 'area', 'area.none'],
    'шапка: черновик места не виден в просмотре' => [$SB, '$blocks?->placeDrafts || PlaceStore::hasAreas(', 'PlaceStore::hasAreas(', 'area', 'area.none'],
    'шапка: первое место видно через десять минут' => ['cache/DataTags.php', "            case 'cms_site_view_place':\n", '', 'area', 'area.none'],
    // проверка до публикации
    'шапка: незакрытый тег публикуется' => [$VS, 'return $this->blocks->checkArea($view->purpose, $version->parts());', 'return [];', 'area', 'area.refusals'],
    'шапка: раздел меню не сверяется' => [$SB, "\$problem === null or \$issues[] = new Issue('part.argument'", "true or \$issues[] = new Issue('part.argument'", 'area', 'area.refusals'],
    'шапка: сколько угодно блоков' => [$SB, 'if ($count > $this->maxAreaBlocks) {', 'if (false) {', 'area', 'area.refusals'],
    // показ
    'шапка: незакрытый тег показан' => [$SB, "            throw new BlockError('page.html', \"HTML не закончен: {\$problem[1]}\");", '            return $html;', 'area', 'area.fallback.clean'],
    'шапка: без запасного текста' => [$SB, 'if ($problem && $spare) {', 'if (false) {', 'area', 'area.spare'],
    'шапка: пустая показана' => [$SB, "        if (SectionHtml::isBlank(\$html)) {\n            throw new BlockError('page.blank', 'Шаблон", "        if (false) {\n            throw new BlockError('page.blank', 'Шаблон", 'area', 'area.spare'],
    'шапка: следы остаются' => [$SB, "            \$before === null or \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$result", "            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$result", 'area', 'area.fallback.clean'],
    'шапка: выключенный шаблон показан' => [$SB, "        if (!\$view['active'] || !\$view['version']) {\n            throw new BlockError(\$view['active'] ? 'view.draft' : 'view.off', \"Шаблон «", "        if (!\$view['version']) {\n            throw new BlockError(\$view['active'] ? 'view.draft' : 'view.off', \"Шаблон «", 'area', 'area.order'],
    'шапка: предел блока прощается' => [$SB, "str_starts_with(\$result->code, 'limit.')", 'false', 'area', 'area.fallback.clean'],
    'шапка: общий предел со страницей' => [$SB, '            $this->page = new Budget($this->areaLimits);'."\n", '', 'area', 'area.limits'],
    'шапка: общий счёт блоков' => [$SB, "            \$this->count = 0;\n            \$this->blockLimit = \$this->maxAreaBlocks;\n            \$result", "            \$result", 'area', 'area.limits'],
    'шапка: предел остался странице' => [$SB, '[$this->page, $this->pageLinks, $this->count, $this->blockLimit, $this->opened, $this->isAssembling] = $page;', '[$this->pageLinks, $this->count, , $this->opened, $this->isAssembling] = [$page[1], $page[2], 0, $page[4], $page[5]];', 'area', 'area.limits'],
    'шапка: каждый раз заново' => [$SB, '$this->areas[$key] ??= $this->showArea($area)', '$this->areas[$key] = $this->showArea($area)', 'area', 'area.repeat'],
    'шапка: стили не подключены' => [$SB, "        \$result->status === 'ok' and \$this->attach();", '', 'area', 'area.fallback.clean'],
    'шапка: журнал с каждой страницы' => [$SB, "\\Yii::\$app->cache->add([self::class, 'area-log'", "[true] || \\Yii::\$app->cache->add([self::class, 'area-log'", 'area', 'area.log'],
    'шапка: сбой роняет страницу' => [$SB, "        } catch (\\Throwable \$error) {\n            \$before === null or \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$result", "        } catch (BlockError \$error) {\n            \$before === null or \$this->restore(\$before);\n            \$code = \$error instanceof BlockError || \$error instanceof TemplateError ? \$error->issueCode : 'internal';\n            \$result", 'area', 'area.throws'],
    // части
    'поиск: запрос без экранирования' => [$AP, "value=\"'.self::encode(\$query).'\"", "value=\"'.\$query.'\"", 'area', 'area.search'],
    'поиск: прежняя разметка из запроса' => [$AP, "str_replace('[', '&#91;', htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))", "htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')", 'area', 'area.search'],
    'поиск: массив в запросе' => [$AP, "is_string(\$query) ? mb_substr(mb_scrub(\$query, 'UTF-8'), 0, 255) : ''", "mb_substr(mb_scrub((string) current((array) \$query), 'UTF-8'), 0, 255)", 'area', 'area.search'],
    'поиск: без предела длины' => [$AP, "mb_substr(mb_scrub(\$query, 'UTF-8'), 0, 255)", "mb_scrub(\$query, 'UTF-8')", 'area', 'area.search'],
    'поиск: без cms-search' => [$AP, "if (!self::hasSearch()) {", 'if (false) {', 'area', 'area.search'],
    'вход: у всех гостевой' => [$AP, "!\\Yii::\$app->has('user') || \\Yii::\$app->user->isGuest", 'true', 'area', 'area.login'],
    'вход: в общем кеше' => [$AP, "            'login' => \$this->login(),", "            'login' => \$this->cache->remember(['login', \$this->args], [DataTags::site()], fn () => \$this->login()),", 'area', 'area.login'],
    'вход: подпись не на языке сайта' => [$AP, "self::LABELS[strtolower(substr((string) \\Yii::\$app->language, 0, 2))] ?? self::LABELS['en']", "self::LABELS['ru']", 'area', 'area.login'],
    'совет: второе меню не замечено' => ['page/AreaAdvice.php', "=== 'menu')) === 1 &&", "=== 'menu')) > 0 &&", 'area', 'area.advice'],
    'меню: кеш без отметки' => [$AP, '$branch, $params', '$params', 'area', 'area.menu'],
    'меню: кеш без параметров' => [$AP, '$branch, $params', '$branch', 'area', 'area.menu'],
    'меню: название без экранирования' => [$AP, "\$name = self::encode((string) \$item['name']);", "\$name = (string) \$item['name'];", 'area', 'area.menu'],
    'меню: выключенный раздел уносит шапку' => [$AP, '} catch (BlockError $error) { // раздел', '} catch (\LogicException $error) { // раздел', 'area', 'area.menu'],
    // скрипт и советы
    'шапка: скрипт места не судится' => [$PS, "if (\$content !== null || \$area !== null || \$list !== null) {", 'if ($content !== null || $list !== null) {', 'area', 'area.script'],
    'совет: h1' => [$AA, "\$h1 and \$say(", 'false and $say(', 'area', 'area.advice'],
    'совет: классы темы' => [$AA, "\$foreign and \$say(", 'false and $say(', 'area', 'area.advice'],
    'совет: меню для телефона' => [$AA, "!in_array('mobile-menu', \$this->check->parts, true)", 'false', 'area', 'area.advice'],
    'совет: логотип' => [$AA, '$logos && array_diff_key(', 'false && array_diff_key(', 'area', 'area.advice'],
];
