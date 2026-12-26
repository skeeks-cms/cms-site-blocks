<?php

use skeeks\siteblocks\source\ContactsSource;
use skeeks\siteblocks\source\ContentSource;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\SectionSource;

return [
    'bootstrap' => [\skeeks\siteblocks\Bootstrap::class],
    'components' => [
        'siteBlocks' => ['class' => \skeeks\siteblocks\SiteBlocks::class],
        'skeeks' => [
            // Единственное место, где ядро отдаёт доверенный HTML: Skeeks::trustedHtml().
            'trustedHtmlFilters' => ['site-blocks' => [\skeeks\siteblocks\SiteBlocks::class, 'filter']],
        ],
    ],
    // Так же подключают свои источники другие пакеты. Значение null выключает источник.
    'params' => ['siteBlocks' => ['sources' => [
        'content' => ContentSource::class,
        'section' => SectionSource::class,
        'menu' => MenuSource::class,
        'contacts' => ContactsSource::class,
    ]]],
];
