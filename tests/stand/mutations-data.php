<?php
/** Намеренные поломки: телефон и время, меню из выбранных разделов, число записей, порядок записей одного дня. */
$S = 'source/';
$SB = 'SiteBlocks.php';
$CT = $S.'ContactText.php';
$MS = $S.'MenuSource.php';
$SE = $S.'Sections.php';

return [
    // телефон и время
    'телефон: Казахстан со скобками' => [$CT, '(?:\(\s*([3489]\d{2,4})\s*\)|([3489]\d{2,4})(?=\D)|([3489]\d\d)(?=', '(?:\(\s*([2-9]\d{2,4})\s*\)|([2-9]\d{2,4})(?=\D)|([2-9]\d\d)(?=', 'show', 'contacts.phone'],
    'телефон: неполный номер' => [$CT, 'strlen($code.$rest) !== 10', 'strlen($rest) < 4', 'show', 'contacts.phone'],
    'телефон: слова после номера' => [$CT, '\s*)?$~uiD', '\s*)?~ui', 'show', 'contacts.phone'],
    'телефон: добавочный потерян' => [$CT, "(\$m[5] ?? '') === ''", 'true', 'show', 'contacts.phone'],
    'время: ведущий ноль' => [$CT, '(string) (int) $text.strstr($text, \':\')', '$text', 'show', 'contacts.hours'],
    'время: язык сайта' => [$CT, "?? self::WORDS['en'];", "?? self::WORDS['ru'];", 'show', 'contacts.hours'],
    'время: только русский' => [$CT, "self::WORDS[strtolower(substr((string) \\Yii::\$app->language, 0, 2))] ?? self::WORDS['en']", "self::WORDS['ru']", 'show', 'contacts.hours'],
    'время: свой режим адреса' => [$S.'ContactsSource.php', "self::rows(\$row['work_time']) ?: \$work", '$work', 'show', 'contacts.hours'],
    // меню из выбранных разделов
    'меню: чужой сайт в items' => [$SE, "->andWhere(['cms_site_id' => \$siteId])\n            ->andWhere(['or', ['dir' => \$refs]", "\n            ->andWhere(['or', ['dir' => \$refs]", 'show', 'menu.items'],
    'меню: выключенный в items' => [$SE, "array_filter(\$rows, fn (\$tree) => \$tree->active === 'Y')", '$rows', 'show', 'menu.items'],
    'меню: порядок пунктов' => [$MS, "'top' => isset(\$params['items']) ? array_values(array_filter(array_keys(\$top), fn (\$id) => isset(\$nodes[\$id])))", "'top' => isset(\$params['items']) ? array_values(array_intersect(array_keys(\$nodes), array_keys(\$top)))", 'show', 'menu.items'],
    'меню: глубже трёх уровней' => [$MS, "\$level < self::LEVELS ? array_map(fn (\$child) => \$build(\$child, \$level + 1), \$children[\$id] ?? []) : []", "array_map(fn (\$child) => \$build(\$child, 1), \$children[\$id] ?? [])", 'show', 'menu.deep'],
    'меню: root вместе с items' => [$MS, "if (isset(\$params['items'], \$params['root'])) {", 'if (false) {', 'show', 'menu.items'],
    'меню: items не в ключе дерева' => [$MS, "\$params['root'] ?? '', \$params['items'] ?? [], ", "\$params['root'] ?? '', ", 'show', 'menu.items'],
    'меню: неизвестный раздел до публикации' => [$SB, '$source instanceof CheckedParams and $source->check($params, $this->plainContext());', '', 'show', 'menu.items'],
    'меню: о выключенном не сказано' => [$MS, "\$missing and \$context->notice(", 'false and $context->notice(', 'show', 'menu.items'],
    'меню: совет о выключенном' => [$MS, "\$found instanceof BlockError and \$advice[] =", 'false and $advice[] =', 'show', 'menu.items'],
    'меню: краткий текст грузится всегда' => [$MS, '$ids && $context->uses($intro) ?', '$ids ?', 'show', 'menu.props'],
    'меню: код в кратком тексте' => [$MS, '$context->html($texts[$id]->description_short)', '$texts[$id]->description_short', 'show', 'menu.props'],
    'шапка: ключ без выбранных разделов' => [$SB, "array_intersect_key(\$params, ['root' => 1, 'items' => 1]);\n                }", "array_intersect_key(\$params, ['root' => 1]);\n                }", 'kept', 'kept.items'],
    'меню: копия на каждую ветку без нужды' => [$MS, "self::isMarked(\$context) ? \$this->branch(\$params, \$context) : ''", '$this->branch($params, $context)', 'show', 'menu.props'],
    'меню: отметки не замечены' => [$MS, "return self::usesAny(\$context, ['active', 'open']);", 'return false;', 'kept', 'kept.oracle.plain'],
    'меню для телефона: ветка не в ключе' => ['page/AreaPart.php', '(int) $this->context->site->id, $branch, $params,', '(int) $this->context->site->id, $params,', 'area', 'area.menu'],
    'тексты: редакция чужого шаблона' => ['services/ViewStore.php', "(int) \$version->cms_site_view_id === (int) \$versions[(int) \$version->id] and ", '', 'show', 'views.texts'],
    // мелкие правки
    'SVG: самозакрытый тег открыт' => ['html/Markup.php', "\$token['selfClosing'] && (\$token['name'] === 'svg' || \$token['name'] === 'math' || SectionHtml::isForeign(\$stack))", 'false', 'show', 'markup.svg'],
    'SVG: обычный <div/> закрыт' => ['html/Markup.php', "(\$token['name'] === 'svg' || \$token['name'] === 'math' || SectionHtml::isForeign(\$stack))", 'true', 'show', 'markup.svg'],
    'число: записи загружаются' => [$SB, "if (\$facts['bare'] && \$source instanceof CountedSource) {", 'if (false) {', 'show', 'content.total'],
    'число: вместо всех — выведенные' => [$SB, '$isWhole ? $count : $source->total($params, $context)', '$count', 'show', 'content.total'],
    'число: лишний счёт' => [$SB, "\$isWhole = !\$facts['total'] || !\$source instanceof CountedSource || \$count < (\$params['limit'] ?? PHP_INT_MAX);", '$isWhole = !$source instanceof CountedSource;', 'show', 'content.total'],
    'число: срок будущей записи' => [$SB, 'new ItemList([], [], ContentRecords::nextChange($context))', 'new ItemList([], [])', 'show', 'content.total'],
    'обёртка без числа и элементов' => [$SB, "\$isBare = !\$hasParts && array_intersect(['count', 'total'], \$check->uses);", '$isBare = !$hasParts;', 'show', 'content.total'],
    'один день: порядок записи' => [$S.'ContentSource.php', "SORT_DESC, \"\$table.priority\" => SORT_ASC, \"\$table.id\" => SORT_DESC]", "SORT_DESC, \"\$table.id\" => SORT_DESC]", 'show', 'content.same-day'],
];
