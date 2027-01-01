<?php
/**
 * Намеренные поломки: по одной убираем защиты в копии кода и ждём, что набор упадёт на названном испытании.
 * Поломка, которую набор не заметил, — провал.
 */
$root = dirname(__DIR__, 2);
$T = 'template/';
$L = 'template/liquid/';
$mutations = [
    // имя => [файл, было, стало, набор, испытание, которое обязано упасть]
    'экранирование снято' => [$L.'OutputNode.php', "htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')", '$text', 'safety', 'escape.plain'],
    'кавычки не экранируются' => [$L.'OutputNode.php', 'ENT_QUOTES |', 'ENT_NOQUOTES |', 'safety', 'escape.attribute'],
    'обход без parseTreeVisitorChildren' => [$L.'SafetyPass.php', '$node instanceof HasParseTreeVisitorChildren ? $node->parseTreeVisitorChildren() : []', '[]', 'safety', 'escape.tablerow'],
    'сверка и замена узлов отключены' => [$L.'SafetyPass.php', "        \$this->rewrite(\$node);\n        \$this->seen = new \\SplObjectStorage;\n        \$this->sweep(\$node);\n", '', 'safety', 'escape.unless'],
    'узел вывода не заменяется в unless' => [$L.'SafetyPass.php', "\$child = new OutputNode(\$child, \$this->places[\$child] ?? 'text');", 'isset($GLOBALS["x"]) and $child = null;', 'safety', 'escape.unless'],
    'незнакомые теги движка разрешены' => [$L.'SiteExtension.php', 'return [...self::TAGS, ...$this->elements];', 'return [...(new \Keepsuit\Liquid\Extensions\StandardExtension)->getTags(), ...self::TAGS, ...$this->elements];', 'safety', 'lists.tags'],
    'стандартные функции разрешены' => [$L.'SiteExtension.php', 'return [SiteFilters::class];', 'return [\Keepsuit\Liquid\Filters\StandardFilters::class, SiteFilters::class];', 'safety', 'lists.filters'],
    'raw принимает любую строку' => [$L.'SiteFilters.php', "throw new TemplateError('filter.raw', 'raw работает только с полями, которые источник отметил как HTML');", 'return (new HtmlValue((string) $value))->ready();', 'safety', 'raw.string'],
    'raw разрешён в атрибуте' => [$L.'SafetyPass.php', "\$place !== 'text' && in_array('raw'", "false && in_array('raw'", 'safety', 'raw.attribute'],
    'готовый HTML через присваивание в атрибут' => [$L.'OutputNode.php', "\$this->place !== 'text'", 'false', 'safety', 'raw.attribute'],
    'опасный адрес из данных' => [$L.'OutputNode.php', "\$this->place === 'url' &&", 'false &&', 'safety', 'url.js'],
    'разрешена любая схема, кроме javascript' => [$L.'OutputNode.php', "in_array(strtolower(substr(\$plain, 0, \$stop)), HtmlState::SCHEMES, true)", "strtolower(substr(\$plain, 0, \$stop)) !== 'javascript'", 'safety', 'url.data'],
    'адрес из кусков' => [$L.'HtmlState.php', "\$this->url === 'open' && \$this->prefix === ''", 'true', 'safety', 'url.template.glued'],
    'адрес в тексте шаблона' => [$L.'HtmlState.php', "in_array(\$scheme, self::SCHEMES, true)) {\n            return new self(\$this->mode", "true) {\n            return new self(\$this->mode", 'safety', 'url.template.static'],
    'числовая сущность без точки с запятой' => [$L.'HtmlState.php', "'&#\$1;'], \$prefix", "'\$0'], \$prefix", 'safety', 'url.template.static-entity-open'],
    'недописанная сущность' => [$L.'HtmlState.php', "'~&[#a-z0-9]*\$~i'", "'~(?!)~'", 'safety', 'url.template.static-entity-cut'],
    'сущность через ветвление' => [$L.'HtmlState.php', "!str_contains(\$this->prefix.\$other->prefix, '&')", 'true', 'safety', 'url.template.branch-entity'],
    'вывод в style' => [$L.'HtmlState.php', "\$this->attribute === 'style'", 'false', 'safety', 'place.style-attribute'],
    'вывод без кавычек' => [$L.'HtmlState.php', "\$this->mode === 'dq' || \$this->mode === 'sq'", "in_array(\$this->mode, ['dq', 'sq', 'uq', 'value'], true)", 'safety', 'place.unquoted'],
    'script и style в шаблоне' => [$L.'HtmlState.php', "'script', 'style', 'iframe'", "'iframe'", 'safety', 'place.script'],
    'обработчики on…' => [$L.'HtmlState.php', "str_starts_with(\$attribute, 'on')", 'false', 'safety', 'place.handler'],
    'вывод в параметрах sx-block' => [$L.'HtmlState.php', "str_starts_with(\$this->tag, 'sx-')", 'false', 'safety', 'place.block'],
    'обработчики on' => ['security/Executable.php', '~^on|', '~^onzz|', 'executable', 'runs.on'],
    'сущности в адресе' => ['security/Executable.php', "        \$value = html_entity_decode(\$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');\n", '', 'executable', 'runs.href.entity'],
    'сущность без точки с запятой' => ['security/Executable.php', "'&#\$1;', \$value);", "'&#\$1', \$value);", 'executable', 'runs.href.entity.bare'],
    'перевод строки в адресе' => ['security/Executable.php', "Pcre::replace('~[\\x00-\\x20]+~', '', \$value)", "trim(\$value)", 'executable', 'runs.href.tab'],
    'анимация адреса' => ['security/Executable.php', "isset(self::ANIMATION[\$tag]) || \$tag === 'meta' ?", "\$tag === 'meta' ?", 'executable', 'runs.animate'],
    'любой type — данные' => ['security/Executable.php', "if (!isset(self::DATA['script'][self::type(\$token['attributes'])])) {", "if (self::type(\$token['attributes']) === '') {", 'executable', 'runs.script.map'],
    'незакрытое не сомнительно' => ['security/Executable.php', "            if (!\$token['complete']) {\n                \$add(\$raw);", "            if (!\$token['complete']) {", 'executable', 'runs.open.tag'],
    'двойной скрипт' => ['security/Executable.php', "str_contains(\$content, '<!--') || ", '', 'executable', 'runs.beside'],
    'разметка внутри стилей SVG' => ['security/Executable.php', "            } elseif (\$content !== '') {", "            } elseif (false) {", 'executable', 'runs.style.svg'],
    'повтор скрипта' => ['security/Executable.php', '$known[$piece]--;', '', 'executable', 'runs.beside'],
    '«<» перед блоком' => ['security/Executable.php', "if (\$depth === 0 && str_ends_with(", "if (false && str_ends_with(", 'executable', 'runs.seam.off'],
    '«<» в конце текста' => ['security/Executable.php', "(!\$next || (", "((", 'executable', 'runs.end.less'],
    'запасной текст меняет окружение' => ['security/Executable.php', "\$fallback[3] !== \$inside", 'false', 'executable', 'runs.seam.wake'],
    'после смены окружения судят дальше' => ['security/Executable.php', "\$add(substr(\$html, \$fallback[0]), ", "\$add('x', ", 'executable', 'runs.around'],
    'код запасного текста — как снаружи' => ['security/Executable.php', "(\$fallback[2] ?? \$around)", "\$around", 'executable', 'runs.around'],
    'комментарий после стилей' => ['security/Executable.php', "(\$previous['type'] ?? '') === 'open' && isset(self::RAW[\$previous['name']])", "isset(self::RAW[\$previous['name'] ?? ''])", 'executable', 'runs.open.after'],
    'лишний пробел в конце тега' => ['html/HtmlLexer.php', "(?=[ \\t\\r\\n\\f/>]|\\z)", "(?=[\\s/>]|\\z)", 'executable', 'runs.vt.style'],
    'значение достаётся соседу' => ['html/AuthorHtml.php', "=== '=') {", "=== 'нет') {", 'html', 'reserved.cut'],
    'имя с «=» безвредно' => ['security/Executable.php', "~^on|^=|", "~^on|", 'executable', 'runs.name.equals'],
    'слэш входит в значение' => ['html/AuthorHtml.php', "return str_contains(\" \\t\\r\\n\\f>\", \$html[\$end])", "return str_contains(\" \\t\\r\\n\\f/>\", \$html[\$end])", 'html', 'reserved.cut'],
    'вложенность без предела' => ['security/Executable.php', "count(\$inside) > self::MAX_DEPTH", 'false', 'executable', 'runs.hostile'],
    'лишние атрибуты молча' => ['security/Executable.php', "isset(\$token['more']) || ", '', 'executable', 'runs.hostile'],
    'после «…» разбор идёт дальше' => ['security/Executable.php', "'>…'); // тег достроит то, что окажется следом\n                    break;", "'>…');", 'executable', 'runs.hostile'],
    'признак сверх предела остаётся' => ['html/HtmlLexer.php', " || isset(AuthorHtml::RESERVED[\$attribute['name']])", '', 'html', 'reserved.many'],
    'каждый кусок смотрит все признаки' => ['html/AuthorHtml.php', "for (; isset(\$cuts[\$next])", "for (\$next = 0; isset(\$cuts[\$next])", 'html', 'reserved.many'],
    'проверить не удалось — кода нет' => ['security/Executable.php', "return [(string) \$after]; // проверить не удалось", 'return [];', 'html', 'pcre.refusal'],
    'стили не разобраны — ошибок нет' => ['css/CssCheck.php', "return [['css.syntax', 'Стили не удалось разобрать', 1]];", 'return [];', 'html', 'pcre.refusal'],
    'скрипт не проверен — ошибок нет' => ['js/JsCheck.php', "return ['js.encoding', 'Скрипт не удалось проверить', 1];", 'return null;', 'html', 'pcre.refusal'],
    'сбой PCRE — не найдено' => ['Pcre.php', "\$result === false || \$result === null ? throw new PcreError('PCRE: '.preg_last_error_msg()) : \$result", "\$result", 'html', 'pcre.refusal'],
    'переменная вместо адреса' => ['css/CssCheck.php', "!Pcre::match(self::INSIDE, \$name)", 'false', 'html', 'css.bad.image-set-var'],
    'ошибок в стилях без предела' => ['css/CssCheck.php', 'count($found) >= self::MAX_ERRORS', 'false', 'html', 'css.hostile'],
    'глубокое поле обрывается' => ['html/HtmlCleaner.php', "\$broken || self::isDeep(\$body)", 'false', 'html', 'clean.hostile'],
    'тысячи атрибутов в поле' => ['html/HtmlCleaner.php', "strlen(\$html) > 4096 && self::isCrowded(\$html)", 'false', 'html', 'clean.hostile'],
    'CDATA вне SVG' => ['security/Executable.php', "\$foreign ? '<![' : '<![CDATA['", "\$foreign ? '<![' : '<![нет'", 'executable', 'runs.cdata.quote'],
    'стык не закрыт' => ['html/AuthorHtml.php', "str_ends_with(\$html, '<') ?", 'false ?', 'html', 'split.seal'],
    'обёртка оживляет код' => ['security/Executable.php', "            if (isset(self::CONTEXT[\$name])) {\n                \$inside[] = \$name;", "            if (false) {", 'executable', 'runs.around'],
    'движок проверки показывает' => [$L.'LiquidEngine.php', "        if (\$this->collect) {\n            throw new \\LogicException", "        if (false) {\n            throw new \\LogicException", 'checker', 'collect.render'],
    'проверка теряет собранное' => [$L.'LiquidEngine.php', '[...$extension->pass()->takeIssues(), ...$result->issues]', '$result->issues', 'checker', 'collect.all'],
    'ветви обрывают HTML' => [$L.'SafetyPass.php', '$joined = $result === null ? $state : $result->join($state);', '$joined = $result === null ? $state : ($result->join($state) ?? $result);', 'safety', 'place.quote-branch'],
    'комментарий с выводом' => [$L.'HtmlState.php', "if (!Pcre::match('~\\G!--(?!-?>)((?!--!?>).)*-->~s', \$text, \$m, 0, \$i)) {", "if (!Pcre::match('~\\G!--((?!-->).)*(-->)?~s', \$text, \$m, 0, \$i)) {", 'safety', 'place.comment-trick'],
    'элемент внутри тега' => [$L.'SafetyPass.php', 'if (!$state->isText()) {', 'if (false) {', 'safety', 'place.button-in-tag'],
    'чужая запись в кнопке' => [$L.'Scope.php', "(\$this->records[\$ref][0] ?? null) !== \$kind", 'false', 'safety', 'element.foreign'],
    'класс кнопки не проверяется' => [$L.'element/ElementTag.php', "(\$name === 'class' && ", '(false && ', 'safety', 'element.class'],
    'лишние поля источника видны' => [$L.'ValuePreparer.php', '$result = [];
                foreach ($type->fields()', '$result = array_filter($value, "is_scalar");
                foreach ($type->fields()', 'safety', 'data.hidden'],
    'объекты в данных' => [$L.'ValuePreparer.php', 'is_object($value) || is_resource($value)', 'false', 'safety', 'data.object'],
    'связи без предела в данных' => [$L.'ValuePreparer.php', '$links > $this->maxLinks', 'false', 'checker', 'field.links'],
    'связи без предела в проверке' => [$L.'FieldChecker.php', '$links > $this->limits->links', 'false', 'checker', 'field.links'],
    'фрагмент сам в себе' => [$L.'FragmentStore.php', 'isset($this->read[$templateName])', 'false', 'safety', 'fragment.loop'],
    'управляющие символы' => [$L.'LiquidEngine.php', "|| Pcre::match('~[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]~', \$template->source)", '', 'safety', 'source.encoding'],
    'неизвестное поле' => [$L.'FieldChecker.php', '$this->issue(\'field.unknown\', $fields ?', 'false && $this->issue(\'field.unknown\', $fields ?', 'checker', 'field.branches'],
    'проверяется только первая ветвь' => [$L.'FieldChecker.php', '$ends[] = $this->body($condition->body, $env);', 'if (count($ends) < 2) { $ends[] = $this->body($condition->body, $env); }', 'checker', 'field.assign-branches'],
    'параметры фрагмента' => [$L.'FieldChecker.php', '!$type->optional &&', 'false &&', 'checker', 'fragment.params'],
    'шаги не считаются' => [$T.'Budget.php', "        if (\$this->steps > \$this->limits->steps) {", '        if (false) {', 'limits', 'limit.loops'],
    'вес тела не считается' => [$L.'SafetyPass.php', '$steps += self::weight($child);', '', 'limits', 'limit.work'],
    'текст тела не считается' => [$L.'SafetyPass.php', '$bytes += strlen($child->value);', '', 'limits', 'limit.text'],
    'вывод не считается' => [$L.'OutputNode.php', '$scope->budget->bytes(strlen($text));', '', 'limits', 'limit.output'],
    'готовый HTML не считается' => [$L.'OutputNode.php', '$scope->budget->bytes(strlen($value->html()));', '', 'limits', 'limit.output.raw'],
    'элемент не считается' => [$L.'element/ElementTag.php', '$scope->budget->bytes(strlen($html));', '', 'limits', 'limit.output.element'],
    'размер строки не проверяется заранее' => [$L.'SiteFilters.php', "        if (\$bytes > \$limit) {\n            throw new LimitError('limit.string', \"Функция создала", "        if (false) {\n            throw new LimitError('limit.string', \"Функция создала", 'limits', 'limit.replace'],
    'цена функций не списывается' => [$L.'SiteFilters.php', '$budget->steps(1 + intdiv($bytes, 1024));', '', 'limits', 'limit.work'],
    'время не проверяется' => [$T.'Budget.php', 'microtime(true) > $this->deadline', 'false', 'limits', 'limit.time'],
    'размер шаблона' => [$L.'LiquidEngine.php', 'strlen($template->source) > $limits->templateBytes', 'false', 'limits', 'limit.template'],
    'вложенность тегов' => [$L.'SafetyPass.php', '$this->depth >= $this->maxDepth', 'false', 'limits', 'limit.depth'],
    'расход страницы не общий' => [$T.'Budget.php', '$this->page?->steps($count);', '', 'limits', 'limit.page.total'],
    'готовый список в атрибуте' => [$L.'FieldChecker.php', '$node->place !== \'text\'', 'false', 'safety', 'markup.attribute'],
    'блок внутри атрибута' => [$L.'HtmlState.php', 'stripos(substr($text, $i, $size), \'<sx-\') !== false', 'false', 'safety', 'block.attribute'],
    // разбор HTML
    'блок в комментарии' => ['html/HtmlLexer.php', "\$next === '!' || \$next === '?' || (\$next === '/' && !ctype_alpha(\$html[\$i + 2]))", 'false', 'html', 'split.not.comment'],
    'блок в script' => ['html/HtmlLexer.php', "isset(self::RAW[\$token['name']])", 'false', 'html', 'split.not.script'],
    'блок в атрибуте' => ['html/HtmlLexer.php', "\$quote === '\"' || \$quote === \"'\"", 'false', 'html', 'split.not.attribute'],
    'признак автора остаётся' => ['html/AuthorHtml.php', "                if (isset(self::RESERVED[\$attribute['name']])) {\n                    \$cuts[] = [\$attribute['start'], \$attribute['end']];\n                }\n            }\n        }\n\n        return", "            }\n        }\n\n        return", 'html', 'reserved.author'],
    'признак рядом с блоком остаётся' => ['html/AuthorHtml.php', "\$parts[] = self::cut(\$html, \$at, \$token['start'], \$cuts, \$next);", "\$parts[] = substr(\$html, \$at, \$token['start'] - \$at);", 'html', 'reserved.author'],
    'признак в запасном тексте' => ['html/AuthorHtml.php', 'new BlockTag($attributes, self::cut($html, $fallbackStart, $fallbackEnd, $cuts, $next),', 'new BlockTag($attributes, substr($html, $fallbackStart, $fallbackEnd - $fallbackStart),', 'html', 'split.block'],
    'рамка на свою страницу' => ['html/HtmlCleaner.php', "return Pcre::match('~^[\\x00-\\x20]*(https?:)?//[^\\x00-\\x20/]~i', \$url);", 'return OutputNode::isSafeUrl($url);', 'html', 'clean.kept'],
    'соседние атрибуты слипаются' => ['html/AuthorHtml.php', "? '' : ' ';", "? '' : '';", 'html', 'reserved.author'],
    'обёртка в таблице' => ['html/Markup.php', '!array_diff_key(array_flip($names), self::NO_WRAP)', 'false', 'html', 'mark.item'],
    'значение признака не экранируется' => ['html/Markup.php', "htmlspecialchars(\$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')", '$value', 'html', 'mark.item'],
    'чистка выключена' => ['html/HtmlCleaner.php', "        if (strpbrk(\$html, '<&') === false) {", "        return \$html;\n        if (strpbrk(\$html, '<&') === false) {", 'html', 'clean.closed'],
    'обработчики в поле' => ['html/HtmlCleaner.php', "return '';\n        }\n        if (isset(AuthorHtml", "return ' '.\$name.'=\"'.htmlspecialchars(\$value).'\"';\n        }\n        if (isset(AuthorHtml", 'html', 'clean.dangerous'],
    'адреса в поле не проверяются' => ['html/HtmlCleaner.php', "in_array(\$name, self::URLS, true) && !self::isAllowedUrl(\$tag, \$value)", 'false', 'html', 'clean.dangerous'],
    'скрипт в поле' => ['html/HtmlCleaner.php', "in_array(\$tag, self::DROP, true)", 'false', 'html', 'clean.dangerous'],
    'iframe с любым адресом' => ['html/HtmlCleaner.php', "        if (\$tag === 'iframe') {\n            return Pcre", "        if (false) {\n            return Pcre", 'html', 'clean.dangerous'],
    'признак в поле записи' => ['html/HtmlCleaner.php', 'isset(AuthorHtml::RESERVED[$name])', 'false', 'html', 'clean.block'],
    'параметры блока из значений' => ['html/TemplateBlocks.php', "Pcre::match('~\\{[%{]~', \$text)", 'false', 'html', 'template.dynamic'],
    'форма в шаблоне без учёта тегов' => ['html/TemplateBlocks.php', "\$form = \$token['type'] === 'open';", '$form = true;', 'html', 'open.form'],
    'кавычки в тегах шаблона' => ['html/TemplateBlocks.php', "\$masked = self::masked(\$source);", '$masked = $source;', 'html', 'template.blocks'],
    // видимый текст
    'текст внутри template видим' => ['html/VisibleText.php', '} elseif ($hidden) {', '} elseif (false) {', 'html', 'visible.text'],
    'соседние слова склеены' => ['html/VisibleText.php', "[' ', '']", "['', '']", 'html', 'visible.text'],
    'слово разорвано на стыке тегов' => ['html/VisibleText.php', '+(?=\\p{Lu})~u', '+~u', 'html', 'visible.text'],
    'кусок слова — ответ' => ['html/VisibleText.php', 'self::isEdge($visible, $gaps, $at) && self::isEdge($visible, $gaps, $at + $size)', 'true', 'html', 'visible.answer'],
    'пробелы у знаков различаются' => ['html/VisibleText.php', '            $result .= $word;', '            $result .= $word." ";', 'html', 'visible.answer'],
    'ответ внутри вопроса' => ['html/VisibleText.php', '$clean = false;', '', 'html', 'visible.answer'],
    'вопрос не нужен' => ['html/VisibleText.php', '$apart && $clean', '$clean', 'html', 'visible.answer'],
    'первый ответ вместо длинного' => ['html/VisibleText.php', 'strlen($b) <=> strlen($a)', '0', 'html', 'visible.answer'],
    'ответ через место блока' => ['html/VisibleText.php', '$text .= self::BREAK;', '', 'html', 'visible.answer'],
    'ошибка выходит наружу' => [$L.'LiquidEngine.php', "        } catch (\\Throwable \$e) {\n            \$error = \$this->issue", "        } catch (\\Keepsuit\\Liquid\\Exceptions\\SyntaxException \$e) {\n            \$error = \$this->issue", 'limits', 'page.survives'],
    // готовые части страницы и её разметка
    'часть: любое имя' => [$L.'element/PartTag.php', '!is_string($name) || !isset($parts[$name])', '!is_string($name)', 'parts', 'part.closed.list'],
    'часть: лишний параметр' => [$L.'element/PartTag.php', '!array_key_exists($argument, $parts[$name]) || isset($this->args[$argument])', 'false', 'parts', 'part.closed.list'],
    'часть: любой класс' => [$L.'element/PartTag.php', "Pcre::match('~^[\w\- ]*$~D', \$value)", 'true', 'parts', 'part.closed.list'],
    'часть: перевод строки в классе' => [$L.'element/PartTag.php', "'~^[\w\- ]*$~D'", "'~^[\w\- ]*$~'", 'parts', 'part.closed.list'],
    'часть: любой вид разметки' => [$L.'element/PartTag.php', 'in_array($value, $values, true)', 'true', 'parts', 'part.closed.list'],
    'часть: во фрагменте' => [$L.'element/PartTag.php', '$context->getParseContext()->isPartial()', 'false', 'parts', 'part.page.only'],
    'часть: в атрибуте' => [$L.'SafetyPass.php', "            case \$node instanceof element\\PartTag:\n", "            case \$node instanceof element\\PartTag && \$state = HtmlState::text():\n", 'parts', 'part.place'],
    'часть: дважды подряд' => [$L.'SafetyPass.php', 'isset($seen[$node->part])', 'false', 'parts', 'part.once'],
    'часть: в цикле' => [$L.'SafetyPass.php', 'if ($inLoop ||', 'if (', 'parts', 'part.once'],
    'часть: после условия' => [$L.'SafetyPass.php', '$seen = $inner;', '', 'parts', 'part.once'],
    'часть: ветви друг другу мешают' => [$L.'SafetyPass.php', '$inner += $this->once($part, $seen,', '$inner += $this->once($part, $inner,', 'parts', 'part.once'],
    'часть: HTML в подписи' => [$L.'element/PartTag.php', "!Pcre::match('~[<>\p{Cc}]~u', \$value)", 'true', 'parts', 'area.part.args'],
    'часть: длинная подпись' => [$L.'element/PartTag.php', 'mb_strlen($value) <= self::LABEL', 'true', 'parts', 'area.part.args'],
    'часть: пустая подпись' => [$L.'element/PartTag.php', "trim(\$value) !== '' && ", '', 'parts', 'area.part.args'],
    'часть: открытый раздел в шапке' => [$L.'element/PartTag.php', "\$value !== 'current' && ", '', 'parts', 'area.part.args'],
    'часть: любой раздел' => [$L.'element/PartTag.php', "Pcre::match('~^[\w-][\w.-]*(/[\w-][\w.-]*)*$~Du', \$value)", 'true', 'parts', 'area.part.args'],
    'часть: чужое имя без отказа' => [$L.'element/AreaPartTag.php', "        'cart' => self::SHOP, 'favorites'", "        'favorites'", 'parts', 'area.part.list'],
    'образцы: форма в форме не видна' => [$L.'element/AreaPartTag.php', "            'search' => '<form><label>x</label><input name=\"x\"><button>x</button></form>',\n", '', 'parts', 'area.samples'],
    'часть: второй показ' => ['page/PageHost.php', 'in_array($part, array_column($this->parts, 0), true)', 'false', 'parts', 'part.html'],
    'часть: метка без показанной части' => ['page/PageHost.php', '$this->parts ? Pcre', 'true ? Pcre', 'parts', 'part.mark.foreign'],
    'образцы: только первая ветвь' => [$L.'HtmlSamples.php', '$bodies[$this->choice % count($bodies)]', '$bodies[0]', 'parts', 'page.samples'],
    'образцы: без пустой ветви' => [$L.'HtmlSamples.php', '$else ? $bodies : [...$bodies, null]', '$bodies', 'parts', 'page.samples'],
    'образцы: без фрагментов' => [$L.'HtmlSamples.php', '$this->depth < $this->maxDepth ?', 'false ?', 'parts', 'page.samples'],
    'образцы: строки сдвинуты' => [$L.'HtmlSamples.php', 'max(0, $line - $this->line)', '0', 'parts', 'page.samples'],
    'образцы: break кончает шаблон' => [$L.'HtmlSamples.php', 'return [$this->choose([$body, $else])[0], false];', 'return $this->choose([$body, $else]);', 'parts', 'page.samples'],
    'текст: потеря тега' => ['page/ClosedText.php', '($kept[$tag] ?? 0) < $count', 'false', 'parts', 'text.closed'],
    'текст: атрибуты не сверяются' => ['page/ClosedText.php', '$key = $token[\'name\'].\' \'.serialize($attributes)', '$key = $token[\'name\'].\' \'', 'parts', 'text.closed'],
    'текст: недописанный тег' => ['page/ClosedText.php', "!\$token['complete'] ? ' не разобран'", "false ? ' не разобран'", 'parts', 'text.closed'],
    'текст: абзацы из Word' => ['page/ClosedText.php', '$html = self::withoutWord($html);', '', 'parts', 'text.closed'],
];

$queue = [];
$bad = 0;
foreach ($mutations as $name => [$file, $from, $to, $suite, $test]) {
    $code = file_get_contents("$root/src/$file");
    if (substr_count($code, $from) !== 1) {
        echo "НЕТ МЕСТА  $name: в $file искомое встречается ".substr_count($code, $from)." раз\n";
        $bad++;
        continue;
    }
    $dir = sys_get_temp_dir().'/sx-mutate/'.count($queue);
    exec('rm -rf '.escapeshellarg($dir).' && mkdir -p '.escapeshellarg($dir).' && cp -r '.escapeshellarg("$root/src").' '.escapeshellarg($dir));
    file_put_contents("$dir/src/$file", str_replace($from, $to, $code));
    $queue[] = [$name, "$dir/src", $suite, $test];
}
$running = [];
$parallel = (int) (getenv('SX_JOBS') ?: 6);
while ($queue || $running) {
    while ($queue && count($running) < $parallel) {
        [$name, $src, $suite, $test] = array_shift($queue);
        // Сначала только названное испытание: оно и должно упасть.
        $process = proc_open(['timeout', '-s', 'KILL', '25', PHP_BINARY, '-d', 'memory_limit=128M', __DIR__.'/run.php'], [1 => ['file', "$src.log", 'w'], 2 => ['file', "$src.log", 'a']], $pipes, null,
            ['SX_SRC' => $src, 'SX_SUITE' => $suite, 'SX_ONLY' => $test, 'PATH' => getenv('PATH')]);
        $running[] = [$name, $src, $test, $process];
    }
    foreach ($running as $i => [$name, $src, $test, $process]) {
        $status = proc_get_status($process);
        if ($status['running']) {
            continue;
        }
        unset($running[$i]);
        $log = file_get_contents("$src.log");
        $started = str_contains($log, "> $test\n");
        // Код мутанта обязан загрузиться: синтаксическая ошибка защитой не считается.
        $broken = (bool) preg_match('~Parse error|ParseError|not found|syntax error~', $log);
        $caught = $started && !$broken && $status['exitcode'] !== 0;
        $reason = str_contains($log, 'Allowed memory size') ? 'PHP упал по памяти' : ($status['exitcode'] === 137 || $status['signaled'] ? 'зависание' : 'испытание не прошло');
        printf("%s  %s -> %s%s\n", $caught ? 'ЗАМЕЧЕНО' : 'ПРОПУЩЕНО', $name, $test, $caught ? " ($reason)" : "\n".substr($log, 0, 600));
        $bad += $caught ? 0 : 1;
    }
    usleep(20000);
}
echo "\nполомок ".count($mutations).", не замечено $bad\n";
exit($bad ? 1 : 0);
