<?php
return [
    'aliases' => ['@skeeks/siteblocks' => ROOT_DIR.'/vendor/skeeks/cms-site-blocks/src'],
    'components' => [
        'db' => [
            'class' => yii\db\Connection::class, 'dsn' => 'mysql:host=db;dbname=skeeks_local', 'username' => 'skeeks', 'password' => 'skeeks',
            'charset' => 'utf8mb4', 'enableSchemaCache' => true, 'schemaCacheDuration' => 3600,
        ],
        'cmsAgent' => ['onHitsEnabled' => false],
        'mailer' => ['useFileTransport' => true],
    ],
];
