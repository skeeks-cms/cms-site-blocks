<?php
/** Намеренные поломки: собранная шапка в кеше — ключ, метки, места, чужие данные. */
$SB = 'SiteBlocks.php';
$AC = 'page/AreaCache.php';
$AT = 'page/AreaTrace.php';
$VS = 'services/ViewStore.php';

return [
    'шапка: чужой источник хранится' => [$SB, '!in_array(get_class($source), self::IN_AREA, true) || ', '', 'kept', 'kept.oracle.plain'],
    'шапка: закрытые записи хранятся' => [$SB, "if (!\$rule || \$context->isVaried() || \$facts['page'] || \$facts['section'] || (\$facts['parts'] ?? [])) {", "if (\$facts['page'] || \$facts['section'] || (\$facts['parts'] ?? [])) {", 'kept', 'kept.private'],
    'шапка: блок с данными страницы хранится' => [$SB, "!\$rule || \$context->isVaried() || \$facts['page'] || \$facts['section'] ||", '!$rule ||', 'kept', 'kept.oracle.plain'],
    'шапка: current хранится' => [$SB, ' || self::isAboutPage($params))) {', ')) {', 'kept', 'kept.oracle.plain'],
    'шапка: блок со сроком хранится' => [$SB, " || isset(\$tag->attributes['from']) || isset(\$tag->attributes['until'])", '', 'kept', 'kept.fresh'],
    'шапка: блок с ошибкой хранится' => [$SB, "            \$this->trace and \$this->trace->isLive = true;\n        }\n        \$this->trace and \$this->trace->results", "        }\n        \$this->trace and \$this->trace->results", 'kept', 'kept.broken'],
    'шапка: ключ без данных страницы' => [$AC, "\$needs['page'] ? \$page->page() : 0", '0', 'kept', 'kept.oracle.page'],
    'шапка: ключ без раздела' => [$AC, "\$needs['section'] ? \$page->section() : 0", '0', 'kept', 'kept.oracle.plain'],
    'шапка: ключ без ветки меню' => [$AC, "array_map(\$this->branch(...), \$needs['menus'])", '[]', 'kept', 'kept.oracle.plain'],
    'шапка: ключ без редакций' => [$AC, "\$states[\$code] = \$this->views->state((string) \$code);", "\$states[\$code] = '';", 'kept', 'kept.fresh'],
    'шапка: ключ без года' => [$AC, "\$needs['year'] ? \$this->year : 0", '0', 'kept', 'kept.year'],
    'шапка: ключ без языка' => [$SB, "\$view['version'], \\Yii::\$app->language, self::address(), self::imaging(), get_object_vars", "\$view['version'], self::address(), self::imaging(), get_object_vars", 'kept', 'kept.language'],
    'шапка: ключ без адреса сайта' => [$SB, 'self::address(), self::imaging(), get_object_vars', 'self::imaging(), get_object_vars', 'kept', 'kept.address'],
    'шапка: ключ без webp' => [$SB, 'self::address(), self::imaging(), get_object_vars', 'self::address(), get_object_vars', 'kept', 'kept.oracle.plain'],
    'шапка: ключ без сайта' => [$SB, 'new AreaCache($cache, [$area, (int) $site->id, $view[\'version\'],', 'new AreaCache($cache, [$area, $view[\'code\'],', 'kept', 'kept.sites'],
    'шапка: ключ без редакции шаблона' => [$SB, "new AreaCache(\$cache, [\$area, (int) \$site->id, \$view['version'],", "new AreaCache(\$cache, [\$area, (int) \$site->id, \$view['id'],", 'kept', 'kept.fresh'],
    'шапка: пределы не в ключе' => [$SB, ', $this->maxAreaBlocks, $this->maxDepth],', '],', 'kept', 'kept.broken'],
    'шапка: метки блока не взяты' => [$SB, '$this->trace->depend($dependency = $depend());', '$dependency = $depend();', 'kept', 'kept.fresh'],
    'шапка: метки шаблона не взяты' => [$SB, "\$trace?->depend(\$cache->depend([DataTags::schema(), DataTags::site(), \$site->getCacheTag()]));", '', 'kept', 'kept.tags'],
    'шапка: логотип не сбрасывает' => [$SB, "\$facts['logo'] and \$trace?->depend(", "false and \$trace?->depend(", 'kept', 'kept.tags'],
    'шапка: прежняя запись сайта остаётся' => [$AC, "\$needs['site'] ? [", 'false ? [', 'kept', 'kept.site'],
    'шапка: метка в двух временах' => [$AT, "(\$this->stamps[\$tag] ?? [\$key, \$time]) !== [\$key, \$time]", 'false', 'kept', 'kept.race'],
    'шапка: половина старая' => [$AT, "(\$this->stamps[\$tag] ?? \$stamp) !== \$stamp;\n            \$this->stamps[\$tag] ??= \$stamp;", "false;\n            \$this->stamps[\$tag] = \$stamp;", 'kept', 'kept.race'],
    'шапка: срок куска забыт' => [$AT, '$this->until = min($this->until, $trace->until);', '', 'kept', 'kept.fresh'],
    'шапка: возраст куска прибавляется' => [$SB, "min(\$until ?? PHP_INT_MAX, time() + \$this->cacheDuration);", '$until ?? PHP_INT_MAX;', 'kept', 'kept.age'],
    'шапка: стили блока забыты' => [$SB, "\$keep[] = \$files + ['results' => []];", '', 'kept', 'kept.hit'],
    'шапка: замечания блока забыты' => [$SB, "'questions' => [], 'results' => \$own->results];", "'questions' => [], 'results' => []];", 'kept', 'kept.log'],
    'шапка: стык не закрыт' => [$AC, 'AuthorHtml::seal($result[$last]).$piece', '$result[$last].$piece', 'kept', 'kept.hit'],
    'шапка: перечень вытесняется' => [$AC, "is_array(\$value) ? \$value + (\$known[\$name] ?? []) :", 'is_array($value) ? $value :', 'kept', 'kept.union'],
    'шапка: место не закрыло тег' => [$SB, "            if (\$problem) {\n                return null;\n            }", '', 'kept', 'kept.broken'],
    'шапка: пустая из кеша' => [$SB, "!\$entry['filled'] && SectionHtml::isBlank(\$html)", 'false', 'kept', 'kept.broken'],
    'шапка: запасной текст хранится' => [$SB, "            \$trace and \$trace->isLive = true;\n", '', 'kept', 'kept.broken'],
    'шапка: просмотр черновика пишет в общий кеш' => [$SB, 'return $this->store ??= $this->isolated || $this->drafts ? new ArrayCache : \Yii::$app->cache;', 'return $this->store ??= \Yii::$app->cache;', 'kept', 'kept.draft'],
    'шапка: черновик хранится' => [$SB, '$shown === null && !$this->isolated && !$this->drafts && !$this->placeDrafts', 'true', 'kept', 'kept.shown'],
    'шапка: места других сайтов' => [$VS, "'p.cms_site_id = v.cms_site_id', ['p.is_active' => 1]", "['p.is_active' => 1]", 'kept', 'kept.places'],
    'шапка: выключенные места' => [$VS, "'p.cms_site_id = v.cms_site_id', ['p.is_active' => 1], ", "'p.cms_site_id = v.cms_site_id', ", 'kept', 'kept.fresh'],
];
