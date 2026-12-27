<?php
/** Намеренные поломки экрана «Секции», поиска и копии раздела: файл пакета, cms: — ядра, search: — cms-search. */
$AC = 'controllers/AdminSectionController.php';
$ST = 'section/SectionStore.php';
$PS = 'section/PageState.php';
$SS = 'section/SectionSearch.php';
$SC = 'section/SectionCopy.php';
$SG = 'search:services/StorefrontSuggest.php';

return [
    // права
    'админка: действие без права на раздел' => [$AC, "return \$this->tree !== null && SectionAccess::canEdit(\$this->tree);", 'return $this->tree !== null;', 'admin', 'admin.rights'],
    'админка: раздел чужого сайта' => [$AC, "\$tree && (int) \$tree->cms_site_id === (int) \\Yii::\$app->skeeks->site->id ? \$tree : null", '$tree', 'admin', 'admin.rights'],
    'админка: секция чужой страницы' => [$AC, "CmsSiteSection::findOne(['id' => (int) \$id, 'cms_tree_id' => \$this->tree->id])", "CmsSiteSection::findOne(['id' => (int) \$id])", 'admin', 'admin.rights'],
    'админка: без входа в админку' => [$AC, "\$this->permissionNames = [CmsManager::PERMISSION_ADMIN_ACCESS => 'Доступ к системе администрирования'];", '$this->permissionNames = [];', 'admin', 'admin.rights'],
    'админка: запись по ссылке' => [$AC, "'actions' => array_fill_keys(self::WRITE, ['POST'])", "'actions' => []", 'admin', 'admin.rights'],
    'админка: право раздела по одному действию' => ['admin/SectionAccess.php', 'return $action && $controller->isAllow && $action->isAllow;', 'return $action && $controller->isAllow;', 'admin', 'admin.rights'],
    'админка: скрипт без права' => ['admin/SectionAccess.php', '$right !== ChangeSets::SCRIPT || self::canScript()', 'true', 'admin', 'admin.script'],
    'админка: правка со всеми правами' => [$AC, "mb_substr(\$this->post('note'), 0, 500), SectionAccess::access(), \$this->noReturn(...));", "mb_substr(\$this->post('note'), 0, 500), \\skeeks\\siteblocks\\changes\\Access::full());", 'admin', 'admin.script'],
    'админка: показ со всеми правами' => [$AC, "\$shown ? 'Показана' : 'Скрыта', SectionAccess::access(), \$this->noReturn(...));", "\$shown ? 'Показана' : 'Скрыта', \\skeeks\\siteblocks\\changes\\Access::full());", 'admin', 'admin.script'],
    'админка: копия со всеми правами' => [$AC, "'Копия', SectionAccess::access());", "'Копия', \\skeeks\\siteblocks\\changes\\Access::full());", 'admin', 'admin.script'],
    'админка: возврат со всеми правами' => [$AC, 'true, SectionAccess::access(), $later, $this->noReturn(...));', 'true, \skeeks\siteblocks\changes\Access::full(), $later);', 'admin', 'admin.script'],
    'админка: поле скрипта без права' => ['views/admin/edit.php', "\$name === 'js' && !\$canScript ? '' : \$name", '$name', 'admin', 'admin.script'],
    'админка: скрипт стирается' => [$AC, "\\Yii::\$app->request->post('js') === null or \$fields['js']", "\$fields['js']", 'admin', 'admin.script'],
    // вопрос перед скрытием
    'вопрос: не задан при скрытии' => [$AC, "\$shown ? 'Показана' : 'Скрыта', SectionAccess::access(), \$this->noReturn(...));", "\$shown ? 'Показана' : 'Скрыта', SectionAccess::access());", 'admin', 'admin.question'],
    'вопрос: не задан в окне' => [$AC, "0, 500), SectionAccess::access(), \$this->noReturn(...));", '0, 500), SectionAccess::access());', 'admin', 'admin.question'],
    'вопрос: не задан при возврате' => [$AC, '$later, $this->noReturn(...));', '$later);', 'admin', 'admin.question'],
    'вопрос: после сохранения' => [$ST, "                \$check and \$check(\$section->currentVersion, \$version);\n                \$this->point(\$section, (int) \$version->id);", "                \$was = \$section->currentVersion;\n                \$this->point(\$section, (int) \$version->id);\n                try { \$check and \$check(\$was, \$version); } catch (ChangeError) {}", 'admin', 'admin.question'],
    'вопрос: и тому, у кого право есть' => [$AC, '|| SectionAccess::canScript() ||', '||', 'admin', 'admin.question'],
    'вопрос: и секции без кода' => [$AC, "|| !json_decode((string) \$will->facts, true, 16, JSON_THROW_ON_ERROR)['scripts'] ", '', 'admin', 'admin.question'],
    'вопрос: ответ не слышен' => [$AC, "\$this->post('sure') === '1' ||", '', 'admin', 'admin.question'],
    'вопрос: ответ даёт право' => ['admin/SectionAccess.php', 'return \Yii::$app->user->can(self::SCRIPT);', "return \Yii::\$app->user->can(self::SCRIPT) || \Yii::\$app->request->post('sure') === '1';", 'admin', 'admin.question'],
    'вопрос: срок не считается' => [$PS, '($will === null || $will[0] > $was[0] || $will[1] < $was[1])', '$will === null', 'admin', 'admin.narrowed'],
    'вопрос: прошлое считается' => [$PS, "max(\$now, (string) \$section['show_from'])", "(string) \$section['show_from']", 'admin', 'admin.narrowed'],
    // чужая правка и история
    'админка: правка без сверки' => [$AC, "\$section ? \$this->post('revision') : null, null, mb_substr", "\$section ? SectionStore::revision(\$section->currentVersion) : null, null, mb_substr", 'admin', 'admin.conflict'],
    'админка: порядок без сверки' => [$AC, "\$this->store()->reorder((int) \$this->tree->id, \$codes, \$this->post('revision')", "\$this->store()->reorder((int) \$this->tree->id, \$codes, PageState::of((int) \$this->tree->id)->orderState()", 'admin', 'admin.conflict'],
    'админка: прежний порядок теряет новую секцию' => [$AC, "[...array_intersect(\$order->ids(), \$state->ids()), ...\$state->ids()]", '[...array_intersect($order->ids(), $state->ids())]', 'admin', 'admin.conflict'],
    'админка: черновик в истории' => [$AC, "['not in', 'id', \$drafts]", "['not in', 'id', [0]]", 'admin', 'admin.windows'],
    'админка: имя без экранирования' => ['views/admin/list.php', "data-sections-window=\"1\"><?= Html::encode(\$row['name']) ?></a>", "data-sections-window=\"1\"><?= \$row['name'] ?></a>", 'admin', 'admin.windows'],
    'админка: отказ с именем параметра' => [$AC, "return \$known[\$error->reason];", 'return $error->getMessage();', 'admin', 'admin.edit'],
    // копия раздела
    'копия: секций нет' => ['Bootstrap.php', "Event::on(Tree::class, Tree::EVENT_COPY, [SectionCopy::class, 'onCopy']);", '', 'admin', 'admin.copy'],
    'копия: скрипт без права' => [$SC, "if (\$section['facts']['scripts']) {", 'if (false) {', 'admin', 'admin.copy'],
    'копия: событие после транзакции' => ['cms:models/Tree.php', "            \$this->trigger(self::EVENT_COPY, new \\skeeks\\cms\\models\\events\\TreeCopyEvent(['copy' => \$newModel]));\n\n            \$transaction->commit();", "            \$transaction->commit();\n            \$this->trigger(self::EVENT_COPY, new \\skeeks\\cms\\models\\events\\TreeCopyEvent(['copy' => \$newModel]));", 'admin', 'admin.copy'],
    // поиск
    'поиск: скрытая секция' => [$SS, ", 'v.is_shown' => 1]", ']', 'search', 'search.visible'],
    'поиск: другой вид страницы' => [$SS, "['p.view_file' => PageState::VIEW, ", '[', 'search', 'search.visible'],
    'поиск: ещё не началась' => [$SS, "['<=', 'v.show_from', \$now = Period::now()]", "['<=', 'v.show_from', (\$now = Period::now()) ? '9999' : '']", 'search', 'search.period'],
    'поиск: срок вышел' => [$SS, "['>', 'v.show_until', \$now]", "['>', 'v.show_until', '0']", 'search', 'search.period'],
    'поиск: граница until' => [$SS, "['>', 'v.show_until', \$now]", "['>=', 'v.show_until', \$now]", 'search', 'search.period'],
    'поиск: граница from' => [$SS, "['<=', 'v.show_from', \$now =", "['<', 'v.show_from', \$now =", 'search', 'search.period'],
    'поиск: черновики' => [$SS, "'v.id = s.current_version_id'", "'v.cms_site_section_id = s.id'", 'search', 'search.draft'],
    'поиск: чужой сайт и выключенные' => [$SG, "CmsTree::find()->cmsSite()->active()->with(['image', 'parent'])\n            ->andWhere(\$has)", "CmsTree::find()->with(['image', 'parent'])\n            ->andWhere(\$has)", 'search', 'search.site'],
    'поиск: раздел-ссылка' => [$SG, "->andWhere([\"\$table.redirect_tree_id\" => null])", '', 'search', 'search.visible'],
    'поиск: выключенный источник' => [$SG, "array_filter((array) (\\Yii::\$app->params['cmsSearch']['pageTexts'] ?? []))", "array_map(fn () => '\\skeeks\\siteblocks\\section\\SectionSearch', (array) (\\Yii::\$app->params['cmsSearch']['pageTexts'] ?? []))", 'search', 'search.off'],
    'поиск: страница дважды' => [$SG, 'return !isset($shown[$item[\'id\']]);', 'return true;', 'search', 'search.answer'],
    'поиск: разделы админки по прежнему тексту' => [$SS, "['and', \$inText, ['not in', \$id, \$pages]]", '$inText', 'search', 'search.admin'],
    'поиск: разделы админки без секций' => ['cms:Skeeks.php', 'foreach (array_filter($this->treeSearch) as $search) {', 'foreach ([] as $search) {', 'search', 'search.admin'],
];
