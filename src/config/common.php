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
        // Прежние тексты, к которым может вернуть опубликованный набор, пределы истории не удаляют.
        // Палитра входит в набор изменений, поэтому у её настроек есть история, как у шапки и стилей.
        'siteRevisions' => ['themeFields' => ['header_custom_html', 'footer_custom_html', 'css_code', ...array_keys(\skeeks\siteblocks\theme\Palette::settings())], 'keepers' => ['site-blocks' => [\skeeks\siteblocks\changes\ChangeSets::class, 'keep']]],
    ],
    // Так же подключают свои источники другие пакеты. Значение null выключает источник.
    'params' => [
        'siteBlocks' => ['sources' => [
            'content' => ContentSource::class,
            'section' => SectionSource::class,
            'menu' => MenuSource::class,
            'contacts' => ContactsSource::class,
        ]],
        // Инструменты API. Без skeeks/cms-mcp эти классы никто не загружает.
        'cmsMcp' => [
            'toolProviders' => ['site-blocks' => \skeeks\siteblocks\mcp\ToolProvider::class],
            'changeSets' => ['site-blocks' => \skeeks\siteblocks\mcp\DraftTools::class],
        ],
    ],
];
