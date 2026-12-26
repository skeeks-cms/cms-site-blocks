<?php
// План сборки настроек (Yii Config) копии сайта: пакет дописывается так, как это сделал бы Composer по его composer.json.
[, $root, $kind] = $argv;
$file = "$root/config/.merge-plan.php";
$plan = require $file;
unset($plan['/']['web']['skeeks/cms-site-blocks'], $plan['/']['console']['skeeks/cms-site-blocks']);
if ($kind === 'new') {
    $groups = json_decode(file_get_contents('/wt/cms-site-blocks/composer.json'), true)['extra']['config-plugin'];
    foreach ($groups as $group => $files) {
        // Перед проектом: у него последнее слово.
        $own = $plan['/'][$group]['/'] ?? null;
        unset($plan['/'][$group]['/']);
        $plan['/'][$group]['skeeks/cms-site-blocks'] = $files;
        if ($own !== null) {
            $plan['/'][$group]['/'] = $own;
        }
    }
}
file_put_contents($file, "<?php\nreturn ".var_export($plan, true).";\n");
