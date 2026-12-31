<?php

use skeeks\siteblocks\source\ContactsSource;
use skeeks\siteblocks\source\ContentSource;
use skeeks\siteblocks\source\MenuSource;
use skeeks\siteblocks\source\SectionSource;

return [
    'modules' => ['cmsSiteBlocks' => ['class' => \skeeks\siteblocks\Module::class]],
    'bootstrap' => [\skeeks\siteblocks\Bootstrap::class],
    'components' => [
        'siteBlocks' => ['class' => \skeeks\siteblocks\SiteBlocks::class],
        'skeeks' => [
            // Единственное место, где ядро отдаёт доверенный HTML: Skeeks::trustedHtml().
            'trustedHtmlFilters' => ['site-blocks' => [\skeeks\siteblocks\SiteBlocks::class, 'filter']],
            // То же для meta_title и meta_description: из блока берётся только текст.
            'metaTextFilters' => ['site-blocks' => [\skeeks\siteblocks\SiteBlocks::class, 'metaFilter']],
            // Своя страница записи по шаблону сайта; без места — штатная страница темы.
            'elementPages' => ['site-blocks' => [\skeeks\siteblocks\SiteBlocks::class, 'elementPage']],
            // Своя шапка и свой подвал по шаблонам сайта; без места — те, что выводит тема.
            'siteAreas' => ['site-blocks' => [\skeeks\siteblocks\SiteBlocks::class, 'siteArea']],
            'siteAreaNotes' => ['site-blocks' => [\skeeks\siteblocks\services\PlaceStore::class, 'areaNote']],
            'contentPageNotes' => ['site-blocks' => [\skeeks\siteblocks\services\PlaceStore::class, 'note']],
            // Вид страницы раздела даёт пакет: он работает с любой темой.
            'treeViews' => [\skeeks\siteblocks\section\PageState::VIEW => ['name' => 'Страница из секций', 'description' => 'Секции по порядку, на всю ширину: каждую можно переставить, скрыть и поправить отдельно',
                'viewFile' => '@vendor/skeeks/cms-site-blocks/src/views/site-sections', 'isOffered' => [\skeeks\siteblocks\section\PageView::class, 'isOffered']]],
            'treeActions' => ['sections' => ['class' => \skeeks\siteblocks\admin\SectionsAction::class]],
            'treeSearch' => ['site-blocks' => [\skeeks\siteblocks\section\SectionSearch::class, 'inAdmin']],
        ],
        // Скрипт секции в админке — отдельное право; применяется командой rbac/init.
        'authManager' => ['config' => [
            'roles' => [['name' => \skeeks\cms\rbac\CmsManager::ROLE_ADMIN, 'child' => ['permissions' => [\skeeks\siteblocks\admin\SectionAccess::SCRIPT]]]],
            'permissions' => [['name' => \skeeks\siteblocks\admin\SectionAccess::SCRIPT, 'description' => 'Скрипты на страницах сайта: добавлять и менять в секциях']],
        ]],
        // Прежние тексты, к которым может вернуть опубликованный набор, пределы истории не удаляют.
        // Палитра входит в набор изменений, поэтому у её настроек есть история, как у шапки и стилей.
        'siteRevisions' => ['themeFields' => ['header_custom_html', 'footer_custom_html', 'css_code', ...array_keys(\skeeks\siteblocks\theme\Palette::settings())],
            // Вид страницы меняется и возвращается вместе с секциями, поэтому история есть и у него.
            'treeFields' => \skeeks\siteblocks\section\PageView::historyFields(), 'elementFields' => \skeeks\siteblocks\section\PageView::RECORD_TEXTS, 'guards' => ['site-blocks' => [\skeeks\siteblocks\section\PageView::class, 'guard']],
            'keepers' => ['site-blocks' => [\skeeks\siteblocks\changes\ChangeSets::class, 'keep']]],
    ],
    // Так же подключают свои источники другие пакеты. Значение null выключает источник.
    'params' => [
        'siteBlocks' => ['sources' => [
            'content' => ContentSource::class,
            'section' => SectionSource::class,
            'menu' => MenuSource::class,
            'contacts' => ContactsSource::class,
        ],
            // Чьи страницы выводятся своим шаблоном: PageSource. Пакет магазина добавляет бренды и коллекции.
            'pageSources' => ['content' => \skeeks\siteblocks\source\ContentPages::class]],
        // Поиск по сайту. Без skeeks/cms-search этот класс никто не загружает.
        'cmsSearch' => ['pageTexts' => ['site-blocks' => \skeeks\siteblocks\section\SectionSearch::class]],
        // Инструменты API. Без skeeks/cms-mcp эти классы никто не загружает.
        'cmsMcp' => [
            'toolProviders' => ['site-blocks' => \skeeks\siteblocks\mcp\ToolProvider::class],
            'changeSets' => ['site-blocks' => \skeeks\siteblocks\mcp\DraftTools::class],
            'pageTexts' => ['site-blocks' => \skeeks\siteblocks\mcp\PageTexts::class],
        ],
    ],
];
