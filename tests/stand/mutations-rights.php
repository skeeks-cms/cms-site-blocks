<?php
/** Намеренные поломки расчёта скидок по ролям. */
$PP = 'shop:helpers/ProductPriceHelper.php';
$from = '($role->rule_name === null && in_array($role->name, $auth->defaultRoles, true)) || $auth->checkAccess($userId, $role->name)';

return [
    'скидки: правило роли не учтено' => [$PP, $from, 'in_array($role->name, $auth->defaultRoles, true) || $auth->checkAccess($userId, $role->name)', 'rights', 'rights.same'],
    'скидки: любая роль без правила' => [$PP, $from, '$role->rule_name === null || $auth->checkAccess($userId, $role->name)', 'rights', 'rights.same'],
    'скидки: роль гостя вместо ролей по умолчанию' => [$PP, $from, '($role->rule_name === null && $role->name === "guest") || $auth->checkAccess($userId, $role->name)', 'rights', 'rights.known'],
    'скидки: остальных ролей не спрашивают' => [$PP, $from, '$role->rule_name === null && in_array($role->name, $auth->defaultRoles, true)', 'rights', 'rights.same'],
    'скидки: права читаются и ради гостя' => [$PP, $from, '$auth->checkAccess($userId, $role->name)', 'rights', 'rights.asked'],
];
