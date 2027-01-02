<?php
/** Намеренные поломки: логотип, год, API шапки и подвала, право на скрипты вместе с HTML темы. */
$SB = 'SiteBlocks.php';
$PS = 'services/PlaceStore.php';
$SL = 'theme/SiteLogos.php';
$ST = 'theme/SiteTheme.php';
$AE = 'page/AreaEffect.php';
$AA = 'page/AreaAdvice.php';
$CS = 'changes/ChangeSets.php';
$SV = 'mcp/Service.php';
$PL = 'mcp/PlaceService.php';
$VW = 'mcp/ViewService.php';
$CA = 'mcp/ChangeSetService.php';

return [
    // логотип
    'логотип: SkeekS из умолчания темы' => [$SL, "Pcre::match(self::STANDARD, \$value) || ", '', 'logos', 'logo.skeeks'],
    'логотип: прежний адрес SkeekS' => [$SL, '|assets/[^/]+/img/logos', '', 'logos', 'logo.skeeks'],
    'логотип: SkeekS ищется где угодно в адресе' => [$SL, "'~^(?:https?:)?//(?:www\\.)?skeeks\\.com/(?:img", "'~skeeks\\.com/(?:img", 'logos', 'logo.skeeks'],
    'логотип: опасный адрес' => [$SL, ' || !OutputNode::isSafeUrl($value)', '', 'logos', 'logo.address'],
    'логотип: файл чужого сайта' => [$SL, "substr(\$own, strlen(\$base)), 'cms_site_id' => \$siteId]", 'substr($own, strlen($base))]', 'logos', 'logo.address'],
    'логотип: хвост адреса мешает найти файл' => [$SL, "explode('#', explode('?', \$address, 2)[0], 2)[0]", '$address', 'logos', 'logo.address'],
    'логотип: полный адрес своего сайта — чужой' => [$SL, "preg_quote(self::host(), '~')", "'none'", 'logos', 'logo.address'],
    'логотип: сайт с похожим именем' => [$SL, "'(?=/)~i'", "'[^/]*(?=/)~i'", 'logos', 'logo.address'],
    'логотип: картинка сайта главнее темы' => [$SL, "\$result['logo'] ??= ", "\$result['logo'] = ", 'logos', 'logo.order'],
    'логотип: подвальный не берёт основной' => [$SL, "fn (\$logo) => \$logo ?? \$result['logo'], \$result", 'fn ($logo) => $logo, $result', 'logos', 'logo.order'],
    'логотип: смена темы не сбрасывает кеш' => ['cache/DataTags.php', 'return [self::theme((int) $record->cms_site_id)];', 'return [];', 'logos', 'logo.fresh'],
    'логотип: блок не зависит от темы' => [$SB, "DataTags::theme((int) \$site->id)] : [])]);\n            if (\$this->trace) {", "] : [])]);\n            if (\$this->trace) {", 'logos', 'logo.fresh'],
    'логотип: ищется всегда' => [$SB, "return \$facts['logo'] ? array_replace_recursive", "return \$facts['site'] ? array_replace_recursive", 'logos', 'logo.queries'],
    'логотип: светлый не считается логотипом' => [$SB, '(bool) array_filter(SiteLogos::NAMES, fn ($name) => $about("site.$name"))', "\$about('site.logo')", 'logos', 'logo.queries'],
    'логотип: берётся у текущей темы' => [$ST, 'return new self($record,', 'return new self($view?->theme ? $record : null,', 'logos', 'logo.same.everywhere'],
    'логотип: темы без такой настройки' => [$ST, '$this->class !== null && !property_exists($this->class, $name) => null,', '', 'logos', 'logo.same.everywhere'],
    'логотип: заданный проектом не виден' => [$ST, 'array_key_exists($name, $this->definition) => $this->definition[$name],', '', 'logos', 'logo.same.everywhere'],
    'логотип: адрес без файла уменьшить — ошибка' => ['BlockHost.php', "empty(\$image['file_id']) && ", 'false && ', 'logos', 'logo.address'],
    'логотип: белый фон вместо прозрачного' => ['BlockHost.php', "['ta' => 0]", '[]', 'logos', 'logo.thumb'],
    // год
    'год: не по времени сайта' => [$SB, "\$facts['year'] ? ['year' => (int) Period::now(\$this->at)]", "\$facts['year'] ? ['year' => (int) gmdate('Y', \$this->at ?? time())]", 'logos', 'year'],
    'год: кеш переживает новый год' => [$SB, "array_diff_key(\$variables, ['site' => 1]), \$facts['year'] ? \$variables['site']['year'] : 0, ", "array_diff_key(\$variables, ['site' => 1]), ", 'logos', 'year'],
    // политика
    'политика: слова без ссылки' => [$AA, "if (\$token['type'] === 'text' && \$link !== null) {", "if (\$token['type'] === 'text') {\n                    if (self::isPolicy(substr(\$sample, \$token['start'], \$token['end'] - \$token['start']))) { return true; }", 'logos', 'policy'],
    'политика: подпись во фрагменте' => [$AA, '\s*render\b(', '\s*nothing\b(', 'logos', 'policy'],
    'политика: своя страница в меню' => [$AA, "\$type === 'menu' && \$this->inMenu(\$tag)", 'false', 'logos', 'policy'],
    'политика: любое меню подходит' => [$AA, "\$type === 'menu' && \$this->inMenu(\$tag)", "\$type === 'menu'", 'logos', 'policy'],
    'политика: адрес не раскрыт' => [$AA, 'rawurldecode($text)', '$text', 'logos', 'policy'],
    'политика: шапке тоже' => [$AA, "\$this->area === 'footer' && !\$this->hasPolicy()", '!$this->hasPolicy()', 'logos', 'policy'],
    // где подействует
    'места: проверка меняет сайт' => [$PL, '$check ? $transaction->rollBack() : $transaction->commit();', '$transaction->commit();', 'sarea', 'sarea.place'],
    'места: исключения не названы' => [$AE, '$id && $id !== $treeId && $this->after->places()->hasOwn($area, $id)', 'false', 'sarea', 'sarea.place'],
    'места: страница для просмотра — из раздела-исключения' => [$AE, ' && !array_intersect($except, $above)', '', 'sarea', 'sarea.place'],
    'места: смена карточки не видна' => ['services/ViewStore.php', "return \$view['code'].serialize(\$versions);", "return \$view['code'];", 'sarea', 'sarea.effect'],
    'места: шапка называется блоком' => [$PL, "PlaceStore::areaOf(\$row) ?? (PlaceStore::listOf(\$row)", "(PlaceStore::listOf(\$row)", 'sarea', 'sarea.place'],
    'места: лишний content молча пропущен' => [$PL, '$content !== null || $source !== null ? throw new UserException("У place', 'false ? throw new UserException("У place', 'sarea', 'sarea.refusals'],
    'места: без права видны записи' => [$SV, "\$page['object'] === null || \$access->has(\$rights[\$page['object']])", 'true', 'sarea', 'sarea.rights'],
    'места: ссылка тому, кто не читает набор' => [$SV, '!array_filter($set->items, fn ($item) => !$this->sets()->canRead($item))', 'true', 'sarea', 'sarea.rights'],
    'места: файл проекта не назван' => [$PL, '$area !== null => $places->areaWarnings($area),', '$area !== null => [],', 'sarea', 'sarea.project'],
    'места: файл проекта не назван в наборе' => [$CS, '$area !== null => $views->areaWarnings($area),', '$area !== null => [],', 'sarea', 'sarea.project'],
    'шаблон никуда не назначен' => [$CS, "if (isset(PlaceStore::AREAS[\$view->purpose]) && !array_filter(", 'if (false && !array_filter(', 'sarea', 'sarea.set'],
    'где стоит: шапка не считается' => ['changes/Usage.php', "['card', 'page', 'insert', ...array_keys(PlaceStore::AREAS)]", "['card', 'page', 'insert']", 'sarea', 'sarea.effect'],
    // право на скрипты
    'скрипт: HTML темы не судится' => [$PS, "\$area !== null => \$custom[\$area] ??= \$this->customScripts(\$area, \$texts[\"{\$area}_custom_html\"] ?? null),", '$area !== null => [],', 'sarea', 'sarea.custom'],
    'скрипт: карточка в HTML темы' => [$PS, '...$this->scriptsOf($this->views->cards(SiteBlocks::tagsOf($html)))', '', 'sarea', 'sarea.custom'],
    'скрипт: карточка по месту в HTML темы' => ['services/ViewStore.php', 'foreach ($placed ??= $this->places()->all() as $row) {', 'foreach ([] as $row) {', 'sarea', 'sarea.custom'],
    'скрипт: HTML темы судится, хотя не выводится' => [$PS, "\$theme->value(\$area) !== 'custom' || ", '', 'sarea', 'sarea.custom'],
    'скрипт: набор чистит HTML, а судят прежний' => [$CS, '->places()->scripts([], $this->areaTexts($items, $return))', '->places()->scripts()', 'sarea', 'sarea.custom'],
    'скрипт: место без права' => [$PL, 'if ($changed = $places->set($key, $view, $revision, $guard, $options)) {', 'if ($changed = $places->set($key, $view, $revision, null, $options)) {', 'sarea', 'sarea.scripts'],
    'скрипт: набор мест без права' => [$CS, 'if ($this->placeScripts($items, $return)) {', 'if (false) {', 'sarea', 'sarea.scripts'],
    // предпросмотр и адреса
    'просмотр: вход сотрудника' => [$SB, 'self::address(), $this->isolated))->html()', 'self::address()))->html()', 'sarea', 'sarea.preview'],
    'просмотр: раздел чужой страницы' => [$SB, '$this->opened ??= CurrentPage::none();', '$this->opened = CurrentPage::none();', 'sarea', 'sarea.preview'],
    'просмотр: действующий шаблон вместо черновика' => [$SB, "\$view = \$shown ?? (\$this->areaViews", "\$view = (\$this->areaViews", 'sarea', 'sarea.preview'],
    'просмотр: выключатель не действует' => [$VW, "\$blocks->views()->places()->assertKind(\$blocks->views()->places()->areaKey(\$view->purpose), \$view);", '', 'sarea', 'sarea.refusals'],
    'ссылка: чужой сайт' => [$CA, '~^/(?![/\\\\\\\\])[^', '~^/?[^', 'sarea', 'sarea.links'],
    'ссылка: подпись чужой ссылки' => [$CA, 'if (isset($query[PreviewLink::PARAM])) {', 'if (false) {', 'sarea', 'sarea.links'],
    // настройки темы
    'строка: недействующий шаблон назван действующим' => [$PS, '$name = $places->whyIdle($row) === null ? "шаблон', '$name = true ? "шаблон', 'sarea', 'sarea.note'],
];
