<?php

return [
    'controllerMap' => [
        'migrate' => ['migrationPath' => ['@skeeks/siteblocks/migrations']],
        'site-blocks' => \skeeks\siteblocks\console\controllers\SiteBlocksController::class,
    ],
];
