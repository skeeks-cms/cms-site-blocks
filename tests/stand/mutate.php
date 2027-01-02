<?php
/** Намеренные поломки показа, источников, кеша и хранения: убираем защиту в копии кода, названное испытание обязано упасть. */
$root = dirname(__DIR__, 2);
$S = 'source/';
$mutations = [
    // имя => [файл, было, стало, набор, испытание]
    'чужой сайт в записях' => [$S.'ContentRecords.php', '->cmsSite($context->site)->active()', '->active()', 'show', 'content.published'],
    'выключенные записи' => [$S.'ContentRecords.php', '->cmsSite($context->site)->active()', '->cmsSite($context->site)', 'show', 'content.published'],
    'будущие записи' => [$S.'ContentRecords.php', "['<=', \"\$table.published_at\", \$context->now]", "['<=', \"\$table.published_at\", \$context->now + 99999]", 'show', 'content.published'],
    'снятые записи' => [$S.'ContentRecords.php', "['>=', \"\$table.published_to\", \$context->now]", "['>=', \"\$table.published_to\", 0]", 'show', 'content.published'],
    'доступ к записи' => [$S.'ContentRecords.php', '$restricted && ($hidden', 'false && ($hidden', 'show', 'content.access'],
    'закрытые записи в общем кеше' => [$S.'ContentRecords.php', "\$type && \$type['active'] && \$type['restricted']", 'false', 'show', 'content.access'],
    'порядок без номера' => [$S.'ContentSource.php', "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_DESC]", "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_ASC]", 'show', 'content.sort'],
    'перечень без порядка' => [$S.'ListTrait.php', "isset(\$params['ids']) && !isset(\$params['sort'])", 'false', 'show', 'content.ids'],
    'выключенный вид содержимого' => [$S.'ContentTypes.php', "!\$found || !\$found['active']", '!$found', 'show', 'content.off'],
    'раздел чужого сайта' => [$S.'Sections.php', "->andWhere(['cms_site_id' => \$siteId, 'active' => 'Y'])\n            ->andWhere(['or', ['dir'", "->andWhere(['active' => 'Y'])\n            ->andWhere(['or', ['dir'", 'show', 'content.section.errors'],
    'выключенный раздел' => [$S.'Sections.php', "->andWhere(['cms_site_id' => \$siteId, 'active' => 'Y'])\n            ->andWhere(['or', ['dir'", "->andWhere(['cms_site_id' => \$siteId])\n            ->andWhere(['or', ['dir'", 'show', 'content.section.errors'],
    'подразделы под выключенным' => [$S.'Sections.php', "isset(\$open[(int) \$row['pid']])", 'true', 'show', 'content.section'],
    'ссылки разделов по кругу' => [$S.'Sections.php', 'isset($seen[(int) $target->id]) || count($seen) > self::REDIRECTS', 'count($seen) > 3 && ($target->redirect_tree_id = null) === null && false', 'show', 'section.url'],
    'разделы чужого сайта карточками' => [$S.'SectionRecords.php', "\"\$table.cms_site_id\" => (int) \$context->site->id, \"\$table.active\" => 'Y'", "\"\$table.active\" => 'Y'", 'show', 'section.list'],
    'контакты чужого сайта' => [$S.'ContactsSource.php', "\$shown = ['cms_site_id' => \$siteId] + ", '$shown = ', 'attack', 'attack.foreign'],
    'неизвестный параметр' => ['SiteBlocks.php', 'if (!$param) {', "if (!\$param && \$name === 'x') {", 'show', 'error.fallback'],
    'предел элементов' => [$S.'Param.php', '(int) $text > max($this->max, $this->wide)', 'false', 'lists', 'lists.wide'],
    'предел перечня' => [$S.'Param.php', 'count($ids) > $this->max', 'false', 'show', 'error.fallback'],
    'поля записи без чистки' => [$S.'SourceContext.php', '$clean = HtmlCleaner::clean($html, $simple);', '[$clean, $simple] = [$html, false];', 'attack', 'attack.html-field'],
    'простой текст поля молча' => [$S.'SourceContext.php', "\$simple and \$this->notice(", "false and \$this->notice(", 'edges', 'edges.hostile'],
    'общие стили с реплики' => ['theme/SharedAssets.php', "CmsSiteView::getDb()->useMaster(fn () => self::load(\$siteId, \$drafts))", "self::load(\$siteId, \$drafts)", 'edges', 'edges.replica'],
    'предел блоков' => ['SiteBlocks.php', '++$this->count > ($this->blockLimit ?? $this->maxBlocks)', 'false', 'show', 'limit.blocks'],
    'предел вложенности' => ['SiteBlocks.php', '$depth > $this->maxDepth', '$depth > 5', 'show', 'nested'],
    'расход страницы' => ['SiteBlocks.php', "new Budget(\$this->limits, \$this->page);\n        \$run = ", "new Budget(\$this->limits);\n        \$run = ", 'show', 'limit.page'],
    'расход из кеша' => ['SiteBlocks.php', "\$this->page->bytes(array_sum(array_map(fn (\$part)", 'abs(array_sum(array_map(fn ($part)', 'show', 'limit.page'],
    'признаки из шаблона' => ['SiteBlocks.php', 'return AuthorHtml::withoutReserved($result->html);', 'return $result->html;', 'show', 'markup.platform'],
    'ошибка уносит страницу' => ['SiteBlocks.php', "} catch (\\Throwable \$error) {\n            \$code = match", "} catch (BlockError \$error) {\n            \$code = match", 'show', 'error.source'],
    'стык перед блоком' => ['SiteBlocks.php', "\$i === \$last && !\$part instanceof BlockTag", "!\$part instanceof BlockTag", 'attack', 'attack.seams'],
    'стык после блока' => ['SiteBlocks.php', "\$i === \$last && !\$part instanceof BlockTag", "(\$i === \$last || \$part instanceof BlockTag)", 'attack', 'attack.seams'],
    'конец текста меняется' => ['SiteBlocks.php', "\$i === \$last && !\$part instanceof BlockTag", 'false', 'attack', 'attack.seams'],
    'код в запасном тексте шаблона' => ['html/TemplateBlocks.php', "if (\$code = Executable::added('', \$fallback)) {", 'if (false) {', 'attack', 'attack.template-fallback'],
    'чужой шаблон источника' => ['services/ViewStore.php', "\$view['source'] !== \$source || ", '', 'show', 'error.fallback'],
    'выключенный шаблон' => ['services/ViewStore.php', "if (!\$view['active']) {", 'if (false) {', 'show', 'views.publish'],
    'публикация без проверки' => ['services/ViewStore.php', 'if ($issues) {', 'if (false) {', 'show', 'views.publish'],
    'шаблон чужого сайта' => ['services/ViewStore.php', "->andWhere(['v.cms_site_id' => \$this->siteId])->all(", "->orderBy(['v.id' => SORT_ASC])->all(", 'attack', 'attack.foreign'],
    'правка чужого шаблона' => ['services/ViewStore.php', '(int) $view->cms_site_id !== $this->siteId || ', '', 'show', 'views.publish'],
    'редакция чужого шаблона' => ['services/ViewStore.php', '$version && (int) $version->cms_site_view_id !== (int) $view->id', 'false', 'show', 'views.publish'],
    'редакция меняется' => ['models/CmsSiteViewVersion.php', 'if (!$insert) {', 'if (false) {', 'show', 'views.versions'],
    'кеш без языка' => ['SiteBlocks.php', "array_diff_key(\$variables, ['site' => 1]), \$facts['year'] ? \$variables['site']['year'] : 0, \\Yii::\$app->language,", "array_diff_key(\$variables, ['site' => 1]),", 'cache', 'cache.key'],
    'кеш без адреса сайта' => ['SiteBlocks.php', "\\Yii::\$app->language, self::address(), self::imaging()];\n    }", "\\Yii::\$app->language, self::imaging()];\n    }", 'cache', 'cache.key'],
    'кеш без вида картинок' => ['SiteBlocks.php', "\\Yii::\$app->language, self::address(), self::imaging()];\n    }", "\\Yii::\$app->language, self::address()];\n    }", 'cache', 'cache.key'],
    'кеш без редакции' => ['SiteBlocks.php', "['block', (int) \$site->id, \$view['version'],", "['block', (int) \$site->id, \$view['id'],", 'cache', 'cache.key'],
    'кеш без открытого пункта' => [$S.'MenuSource.php', "implode(',', array_map(fn (\$id, \$mark) => \"\$id:\$mark\", array_keys(\$marks), \$marks))", "''", 'cache', 'cache.menu'],
    'кеш без срока публикации' => ['cache/BlockCache.php', '$until === null ? PHP_INT_MAX : $until - time()', 'PHP_INT_MAX', 'cache', 'cache.time'],
    'метки после загрузки' => ['cache/FixedTagDependency.php', 'if ($this->data === null) {', 'if (true) {', 'cache', 'cache.race'],
    'сброс только внутри транзакции' => ['cache/DataTags.php', 'self::$pending += array_fill_keys($tags, true);', '', 'cache', 'cache.transaction'],
    'поле записи не сбрасывает' => ['cache/DataTags.php', "            case 'cms_content_element_property':\n", '', 'cache', 'cache.content'],
    'прежний вид записи не сбрасывает' => ['cache/DataTags.php', "[\$record->content_id, \$old['content_id'] ?? null]", '[$record->content_id]', 'cache', 'cache.moved'],
    'прежний сайт записи не сбрасывает' => ['cache/DataTags.php', "foreach ([\$record->cms_site_id, \$old['cms_site_id'] ?? null] as \$site) {", 'foreach ([$record->cms_site_id] as $site) {', 'cache', 'cache.moved'],
    'выключенный раздел записи' => [$S.'SectionRecords.php', ", \"\$table.active\" => 'Y'", '', 'show', 'content.section.off'],
    'чужой раздел записи' => [$S.'SectionRecords.php', "\"\$table.cms_site_id\" => (int) \$context->site->id, ", '', 'show', 'content.section.off'],
    'раздел не сбрасывает' => ['cache/DataTags.php', "return array_map(fn (\$site) => self::tree(", "return [] ?: array_map(fn (\$site) => 'x'.self::tree(", 'cache', 'cache.menu'],
    'удаление не сбрасывает' => ['cache/DataTags.php', 'BaseActiveRecord::EVENT_AFTER_UPDATE, BaseActiveRecord::EVENT_AFTER_DELETE]', 'BaseActiveRecord::EVENT_AFTER_UPDATE]', 'cache', 'cache.contacts'],
    'ошибка не помнится' => ['SiteBlocks.php', 'if ($errorKey && !$this->pageIsFull()) {', 'if (false) {', 'cache', 'cache.error'],
    'запрос на каждую запись' => [$S.'ContentRecords.php', ": Url::to(['/cms/content-element/view', 'model' => \$model]);", ": \$model->cmsTree?->name.Url::to(['/cms/content-element/view', 'model' => \$model]);", 'load', 'load.content'],
    'загружается лишнее' => [$S.'SourceContext.php', 'if ($this->uses === null) {', 'if (true) {', 'load', 'load.uses'],
    // --- часть «б»: связи
    'связанная запись чужого сайта и выключенная' => [$S.'ContentRecords.php', "\$query->cmsSite(\$context->site)->active()->andWhere(", '$query->andWhere(', 'links', 'links.access'],
    'связанная запись без срока' => [$S.'ContentRecords.php', "['<=', \"\$table.published_at\", \$context->now]", "['<=', \"\$table.published_at\", \$context->now + 99999]", 'links', 'links.access'],
    'связанная запись без доступа' => [$S.'ContentRecords.php', "\$restricted && (\$hidden", 'false && ($hidden', 'links', 'links.permission'],
    'связь с доступом в общем кеше' => [$S.'ContentRecords.php', "\$type && \$type['active'] && \$type['restricted']", 'false', 'links', 'links.permission'],
    'связанная запись не сбрасывает кеш' => [$S.'Properties.php', "            array_push(\$tags, ...\$more);\n        }\n\n        return \$tags;", "        }\n\n        return \$tags;", 'links', 'links.cache'],
    'срок связанной записи' => [$S.'ContentRecords.php', "        foreach (\$types as \$type) {\n            \$context->watch(\$type['id']);", "        foreach (\$context->watched() ? [] : \$types as \$type) {\n            \$context->watch(\$type['id']);", 'links', 'links.cache'],
    'предел поля' => [$S.'Properties.php', "(\$seen[\$code][\$row['element_id']] ?? 0) + 1) > \$context->links->perField) {\n                    \$context->notice", "(\$seen[\$code][\$row['element_id']] ?? 0) + 1) > 9999) {\n                    \$context->notice", 'links', 'links.limits'],
    'предел блока' => [$S.'LinkLimits.php', 'min($wanted, max(0, $this->limit - $this->taken))', '$wanted', 'links', 'links.limits'],
    'неполный блок в общем кеше' => ['SiteBlocks.php', '$dependency && !$context->incomplete', '$dependency', 'links', 'links.limits'],
    'запрос на каждую связь' => [$S.'SectionRecords.php', "'code' => \$tree->code, 'name' => (string) \$tree->name, 'url'", "'code' => \$tree->code, 'name' => (string) CmsTree::find()->select('name')->andWhere(['id' => \$id])->scalar(), 'url'", 'load', 'load.section'],
    'запрос на каждую связанную запись' => [$S.'ContentRecords.php', ": Url::to(['/cms/content-element/view', 'model' => \$model]);", ": \$model->cmsSite?->id.Url::to(['/cms/content-element/view', 'model' => \$model]);", 'links', 'links.queries'],
    'загружаются все связи' => [$S.'SourceContext.php', 'if ($this->uses === null) {', 'if (true) {', 'fragments', 'fragment.loads'],
    'связь без вида содержимого не сбрасывает кеш' => ['cache/DataTags.php', '$tags[self::contents((int) $site)] = true;', '', 'links', 'links.any'],
    'поле такой связи не сбрасывает кеш' => ['cache/DataTags.php', "(int) \$row['content_id']), self::contents((int) \$row['cms_site_id'])] : []", "(int) \$row['content_id'])] : []", 'links', 'links.any'],
    // текущая страница
    'нет раздела — список без отбора' => ['SiteBlocks.php', "\$params[\$name] = (string) (\$page->section?->id ?? throw", "if (!\$page->section) { unset(\$params[\$name]); continue; }\n                \$params[\$name] = (string) (\$page->section?->id ?? throw", 'current', 'current.section'],
    'раздел чужого сайта открыт' => [$S.'CurrentPage.php', '$section instanceof CmsTree && (int) $section->cms_site_id === $siteId', '$section instanceof CmsTree', 'current', 'current.section'],
    'кеш без текущей страницы' => ['SiteBlocks.php', "\$rule->variant, \$pageKey,", '$rule->variant,', 'current', 'current.exclude'],
    'кеш без данных страницы' => ['SiteBlocks.php', "array_diff_key(\$variables, ['site' => 1]), \$facts", '[], $facts', 'current', 'page.variables'],
    'запись другого вида в current' => [$S.'Properties.php', '!$element || ($target && (int) $element->content_id !== $target)', '!$element', 'current', 'current.filter'],
    // сроки, min-items, вопросы
    'until входит' => ['Period.php', '$now < $end', '$now <= $end', 'current', 'period.parse'],
    'время сервера' => ['SiteTime.php', "\$app?->get('formatter')->timeZone ?: \$app?->timeZone", "'UTC'", 'current', 'period.parse'],
    'несуществующая дата' => ['Period.php', "\$date && \$date->format(substr(\$format, 1)) === \$text", '$date', 'current', 'period.parse'],
    'вне срока — запасной текст' => ['SiteBlocks.php', "return new BlockResult('', 'off');", "return new BlockResult(\$tag->fallback, 'off');", 'current', 'period.show'],
    'min-items не действует' => ['SiteBlocks.php', '$empty = $count < $minItems;', '$empty = $count < 1;', 'current', 'min-items'],
    'обёртка пустой секции' => ['SiteBlocks.php', '$result = $inner ? $this->wrap(', '$result = true ? $this->wrap(', 'current', 'min-items'],
    'скрипт в разметке вопросов' => ['SiteBlocks.php', ' | JSON_HEX_TAG', '', 'current', 'faq.markup'],
    'вопрос повторяется' => ['SiteBlocks.php', '$questions[md5(serialize($question))]', '$questions[uniqid("", true)]', 'current', 'faq.markup'],
    'разметка автора повторяется' => ['SiteBlocks.php', '!empty($view->params[self::OWN_FAQ])', 'false', 'current', 'faq.markup'],
    'своя разметка без блоков не замечена' => ['SiteBlocks.php', "        self::noticeFaq(\$html);\n\n        return \$html;\n    }\n\n    public function sections(", "        return \$html;\n    }\n\n    public function sections(", 'current', 'faq.areas'],
    'своя разметка из шаблона не замечена' => ['SiteBlocks.php', "        // Уже с блоками: разметку мог поставить и шаблон, и текст записи.\n        self::noticeFaq(\$html);", '', 'current', 'faq.areas'],
    'отметка стирается при создании компонента' => ['SiteBlocks.php', "        \$this->reset();\n    }\n\n    /** Фильтр", "        \$this->beginPage();\n    }\n\n    /** Фильтр", 'current', 'faq.areas'],
    'отметка живёт до следующей страницы' => ['SiteBlocks.php', 'unset($view->params[self::OWN_FAQ]);', '', 'current', 'faq.pages'],
    'разметка только на первой странице процесса' => ['SiteBlocks.php', '$this->attached === $view', '$this->attached', 'current', 'faq.pages'],
    'обычная страница создаёт компонент' => ['SiteBlocks.php', 'if (!AuthorHtml::isPlain($html)) {', 'if (\Yii::$app->get("siteBlocks")) {', 'current', 'faq.areas'],
    'ответ не сверяется с выведенным' => ['SiteBlocks.php', 'VisibleText::answer($visible, $question, $answers)', '($answers[0] ?? null)', 'current', 'faq.visible'],
    'процессы: сброс только своего кеша' => ['Bootstrap.php', 'DataTags::subscribe();', '', 'processes', 'processes.save'],
    'процессы: сброс только внутри транзакции' => ['cache/DataTags.php', 'self::$pending += array_fill_keys($tags, true);', '', 'processes', 'processes.transaction'],
    // фрагменты
    'фрагмент не проверяет зависимых' => ['services/ViewStore.php', 'if ($broken = $this->broken([(int) $view->id => (int) $version->id])) {', 'if (false) {', 'fragments', 'fragment.dependents'],
    'зависимые через фрагмент' => ['services/ViewStore.php', "\$shown[\$user][0]->purpose === 'fragment' and \$queue[] = (string) \$user;", '', 'fragments', 'fragment.usage'],
    'стоящий фрагмент выключается' => ['services/ViewStore.php', "!\$active && \$view->purpose === 'fragment' &&", 'false &&', 'fragments', 'fragment.dependents'],
    'кеш без редакций фрагментов' => ['SiteBlocks.php', "\$view['version'], \$facts['fragments'], \$type, \$params", "\$view['version'], \$type, \$params", 'fragments', 'fragment.version'],
    'фрагменты двух сайтов в одном движке' => ['SiteBlocks.php', '$this->engine === null || $this->engineSite !== (int) $site->id', '$this->engine === null', 'fragments', 'fragment.site'],
    'блок во фрагменте' => ['SiteBlocks.php', "            if (stripos(\$text, '<'.AuthorHtml::TAG) !== false) {\n                throw new TemplateError('fragment.block', 'Блок во", "            if (false) {\n                throw new TemplateError('fragment.block', 'Блок во", 'fragments', 'fragment.params'],
    'вид параметра не проверяется' => ['services/SiteFragments.php', "                throw new TemplateError('fragment.params', \"Параметр фрагмента «{\$name}»: вида", "                \$type = Type::string();\n                false and throw new TemplateError('fragment.params', \"Параметр фрагмента «{\$name}»: вида", 'fragments', 'fragment.params'],
    'применение по записи, а не по разбору' => ['SiteBlocks.php', '$check->parsed ? $check->fragments : null', 'null', 'fragments', 'fragment.usage'],
    'слитная запись render' => ['services/SiteFragments.php', '~\{%-?\s*render\s*["', '~\{%-?\s*render\s+["', 'fragments', 'fragment.usage'],
    'применение в сломанном шаблоне' => ['SiteBlocks.php', '$names ?? SiteFragments::named($text)', '$names ?? []', 'fragments', 'fragment.usage'],
    // стили
    'стили без проверки при записи' => ['css/Stylesheets.php', "\$css === '' || \$error ||", "\$css === '' ||", 'fragments', 'css.unsafe'],
    'стили без проверки при публикации' => ['SiteBlocks.php', "CssCheck::errors((string) (\$parts['css'] ?? ''))", '[]', 'fragments', 'css.unsafe'],
    'стили раньше темы' => ['css/Stylesheets.php', "['depends' => \$after, 'appendTimestamp' => false]", "['appendTimestamp' => false]", 'fragments', 'css.page'],
    'стили шаблона раньше фрагмента' => ['css/Stylesheets.php', '$this->files[self::FRAGMENT] + $this->files[self::VIEW]', '$this->files[self::VIEW] + $this->files[self::FRAGMENT]', 'fragments', 'css.page'],
    'стили невыведенного фрагмента' => ['SiteBlocks.php', 'foreach ($fragments as $code) {
            $text', 'foreach (array_keys($pointers) as $code) {
            $this->fragments->preload("{% render \'".$code."\' %}");
            $text', 'fragments', 'css.page'],
    'файл стилей не восстанавливается' => ['css/Stylesheets.php', '!is_file($file) && !$this->write($file, $css(), $name)', 'false', 'fragments', 'css.version'],
    'стили пустого блока' => ['SiteBlocks.php', "        if (\$entry['parts']) {\n            \$this->addFiles(", "        if (true) {\n            \$this->addFiles(", 'fragments', 'css.page'],
];

// php mutate.php — показ и хранение, php mutate.php sets — шаблоны через API и наборы: идут рядом, у каждой поломки свой сайт.
// php mutate.php race — гонки, по одной и когда стенд свободен: без свободных процессоров одновременности нет и поломка не видна.
// php mutate.php product — товары и skip, php mutate.php buttons — кнопки корзины, избранного и сравнения, закрытие 18+.
// php mutate.php cards — своя карточка в списках темы, php mutate.php rcards — карточки брендов, коллекций и разделов.
// php mutate.php hparts — корзина, избранное и сравнение в своей шапке.
// php mutate.php bfields — поля «Бренд» и «Коллекция», обязательные поля в API.
// php mutate.php rights — скидки по ролям, php mutate.php labels — метки карточки без остальных полей товара, php mutate.php ready — образцы с готовым поведением.
// php mutate.php refs — бренды, коллекции, показатели, число товаров.
// php mutate.php more — «Показать ещё», php mutate.php opages — своя страница бренда и коллекции, php mutate.php signed — источник с подписью и кеш товаров, php mutate.php meta — блоки в заголовках и скрытые контакты, php mutate.php kept — собранная шапка в кеше, php mutate.php data — телефон и время, меню из выбранных разделов, число записей, php mutate.php list — карта и выбор, php mutate.php form — готовый HTML и форма, php mutate.php area — шапка и подвал, php mutate.php record — своя страница записи, php mutate.php sections — страница из секций, php mutate.php admin — её экран в админке, поиск и копия раздела.
$part = $argv[1] ?? '';
$isRace = fn ($mutation) => in_array($mutation[3], ['race', 'prace'], true) || str_ends_with($mutation[4], '.race');
$mutations = match ($part) {
    'sets', 'sections', 'admin', 'record', 'area', 'sarea', 'form', 'list', 'kept', 'data', 'meta', 'product', 'buttons', 'signed', 'time', 'refs', 'hparts', 'bfields', 'cards', 'rcards', 'opages', 'more', 'rights', 'labels', 'ready', 'inserts' => array_filter(require __DIR__."/mutations-$part.php", fn ($mutation) => !$isRace($mutation)),
    'race' => array_filter((require __DIR__.'/mutations-sets.php') + (require __DIR__.'/mutations-record.php'), $isRace),
    default => $mutations,
};
$queue = [];
$bad = 0;
$tmp = '/tmp/sx-stand-mutate'.($part !== '' ? "-$part" : '');
exec('rm -rf '.$tmp);
foreach (array_filter($mutations, fn ($name) => !getenv('SX_MUTATION') || str_contains($name, getenv('SX_MUTATION')), ARRAY_FILTER_USE_KEY) as $name => $mutation) {
    [$file, $from, $to, $suite, $test] = $mutation;
    // cms:, mcp:, search:, form2:, shop: и theme: — файлы соседних пакетов: загрузчик стенда берёт их раньше настоящих.
    [$package, $file] = str_contains($file, ':') ? explode(':', $file, 2) : ['', $file];
    $code = file_get_contents($package ? dirname($root).'/'.['cms' => 'cms', 'mcp' => 'cms-mcp', 'search' => 'cms-search', 'form2' => 'cms-module-form2', 'shop' => 'cms-shop', 'theme' => 'theme-unify-shop'][$package]."/src/$file" : "$root/src/$file");
    $code = str_replace("\r\n", "\n", $code);
    if (substr_count($code, $from) !== 1) {
        echo "НЕТ МЕСТА  $name: в $file искомое встречается ".substr_count($code, $from)." раз\n";
        $bad++;
        continue;
    }
    $dir = $tmp.'/'.count($queue);
    exec("mkdir -p $dir && cp -r $root/src $dir");
    // Вид виджета ищут рядом с его классом, а магазин сверяет, что расчёт цены весь из одного пакета: эти копируются целиком.
    in_array($package, ['form2', 'shop', 'theme'], true) and exec('cp -r '.dirname($root).'/'.['form2' => 'cms-module-form2', 'shop' => 'cms-shop', 'theme' => 'theme-unify-shop'][$package]."/src $dir/".($package === 'theme' ? 'theme-unify-shop' : $package));
    $target = $dir.'/'.(['' => 'src', 'theme' => 'theme-unify-shop'][$package] ?? $package).'/'.$file;
    is_dir(dirname($target)) || mkdir(dirname($target), 0777, true);
    $code = str_replace($from, $to, $code);
    // Одной правки бывает мало: защиты две, и обе в одном файле.
    foreach ($mutation[5] ?? [] as $one => $two) {
        substr_count($code, $one) === 1 or exit("НЕТ МЕСТА  $name: вторая правка\n");
        $code = str_replace($one, $two, $code);
    }
    file_put_contents($target, $code);
    $queue[] = [$name, "$dir/src", $suite, $test];
}
/** Прогоны рядом друг с другом: [имя, папка с кодом, набор, испытание, способ]. Ответ — [код или сигнал, журнал] в том же порядке. */
$run = function (array $queue, ?int $jobs = null): array {
    $running = $done = [];
    $jobs ??= (int) (getenv('SX_JOBS') ?: 8);
    while ($queue || $running) {
        while ($queue && count($running) < $jobs) {
            $i = array_key_first($queue);
            [, $src, $suite, $test, $way] = $queue[$i];
            unset($queue[$i]);
            $process = proc_open(['timeout', '-s', 'KILL', $way === 'SX_ONLY' ? '40' : '100', PHP_BINARY, __DIR__.'/run.php', $suite], [1 => ['file', "$src.log", 'w'], 2 => ['file', "$src.log", 'a']], $pipes, null, ['SX_SRC' => $src, $way => $test, 'ENV' => 'dev', 'PATH' => getenv('PATH')]);
            $running[$i] = [$process, $src];
        }
        foreach ($running as $i => [$process, $src]) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                unset($running[$i]);
                $done[$i] = [$status['exitcode'] !== 0 || $status['signaled'], file_get_contents("$src.log")];
            }
        }
        usleep(20000);
    }

    return $done;
};
// Сначала каждое названное испытание — одно и на целом коде: то, что падает и без поломки, «заметило» бы любую. Не идёт одно — идёт следом за прежними.
$ways = $whole = [];
foreach ($queue as [, , $suite, $test]) {
    $whole["$suite $test"] ??= [null, $tmp.'/whole-'.count($whole).'/src', $suite, $test, 'SX_ONLY'];
}
foreach ($whole as [, $src]) {
    exec('mkdir -p '.dirname($src)." && ln -s $root/src $src");
}
foreach (['SX_ONLY', 'SX_UNTIL'] as $way) { // второй способ — без соседей: им достаётся и то, что упало от чужого бренда
    foreach ($run(array_map(fn ($job) => [4 => $way] + $job, array_diff_key($whole, $ways)), $way === 'SX_UNTIL' ? 1 : null) as $key => [$isBad, $log]) {
        // Прежние испытания набора могут упасть и сами: рядом другие поломки. Важно, что названное прошло.
        $test = $whole[$key][3];
        if (str_contains($log, "> $test\n") && !str_contains($log, "FAIL $test:") && (!$isBad || str_contains($log, 'пройдено '))) {
            $ways[$key] = $way;
        } elseif ($way === 'SX_UNTIL') {
            echo "НЕ ИДЁТ БЕЗ ПОЛОМКИ  $test\n".mb_substr($log, 0, 600)."\n";
            $bad++;
        }
    }
}
$chained = count(array_filter($ways, fn ($way) => $way === 'SX_UNTIL'));
$queue = array_map(fn ($job) => [...$job, $ways["$job[2] $job[3]"] ?? 'SX_ONLY'], $queue);
$results = $run($queue);
// Упасть обязано само испытание (или PHP на нём): синтаксическая ошибка и сбой до него защитой не считаются.
$isCaught = function (int $i, array $result) use ($queue): bool {
    [$isBad, $log] = $result;
    [, , , $test, $way] = $queue[$i];

    return str_contains($log, "> $test\n") && $isBad && ($way === 'SX_ONLY' || str_contains($log, "FAIL $test:") || !str_contains($log, 'пройдено '))
        && !preg_match('~Parse error|ParseError|syntax error, unexpected|Undefined (constant|function)|undefined (method|function)~', $log);
};
// Справочники магазина одни на всю базу: бренд, добавленный соседом посреди испытания, сам меняет подпись, и поломка подписи не видна. Незамеченное
// проверяется ещё раз без соседей, и решает этот прогон.
$again = array_filter($queue, fn ($i) => !$isCaught($i, $results[$i]), ARRAY_FILTER_USE_KEY);
$results = $run($again, 1) + $results;
ksort($results);
foreach ($results as $i => $result) {
    [$name, , , $test] = $queue[$i];
    $caught = $isCaught($i, $result);
    printf("%s  %s -> %s%s\n", $caught ? 'ЗАМЕЧЕНО' : 'ПРОПУЩЕНО', $name, $test, $caught ? (isset($again[$i]) ? '  (без соседей)' : '') : "\n".mb_substr($result[1], 0, 900));
    $bad += $caught ? 0 : 1;
}
$chained and print("\nвместе с прежними испытаниями набора: $chained\n");
echo "\nполомок ".count($mutations).", не замечено $bad\n";
exit($bad ? 1 : 0);
