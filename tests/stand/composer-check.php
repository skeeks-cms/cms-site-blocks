<?php
// Сайт, собранный Composer: подключён ли пакет сам, без подстановок стенда.
$root = $argv[1];
require __DIR__.'/../engine/check.php';
define('ROOT_DIR', $root);
$_SERVER = ['HTTP_HOST' => 'stand.test', 'SERVER_NAME' => 'stand.test', 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php', 'SCRIPT_FILENAME' => $root.'/frontend/web/index.php'] + $_SERVER;
require $root.'/vendor/skeeks/cms/bootstrap.php';
$plan = require $root.'/config/.merge-plan.php';
test('composer.plan', function () use ($plan) {
    same(['src/config/common.php'], $plan['/']['web']['skeeks/cms-site-blocks'] ?? null);
    same(['src/config/common.php', 'src/config/console.php'], $plan['/']['console']['skeeks/cms-site-blocks'] ?? null);
});
test('composer.app', function () use ($root) {
    $config = new Yiisoft\Config\Config(new Yiisoft\Config\ConfigPaths(ROOT_DIR, 'config'), null, [Yiisoft\Config\Modifier\RecursiveMerge::groups('web', 'web-dev', 'params', 'params-web-dev')], 'params-web-dev');
    $data = $config->get($config->has('web-dev') ? 'web-dev' : 'web');
    $data['components']['user']['enableSession'] = false;
    new yii\web\Application($data);
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
    same($root.'/vendor/skeeks/cms-site-blocks/src', Yii::getAlias('@skeeks/siteblocks'), 'псевдоним');
    foreach ([skeeks\siteblocks\SiteBlocks::class => 'skeeks/cms-site-blocks', Keepsuit\Liquid\Environment::class => 'keepsuit/liquid', skeeks\cms\Skeeks::class => 'skeeks/cms'] as $class => $package) {
        ok(str_starts_with((new ReflectionClass($class))->getFileName(), realpath("$root/vendor/$package").'/'), "$class: ".(new ReflectionClass($class))->getFileName());
    }
    same(['content', 'section', 'menu', 'contacts'], Yii::$app->siteBlocks->sourceCodes());
    $html = Yii::$app->skeeks->trustedHtml('<p><sx-block type="contacts" view="nope">запасной</sx-block></p>');
    same('<p>запасной</p>', $html);
    same('view.unknown', Yii::$app->siteBlocks->results()[0]->code, Yii::$app->siteBlocks->results()[0]->message);
});
test('composer.console', function () use ($root) {
    exec("cd $root && php yii site-blocks/source 2>&1", $out, $code);
    ok($code === 0 && count($out) === 4, implode("\n", $out));
    exec("cd $root && php yii migrate/new --interactive=0 2>&1", $new, $code);
    ok($code === 0 && str_contains(implode("\n", $new), 'No new migrations'), 'миграция пакета найдена и применена: '.implode("\n", array_slice($new, 0, 5)));
    $down = (string) shell_exec("cd $root && php yii migrate/history all 2>&1");
    ok(str_contains($down, 'cms_site_view'), 'миграция в истории');
});
finish();
