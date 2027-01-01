<?php
/** Намеренные поломки готовых частей обёртки: карта и выбор. */
$SB = 'SiteBlocks.php';
$LP = 'page/ListParts.php';
$BP = 'template/liquid/element/BlockPartTag.php';

return [
    'список: часть в карточке' => [$SB, "\$hasParts = \$part === 'wrapper' && ListParts::isIn(\$parts[\$part]);", '$hasParts = ListParts::isIn($parts[$part]);', 'lists', 'lists.refusals'],
    'список: поле не сверяется' => [$SB, '$problems = $hasParts ? ListParts::problems($check->partArgs, $source, $params, $context) : [];', '$problems = [];', 'lists', 'lists.refusals'],
    'список: поле в тексте страницы не сверяется' => [$SB, 'foreach ($listParts ? ListParts::problems(', 'foreach (false ? ListParts::problems(', 'lists', 'lists.refusals'],
    'список: незакрытая обёртка' => [$SB, 'foreach ($hasParts && $check->ok() ? $check->samples : [] as $sample) {', 'foreach ([] as $sample) {', 'lists', 'lists.refusals'],
    'список: выбор без поля' => [$BP, "if (\$this->part === 'choices' && !isset(\$this->args['field'])) {", 'if (false) {', 'lists', 'lists.refusals'],
    'список: точка чужого вида' => [$LP, "\$properties->ofKinds(\$name === 'map' ? ['point'] : self::CHOICES)", "\$properties->ofKinds(['point', ...self::CHOICES])", 'lists', 'lists.refusals'],
    'список: какая из двух точек — наугад' => [$LP, 'count($fields) > 1 && $isExact =>', 'false =>', 'lists', 'lists.refusals'],
    'список: удалённое поле уносит список' => [$LP, "            if (\$problem) {\n                \$notices[] =", "            if (\$problem) {\n                throw new \\skeeks\\siteblocks\\BlockError(...\$problem);\n                \$notices[] =", 'lists', 'lists.refusals'],
    'список: поле части не загружено' => [$SB, "\$listParts ? [...\$facts['uses'], ...\$listParts->uses] : \$facts['uses']", "\$facts['uses']", 'lists', 'lists.choices'],
    'список: 200 без частей' => [$SB, "foreach (array_diff_key(\$parts, ['more' => 1]) ? [] : \$source->params() as \$name => \$param) {", 'foreach ([] as $name => $param) {', 'lists', 'lists.wide'],
    'список: 200 не разрешено с частью' => [$SB, "self::assertWide(\$source, \$params, \$facts['parts'] ?? []);", 'self::assertWide($source, $params, []);', 'lists', 'lists.wide'],
    'список: сколько угодно' => ['source/Param.php', 'if ((int) $text > max($this->max, $this->wide)) {', 'if (!$this->wide && (int) $text > $this->max) {', 'lists', 'lists.wide'],
    'список: не говорит, что вошли не все' => [$SB, "\$total > \$params['limit'] and", 'false and', 'lists', 'lists.wide'],
    'список: скрипт из кеша не подключён' => [$SB, '$problem ? $notices[] = $problem : ListParts::register($part->name);', '$problem and $notices[] = $problem;', 'lists', 'lists.cache'],
    'список: ключ в HTML блока' => [$LP, "' data-sx-part=\"map\" role=\"region\"", "' data-key=\"'.\\Yii::\$app->yaMap->api_key.'\" data-sx-part=\"map\" role=\"region\"", 'lists', 'lists.cache'],
    'список: без ключа — пустая карта' => [$LP, "trim((string) \\Yii::\$app->yaMap->api_key) === '' =>", 'false =>', 'lists', 'lists.map'],
    'список: быстрый сайт — выключатель не действует' => [$LP, '!self::areMapsEnabled() =>', 'false =>', 'lists', 'lists.map'],
    'список: название — HTML' => [$LP, "str_replace('[', '&#91;', htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))", 'str_replace(\'"\', \'&quot;\', $text)', 'lists', 'lists.attack'],
    'список: прежняя вставка из названия' => [$LP, "str_replace('[', '&#91;', htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))", "htmlspecialchars(\$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')", 'lists', 'lists.attack'],
    'список: точка вне карты' => [$LP, 'abs($lat) <= 90 && abs($lng) <= 180', 'true', 'lists', 'lists.attack'],
    'список: признаки автора целы' => ['html/AuthorHtml.php', "'data-sx-part' => 1, ", '', 'lists', 'lists.attack'],
    'список: порядок вариантов — алфавит' => [$LP, "\$about['kind'] === 'enum' ?", 'false ?', 'lists', 'lists.choices'],
    'список: одна кнопка' => [$LP, 'if (count($groups) < 2 && !$isMore) {', 'if (!$groups && !$isMore) {', 'lists', 'lists.choices'],
    'список: карта без точек' => [$LP, 'if (!$points && !$isMore) {', 'if (false) {', 'lists', 'lists.map'],
    'список: обычная обёртка другим движком' => [$LP, "return str_contains(\$wrapper, 'part') && \\skeeks\\siteblocks\\Pcre::match('~\\{%-?\\s*part\\b~', \$wrapper);", "return str_contains(\$wrapper, 'part');", 'lists', 'lists.old'],
    'список: скрипт отдан без права' => ['mcp/ViewService.php', '$isScript = $this->access()->has(ChangeSets::SCRIPT);', '$isScript = true;', 'lists', 'lists.examples'],
    'список: остальные образцы не отданы' => ['mcp/Examples.php', '$other !== $code &&', 'false &&', 'lists', 'lists.examples'],
    'список: примеры требуют права на скрипты' => ['mcp/Examples.php', "'js' => 'script.js'", "'css' => 'script.js'", 'lists', 'lists.examples'],
];
