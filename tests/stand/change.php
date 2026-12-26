<?php
// Правка так, как её делает сайт: через модели и с тем же кешем, что у посетителя.
define('ROOT_DIR', '/app/new');
$_SERVER = ['HTTP_HOST' => 'stand.test', 'SERVER_NAME' => 'stand.test', 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php', 'SCRIPT_FILENAME' => ROOT_DIR.'/frontend/web/index.php'] + $_SERVER;
require ROOT_DIR.'/vendor/skeeks/cms/bootstrap.php';
$config = new Yiisoft\Config\Config(new Yiisoft\Config\ConfigPaths(ROOT_DIR, 'config'), null, [Yiisoft\Config\Modifier\RecursiveMerge::groups('web', 'web-dev', 'params', 'params-web-dev')], 'params-web-dev');
$data = $config->get($config->has('web-dev') ? 'web-dev' : 'web');
$data['components']['user']['enableSession'] = false;
new yii\web\Application($data);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
Yii::$app->skeeks->site = skeeks\cms\models\CmsSite::findOne(6);
eval($argv[1]);
