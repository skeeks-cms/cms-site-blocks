<?php
/** Намеренные поломки готового HTML, формы и значка: файл пакета, form2: — модуля форм, cms: — ядра, mcp: — API. */
$SB = 'SiteBlocks.php';
$FS = 'form2:blocks/FormSource.php';
$BV = 'form2:cmsWidgets/form2/views/block.php';
$AF = 'form2:widgets/ActiveFormConstructForm.php';
$BF = 'form2:widgets/BlockFormField.php';
$NEST = "stripos(\$this->sampleOf(\$part), '<form') !== false";

return [
    'форма: чужая форма видна' => [$FS, "->andWhere([Form2Form::tableName().'.cms_site_id' => (int)\$context->site->id])", '', 'form', 'form.refusals'],
    'форма: без полей показана' => [$FS, 'if (!$form->getForm2FormProperties()->exists()) {', 'if (false) {', 'form', 'form.refusals'],
    'форма: подпись — HTML' => [$BV, "Html::encode(\\Yii::t('skeeks/form2/app', \$widget->btnSubmit))", "\\Yii::t('skeeks/form2/app', \$widget->btnSubmit)", 'form', 'form.attack'],
    'форма: подпись — прежняя вставка' => [$BV, "str_replace('[', '&#91;', Html::encode(\\Yii::t('skeeks/form2/app', \$widget->btnSubmit)))", "Html::encode(\\Yii::t('skeeks/form2/app', \$widget->btnSubmit))", 'form', 'form.attack'],
    'форма: через run() — в общий кеш' => [$FS, "\$widget->render('block', ['widget' => \$widget])", "(function () use (\$widget) { \$widget->viewFile = 'block'; return \$widget->run(); })()", 'form', 'form.cache'],
    'форма: настройки из базы главнее блока' => [$FS, "\$widget->btnSubmit = \$params['button'] ?? 'Submit';", '', 'form', 'form.show'],
    'форма: получатели в ответе API' => [$FS, "->select(['code', 'name'])", "->select(['code', 'name', 'emails'])", 'form', 'form.api'],
    'форма: нет совета о согласии' => [$FS, 'return $form->is_add_legal_checkbox ? [] :', 'return true ? [] :', 'form', 'form.places'],
    'форма: одинаковые id полей' => [$BV, "    'fieldConfig' => ['class' => BlockFormField::class],\n", '', 'form', 'form.show'],
    'форма: в просмотре отправляется' => [$AF, 'if ($reason = self::offReason()) {', 'if (false) {', 'form', 'form.preview'],
    'форма: в просмотре остался адрес отправки' => [$AF, "        \$this->action = '';\n", '', 'form', 'form.preview'],
    'форма: в просмотре кнопка включена' => [$AF, "'\$0 disabled aria-describedby=\"'", "'\$0 aria-describedby=\"'", 'form', 'form.preview'],
    'форма: причина без экранирования' => [$AF, 'Html::encode($reason)', '$reason', 'form', 'form.preview'],
    'готовый HTML: просмотр через API рабочий' => [$SB, "\$this->isolated and \\Yii::\$app->params['siteBlocks']['preview'] = \$preview ?? self::PREVIEW;", '', 'form', 'form.preview'],
    'готовый HTML: просмотр не кончается' => [$SB, "            \$this->isolated and \\Yii::\$app->params['siteBlocks']['preview'] = \$preview;\n", '', 'form', 'form.preview'],
    'готовый HTML: принимает view' => [$SB, "if (\$isHtml && isset(\$attributes['view'])) {", 'if (false) {', 'form', 'form.refusals'],
    'готовый HTML: принимает min-items' => [$SB, "(\$isHtml ? [] : [self::MIN_ITEMS =>", "(false ? [] : [self::MIN_ITEMS =>", 'form', 'form.refusals'],
    'готовый HTML: шаблон для него создаётся' => [$SB, "return \$source instanceof SourceInterface ? \$source : throw new BlockError('source.html'", "return true ? \$source : throw new BlockError('source.html'", 'form', 'form.refusals'],
    'готовый HTML: не проверяется заранее' => [$SB, "                \$source->check(\$params, \$this->plainContext());\n", '', 'form', 'form.refusals'],
    'готовый HTML: можно в карточку' => [$SB, "\$isHtml && \$part === 'item' =>", 'false =>', 'form', 'form.places'],
    'готовый HTML: можно в пустой список' => [$SB, "\$isHtml && \$part === 'empty' =>", 'false =>', 'form', 'form.places'],
    'готовый HTML: признаки источника целы' => [$SB, "['data-sx-block' => \"\$type:\"]", '[]', 'form', 'form.show'],
    'готовый HTML: следы неудачи на странице' => [$SB, '$this->restore($before); // скрипты формы', '// скрипты формы', 'form', 'form.whole'],
    'готовый HTML: вне срока показан' => [$SB, "if (!Period::isOpen(\$tag->attributes['from'] ?? null, \$tag->attributes['until'] ?? null, \$this->at ?? time())) {", 'if (false) {', 'form', 'form.period'],
    'форма в форме: показана' => [$SB, "if (\$this->inForm && stripos(\$source->sample(), '<form') !== false) {", 'if (false) {', 'form', 'form.nested'],
    'форма в форме: внешний блок не помнит' => [$SB, '$this->inForm = $i === $last ? $inForm : OpenForm::after($piece, $inForm);', '$this->inForm = $i === $last ? $inForm : OpenForm::after($piece);', 'form', 'form.nested'],
    'форма в форме: остаётся после текста' => [$SB, "        \$this->inForm = \$outer;\n", '', 'form', 'form.nested', ],
    'форма в форме: закрытая считается открытой' => ['html/OpenForm.php', "\$open = \$token['type'] === 'open';", '$open = true;', 'form', 'form.nested'],
    'форма в форме: текст публикуется' => ['changes/ChangeSets.php', 'if ($errors = $this->textErrors($set, $this->blocks->withDrafts($views, $places))) {', 'if (false) {', 'form', 'form.set'],
    'форма в форме: проверка набора молчит' => ['changes/ChangeSets.php', '...$this->textErrors($set, $after), ', '', 'form', 'form.set'],
    'форма в форме: секция сохраняется' => ['section/SectionStore.php', "if (\$nested = \$this->blocks->textErrors(\$content['html'], 'html')) {", 'if (false) {', 'form', 'form.set'],
    'форма в форме: обёртка шаблона' => ['html/TemplateBlocks.php', "\$form = \$token['type'] === 'open';", '$form = false;', 'form', 'form.places'],
    'форма в форме: шаблон страницы' => [$SB, '($this->sampleOf($blocks->blocks[(int) $m[1]]) ?: HtmlSamples::PLACE)', 'HtmlSamples::PLACE', 'form', 'form.places'],
    'форма в форме: внутри чужой обёртки' => [$SB, "if (!\$isInner && isset(\$tag->attributes['view'])) {", 'if (false) {', 'form', 'form.places'],
    'файл: имя в сообщении проверки' => ['cms:validators/FileValidator.php', 'StringHelper::basename($value)', '$value', 'form', 'form.file'],
    'значок: вид по расширению' => ['cms:models/CmsSite.php', 'if (!in_array($type, $types, true)) {', 'if (true) {', 'form', 'favicon.action'],
    'значок: нет файла — ошибка' => ['cms:models/CmsSite.php', "if (\$path === '' || !is_file(\$path) || !is_readable(\$path)) {", 'if (false) {', 'form', 'favicon.action'],
    'значок: без метки' => ['cms:controllers/FaviconController.php', "=== 'ico',\n                'cacheControlHeader'", "=== 'x',\n                'cacheControlHeader'", 'form', 'favicon.action'],
    'значок: подсказка всегда' => ['cms:models/CmsSite.php', "if (!\$folder || !is_file(\$folder.'/favicon.ico')) {", 'if (false) {', 'form', 'favicon.action'],
    'значок: подсказки нет в API' => ['mcp:services/CmsSiteContactService.php', "(\$note === '' ? [] : ['favicon_note' => \$note])", '[]', 'form', 'favicon.action'],
];
