<?php
/** Намеренные поломки показа, источников, кеша и хранения: убираем защиту в копии кода, названное испытание обязано упасть. */
$root = dirname(__DIR__, 2);
$S = 'source/';
$mutations = [
    // имя => [файл, было, стало, набор, испытание]
    'чужой сайт в записях' => [$S.'ContentSource.php', '->cmsSite($context->site)->active()', '->active()', 'show', 'content.published'],
    'выключенные записи' => [$S.'ContentSource.php', '->cmsSite($context->site)->active()', '->cmsSite($context->site)', 'show', 'content.published'],
    'будущие записи' => [$S.'ContentSource.php', "['<=', \"\$table.published_at\", \$now]", "['<=', \"\$table.published_at\", \$now + 99999]", 'show', 'content.published'],
    'снятые записи' => [$S.'ContentSource.php', "['>=', \"\$table.published_to\", \$now]", "['>=', \"\$table.published_to\", 0]", 'show', 'content.published'],
    'доступ к записи' => [$S.'ContentSource.php', "\$content['restricted'] && (\$hidden", 'false && ($hidden', 'show', 'content.access'],
    'закрытые записи в общем кеше' => [$S.'ContentSource.php', "if (\$content['restricted']) {", 'if (false) {', 'show', 'content.access'],
    'порядок без номера' => [$S.'ContentSource.php', "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_DESC]", "'popular' => [\"\$table.show_counter\" => SORT_DESC, \"\$table.id\" => SORT_ASC]", 'show', 'content.sort'],
    'перечень без порядка' => [$S.'ListTrait.php', "isset(\$params['ids']) && !isset(\$params['sort'])", 'false', 'show', 'content.ids'],
    'выключенный вид содержимого' => [$S.'ContentTypes.php', "!\$found || !\$found['active']", '!$found', 'show', 'content.off'],
    'раздел чужого сайта' => [$S.'Sections.php', "->andWhere(['cms_site_id' => \$siteId, 'active' => 'Y'])\n            ->andWhere(['or', ['dir'", "->andWhere(['active' => 'Y'])\n            ->andWhere(['or', ['dir'", 'show', 'content.section.errors'],
    'выключенный раздел' => [$S.'Sections.php', "->andWhere(['cms_site_id' => \$siteId, 'active' => 'Y'])\n            ->andWhere(['or', ['dir'", "->andWhere(['cms_site_id' => \$siteId])\n            ->andWhere(['or', ['dir'", 'show', 'content.section.errors'],
    'подразделы под выключенным' => [$S.'Sections.php', "isset(\$open[(int) \$row['pid']])", 'true', 'show', 'content.section'],
    'ссылки разделов по кругу' => [$S.'Sections.php', 'isset($seen[(int) $target->id]) || count($seen) > self::REDIRECTS', 'count($seen) > 3 && ($target->redirect_tree_id = null) === null && false', 'show', 'section.url'],
    'разделы чужого сайта карточками' => [$S.'SectionSource.php', "\"\$table.cms_site_id\" => \$siteId, \"\$table.active\" => 'Y'", "\"\$table.active\" => 'Y'", 'show', 'section.list'],
    'контакты чужого сайта' => [$S.'ContactsSource.php', "\$where ?: ['cms_site_id' => \$siteId]", '$where', 'attack', 'attack.foreign'],
    'неизвестный параметр' => ['SiteBlocks.php', 'if (!$param) {', "if (!\$param && \$name === 'x') {", 'show', 'error.fallback'],
    'предел элементов' => [$S.'Param.php', '(int) $text > $this->max', 'false', 'show', 'error.fallback'],
    'предел перечня' => [$S.'Param.php', 'count($ids) > $this->max', 'false', 'show', 'error.fallback'],
    'поля записи без чистки' => [$S.'SourceContext.php', 'return HtmlCleaner::clean($html);', 'return $html;', 'attack', 'attack.html-field'],
    'предел блоков' => ['SiteBlocks.php', '++$this->count > $this->maxBlocks', 'false', 'show', 'limit.blocks'],
    'предел вложенности' => ['SiteBlocks.php', '$depth > $this->maxDepth', '$depth > 5', 'show', 'nested'],
    'расход страницы' => ['SiteBlocks.php', 'new Budget($this->limits, $this->page)', 'new Budget($this->limits)', 'show', 'limit.page'],
    'расход из кеша' => ['SiteBlocks.php', "\$this->page->bytes(array_sum(", 'abs(array_sum(', 'show', 'limit.page'],
    'признаки из шаблона' => ['SiteBlocks.php', 'return AuthorHtml::withoutReserved($result->html);', 'return $result->html;', 'show', 'markup.platform'],
    'ошибка уносит страницу' => ['SiteBlocks.php', '} catch (\Throwable $error) {', '} catch (BlockError $error) {', 'show', 'error.source'],
    'чужой шаблон источника' => ['services/ViewStore.php', "\$view['source'] !== \$source || ", '', 'show', 'error.fallback'],
    'выключенный шаблон' => ['services/ViewStore.php', "if (!\$view['active']) {", 'if (false) {', 'show', 'views.publish'],
    'публикация без проверки' => ['services/ViewStore.php', 'if ($issues) {', 'if (false) {', 'show', 'views.publish'],
    'шаблон чужого сайта' => ['services/ViewStore.php', "->andWhere(['cms_site_id' => \$this->siteId, 'code' => \$codes])", "->andWhere(['code' => \$codes])->orderBy(['id' => SORT_ASC])", 'attack', 'attack.foreign'],
    'правка чужого шаблона' => ['services/ViewStore.php', '(int) $view->cms_site_id !== $this->siteId || ', '', 'show', 'views.publish'],
    'редакция чужого шаблона' => ['services/ViewStore.php', '$version && (int) $version->cms_site_view_id !== (int) $view->id', 'false', 'show', 'views.publish'],
    'редакция меняется' => ['models/CmsSiteViewVersion.php', 'if (!$insert) {', 'if (false) {', 'show', 'views.versions'],
    'кеш без языка' => ['SiteBlocks.php', '$rule->variant, \Yii::$app->language, self::address()', '$rule->variant, self::address()', 'cache', 'cache.key'],
    'кеш без адреса сайта' => ['SiteBlocks.php', ', self::address(), self::imaging()]', ', self::imaging()]', 'cache', 'cache.key'],
    'кеш без вида картинок' => ['SiteBlocks.php', ', self::address(), self::imaging()]', ', self::address()]', 'cache', 'cache.key'],
    'кеш без редакции' => ['SiteBlocks.php', "['block', (int) \$site->id, \$view['version'],", "['block', (int) \$site->id, \$view['id'],", 'cache', 'cache.key'],
    'кеш без открытого пункта' => [$S.'MenuSource.php', "implode(',', array_map(fn (\$id, \$mark) => \"\$id:\$mark\", array_keys(\$marks), \$marks))", "''", 'cache', 'cache.menu'],
    'кеш без срока публикации' => ['cache/BlockCache.php', '$until === null ? PHP_INT_MAX : $until - time()', 'PHP_INT_MAX', 'cache', 'cache.time'],
    'метки после загрузки' => ['cache/FixedTagDependency.php', 'if ($this->data === null) {', 'if (true) {', 'cache', 'cache.race'],
    'сброс только внутри транзакции' => ['cache/DataTags.php', 'self::$pending += array_fill_keys($tags, true);', '', 'cache', 'cache.transaction'],
    'поле записи не сбрасывает' => ['cache/DataTags.php', "            case 'cms_content_element_property':\n", '', 'cache', 'cache.content'],
    'прежний вид записи не сбрасывает' => ['cache/DataTags.php', "[\$record->content_id, \$old['content_id'] ?? null]", '[$record->content_id]', 'cache', 'cache.moved'],
    'прежний сайт записи не сбрасывает' => ['cache/DataTags.php', "foreach ([\$record->cms_site_id, \$old['cms_site_id'] ?? null] as \$site) {", 'foreach ([$record->cms_site_id] as $site) {', 'cache', 'cache.moved'],
    'выключенный раздел записи' => [$S.'ContentSource.php', "'cms_site_id' => \$siteId, 'active' => 'Y'])->all() : [];", "'cms_site_id' => \$siteId])->all() : [];", 'show', 'content.section.off'],
    'чужой раздел записи' => [$S.'ContentSource.php', "'cms_site_id' => \$siteId, 'active' => 'Y'])->all() : [];", "'active' => 'Y'])->all() : [];", 'show', 'content.section.off'],
    'раздел не сбрасывает' => ['cache/DataTags.php', "return array_map(fn (\$site) => self::tree(", "return [] ?: array_map(fn (\$site) => 'x'.self::tree(", 'cache', 'cache.menu'],
    'удаление не сбрасывает' => ['cache/DataTags.php', 'BaseActiveRecord::EVENT_AFTER_UPDATE, BaseActiveRecord::EVENT_AFTER_DELETE]', 'BaseActiveRecord::EVENT_AFTER_UPDATE]', 'cache', 'cache.contacts'],
    'ошибка не помнится' => ['SiteBlocks.php', "\$cache->set(\$key, ['error'", "false && \$cache->set(\$key, ['error'", 'cache', 'cache.error'],
    'запрос на каждую запись' => [$S.'ContentSource.php', ": Url::to(['/cms/content-element/view', 'model' => \$model]);", ": \$model->cmsTree?->name.Url::to(['/cms/content-element/view', 'model' => \$model]);", 'load', 'load.content'],
    'загружается лишнее' => [$S.'SourceContext.php', 'if ($this->uses === null) {', 'if (true) {', 'load', 'load.uses'],
];

