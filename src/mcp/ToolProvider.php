<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\mcp\tools\CallbackTool;
use skeeks\cms\mcp\tools\McpToolProviderInterface;
use skeeks\siteblocks\SiteBlocks;

/** Инструменты шаблонов и наборов изменений для skeeks/cms-mcp. Без него класс не загружается. */
final class ToolProvider implements McpToolProviderInterface
{
    /** Любое из них открывает инструмент набора, право каждого предмета проверяет сам набор. */
    private const READ = 'cms.view.read|cms.tree.read|cms.content.read|cms.theme.read';
    private const WRITE = 'cms.view.write|cms.tree.write|cms.content.write|cms.theme.write';

    public function getTools(): array
    {
        $views = new ViewService;
        $sets = new ChangeSetService;
        $assets = new AssetService;
        $sections = new SectionService;
        $places = new PlaceService;
        // Сайту без магазина о вставках не говорится вовсе.
        $inserts = SiteBlocks::areInsertsEnabled() ? array_keys(\Yii::$app->get('siteBlocks')->insertPlaces()?->insertPlaces() ?? []) : [];
        $kind = ['type' => 'string', 'enum' => ['css', 'js'], 'description' => 'css или js.'];
        $string = fn (string $about) => ['type' => 'string', 'description' => $about];
        $int = fn (string $about) => ['type' => 'integer', 'description' => $about];
        $map = fn (string $about) => ['type' => 'object', 'description' => $about, 'additionalProperties' => ['type' => 'string']];
        $code = $string('Код шаблона: латиница, цифры, «-», «_». Он стоит в блоке: view="post-card".');
        $with = $map('Параметры блока, как в теге, например {"content": "news", "limit": "3"}. Для записей без content неизвестны их дополнительные поля.');
        $purpose = ['type' => 'string', 'enum' => ['card', 'page', 'header', 'footer', ...($inserts ? ['insert'] : []), 'fragment'], 'description' => ($inserts ? 'insert — своё внутри штатной страницы магазина (под ценой, в каталоге): часть item, подробности — cms_view_source_list, inserts; ' : '').'card — вид одного элемента списка (по умолчанию); page — страница записи, бренда или коллекции целиком, вместо страницы темы: часть item, готовые части {% part "text" %}; header и footer — шапка и подвал сайта: часть item, без source, что в них доступно — cms_view_source_list, areas; page, header и footer назначаются через cms_view_place_set; fragment — повторяемый кусок: кнопка, метка.'];
        $parts = ['type' => 'object', 'description' => 'Части. item — один элемент (у фрагмента — весь текст), wrapper — обёртка с {{ items }}, empty — если записей нет, css — стили, js — скрипт: один раз на страницу, в своей функции, свои блоки ищет по [data-sx-block]. Для js нужно право cms.view.script.', 'properties' => array_fill_keys(['item', 'wrapper', 'empty', 'css', 'js'], ['type' => 'string'])];
        $params = $map('Только у фрагмента: имя параметра => вид. Виды: string, int, float, bool, date, url, html, image или источник (content=news). «?» на конце — можно не передавать, «[]» — список. Пример: {"text": "string", "url": "url?"}.');
        $setId = $int('Набор изменений из cms_change_set_save.');
        $setState = $int('change_set_state из последнего ответа о наборе. Если набор с тех пор меняли, будет отказ.');
        $at = $string('На какой день и час смотреть блоки со сроком from — until: 2026-10-01 или 2026-10-01 12:30, время сайта.');
        $treeId = $int('Номер раздела, чья это страница.');
        $section = ['tree_id' => $treeId, 'code' => $string('Код секции на этой странице: 2–30 знаков, строчная латиница, цифры, дефис. Он же якорь #код. После создания не меняется.')];
        $page = ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100], 'offset' => ['type' => 'integer', 'minimum' => 0]];

        return [
            $this->tool('cms_view_source_list', 'Откуда блок <sx-block> берёт данные: записи, разделы, меню, контакты и источники других пакетов. С этого начинают новый шаблон.', 'cms.view.read', [$views, 'sources']),
            $this->tool('cms_view_source_get', 'Источник данных: параметры блока, поля элемента для шаблона, теги и функции языка шаблонов. Поля дополнительных свойств видны, если передать with, например {"content": "news"}.', 'cms.view.read', [$views, 'source'],
                ['source' => $string('Код источника: content, section, menu, contacts, form; в магазине ещё product, brand, collection, stats. header и footer — только вместе с example: образец шапки или подвала. guide — порядок сборки магазина целиком.'), 'with' => $with, 'example' => $string('Код примера из examples: текст готового шаблона вместе с его фрагментами и остальными примерами на них. Сохраните его через cms_view_draft_save, сначала фрагменты.')], ['source']),
            $this->tool('cms_view_list', 'Шаблоны и фрагменты сайта: код, источник, какая редакция на сайте и какая последняя.', 'cms.view.read', [$views, 'list'], ['purpose' => $purpose, 'source' => $string('Источник данных.'), 'q' => $string('Часть кода или названия.')] + $page),
            $this->tool('cms_view_get', 'Текст шаблона или фрагмента. Без version — редакция, которая на сайте. Номер из ответа (version) нужен для правки.', 'cms.view.read', [$views, 'get'],
                ['code' => $code, 'version' => $int('Номер редакции.'), 'parts' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['item', 'wrapper', 'empty', 'css', 'js']], 'description' => 'Только эти части.']], ['code']),
            $this->tool('cms_view_version_list', 'Редакции шаблона, новые первыми: кто, когда, примечание, какая на сайте.', 'cms.view.read', [$views, 'versions'], ['code' => $code] + $page, ['code']),
            $this->tool('cms_view_draft_save', 'Создать шаблон или сохранить его новую редакцию. Сайт не меняется, пока её не опубликуют. Пример: {"code": "post-card", "source": "content", "with": {"content": "news"}, "parts": {"item": "<li><a href=\"{{ item.url }}\">{{ item.name }}</a></li>", "wrapper": "<ul>{{ items }}</ul>"}}. Правка существующего — с version, от которой правите; части, которых нет в вызове, остаются как в ней.', 'cms.view.write', [$views, 'draftSave'],
                ['code' => $code, 'name' => $string('Название нового шаблона.'), 'purpose' => $purpose, 'source' => $string('Источник данных нового шаблона; у фрагмента, шапки и подвала его нет, у страницы — content, brand или collection.'), 'parts' => $parts, 'params' => $params, 'note' => $string('Что изменено, одной строкой.'),
                    'version' => $int('Редакция, которую вы читали и правите. Для нового шаблона не нужна.'), 'latest_version' => $int('Последняя редакция, если правите не её: только после отказа с этим номером.'), 'with' => $with,
                    'change_set_id' => $int('Положить черновик в набор изменений: он опубликуется вместе с остальным.')], ['code']),
            $this->tool('cms_view_validate', 'Все ошибки шаблона сразу: часть, строка, что не так и что сделать. По коду или по тексту (parts), ничего не сохраняет.', 'cms.view.read', [$views, 'validate'],
                ['code' => $code, 'version' => $int('Номер редакции.'), 'purpose' => $purpose, 'source' => $string('Источник, если проверяется текст.'), 'parts' => $parts, 'params' => $params, 'with' => $with, 'change_set_id' => $int('Проверить вместе с черновиками набора: шаблон увидит их фрагменты.')]),
            $this->tool('cms_view_preview', 'HTML блока, страницы записи, шапки или подвала с настоящими данными по любой редакции, без публикации. status: ok, empty (показывать нечего), off (вне срока), error и причина.', 'cms.view.read', [$views, 'preview'],
                ['code' => $code, 'version' => $int('Номер редакции; без него — из набора или та, что на сайте.'), 'with' => $with, 'values' => ['type' => 'object', 'description' => 'Для фрагмента: значения его параметров.'],
                    'page' => ['type' => 'object', 'description' => 'Открытая страница для параметров current и same: {"object": "cms_tree", "id": 12}. Шаблону страницы нужна запись: {"object": "cms_content_element", "id": 90}, а бренду и коллекции — shop_brand, shop_collection. Шапке и подвалу — страница, на которой их показать; без неё — страница без раздела, как поиск.', 'properties' => ['object' => ['type' => 'string', 'enum' => ['cms_tree', 'cms_content_element', 'shop_brand', 'shop_collection']], 'id' => ['type' => 'integer']]],
                    'at' => $at, 'change_set_id' => $int('Показать с черновиками набора.')], ['code']),
            $this->tool('cms_view_publish', 'Поставить редакцию на сайт; так же возвращают прежнюю. Видно сразу везде, где стоит шаблон (cms_view_usage_list). Редакция с ошибками и фрагмент, с которым сломались бы другие шаблоны, — отказ.', 'cms.view.write', [$views, 'publish'],
                ['code' => $code, 'version' => $int('Какую редакцию поставить.'), 'current_version' => $int('published_version, которую вы видели; 0 — шаблон ещё не публиковали. Если на сайте уже другая, будет отказ.'), 'with' => $with], ['code', 'version', 'current_version']),
            $this->tool('cms_view_place_list', 'Какой шаблон где назначен: шапка и подвал сайта или раздела, страницы записей вида содержимого, всего или одного раздела, карточка в списках магазина и блоки без view. С place_id — история места: кто, когда и что назначал.', 'cms.view.read', [$places, 'list'],
                ['content' => $string('Только этот вид содержимого: код или номер.'), 'place_id' => $int('История одного места: id из списка.'), 'change_set_id' => $int('Места, какими они станут после публикации набора.')] + $page),
            $this->tool('cms_view_place_set', 'Назначить шаблон страницам записей, шапке, подвалу или карточке в списках магазина, заменить или выключить место. Страницы: {"content": "news", "view": "post-page"}; брендов или коллекций — {"source": "brand", "view": "brand-page"}, одного бренда — ещё record. Шапка всего сайта: {"place": "header", "view": "site-header"}, раздела с подразделами — ещё section. Карточка товара сразу во всех списках — каталог, поиск, избранное, сравнение, «похожие»: {"place": "list", "source": "product", "view": "products-grid"}, где view — готовый шаблон блока; так же source: brand — страница всех брендов, collection — списки коллекций, section — страницы подразделов и плитки главной. Действует место ближайшего вверх раздела, затем общее, иначе то, что выводит тема. Без change_set_id видно на сайте сразу, с ним — черновик набора. Удаления нет: is_active=false выключает. Для шаблона со скриптом нужно право cms.view.script.'.($inserts ? ' Вставка в штатную страницу магазина: {"place": "product-price", "view": "ask"} — их в одном месте бывает несколько, место называет пара place и view.' : ''), 'cms.view.write', [$places, 'set'],
                ['content' => $string('Вид содержимого: код или номер; у шапки, подвала и списков не нужен. Товарам страница шаблоном не назначается.'), 'section' => $string('Раздел: код, путь или номер. Место подействует и на его подразделы. Не указан — весь вид содержимого, а у шапки, подвала и списков весь сайт.'), 'view' => $string('Код шаблона. Чтобы выключить место, не передавайте.'),
                    'is_active' => ['type' => 'boolean', 'description' => 'false — выключить место.'], 'revision' => $string('revision места из cms_view_place_list; у нового места её нет. Если место с тех пор изменили, будет отказ.'), 'change_set_id' => $setId,
                    'check' => ['type' => 'boolean', 'description' => 'Только показать, сколько записей поменяют вид, где сменится шапка, подвал или карточка в списках и на каких страницах это посмотреть. Ничего не меняет. Только без change_set_id: что изменит набор, показывает cms_change_set_validate.'],
                    'place' => ['type' => 'string', 'enum' => ['page', 'header', 'footer', 'list', 'block', ...$inserts], 'description' => 'page — страницы записей (по умолчанию), header — шапка, footer — подвал, list — карточка в списках, которые выводит тема магазина, block — блоки, у которых не указан view.'.($inserts ? ' Остальные — вставки: где каждая — в cms_view_source_list, inserts.' : '')], 'source' => $string('Для place=page — brand или collection. Для place=list — product, brand, collection или section; у brand раздела (section) нет. Для place=block — источник блоков, например content.'),
                    'record' => $string('Только для страниц brand и collection: код или номер одной записи. Её шаблон главнее общего. Не указан — все.')] + ($inserts ? ['order' => $int('У вставки: порядок в своём месте, меньше — раньше; по умолчанию 100.'), 'after' => $int('У catalog-ad: после какой карточки поставить. Товаров меньше — встанет последней.'),
                        'with_filter' => ['type' => 'boolean', 'description' => 'У catalog-ad: показывать и когда список отобран: выбран фильтр или открыта подборка («Кресла Скандика»). По умолчанию нет.'],
                        'when' => $map('Условия вставки, действуют все вместе: brand, stock (in_stock, on_order, out_of_stock), filter-<код поля>, from и until (время сайта). Несколько значений — через «|». Пример: {"brand": "italon", "until": "2027-02-01"}. Заменяются целиком; раздел — параметром section.')] : [])),
            $this->tool('cms_view_usage_list', 'Где стоит шаблон или фрагмент: другие шаблоны, места и страницы.', 'cms.view.read', [$views, 'usage'], ['code' => $code] + $page, ['code']),

            $this->tool('cms_site_asset_get', 'Общие CSS и JS сайта: текст, редакции и имена переменных палитры. Подключаются на каждой странице: тема, общие, фрагменты, шаблоны.', 'cms.view.read', [$assets, 'get'],
                ['kind' => ['description' => 'css или js; без него — и то и другое.'] + $kind, 'version' => $int('Номер редакции; без него — та, что на сайте, или последняя.'), 'text_offset' => $int('Продолжение длинного текста: next_offset из ответа.')]),
            $this->tool('cms_site_asset_save', 'Сохранить общий CSS или JS сайта целиком. Без change_set_id виден на сайте сразу, с ним — черновик набора. Правка — с version, которую читали. Вернуть прежнюю редакцию: publish_version и version, которая на сайте. Для js нужно право cms.view.script.', 'cms.view.write', [$assets, 'save'],
                ['kind' => $kind, 'text' => $string('Весь текст; пустая строка убирает его со страниц.'), 'version' => $int('Редакция, которую вы читали; первый раз не нужна.'), 'latest_version' => $int('Последняя редакция, если правите не её: только после отказа с этим номером.'),
                    'publish_version' => $int('Поставить на сайт готовую редакцию вместо text.'), 'note' => $string('Что изменено, одной строкой.'), 'change_set_id' => $setId], ['kind']),

            $this->tool('cms_section_list', 'Секции страницы раздела по порядку: код, якорь, видна ли сейчас, срок, revision для правки, и order_revision для перестановки. С change_set_id — какими они станут после публикации набора.', 'cms.tree.read', [$sections, 'list'],
                ['tree_id' => $treeId, 'change_set_id' => $setId], ['tree_id']),
            $this->tool('cms_section_get', 'Одна секция целиком: HTML, CSS, JS, срок и revision, который нужен для правки. По разделу и коду или по id.', 'cms.tree.read', [$sections, 'get'],
                $section + ['id' => $int('Номер секции вместо tree_id и code.'), 'version' => $int('Прежняя редакция из cms_revision_list.'), 'part' => ['type' => 'string', 'enum' => ['html', 'css', 'js'], 'description' => 'Только эта часть.'], 'text_offset' => $int('Продолжение длинного текста: next_offset из ответа, вместе с part.'), 'change_set_id' => $setId]),
            $this->tool('cms_section_save', 'Создать секцию страницы, поправить, скопировать или скрыть. Без change_set_id видно на сайте сразу, с ним — черновик набора. Новая: {"tree_id": 12, "code": "hero", "name": "Первый экран", "html": "<section>…</section>"}. Правка: ещё revision из cms_section_get, поля, которых нет в вызове, не меняются. HTML секции — законченный: каждый тег закрыт. Удаления нет: секцию скрывают через is_shown=false. Для скрипта нужно право cms.view.script.', 'cms.tree.write', [$sections, 'save'],
                $section + ['revision' => $string('revision секции, которую вы читали. Для новой не нужен. Если её с тех пор изменили, будет отказ.'), 'name' => $string('Название для списка, посетителю не видно.'), 'question' => $string('Вопрос посетителя, на который отвечает секция: 8–200 знаков, печатается в data-common. Пустая строка убирает.'),
                    'is_shown' => ['type' => 'boolean', 'description' => 'false — секции нет в HTML страницы.'], 'from' => $string('Показывать с этого момента: 2026-10-01 или 2026-10-01 12:30, время сайта. Пустая строка — без границы.'), 'until' => $string('Показывать до этого момента, сам он уже не входит.'),
                    'html' => $string('Законченный HTML, в нём можно ставить блоки <sx-block>. Один внешний элемент (section, div, article…) сам станет секцией, иначе вокруг ставится <section>.'), 'css' => $string('Стили этой секции. Адресуйте их по [data-part="код"].'), 'js' => $string('Скрипт этой секции.'),
                    'copy_from' => $string('Код секции этой же страницы, с которой снять копию. Код новой можно не задавать.'), 'note' => $string('Что изменено, одной строкой.'), 'change_set_id' => $setId], ['tree_id']),
            $this->tool('cms_section_order', 'Переставить секции страницы: codes — коды всех секций в новом порядке. Если порядок с тех пор меняли, будет отказ.', 'cms.tree.write', [$sections, 'order'],
                ['tree_id' => $treeId, 'codes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Весь список кодов, каждый один раз.'], 'order_revision' => $string('order_revision из cms_section_list.'), 'change_set_id' => $setId], ['tree_id', 'codes', 'order_revision']),
            $this->tool('cms_section_split', 'Разделить текст страницы на секции. Сначала только показывает деление и ничего не меняет. С confirm=true, split_state из ответа и change_set_id кладёт в набор секции, их порядок и вид страницы; сам текст раздела остаётся. Только по просьбе пользователя.', 'cms.tree.write', [$sections, 'split'],
                ['tree_id' => $treeId, 'by' => ['type' => 'string', 'enum' => ['auto', 'parts', 'tags'], 'description' => 'parts — по внешним элементам с data-part, tags — по всем внешним элементам, auto — parts, если они есть.'],
                    'sections' => ['type' => 'array', 'description' => 'Свои коды и названия, по порядку секций.', 'items' => ['type' => 'object', 'properties' => ['code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'question' => ['type' => 'string']]]],
                    'change_set_id' => $setId, 'split_state' => $string('split_state из ответа с показанным делением.'), 'confirm' => ['type' => 'boolean', 'description' => 'Сохранить показанное деление в набор.']], ['tree_id']),

            $this->tool('cms_change_set_list', 'Наборы изменений сайта, новые первыми.', self::READ, [$sets, 'list'], ['status' => ['type' => 'string', 'enum' => ['open', 'published', 'returned', 'closed']]] + $page),
            $this->tool('cms_change_set_save', 'Набор изменений: шаблоны, тексты и секции страниц, вид страницы, шапка, подвал, CSS и палитра темы, общие CSS и JS готовятся черновиками и выходят на сайт одной операцией. Создать: {"name": "Новая главная"}, дальше передавать change_set_id в cms_view_draft_save, cms_view_place_set, cms_site_asset_save, cms_html_patch, cms_section_save, cms_section_order, cms_section_split, cms_tree_update, cms_content_element_update, cms_theme_update. С change_set_id — одно действие за вызов: name (переименовать), add_view, remove_item, accept, close.', self::WRITE, [$sets, 'save'],
                ['change_set_id' => $setId, 'change_set_state' => $setState, 'name' => $string('Название.'), 'remove_item' => $int('Убрать предмет из набора: item из cms_change_set_diff.'),
                    'accept' => ['type' => 'object', 'description' => 'На сайте с тех пор изменили то же самое, а черновик всё равно верен: {"item": 5, "published_revision": "…"} из cms_change_set_diff.', 'properties' => ['item' => ['type' => 'integer'], 'published_revision' => ['type' => 'string']]],
                    'add_view' => ['type' => 'object', 'description' => 'Добавить готовую редакцию шаблона: {"code": "post-card", "version": 3}.', 'properties' => ['code' => ['type' => 'string'], 'version' => ['type' => 'integer']]],
                    'close' => ['type' => 'boolean', 'description' => 'Закрыть без публикации.']]),
            $this->tool('cms_change_set_diff', 'Что в наборе и чем это отличается от сайта. С item — черновик и нынешний текст целиком.', self::READ, [$sets, 'diff'],
                ['change_set_id' => $setId, 'item' => $int('Номер предмета.'), 'part' => $string('Часть шаблона: item, wrapper, empty, css, js, params; секции: html, css, js, settings.'), 'text_offset' => $int('Продолжение длинного текста: next_offset из ответа.')], ['change_set_id']),
            $this->tool('cms_change_set_validate', 'Проверить набор целиком: ошибки шаблонов вместе с их фрагментами, чужие правки на сайте с начала черновика, блоки в текстах.', self::READ, [$sets, 'validate'], ['change_set_id' => $setId], ['change_set_id']),
            $this->tool('cms_change_set_preview', 'Ссылки на страницы сайта с черновиками набора: открываются без входа 30 минут. Без object — страницы из набора, а для шапки и подвала ещё главная, внутренняя, запись и страница без раздела.', self::READ, [$sets, 'preview'],
                ['change_set_id' => $setId, 'object' => ['type' => 'string', 'enum' => ['cms_tree', 'cms_content_element']], 'id' => $int('Номер раздела или записи.'), 'url' => $string('Любая другая страница сайта вместо object, в том числе бренда и коллекции: адрес от корня, например /~search?q=окна.'), 'at' => $at], ['change_set_id']),
            $this->tool('cms_change_set_publish', 'Опубликовать весь набор одной операцией или вернуть его целиком (revert=true). Если на сайте с начала черновика что-то изменили, публикация отказывает и называет что. Если после публикации меняли то же самое, возврат ничего не меняет и отвечает requires_confirmation.', self::WRITE, [$sets, 'publish'],
                ['change_set_id' => $setId, 'change_set_state' => $int('Обязателен при публикации: change_set_state из последнего ответа о наборе. Если набор с тех пор меняли, будет отказ.'), 'revert' => ['type' => 'boolean', 'description' => 'Вернуть опубликованный набор.'],
                    'except' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'При возврате: предметы, которые оставить как есть.'], 'confirm' => ['type' => 'boolean', 'description' => 'Вернуть поверх чужих правок: только после согласия пользователя и вместе с return_state.'],
                    'return_state' => $string('return_state из ответа с requires_confirmation.')], ['change_set_id']),
        ];
    }

    private function tool(string $name, string $description, string $scope, array $callback, array $properties = [], array $required = []): CallbackTool
    {
        $properties += ['cms_site_id' => ['type' => 'integer', 'description' => 'Только для сверки: работает с сайтом, к которому обращён запрос.']];

        return new CallbackTool(['name' => $name, 'description' => $description, 'requiredScope' => $scope, 'callback' => fn (array $arguments) => Service::guarded(fn () => $callback($arguments)),
            'inputSchema' => ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false] + ($required ? ['required' => $required] : [])]);
    }
}
