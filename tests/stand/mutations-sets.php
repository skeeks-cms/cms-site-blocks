<?php
/** Намеренные поломки части «шаблоны через API и набор изменений»: файл пакета, cms: — ядра, mcp: — cms-mcp. */
$CS = 'changes/ChangeSets.php';
$RV = 'cms:revision/Revisions.php';
$VS = 'services/ViewStore.php';

return [
    // замки и транзакция
    'замок отпускается раньше завершения' => [$RV, "            \$result = \$change(\$models);\n            \$transaction->commit();", "            \$result = \$change(\$models);\n            foreach (array_filter(\$held) as \$name) { \$this->release(\$name); }\n            \$transaction->commit();", 'sets', 'sets.locks'],
    'общая транзакция без замков' => [$RV, '$name = $this->lock($type, $id);
                if ($name === null && $db->driverName', '$name = "";
                if ($name === null && $db->driverName', 'sets', 'sets.locks'],
    'набор идёт дальше без замка' => [$RV, "if (\$name === null && \$db->driverName === 'mysql') {", 'if (false) {', 'core', 'core.together'],
    'вложенная правка отпускает замок' => [$RV, 'if (isset($this->_held[$name]) && --$this->_held[$name] > 0) {', 'if (false) {', 'core', 'core.together'],
    'старая база не замечена' => [$RV, "if (count(\$held) > 1 && !\$db->createCommand('SELECT IS_USED_LOCK", "if (false && !\$db->createCommand('SELECT IS_USED_LOCK", 'core', 'core.together'],
    'взаимная блокировка без объяснения' => [$RV, 'if (in_array($code, [1205, 1213], true)) {', 'if (false) {', 'race', 'race.deadlock'],
    'публикация шаблона мимо замка' => [$VS, "                \$this->lock();\n\n                return \$change();", "                \$this->forget();\n\n                return \$change();", 'race', 'race.views'],
    'общая транзакция внутри чужой' => [$RV, "        if (\$db->getTransaction()) {\n            throw new \\yii\\base\\InvalidCallException('Revisions::together()", "        if (false) {\n            throw new \\yii\\base\\InvalidCallException('Revisions::together()", 'core', 'core.together'],
    'текст меняется без сверки' => [$RV, "            if (!\$this->matches(\$revision, \$model, \$field, \$last)) {\n                throw new RevisionException('stale', 'Текст изменился после того, как вы его прочитали'.\$this->lastChange(\$model, \$field, \$last).'. Ничего не изменено.');", "            if (false) {\n                throw new RevisionException('stale', '');", 'core', 'core.set'],
    'предел удаляет нужное набору' => [$RV, 'if ($keeper && $old) {', 'if (false) {', 'sets', 'sets.prune'],
    'предел держит и возвращённое' => [$CS, "['s.status' => CmsSiteChangeSet::PUBLISHED, 'i.kind' => 'text']", "['i.kind' => 'text']", 'sets', 'sets.prune'],
    'публикация без общей транзакции' => [$CS, '$set = $this->revisions->together($records, function () use', '$set = (fn ($records, $change) => $change())($records, function () use', 'sets', 'sets.failure'],
    // чужие правки
    'чужая правка на сайте' => [$CS, 'if (!$kind->isBase($item) && !$kind->isDraft($item)) {', 'if (false) {', 'sets', 'sets.conflict'],
    'правка мимо истории' => ['changes/TextKind.php', "return self::print(\$this->state(\$item)) === self::print(\$item->base_state);", "return (int) \$this->state(\$item) === (int) \$item->base_state;", 'sets', 'sets.conflict'],
    'чужая публикация шаблона' => ['changes/ViewKind.php', "return \$this->state(\$item) === \$item->base_state;", 'return true;', 'sets', 'sets.conflict'],
    'подтверждение другого состояния' => [$CS, 'if ($now !== $live) {', 'if (false) {', 'sets', 'sets.conflict'],
    'публикация без состояния набора' => [$CS, 'if ($state !== null && (int) $set->draft_state !== $state || (int) $set->draft_state !== $seen) {', 'if (false) {', 'sets', 'sets.two'],
    'правка набора без состояния' => [$CS, "                if (\$state !== null && (int) \$set->draft_state !== \$state) {\n                    throw \$this->stale(\$set);\n                }\n                if (\$change(", "                if (\$change(", 'sets', 'sets.two'],
    'текст поверх чужого черновика' => [$CS, '!$item->isNewRecord && $state !== (int) $set->draft_state', 'false', 'sets', 'sets.two'],
    'состояние набора не растёт' => [$CS, '$set->draft_state = (int) $set->draft_state + 1;', '', 'sets', 'sets.two'],
    'правка опубликованного набора' => [$CS, 'if ($set->status !== CmsSiteChangeSet::OPEN) {', 'if (false) {', 'sets', 'sets.publish'],
    'редакция остаётся после отказа набора' => ['mcp/ViewService.php', "            \$set = \$this->sets()->putView(\$setId, function () use (\$save, &\$view, &\$version) {\n                return [\$view, \$version] = \$save();\n            })['set'];", "            [\$view, \$version] = \$save();\n            \$set = \$this->sets()->putView(\$setId, fn () => [\$view, \$version])['set'];", 'sets', 'sets.publish'],
    // публикация и возврат
    'ошибки шаблонов набора' => [$CS, 'if ($errors = $this->viewErrors($this->drafts($set))) {', 'if (false) {', 'sets', 'sets.order'],
    'возврат ломает шаблон вне набора' => [$CS, 'if ($errors = $this->viewErrors($drafts)) {', 'if (false) {', 'sets', 'sets.order'],
    'черновики проверяются по одному' => [$CS, '$after = $this->blocks->withDrafts($drafts)->views($this->siteId);', '$after = $this->blocks->views($this->siteId);', 'sets', 'sets.publish'],
    'возврат без предупреждения' => [$CS, 'if (($later || $warnings) && !($confirm && $state === $now)) {', 'if (false) {', 'sets', 'sets.revert'],
    'возврат по одному confirm' => [$CS, '!($confirm && $state === $now)', '!$confirm', 'sets', 'sets.revert'],
    'исключённый предмет возвращается' => [$CS, 'fn ($item) => !in_array((int) $item->id, $except, true)', 'fn ($item) => true', 'sets', 'sets.revert'],
    'снятый шаблон без предупреждения' => [$CS, '$warnings = $this->left($drafts, $items);', '$warnings = [];', 'sets', 'sets.revert.gone'],
    'возврат нового шаблона оставляет его' => ['changes/ViewKind.php', '$this->views->point($this->view($item), (int) $item->before_id);', '$item->before_id and $this->views->point($this->view($item), (int) $item->before_id);', 'sets', 'sets.publish'],
    'кеш сайта не сбрасывается' => [$CS, 'TagDependency::invalidate(\Yii::$app->cache, \Yii::$app->skeeks->site->cacheTag);', '1;', 'sets', 'sets.cache'],
    // права и сайт
    'публикация без прав на предметы' => [$CS, "            throw new ChangeError('empty', \"В наборе «{\$set->name}» ничего нет\");\n        }\n        \$this->assertRights(\$set->items, 'write');\n        \$set = \$this->together(\$set, \$state, function (CmsSiteChangeSet \$set) {\n            \$this->open(\$set);\n            \$this->assertRights(\$set->items, 'write');", "            throw new ChangeError('empty', \"В наборе «{\$set->name}» ничего нет\");\n        }\n        \$set = \$this->together(\$set, \$state, function (CmsSiteChangeSet \$set) {\n            \$this->open(\$set);", 'api', 'api.rights'],
    'возврат без прав на предметы' => [$CS, "\$this->access->assert(\$this->kind(\$item)->right(\$item, \$action), \"в наборе есть {\$item->object_type} #{\$item->object_id}\");", '', 'api', 'api.rights'],
    'черновик без права предмета' => [$CS, "        \$this->access->assert(TextKind::rightOf(\$type, 'write'), \"\$type #\$id\");\n        if (!\$values) {", '        if (!$values) {', 'api', 'api.rights'],
    'кусок без права предмета' => [$CS, "        \$this->access->assert(TextKind::rightOf(\$type, 'write'), \"\$type #\$id\");\n        \$record", '        $record', 'api', 'api.rights'],
    'проверка без права чтения' => [$CS, "        \$this->assertRights(\$set->items, 'read');", '', 'api', 'api.rights'],
    'ссылка без права чтения' => ['mcp/ChangeSetService.php', "\$sets->assertRights(\$set->items, 'read');", '', 'api', 'api.rights'],
    'отличия открывают чужое' => ['mcp/ChangeSetService.php', 'if (!$sets->canRead($item)) {', 'if (false) {', 'api', 'api.rights'],
    'текст предмета без права' => ['mcp/ChangeSetService.php', "\$sets->assertRight(\$item, 'read');", '', 'api', 'api.rights'],
    'набор чужого сайта' => [$CS, "CmsSiteChangeSet::find()->andWhere(['id' => \$id, 'cms_site_id' => \$this->siteId])", "CmsSiteChangeSet::find()->andWhere(['id' => \$id])", 'api', 'api.foreign'],
    'запись чужого сайта в наборе' => ['changes/TextKind.php', '!$record || (int) $record->cms_site_id !== $this->siteId', '!$record', 'api', 'api.foreign'],
    'сайт из параметра' => ['mcp/Service.php', "isset(\$arguments['cms_site_id']) &&", 'false &&', 'api', 'api.foreign'],
    'секрет ссылки в ответе' => ['models/CmsSiteChangeSet.php', "unset(\$fields['preview_key']);", '', 'api', 'api.foreign'],
    'страницы без права их читать' => ['mcp/ViewService.php', "\$this->access()->has(\$rights[\$text['object']])", 'true', 'api', 'api.usage'],
    // change_set_id
    'незнакомый change_set_id' => ['mcp:tools/ChangeSetArgument.php', 'if (!isset($properties[self::NAME])) {', 'if (false) {', 'api', 'api.unknown'],
    'проверка change_set_id не вызвана' => ['mcp:McpComponent.php', 'ChangeSetArgument::assertSupported($tool, $arguments);', '', 'api', 'api.unknown'],
    'change_set_id внутри параметров' => ['mcp:tools/ChangeSetArgument.php', 'if ($misplaced !== null) {', 'if (false) {', 'api', 'api.unknown'],
    'пустой change_set_id' => ['mcp:tools/ChangeSetArgument.php', 'if (!(is_int($value) && $value > 0)', 'if (false && !(is_int($value) && $value > 0)', 'api', 'api.unknown'],
    'набор, а меняется сайт' => ['mcp:tools/DraftTool.php', 'array_key_exists(ChangeSetArgument::NAME, $arguments) ?', 'false ?', 'api', 'api.draftset'],
    'лишние поля раздела' => ['mcp/DraftTools.php', "\$this->only(\$arguments, ['id', 'change_set_id', 'change_set_state', 'cms_site_id', 'attributes', ...self::TEXTS]);", '', 'api', 'api.draftset.fields'],
    'поле без истории в наборе' => ['changes/TextKind.php', 'if (!in_array($field, $this->revisions->fields($type), true)) {', 'if (false) {', 'api', 'api.draftset.fields'],
    // черновики шаблонов
    'правка поверх чужой редакции' => [$VS, '$newest && $newest->version != $base && $newest->version != $latest', 'false', 'api', 'api.draft'],
    'повтор плодит редакции' => [$VS, "if (\$newest && [\$newest->parts()", "if (false && [\$newest->parts()", 'api', 'api.draft'],
    'публикация поверх чужой' => [$VS, '$current !== null && $current !== (int) $was?->version', 'false', 'api', 'api.publish'],
    'скрипт шаблона принимается' => ['mcp/ViewService.php', "if (trim(\$parts['js'] ?? '') !== '') {", 'if (false) {', 'api', 'api.draft.refusals'],
    'лишний параметр молча' => ['mcp/Service.php', 'if ($unknown) {', 'if (false) {', 'api', 'api.draft.refusals'],
    'только первая ошибка' => ['SiteBlocks.php', 'collect: true', 'collect: false', 'api', 'api.validate'],
    'строка начала, а не ошибки' => ['template/liquid/HtmlState.php', "\$line + substr_count(\$text, \"\\n\", 0, \$i)", '$line', 'api', 'api.validate'],
    'черновик в общем кеше' => ['SiteBlocks.php', "return \$this->store ??= \$this->isolated || \$this->drafts ? new ArrayCache : \\Yii::\$app->cache;", "return \$this->store ??= \\Yii::\$app->cache;", 'core', 'core.isolated'],
    'стили черновика файлом' => ['SiteBlocks.php', 'new Stylesheets($this->cssPath, $this->cssUrl, $this->isolated || $this->drafts)', 'new Stylesheets($this->cssPath, $this->cssUrl)', 'core', 'core.isolated'],
    'ответ без предела' => ['mcp/Service.php', 'mb_strcut($text, min($offset, $size), self::MAX_TEXT', 'mb_strcut($text, min($offset, $size), null', 'api', 'api.size'],
    // обрезка
    'обрезка всегда по центру' => ['imaging/Crop.php', "\$this->e === 'top' ? 0 :", 'false ? 0 :', 'crop', 'crop.sizes'],
    'маленькая растягивается' => ['imaging/Crop.php', 'min(1, $width / $this->w, $height / $this->h)', '1', 'crop', 'crop.sizes'],
    'размер без предела' => ['imaging/Crop.php', '(int) $this->$side > self::MAX', 'false', 'crop', 'crop.limits'],
    'край не проверяется' => ['imaging/Crop.php', '!in_array($this->e, self::EDGES, true)', 'false', 'crop', 'crop.limits'],
    'обрезка чужого файла' => ['BlockHost.php', '$file->cluster instanceof ClusterLocal &&', '', 'crop', 'crop.supplier'],
    'непонятный режим принимается' => ['template/liquid/SiteFilters.php', "\$mode !== null && \$mode !== 'crop'", 'false', 'crop', 'crop.template'],
];
