<?php
/** Намеренные поломки: блоки в заголовке и описании, скрытые контакты. cms: — файлы ядра. */
$SB = 'SiteBlocks.php';
$CS = 'changes/ChangeSets.php';
$TK = 'changes/TextKind.php';
$CO = 'source/ContactsSource.php';

return [
    'заголовок: стили остались на странице' => [$SB, "            \$this->restore(\$before[0]);\n            [, \$this->isAssembling", '            [, $this->isAssembling', 'meta', 'meta.trace'],
    'заголовок: подключены стили и палитра' => [$SB, "        \$this->results = [];\n        \$this->isAssembling = true;", '        $this->results = [];', 'meta', 'meta.trace'],
    'заголовок: предел общий со страницей' => [$SB, "        \$this->count = 0;\n        \$this->results = [];\n", "        \$this->results = [];\n", 'meta', 'meta.trace'],
    'заголовок: HTML вместо текста' => [$SB, '$shown = VisibleText::of($result->html);', '$shown = $result->html;', 'meta', 'meta.text'],
    'заголовок: теги автора в описании' => [$SB, '$part = $stripTags ? strip_tags($part) : $part;', '', 'meta', 'meta.text'],
    'заголовок: запасной текст с тегами' => [$SB, '$spare = VisibleText::of($part->fallback);', '$spare = $part->fallback;', 'meta', 'meta.fallback'],
    'заголовок: пустой блок' => [$SB, "\$line .= \$shown === '' && \$result->status !== 'off' ? \$spare : \$shown;", '$line .= $shown;', 'meta', 'meta.fallback'],
    'заголовок: вне срока — запасной текст' => [$SB, "\$shown === '' && \$result->status !== 'off'", "\$shown === ''", 'meta', 'meta.fallback'],
    'заголовок: блоков сколько угодно' => [$SB, '++$blocks > self::META_BLOCKS || ', '', 'meta', 'meta.fallback'],
    'заголовок: форма выводится' => [$SB, "\$type === 'form' || \$type !== '' && \$this->anySource(\$type) instanceof HtmlSourceInterface", 'false', 'meta', 'meta.check'],
    'заголовок: блок из названия записи' => [$SB, "Pcre::replace(['~<(?=/?sx-)~i', '~\\[(?=/?sx\\b)~i'], '', \$text)", '$text', 'meta', 'meta.attack'],
    'заголовок: проверка числа блоков' => [$SB, 'if (count($tags) > self::META_BLOCKS) {', 'if (false) {', 'meta', 'meta.check'],
    'заголовок: параметры не проверены' => [$SB, '$this->checkTag($tag) ?? $this->viewProblem($tag)', '$this->viewProblem($tag)', 'meta', 'meta.check'],
    'заголовок: шаблон не проверен' => [$SB, '$this->checkTag($tag) ?? $this->viewProblem($tag)', '$this->checkTag($tag)', 'meta', 'meta.check'],
    'заголовок: ошибка показа не названа' => [$SB, "\$result->status === 'error' and \$found['errors'][] = new Issue(\$result->code, \$result->message, \$name);", '', 'meta', 'meta.check'],
    'заголовок: о пустом не сказано' => [$SB, "if (\$line === '') {\n            \$found", "if (false) {\n            \$found", 'meta', 'meta.check'],
    'заголовок: о длинном не сказано' => [$SB, 'mb_strlen($line) > self::META_LENGTH', 'false', 'meta', 'meta.check'],
    'заголовок: проверка не на той странице' => [$SB, '$this->opened = $page ?? $opened;', '', 'meta', 'meta.check'],
    'набор: ошибки заголовка не мешают' => [$CS, "\$this->texts()->meta(\$item, \$after)['errors']", '[]', 'meta', 'meta.check'],
    'набор: предупреждения заголовка' => [$CS, "\$this->texts()->meta(\$item, \$after)['warnings']", '[]', 'meta', 'meta.check'],
    'набор: длина заголовка' => [$TK, "if (\$field === 'meta_title' && mb_strlen((string) \$value) > SiteBlocks::META_LENGTH) {", 'if (false) {', 'meta', 'meta.check'],
    'набор: право на скрипт за заголовок' => [$CS, "!in_array(\$item->field, SiteBlocks::META, true) && \$added", '$added', 'meta', 'meta.check'],
    'набор: заголовок не входит' => ['section/PageView.php', "'description_full', 'meta_title', 'meta_description'];", "'description_full'];", 'meta', 'meta.set'],
    'ядро: ошибка пакета роняет страницу' => ['cms:Skeeks.php', "                \$result = (string)call_user_func(\$filter, \$text, \$stripTags);\n                if (stripos(\$result, '<sx-block') === false) {", "                \$result = '';\n                if (true) {", 'meta', 'meta.text'],
    'ядро: пакет спрошен и без блока' => ['cms:Skeeks.php', "        if (stripos(\$text, '<sx-block') === false) {\n            return \$text;\n        }\n        foreach (\$this->metaTextFilters", '        foreach ($this->metaTextFilters', 'meta', 'meta.text'],
    'контакты: скрытое в блоке' => [$CO, "(CmsSiteAddress::hasSiteVisibility() ? ['is_active' => 1] : [])", '[]', 'cache', 'cache.contacts.hidden'],
    'контакты: скрытый телефон в блоке' => [$CO, "\$rows('{{%cms_site_phone}}', \$shown)", "\$rows('{{%cms_site_phone}}', ['cms_site_id' => \$siteId])", 'cache', 'cache.contacts.hidden'],
    'контакты: скрытая почта в блоке' => [$CO, "\$rows('{{%cms_site_email}}', \$shown)", "\$rows('{{%cms_site_email}}', ['cms_site_id' => \$siteId])", 'cache', 'cache.contacts.hidden'],
    'контакты: скрытый адрес в блоке' => [$CO, 'CmsSiteAddress::tableName(), $shown)', "CmsSiteAddress::tableName(), ['cms_site_id' => \$siteId])", 'cache', 'cache.contacts.hidden'],
    'контакты: скрытая соцсеть в блоке' => [$CO, "\$rows('{{%cms_site_social}}', \$shown)", "\$rows('{{%cms_site_social}}', ['cms_site_id' => \$siteId])", 'cache', 'cache.contacts.hidden'],
    'контакты: точка вместо пустой' => [$CO, "(float) \$row['latitude'] ?: null", "(float) \$row['latitude']", 'cache', 'cache.contacts.point'],
];
