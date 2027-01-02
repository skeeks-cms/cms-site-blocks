<?php
/** Намеренные поломки образцов с готовым поведением и предупреждения набора. */
[$E, $V, $C] = ['mcp/Examples.php', 'mcp/ViewService.php', 'mcp/ChangeSetService.php'];

return [
    'образцы: форма не та' => [$E, "strtr(\$text, [self::ZONE => \$zone] + (\$form === null ? [] : ", "strtr(\$text, [self::ZONE => \$zone] + (true ? [] : ", 'ready', 'ready.named'],
    'образцы: пояс чужой' => [$E, '[self::ZONE => $zone]', '[]', 'ready', 'ready.zone'],
    'образцы: окно без модуля форм' => [$E, "return !array_diff(\$example['needs'] ?? [],", "return true || !array_diff(\$example['needs'] ?? [],", 'ready', 'ready.named'],
    'образцы: лишнее в ответе' => [$E, "\$other !== \$code && \$example['fragments'] && ", '$other !== $code && ', 'ready', 'ready.published'],
    'образцы: у формы не назван' => [$V, "+ \$this->near(\$code) + ['message' => 'Готовый HTML", "+ ['message' => 'Готовый HTML", 'ready', 'ready.named'],
    'образцы: у меню не назван' => [$V, "['examples' => Examples::of(\$code)] : \$this->near(\$code))", "['examples' => Examples::of(\$code)] : [])", 'ready', 'ready.named'],
    'образцы: нет в списке источников' => [$V, "'ready' => Examples::ready() +", "'ready' => [] +", 'ready', 'ready.named'],
    'образцы: страницы не названы' => [$V, 'Examples::ready() + $this->readyPages()', 'Examples::ready()', 'ready', 'ready.named'],
    'образцы: о форме, которой нет, не сказано' => [$V, 'if (!$codes) {', 'if (false) {', 'ready', 'ready.named'],
    'образцы: своя форма не первая' => [$V, "in_array('callback', \$codes, true) ? 'callback' : (string) \$codes[0]", '(string) $codes[0]', 'ready', 'ready.named'],
    'образцы: как поставить, не сказано' => [$E, "return self::LIST[\$code]['how'] ?? '';", "return '';", 'ready', 'ready.named'],
    'порядок: не назван в списке' => [$V, "(\$this->hasGuide() ? ['guide'", "(false ? ['guide'", 'ready', 'ready.guide'],
    'порядок: предлагают без магазина' => [$V, "return in_array('product', \$this->blocks()->sourceCodes(), true);", 'return true;', 'ready', 'ready.guide'],
    'порядок: по коду не отдаётся' => [$V, "if (\$code === 'guide' && \$this->hasGuide()) {", 'if (false) {', 'ready', 'ready.guide'],
    'набор: проверка молчит' => [$C, "(\$set->status === CmsSiteChangeSet::OPEN ? ['not_in_set' => \$this->outside()] : [])", '[]', 'ready', 'ready.outside'],
    'набор: просмотр молчит' => [$C, "['sandbox' => \$scripts, 'not_in_set' => \$this->outside(),", "['sandbox' => \$scripts,", 'ready', 'ready.outside'],
    'набор: бренды на сайте без магазина' => [$C, "in_array('brand', \$sources, true)", 'true', 'ready', 'ready.outside'],
    'набор: говорит и после публикации' => [$C, "\$set->status === CmsSiteChangeSet::OPEN ? ['not_in_set'", "true ? ['not_in_set'", 'ready', 'ready.outside'],
];
