<?php
/** Намеренные поломки: пояс приложения (на стенде UTC) вместо пояса сайта — в каждом месте отдельно; перевод часов, поля с датой. */
$ST = 'SiteTime.php';
$SB = 'SiteBlocks.php';
$PR = 'source/Properties.php';
$old = fn (string $at) => "gmdate('Y-m-d H:i', $at ?? time())";

return [
    'время: пояс приложения везде' => [$ST, "\$app?->get('formatter')->timeZone ?: ", '', 'time', 'time.zones'],
    'время: пояс вписан' => [$ST, "(string) (\$app?->get('formatter')->timeZone ?: \$app?->timeZone) ?: date_default_timezone_get()", "'Europe/Moscow'", 'time', 'time.zones'],
    'время: пояс запомнен' => [$ST, 'return new \DateTimeZone((string)', 'static $zone; return $zone ??= new \DateTimeZone((string)', 'time', 'time.two.sites'],
    'время: секции страницы' => [$SB, 'array_keys($state->shown(Period::now($this->at)))', 'array_keys($state->shown('.$old('$this->at').'))', 'time', 'time.section'],
    'время: начало срока блока' => ['Period.php', "\$from === null ? null : self::moment('from', \$from)", "\$from === null ? null : strtotime(\$from.' UTC')", 'time', 'time.block'],
    'время: конец срока блока' => ['Period.php', "\$until === null ? null : self::moment('until', \$until)", "\$until === null ? null : strtotime(\$until.' UTC')", 'time', 'time.block'],
    'время: год в карточке' => [$SB, "['year' => (int) Period::now(\$this->at)]", "['year' => (int) ".$old('$this->at').']', 'time', 'time.year'],
    'время: год шапки' => [$SB, 'null, $page), (int) Period::now($this->at))', 'null, $page), (int) '.$old('$this->at').')', 'time', 'time.area'],
    'время: просмотр блока' => ['mcp/ViewService.php', "\\skeeks\\siteblocks\\Period::moment('at', \$at)", "strtotime(\$at.' UTC')", 'time', 'time.preview.block'],
    'время: просмотр набора' => ['mcp/ChangeSetService.php', "Period::moment('at', \$at)", "strtotime(\$at.' UTC')", 'time', 'time.preview.set'],
    'время: поиск' => ['section/SectionSearch.php', '$now = Period::now()', '$now = '.$old('null'), 'time', 'time.search'],
    'время: список в админке' => ['admin/SectionsPage.php', '$now = Period::now();', '$now = '.$old('null').';', 'time', 'time.admin'],
    'время: дата в строке админки' => ['views/admin/list.php', "date_create_immutable(\$moment, new DateTimeZone('UTC'))", 'date_create_immutable($moment)', 'time', 'time.admin.row'],
    'время: состояние в API' => ['mcp/SectionService.php', 'PageState::status($section, Period::now())', 'PageState::status($section, '.$old('null').')', 'time', 'time.api'],
    'время: предупреждение о пустой странице' => ['section/SectionStore.php', '!$state->shown(Period::now())', '!$state->shown('.$old('null').')', 'time', 'time.api'],
    'время: право на скрипт' => ['section/PageSnapshot.php', 'Period::now($at)', $old('$at'), 'time', 'time.script.right'],
    'время: редакция шаблона' => ['services/ViewStore.php', "SiteTime::format((int) \$time, 'd.m.Y H:i')", "date('d.m.Y H:i', (int) \$time)", 'time', 'time.author'],
    'время: дата в шаблоне' => ['template/liquid/ValuePreparer.php', "SiteTime::format(\$value, 'Y-m-d\\TH:i:sP')", "date('Y-m-d\\TH:i:sP', \$value)", 'time', 'time.dates'],
    'время: разметка статьи' => ['page/PagePart.php', "SiteTime::format((int) \$time, 'c')", "date('c', (int) \$time)", 'time', 'time.schema'],
    'время: кеш без пояса' => ['cache/BlockCache.php', 'self::FORMAT, SiteTime::zone()->getName(), $key]', 'self::FORMAT, $key]', 'time', 'time.dates'],
    'время: срок пересчитан при записи' => ['Period.php', "null : self::minute(\$name, (string) \$text);", "null : gmdate('Y-m-d H:i', self::moment(\$name, (string) \$text));", 'time', 'time.zones'],
    'время: второй проход часа' => [$ST, 'if ($last > 0 && ', 'if (false && ', 'time', 'time.clock.change'],
    'время: минуты нет на часах' => [$ST, "\$date->format('Y-m-d H:i') !== \$minute && ", 'false && ', 'time', 'time.clock.change'],
    'время: «только дата» не различается' => [$PR, "(self::settings((string) \$row['component_settings'])['type'] ?? '') === 'date'", 'false', 'time', 'time.fields'],
    'время: день берётся только по поясу приложения' => [$ST, "if (!\$isDay || self::format(\$time, 'H:i:s') === '00:00:00') {", 'if (!$isDay) {', 'time', 'time.fields'],
    'время: до 1970 года' => [$ST, "'~^-?\\d+\$~D'", "'~^\\d+\$~D'", 'time', 'time.fields'],
    'время: строка без времени сдвигается' => [$ST, "if (\$parts['hour'] === false && ", 'if (false && ', 'time', 'time.fields'],
    'время: строка со временем в поясе сайта' => [$ST, "new \\DateTimeZone(\\Yii::\$app->formatter->defaultTimeZone ?: 'UTC')", 'self::zone()', 'time', 'time.fields'],
];
