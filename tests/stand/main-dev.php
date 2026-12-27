<?php
return [
    // Чужой обработчик на время одного испытания: файл hook.php в корне копии сайта.
    'bootstrap' => ['stand-hook' => static function ($app) { is_file(ROOT_DIR.'/hook.php') and (require ROOT_DIR.'/hook.php')($app); },
        // Вход сотрудником для просмотра админки человеком: файл login.php кладёт example.php, порты стенда открыты только этому компьютеру.
        'stand-login' => static function ($app) { is_file(ROOT_DIR.'/login.php') and (require ROOT_DIR.'/login.php')($app); }],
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