$queue = [];
$bad = 0;
$tmp = '/tmp/sx-stand-mutate';
exec('rm -rf '.$tmp);
foreach ($mutations as $name => [$file, $from, $to, $suite, $test]) {
    $code = file_get_contents("$root/src/$file");
    if (substr_count($code, $from) !== 1) {
        echo "НЕТ МЕСТА  $name: в $file искомое встречается ".substr_count($code, $from)." раз\n";
        $bad++;
        continue;
    }
    $dir = $tmp.'/'.count($queue);
    exec("mkdir -p $dir && cp -r $root/src $dir");
    file_put_contents("$dir/src/$file", str_replace($from, $to, $code));
    $queue[] = [$name, "$dir/src", $suite, $test];
}
$running = [];
while ($queue || $running) {
    while ($queue && count($running) < (int) (getenv('SX_JOBS') ?: 8)) {
        [$name, $src, $suite, $test] = array_shift($queue);
        $process = proc_open(['timeout', '-s', 'KILL', '40', PHP_BINARY, __DIR__.'/run.php', $suite], [1 => ['file', "$src.log", 'w'], 2 => ['file', "$src.log", 'a']], $pipes, null, ['SX_SRC' => $src, 'SX_ONLY' => $test, 'ENV' => 'dev', 'PATH' => getenv('PATH')]);
        $running[] = [$name, $src, $test, $process];
    }
    foreach ($running as $i => [$name, $src, $test, $process]) {
        $status = proc_get_status($process);
        if ($status['running']) {
            continue;
        }
        unset($running[$i]);
        $log = file_get_contents("$src.log");
        // Упасть обязано само испытание (или PHP на нём): синтаксическая ошибка и сбой до него защитой не считаются.
        $caught = str_contains($log, "> $test\n") && ($status['exitcode'] !== 0 || $status['signaled']) && !preg_match('~Parse error|ParseError|syntax error, unexpected|Undefined (constant|function)|undefined (method|function)~', $log);
        printf("%s  %s -> %s%s\n", $caught ? 'ЗАМЕЧЕНО' : 'ПРОПУЩЕНО', $name, $test, $caught ? '' : "\n".mb_substr($log, 0, 900));
        $bad += $caught ? 0 : 1;
    }
    usleep(20000);
}
echo "\nполомок ".count($mutations).", не замечено $bad\n";
exit($bad ? 1 : 0);
