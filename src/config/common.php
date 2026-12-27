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
            // Вид страницы раздела даёт пакет: он работает с любой темой.
            'treeViews' => [\skeeks\siteblocks\section\PageState::VIEW => ['name' => 'Страница из секций', 'description' => 'Секции по порядку, на всю ширину: каждую можно переставить, скрыть и поправить отдельно',
                'viewFile' => '@vendor/skeeks/cms-site-blocks/src/views/site-sections', 'isOffered' => [\skeeks\siteblocks\section\PageView::class, 'isOffered']]],
        ],
        // Прежние тексты, к которым может вернуть опубликованный набор, пределы истории не удаляют.
        // Палитра входит в набор изменений, поэтому у её настроек есть история, как у шапки и стилей.
        'siteRevisions' => ['themeFields' => ['header_custom_html', 'footer_custom_html', 'css_code', ...array_keys(\skeeks\siteblocks\theme\Palette::settings())],
            // Вид страницы меняется и возвращается вместе с секциями, поэтому история есть и у него.
            'treeFields' => \skeeks\siteblocks\section\PageView::historyFields(), 'guards' => ['site-blocks' => [\skeeks\siteblocks\section\PageView::class, 'guard']],
            'keepers' => ['site-blocks' => [\skeeks\siteblocks\changes\ChangeSets::class, 'keep']]],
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
            'pageTexts' => ['site-blocks' => \skeeks\siteblocks\mcp\PageTexts::class],
        ],
    ],
];
