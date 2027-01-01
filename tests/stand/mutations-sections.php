<?php
/** Намеренные поломки страницы из секций: файл пакета, cms: — ядра, mcp: — cms-mcp. */
$ST = 'section/SectionStore.php';
$PS = 'section/PageState.php';
$SN = 'section/PageSnapshot.php';
$PV = 'section/PageView.php';
$CS = 'changes/ChangeSets.php';
$SB = 'SiteBlocks.php';
$KD = 'changes/SectionKind.php';
$OK = 'changes/SectionOrderKind.php';
$MT = 'mcp/PageTexts.php';

return [
    // показ
    'набор: заголовок рядом с текстом назван пустым' => ['section/SectionStore.php', "' ', \$around)) === ''", "'', '')) === ''", 'ssets', 'ssets.heading'],
    'набор: родитель из набора забыт' => ['changes/ChangeSets.php', '$parent && $parent->isSectioned() or', 'false or', 'ssets', 'ssets.leaks'],
    'набор: вторая пара цветов без проверки' => ['theme/Palette.php', "'second_theme_bg_color' => 'color'", "'second_theme_bg_color' => 'any'", 'assets', 'palette.more'],
    'секция: скрытая видна' => [$PS, "\$section['is_shown'] && Period::includes(", 'Period::includes(', 'sections', 'sections.edit'],
    'секция: срок не важен' => [$PS, "&& Period::includes(\$section['show_from'], \$section['show_until'], \$now)", '', 'sections', 'sections.period'],
    'секция: граница until входит' => ['Period.php', '$until > $now)', '$until >= $now)', 'sections', 'sections.period'],
    'секция: граница from не входит' => ['Period.php', '$from <= $now)', '$from < $now)', 'sections', 'sections.period'],
    'секция: ошибка одной уносит страницу' => [$SB, "                \$page .= \$this->section(\$state, \$id, \$texts[\$id], microtime(true) > \$deadline);\n            } catch (\\Throwable \$error) {", "                \$page .= \$this->section(\$state, \$id, \$texts[\$id], microtime(true) > \$deadline);\n            } catch (\\LogicException \$error) {", 'sections', 'sections.blocks'],
    'секция: испорченный HTML выводится' => [$SB, "if (md5(\$texts['html']) !== \$section['facts']['hash']) {", 'if (false) {', 'sections', 'sections.blocks'],
    'секция: сломанный шаблон ломает соседей' => [$SB, "\$html === \$own ? null : (new SectionHtml(\$html, false))->error", 'null', 'sections', 'sections.blocks'],
    'секция: пустая с обёрткой' => [$SB, "if (\$html === \$own ? \$section['facts']['blank'] : SectionHtml::isBlank(\$html)) {", 'if (false) {', 'sections', 'sections.wrap'],
    'секция: стили и скрипт пустой секции' => [$SB, "            return '';\n        }\n        if (\$texts['css'] !== '') {", "        }\n        if (\$texts['css'] !== '') {", 'sections', 'sections.assets'],
    'секция: вопрос без экранирования' => ['html/SectionHtml.php', "\$text .= \" \$name=\\\"\".htmlspecialchars(\$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'\"';", "\$text .= \" \$name=\\\"\$value\\\"\";", 'sections', 'sections.wrap'],
    'секция: второй такой же якорь' => [$PS, "if (in_array(\$section['code'], \$other['facts']['ids'], true)) {", 'if (false) {', 'sections', 'sections.codes'],
    'секция: прежний текст вместо скрытых' => [$SB, 'if (!$state->sections) {', 'if (!$state->shown(Period::now())) {', 'sections', 'sections.edit'],
    'секция: пустая страница до первой секции' => [$SB, "if (!\$state->sections) { // ни одна ещё не публиковалась: пустой страницы посетитель не видит", 'if (false) { //', 'sections', 'sections.text'],
    'секция: предел времени' => [$SB, 'microtime(true) > $deadline)', 'false)', 'sections', 'sections.limits'],
    'секция: прежний текст в списке' => ['source/SectionRecords.php', "\$uses('text') && PageState::isPage(\$tree)", 'false', 'sections', 'sections.source'],
    // черновики
    'секция: непоказанный черновик по коду' => ['mcp/SectionService.php', "isset(\$state->sections[(int) \$section->id]) or throw \$store->unknown(\$section->code);", '', 'ssets', 'ssets.scenario'],
    'секция: вид страницы не назван' => ['mcp/SectionService.php', "->view === PageState::VIEW ? '' :", "->view !== null ? '' :", 'ssets', 'ssets.view.hint'],
    'секция: чужая редакция черновиком' => [$ST, "->andWhere(['id' => \$id, 'cms_site_section_id' => \$section->id])", "->andWhere(['id' => \$id])", 'ssets', 'ssets.alien'],
    // сохранение
    'секция: незаконченный HTML' => [$ST, 'if ($html->error) {', 'if (false) {', 'sections', 'sections.finished'],
    'секция: чужой CSS' => [$ST, "if (\$error = CssCheck::error(\$content['css']) ?? JsCheck::error(\$content['js'])) {", 'if (false) {', 'sections', 'sections.finished'],
    'секция: предел одной' => [$ST, "if (strlen(\$content[\$part]) > \$limit) {", 'if (false) {', 'sections', 'sections.finished'],
    'секция: предел страницы' => [$ST, 'if ($size > $this->blocks->pageBytes) {', 'if (false) {', 'sections', 'sections.limits'],
    'секция: предел числа' => [$ST, 'if (count($state->sections) > $this->blocks->maxSections) {', 'if (false) {', 'sections', 'sections.limits'],
    'секция: повтор кода' => [$ST, "foreach (\$places as \$code => \$sections) {", 'foreach ([] as $code => $sections) {', 'sections', 'sections.codes'],
    'секция: вложенные коды не считаются' => [$ST, "foreach ([\$section['code'], ...\$section['facts']['parts']] as \$code) {", "foreach ([\$section['code']] as \$code) {", 'sections', 'sections.codes'],
    'секция: другой код в HTML' => [$ST, 'if ($copied === null || $part !== $copied) {', 'if (false) {', 'sections', 'sections.wrap'],
    'секция: длина вопроса' => [$ST, '$length < 8 || $length > 200', 'false', 'sections', 'sections.edit'],
    'секция: чужая правка теряется' => [$ST, 'if ($revisionOf($section, $now) !== $revision) {', 'if (false) {', 'sections', 'sections.edit'],
    'секция: создание поверх' => [$ST, 'if ($now && $revision === null) {', 'if (false) {', 'sections', 'sections.edit'],
    'секция: код в базу как есть' => [$ST, "Pcre::match(CmsSiteSection::CODE, \$code) ? CmsSiteSection::find()", 'true ? CmsSiteSection::find()', 'sections', 'sections.edit'],
    'секция: чужой сайт' => [$ST, "->andWhere(['id' => \$id, 'cms_site_id' => \$this->siteId])", "->andWhere(['id' => \$id])", 'sections', 'sections.foreign'],
    'секция: раздел чужого сайта' => [$ST, '$tree && (int) $tree->cms_site_id === $this->siteId ?', '$tree ?', 'sections', 'sections.foreign'],
    'секция: с другой страницы' => ['mcp/SectionService.php', 'if ($treeId !== null && $treeId !== (int) $section->cms_tree_id) {', 'if (false) {', 'sections', 'sections.foreign'],
    'секция: выключено настройкой' => [$ST, "self::isEnabled() || throw", 'true || throw', 'sections', 'sections.off'],
    'деление: предел числа' => ['section/SectionSplit.php', 'if (count($starts) > $max) {', 'if (false) {', 'ssets', 'ssets.split.limits'],
    'деление: предел размера' => ['section/SectionSplit.php', 'if (strlen($text) > $maxBytes) {', 'if (false) {', 'ssets', 'ssets.split.limits'],
    'деление: огромный заголовок' => ['section/SectionSplit.php', "\$token['start'] - \$inside > 4096 ? '' :", '', 'ssets', 'ssets.split.limits'],
    'предупреждение о чужой странице' => [$ST, "return \$view === 'content-landing' || \$home", 'return false', 'ssets', 'ssets.leaks'],
    'без права читать: коды в порядке' => [$ST, "(\$this->canRead() ? implode(', ', \$lost) : count(\$lost))", "implode(', ', \$lost)", 'sections', 'sections.blind'],
    'без права читать: повтор кода' => [$ST, 'return $this->access?->has(\'cms.tree.read\') ?? true;', 'return true;', 'sections', 'sections.blind'],
    'без права читать: название в ответе' => ['mcp/SectionService.php', "if (!\$this->access()->has('cms.tree.read')) { //", 'if (false) { //', 'sections', 'sections.blind'],
    // порядок
    'порядок: чужая перестановка' => [$ST, 'if ($revision !== $state->orderState()) {', 'if (false) {', 'sections', 'sections.order'],
    'порядок: не весь список' => [$ST, 'count($codes) !== count(array_unique($codes)) || count($codes) !== count($known)', 'false', 'sections', 'sections.order'],
    'порядок: новая секция теряется' => [$PS, 'foreach ([...$order, ...array_keys($sections)] as $id) {', 'foreach ($order ?: array_keys($sections) as $id) {', 'sections', 'sections.order'],
    'порядок: конфликт в наборе' => [$OK, 'return $this->state($item) === $item->base_state;', 'return true;', 'ssets', 'ssets.conflict'],
    'порядок: набор со старым списком' => [$CS, "if (!\$return && \$page['order'] !== null && (array_diff(", "if (false && (array_diff(", 'ssets', 'ssets.scenario'],
    // история
    'история: возврат поверх чужого' => [$ST, 'if ($later && !($confirm && $revision === self::revision($now))) {', 'if (false) {', 'sections', 'sections.history'],
    'история: одного confirm хватает' => [$ST, '!($confirm && $revision === self::revision($now))', '!$confirm', 'sections', 'sections.history'],
    'история: кусок без редакции' => ['mcp/SectionService.php', "\$this->text(\$arguments, 'revision', true), null, \$arguments)", "\$this->text(\$arguments, 'revision'), null, \$arguments)", 'sections', 'sections.history'],
    // прежний текст и вид
    'текст: запись в невидимое' => [$MT, "if (\$view === PageState::VIEW && in_array('description_full', \$changed, true)) {", 'if (false) {', 'sections', 'sections.text'],
    'текст: запись куском под замком' => [$PV, "if (!self::\$trusted && \$model instanceof CmsTree && \$field === 'description_full'", "if (false && \$field === 'description_full'", 'sections', 'sections.lock'],
    'текст: запись в набор' => [$CS, 'if ($view === PageState::VIEW && $text !== (string) $this->sections->tree($treeId)->description_full) {', 'if (false) {', 'ssets', 'ssets.view'],
    'текст: публикация в невидимое' => [$CS, 'if (!$return && $after->view === PageState::VIEW && $after->text !== $now->text) {', 'if (false) {', 'ssets', 'ssets.view'],
    'вид: без секций' => [$PV, 'if ($after->view === PageState::VIEW && !$after->state->sections) {', 'if (false) {', 'sections', 'sections.text'],
    'вид: набор без секций' => [$CS, 'if ($after->view === PageState::VIEW && !$after->state->sections) {', 'if (false) {', 'ssets', 'ssets.view'],
    'вид: возврат истории без проверки' => ['cms:revision/Revisions.php', '$guard && call_user_func($guard, $model, $field, $value, $kind);', '', 'sections', 'sections.text'],
    'вид: набор проверяется дважды' => [$PV, 'if (self::$trusted || ', 'if (', 'ssets', 'ssets.view.script'],
    'вид: кусками' => ['cms:revision/Revisions.php', 'if ($type !== self::THEME && !in_array($field, self::RECORD_FIELDS, true)) {', 'if (false) {', 'sections', 'sections.text'],
    'вид: пусто вместо NULL' => ['cms:revision/Revisions.php', "\$value === '' && !in_array(\$field, self::RECORD_FIELDS, true) ? null : \$value", '$value', 'core', 'core.fields'],
    // право на скрипт
    'скрипт: сразу на сайт' => [$ST, 'if ($added = PageSnapshot::added($before, $after)) {', 'if (false) {', 'sections', 'sections.script'],
    'скрипт: в скрытой секции' => [$SN, "self::without(\$pieces, Executable::find(\$was[\$id]['html'] ?? ''))", '[]', 'sections', 'sections.script'],
    'скрипт: сроком потом' => [$SN, "\$after->isSectioned() && \$section['is_shown'] && (\$section['show_until'] === null || \$section['show_until'] > \$now)", "\$after->isSectioned() && isset(\$after->state->shown(\$now)[\$id])", 'sections', 'sections.script.later'],
    'скрипт: поле js' => [$SN, "\$scripts[] = \$texts['js'];", '', 'sections', 'sections.script'],
    'скрипт: показ скрытой с js' => [$SN, " || \$shown && !(\$before->isSectioned() && isset(\$visible[\$id]))", '', 'sections', 'sections.script.shown'],
    'скрипт: скрытая одалживает код' => [$SN, 'isset($visible[$id]) and array_push($known,', 'array_push($known,', 'sections', 'sections.script'],
    'скрипт: соседняя одалживает код' => [$SN, '$touched = $same ? [...$changed, ...$gone] : $before->state->ids();', '$touched = $before->state->ids();', 'ssets', 'ssets.script'],
    'скрипт: число повторов' => [$SN, "\$known[\$piece]--;", '', 'ssets', 'ssets.script.twice'],
    'скрипт: черновик набора' => [$CS, "\$same or \$this->assertPageScripts(\$before,", "\$same or (fn (...\$x) => null)(\$before,", 'ssets', 'ssets.script'],
    'скрипт: публикация набора' => [$CS, 'if (self::isWhole($page) && ($added = PageSnapshot::added($page[0], $page[1]))) {', 'if (false) {', 'ssets', 'ssets.script'],
    'скрипт: песочница по странице' => [$CS, "if (self::isWhole(\$page) && PageSnapshot::added(\$page[0], \$page[1])) {", 'if (false) {', 'ssets', 'ssets.script'],
    'скрипт: вид страницы в набор' => [$CS, "\$this->assertPageScripts(\$before, \$this->inSet(\$set, \$id), 'вид страницы');", '', 'ssets', 'ssets.script'],
    'скрипт: вид сразу на сайт' => [$PV, 'if ($added = PageSnapshot::added($before, $after)) {', 'if (false) {', 'ssets', 'ssets.script'],
    // набор
    'набор: конфликт секции' => [$KD, 'return $this->state($item) === $item->base_state;', 'return true;', 'ssets', 'ssets.conflict'],
    'набор: чужая правка при возврате' => [$KD, "(int) \$this->section(\$item)->current_version_id === (int) \$item->after_id ? [] :", 'true ? [] :', 'ssets', 'ssets.scenario'],
    'набор: проверка страницы при публикации' => [$CS, "if (\$errors = \$this->pageErrors(\$this->pages(\$set->items, false), false)) {", 'if (false) {', 'ssets', 'ssets.codes'],
    'набор: проверка страницы при возврате' => [$CS, "if (\$errors = \$this->pageErrors(\$this->pages(\$items, true), true)) {", 'if (false) {', 'ssets', 'ssets.view'],
    'набор: право секции' => [$KD, 'return "cms.tree.$action";', 'return "cms.view.$action";', 'ssets', 'ssets.rights'],
    'деление: показанное не сверяется' => [$CS, 'if ($split->state() !== $shown) {', 'if (false) {', 'ssets', 'ssets.split'],
    'деление: текст изменили' => [$CS, "foreach ([PageView::FIELD => PageState::VIEW, 'description_full' => (string) \$tree->description_full] as", 'foreach ([PageView::FIELD => PageState::VIEW] as', 'ssets', 'ssets.split.refusals'],
    'деление: поверх черновика' => [$CS, "if (\$this->kind(\$item)->page(\$item) === [Revisions::TREE, \$treeId] && !in_array(\$item->field, ['description_short', ...SiteBlocks::META], true)) {", 'if (false) {', 'ssets', 'ssets.split.refusals'],
    'использование: секции' => ['changes/Usage.php', "foreach (\$rows->batch(50, CmsSiteSection::getDb()) as \$batch) {", 'foreach ([] as $batch) {', 'ssets', 'ssets.usage'],
    // замки: проверяются чужим замком на странице, а не удачной гонкой
    'замок: прежний текст' => ['mcp:services/CmsTreeService.php', '$held = $revisions->hold($model);', '$held = "";', 'sections', 'sections.lock'],
    'замок: правка и порядок' => [$ST, '$result = $revisions->together([$tree], function (array $models) use', '$result = (fn ($x, $do) => \Yii::$app->db->transaction(fn () => $do([Revisions::TREE.":".$treeId => $x[0]])))([$tree], function (array $models) use', 'sections', 'sections.lock'],
    'замок: вид, прочитанный до замка' => [$MT, "(in_array(PageView::FIELD, \$changed, true) || !\$saved ? \$tree : \$saved)->view_file", '$tree->view_file', 'sections', 'sections.lock'],
];
