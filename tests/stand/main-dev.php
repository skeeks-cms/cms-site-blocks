<?php
return [
    // Чужой обработчик на время одного испытания: файл hook.php в корне копии сайта.
    'bootstrap' => ['stand-hook' => static function ($app) { is_file(ROOT_DIR.'/hook.php') and (require ROOT_DIR.'/hook.php')($app); },
        // Вход сотрудником для просмотра админки человеком: файл login.php кладёт example.php, порты стенда открыты только этому компьютеру.
        'stand-login' => static function ($app) { is_file(ROOT_DIR.'/login.php') and (require ROOT_DIR.'/login.php')($app); },
        // Типовые сайты примера (example-area.php): стенд снят с проекта skeeks.com, а он выключил canonical и поставил кабинету свою тему.
        'stand-typical' => static function ($app) {
            if (str_contains($_SERVER['HTTP_HOST'] ?? '', '.localhost')) {
                // Служба карт — подменная: ни одна страница стенда к настоящей не обращается.
                is_file($file = ROOT_DIR.'/frontend/web/stand-ymaps.js') || @copy('/wt/cms-site-blocks/tests/stand/ymaps.js', $file);
                $app->response->on('afterPrepare', static function ($event) {
                    is_string($event->sender->content) and $event->sender->content = preg_replace('~https://api-maps\.yandex\.ru/2\.1/~', '/stand-ymaps.js', $event->sender->content);
                });
                $app->has('seo') and $app->seo->canUrl = ['scheme' => 'http', 'host' => $_SERVER['HTTP_HOST']];
                // Кабинет на типовом сайте по умолчанию открывается в оформлении сайта: так решает тема, а проект заменил её обработчик своим.
                $app->upaBackend->themeClass = skeeks\cms\backend\themes\BackendTheme::class;
                $app->upaBackend->off('beforeRun');
                $app->upaBackend->on('beforeRun', (require ROOT_DIR.'/vendor/skeeks/cms-theme-unify-v2/src/config/web.php')['components']['upaBackend']['on beforeRun']);
            }
        }],
    'aliases' => ['@skeeks/siteblocks' => ROOT_DIR.'/vendor/skeeks/cms-site-blocks/src'],
    'components' => (is_file(ROOT_DIR.'/file-session') ? ['session' => ['class' => yii\web\Session::class, 'savePath' => '/tmp']] : []) + [ // сессия в файлах — для испытания rest.employee
        'db' => [
            'class' => yii\db\Connection::class, 'dsn' => 'mysql:host=db;dbname=skeeks_local', 'username' => 'skeeks', 'password' => 'skeeks',
            'charset' => 'utf8mb4', 'enableSchemaCache' => true, 'schemaCacheDuration' => 3600,
        ],
        'cmsAgent' => ['onHitsEnabled' => false],
        'mailer' => ['useFileTransport' => true],
    ],
];
