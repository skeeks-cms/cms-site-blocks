<?php
// Выбор окружения стенда: подключается до автозагрузки (skeeks/cms/global.php).
defined('YII_DEBUG') or define('YII_DEBUG', false);
defined('YII_ENV') or define('YII_ENV', 'prod');
defined('ENV') or define('ENV', 'dev'); // main-dev.php с базой стенда
if (is_dir(__DIR__.'/vendor/skeeks/cms-site-blocks')) {
    spl_autoload_register(function ($class) {
        foreach (['skeeks\\siteblocks\\' => 'skeeks/cms-site-blocks/src/', 'Keepsuit\\Liquid\\' => 'keepsuit/liquid/src/', 'Brick\\Math\\' => 'brick/math/src/'] as $prefix => $dir) {
            if (str_starts_with($class, $prefix) && is_file($file = __DIR__.'/vendor/'.$dir.str_replace('\\', '/', substr($class, strlen($prefix))).'.php')) {
                require $file;
            }
        }
    });
}
