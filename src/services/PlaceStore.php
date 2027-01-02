<?php
namespace skeeks\siteblocks\services;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTheme;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewPlaceVersion;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\source\ContentTypes;
use skeeks\siteblocks\source\RecordSource;
use skeeks\siteblocks\source\Sections;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\theme\SiteTheme;
use yii\base\Theme;
use yii\caching\CacheInterface;
use yii\db\Query;

/**
 * Места одного сайта: какой шаблон выводит страницы записей, шапку, подвал и блоки без view. Что действует, стоит в самой строке места, а история — рядом:
 * публикация и возврат двигают указатель на запись истории. Место, которое готовит набор, выключено и ни на что не показывает.
 *
 * Прав служба не проверяет: их спрашивает тот, кто вызывает, а о скриптах — $guard под теми же замками, что и сама правка.
 *
 * Ключ места — ['place' => 'page.content.5', 'scope_type' => 'tree', 'scope_id' => 12]; у одного бренда — ['place' => 'page.brand', 'scope_type' => 'record', 'scope_id' => 7].
 */
final class PlaceStore
{
    /** Дальше — номер вида содержимого, поэтому место у вида на сайте одно, а условие остаётся разделу. */
    private const PAGE = 'page.content.';
    /** Страницы записей других пакетов: дальше — источник, условие — одна запись. */
    private const RECORD = 'page.';
    /** Источники, у чьих записей бывает своя страница: чьи страницы, одна запись, страница одной записи. Показывает их PageSource. */
    public const PAGES = ['brand' => ['страницы брендов', 'бренд', 'страница бренда'], 'collection' => ['страницы коллекций', 'коллекция', 'страница коллекции']];
    private const BLOCK = 'block.';
    /** Карточка записи в списках, которые собирает тема: каталог, поиск, избранное, «похожие». Дальше — источник, условие — раздел вместе с подразделами. */
    private const LIST = 'list.';
    /** Источники, у которых такие списки есть. У остальных место «список» пока не назначают. */
    public const LISTS = ['product' => 'карточка товара в списках магазина', 'brand' => 'карточка бренда на странице всех брендов', 'collection' => 'карточка коллекции в списках магазина',
        'section' => 'карточка раздела на страницах подразделов и главной'];
    /** Список один на весь сайт: своего раздела каталога у него нет, и карточку одному разделу не назначают. */
    private const WHOLE = ['brand' => 'Бренды выводит одна страница, раздела каталога у неё нет. Не указывайте section: карточка назначается всему сайту'];
    /** Своё внутри штатной страницы: дальше — место из InsertPlaces, условие — номер шаблона. В одном месте вставок сколько угодно, шаблон — один раз. */
    private const INSERT = 'insert.';
    /** Шапка и подвал: место называется так же, как назначение шаблона, условие — раздел вместе с подразделами. */
    public const AREAS = ['header' => 'шапка', 'footer' => 'подвал'];

    /** Программа, которая меняет места: пишется в историю. */
    public string $client = '';
    /** @var array<string, list<array>> места шапки и подвала для сравнения «до» и «после»; показ страницы читает их сам */
    private array $areaRows = [];

    /** @param array<int, int> $drafts место => запись истории вместо действующей, 0 — будто места нет */
    public function __construct(private readonly SiteBlocks $blocks, private readonly ViewStore $views, private readonly int $siteId, private readonly array $drafts = []) {}

    // ---------- ключ места ----------

    /**
     * @param string|int $content код или номер вида содержимого
     * @param string|int|null $section код, путь или номер раздела этого сайта; null — весь вид
     */
    public function pageKey(string|int $content, string|int|null $section = null): array
    {
        $treeId = $section === null ? 0 : (int) Sections::find((string) $section, $this->siteId)->id;

        return ['place' => self::PAGE.$this->contentId((string) $content), 'scope_type' => $treeId ? 'tree' : '', 'scope_id' => $treeId];
    }

    /** Страницы брендов или коллекций: всех на этом сайте или одной записи, по коду или номеру. */
    public function recordKey(string $source, string|int|null $record = null): array
    {
        $owner = isset(self::PAGES[$source]) ? $this->blocks->pageSource($source) : null;
        $owner || throw new BlockError('place.page', self::noPages($source));
        $id = $record === null ? 0 : (int) $owner->findRecord((string) $record)->getPrimaryKey();

        return ['place' => self::RECORD.$source, 'scope_type' => $id ? 'record' : '', 'scope_id' => $id];
    }

    /** Почему у источника нет своих страниц. */
    public static function noPages(string $source): string
    {
        return isset(self::PAGES[$source]) ? 'Установленный магазин своих страниц у '.($source === 'brand' ? 'брендов' : 'коллекций').' ещё не умеет, обновите skeeks/cms-shop до 3.2.7.65 или новее вместе с темой'
            : "Своя страница бывает у записей содержимого (content), брендов (brand) и коллекций (collection), а у источника $source её нет";
    }

    /** Источник у места страниц: brand или collection; null — это страницы записей содержимого или другое место. */
    public static function pageOf(array|CmsSiteViewPlace $key): ?string
    {
        return str_starts_with($key['place'], self::RECORD) && self::contentOf($key) === null ? substr($key['place'], strlen(self::RECORD)) : null;
    }

    /** Место блоков источника, у которых view не указан: для раздела, для вида содержимого или общее. */
    public function blockKey(string $source, string|int|null $content = null, string|int|null $section = null): array
    {
        $this->blocks->source($source);
        if ($content !== null && $section !== null) {
            throw new BlockError('place.scope', 'У места блоков одно условие: или вид содержимого, или раздел');
        }
        [$type, $id] = match (true) {
            $content !== null => ['content', $this->contentId((string) $content)],
            $section !== null => ['tree', (int) Sections::find((string) $section, $this->siteId)->id],
            default => ['', 0],
        };

        return ['place' => self::BLOCK.$source, 'scope_type' => $type, 'scope_id' => $id];
    }

    /** Место карточки в списках темы: всего сайта или раздела каталога с подразделами. */
    public function listKey(string $source, string|int|null $section = null): array
    {
        $this->blocks->source($source);
        isset(self::LISTS[$source]) || throw new BlockError('place.list', "Место list у источника $source пока не поддерживается, есть: ".implode(', ', array_keys(self::LISTS)));
        $section !== null && isset(self::WHOLE[$source]) and throw new BlockError('place.list_section', self::WHOLE[$source]);
        $treeId = $section === null ? 0 : (int) Sections::find((string) $section, $this->siteId)->id;

        return ['place' => self::LIST.$source, 'scope_type' => $treeId ? 'tree' : '', 'scope_id' => $treeId];
    }

    /** Источник у места списков; null — это другое место. */
    public static function listOf(array|CmsSiteViewPlace $key): ?string
    {
        return str_starts_with($key['place'], self::LIST) ? substr($key['place'], strlen(self::LIST)) : null;
    }

    /** Места, которые читаются вместе с шаблонами сайта: их спрашивает почти каждая страница. @return list<string> */
    public static function shared(): array
    {
        return [...array_keys(self::AREAS), ...self::lists()];
    }

    /** @return list<string> */
    private static function lists(): array
    {
        return array_map(fn ($source) => self::LIST.$source, array_keys(self::LISTS));
    }

    /** Вставка: место на штатной странице и шаблон, который в нём стоит. */
    public function insertKey(string $place, CmsSiteView $view): array
    {
        $this->insertPlace($place);
        if (!self::canInsert()) {
            throw new BlockError('place.insert', 'Вставок пока нет: обновление базы для них не выполнено. Примените миграции пакета skeeks/cms-site-blocks');
        }

        return ['place' => self::INSERT.$place, 'scope_type' => 'view', 'scope_id' => (int) $view->id];
    }

    /** Миграция вставок применена. Код обновляют раньше базы, и всё остальное обязано работать и до неё. */
    private static function canInsert(): bool
    {
        return (new CmsSiteViewPlace)->hasAttribute('options');
    }

    /** Описание места вставки: InsertPlaces::insertPlaces(). */
    public function insertPlace(string $place): array
    {
        $places = $this->blocks->insertPlaces()?->insertPlaces() ?? throw new BlockError('place.insert', 'Мест для вставок на этом сайте нет: их даёт магазин. Обновите skeeks/cms-shop вместе с темой');

        return $places[$place] ?? throw new BlockError('place.insert', "Места «{$place}» нет, есть: ".implode(', ', array_keys($places)));
    }

    /** Условие запроса: места вставок. */
    public static function insertWhere(string $table = 'p.'): array
    {
        return ['like', $table.'place', self::INSERT.'%', false];
    }

    /** Имя места вставки; null — это другое место. */
    public static function insertOf(array|CmsSiteViewPlace $key): ?string
    {
        return str_starts_with($key['place'], self::INSERT) ? substr($key['place'], strlen(self::INSERT)) : null;
    }

    /** Место шапки или подвала: всего сайта или раздела с подразделами. */
    public function areaKey(string $area, string|int|null $section = null): array
    {
        isset(self::AREAS[$area]) || throw new BlockError('place.area', 'Такого места нет, есть: '.implode(', ', array_keys(self::AREAS)));
        $treeId = $section === null ? 0 : (int) Sections::find((string) $section, $this->siteId)->id;

        return ['place' => $area, 'scope_type' => $treeId ? 'tree' : '', 'scope_id' => $treeId];
    }

    /** header или footer; null — это другое место. */
    public static function areaOf(array|CmsSiteViewPlace $key): ?string
    {
        return isset(self::AREAS[$key['place']]) ? $key['place'] : null;
    }

    /** Вид содержимого у места страниц; null — это другое место. */
    public static function contentOf(array|CmsSiteViewPlace $key): ?int
    {
        return str_starts_with($key['place'], self::PAGE) ? (int) substr($key['place'], strlen(self::PAGE)) : null;
    }

    public static function sourceOf(array|CmsSiteViewPlace $key): ?string
    {
        return str_starts_with($key['place'], self::BLOCK) ? substr($key['place'], strlen(self::BLOCK)) : null;
    }

    /** «страницы записей «Статьи», раздел «Блог»» */
    public static function title(array|CmsSiteViewPlace $key): string
    {
        $content = self::contentOf($key);
        $name = fn (?\yii\db\ActiveRecord $record, int $id) => $record ? "«{$record->name}»" : "#$id (удалён)";
        $area = self::areaOf($key);
        $list = self::listOf($key);
        $page = self::pageOf($key);
        if (($insert = self::insertOf($key)) !== null) {
            $view = CmsSiteView::find()->select('code')->andWhere(['id' => (int) $key['scope_id']])->scalar();

            return 'вставка «'.(\Yii::$app->get('siteBlocks')->insertPlaces()?->insertPlaces()[$insert]['title'] ?? $insert).'», шаблон '.($view ? "«{$view}»" : "#{$key['scope_id']} (удалён)");
        }
        $title = match (true) {
            $page !== null => self::PAGES[$page][0] ?? "страницы «{$page}»",
            $area !== null => self::AREAS[$area].($key['scope_type'] === '' ? ' всего сайта' : ''),
            $list !== null => self::LISTS[$list] ?? "карточка «{$list}» в списках",
            $content !== null => 'страницы записей '.$name(CmsContent::findOne($content), $content),
            default => 'блоки «'.self::sourceOf($key).'» без view',
        };

        return $title.match ($key['scope_type']) {
            'tree' => ', раздел '.$name(CmsTree::findOne((int) $key['scope_id']), (int) $key['scope_id']),
            'content' => ', записи '.$name(CmsContent::findOne((int) $key['scope_id']), (int) $key['scope_id']),
            'record' => ', только '.(self::PAGES[$page][1] ?? 'запись').' '.$name(self::recordOf($key), (int) $key['scope_id']),
            default => '',
        };
    }

    /** Запись, которой назначен отдельный шаблон; null — её удалили, или место не её. */
    public static function recordOf(array|CmsSiteViewPlace $key): ?\yii\db\ActiveRecord
    {
        return $key['scope_type'] === 'record' ? \Yii::$app->get('siteBlocks')->pageSource((string) self::pageOf($key))?->recordById((int) $key['scope_id']) : null;
    }

    public function contentId(string $content): int
    {
        // Без общего кеша: место назначают один раз, а вид содержимого могли только что создать или выключить.
        return ContentTypes::get($content, $this->context())['id'];
    }

    public function find(array $key): ?CmsSiteViewPlace
    {
        return CmsSiteViewPlace::find()->andWhere(['cms_site_id' => $this->siteId] + $key)->one();
    }

    public function byId(int $id): CmsSiteViewPlace
    {
        return CmsSiteViewPlace::find()->andWhere(['id' => $id, 'cms_site_id' => $this->siteId])->one() ?? throw new BlockError('place.unknown', "Места #$id на этом сайте нет");
    }

    // ---------- состояние и история ----------

    /** Состояние места на сайте: передаётся обратно с правкой. Пусто — места на сайте ещё не было. */
    public static function revision(?CmsSiteViewPlace $place): string
    {
        return !$place || !$place->current_version_id && !$place->is_active ? '' : (int) $place->currentVersion?->version.'-'.($place->is_active ? (int) $place->cms_site_view_id : 'off');
    }

    /** Кто и когда назначил то, что действует. */
    public function author(CmsSiteViewPlace $place): string
    {
        $view = $place->is_active ? CmsSiteView::findOne((int) $place->cms_site_view_id) : null;
        $version = $place->currentVersion;

        return ($view ? "сейчас там шаблон «{$view->code}»" : 'сейчас место выключено').ViewStore::author($version?->created_at, $version?->created_by).($version && $version->client !== '' ? ", {$version->client}" : '');
    }

    /** @return list<CmsSiteViewPlaceVersion> новые первыми */
    public function history(CmsSiteViewPlace $place, int $limit = 50, int $offset = 0): array
    {
        return CmsSiteViewPlaceVersion::find()->andWhere(['cms_site_view_place_id' => $this->byId((int) $place->id)->id])->orderBy(['version' => SORT_DESC])->limit($limit)->offset($offset)->all();
    }

    public function version(CmsSiteViewPlace $place, int $id): CmsSiteViewPlaceVersion
    {
        return CmsSiteViewPlaceVersion::find()->andWhere(['id' => $id, 'cms_site_view_place_id' => $place->id])->one() ?? throw new BlockError('place.version', 'Записи истории места нет');
    }

    /** Место назначили мимо службы или до появления истории: без первой записи возвращать было бы нечего. */
    private function baseline(CmsSiteViewPlace $place): void
    {
        $version = $place->currentVersion;
        if ($place->is_active && (!$version || !$version->is_active || (int) $version->cms_site_view_id !== (int) $place->cms_site_view_id)) {
            $place->current_version_id = $this->insert($place, (int) $place->cms_site_view_id, true, '', self::optionsOf($place))->id;
            $this->save($place);
        }
    }

    private function insert(CmsSiteViewPlace $place, int $viewId, bool $active, ?string $client = null, ?string $options = null): CmsSiteViewPlaceVersion
    {
        $version = new CmsSiteViewPlaceVersion(['cms_site_view_place_id' => $place->id, 'cms_site_view_id' => $viewId, 'is_active' => (int) $active, 'client' => $client ?? $this->client,
            'version' => 1 + (int) CmsSiteViewPlaceVersion::find()->andWhere(['cms_site_view_place_id' => $place->id])->max('version')]);
        // Столбца ещё нет — нет и вставок: остальным местам он не нужен.
        $options === null or $version->options = $options;
        $this->save($version);

        return $version;
    }

    /** Настройки вставки, какими они записаны; null — место другое. */
    public static function optionsOf(CmsSiteViewPlace|CmsSiteViewPlaceVersion|null $record): ?string
    {
        return $record?->hasAttribute('options') ? $record->options : null;
    }

    /**
     * Запись истории, которая ещё не действует. Нового места на сайте от этого не появляется.
     *
     * @param string|null $options настройки вставки: InsertOptions::json()
     * @return array{0: CmsSiteViewPlace, 1: CmsSiteViewPlaceVersion}
     */
    public function draft(array $key, int $viewId, bool $active, ?string $options = null): array
    {
        $place = $this->find($key);
        if (!$place) {
            $place = new CmsSiteViewPlace(['cms_site_id' => $this->siteId, 'cms_site_view_id' => $viewId, 'is_active' => 0] + $key);
            $this->save($place);
        }
        $this->baseline($place);

        return [$place, $this->insert($place, $viewId, $active, null, $options)];
    }

    /** Действует эта запись истории; null — места на сайте будто не было. Только под замком шаблонов сайта. */
    public function point(CmsSiteViewPlace $place, ?int $versionId): void
    {
        $this->baseline($place);
        $version = $versionId ? $this->version($place, $versionId) : null;
        if ($version?->is_active && !$version->cms_site_view_id) {
            throw new BlockError('view.unknown', self::title($place).': шаблона, который там стоял, на сайте уже нет');
        }
        $version?->cms_site_view_id and $place->cms_site_view_id = $version->cms_site_view_id;
        $place->is_active = (int) (bool) $version?->is_active;
        $place->hasAttribute('options') and $place->options = $version?->options;
        $place->current_version_id = $version?->id;
        $this->save($place);
        $place->populateRelation('currentVersion', $version);
        $this->areaRows = [];
        $this->views->forget();
    }

    // ---------- правка сразу на сайте ----------

    /**
     * Назначить, заменить или выключить. Удаления нет.
     *
     * @param CmsSiteView|null $view null — выключить: действует место раздела выше, затем общее, затем штатный вид
     * @param string|null $seen состояние, которое видел тот, кто меняет (revision()); null — не сверять
     * @param callable(string): void|null $guard отказывает тому, кому добавлять скрипт нельзя; получает скрипт, которого в этих местах не было
     * @param string|null $options настройки вставки: InsertOptions::json(); null — место другое
     * @return bool false — так уже и было
     */
    public function set(array $key, ?CmsSiteView $view, ?string $seen = null, ?callable $guard = null, ?string $options = null): bool
    {
        return $this->views->inTurn(function () use ($key, $view, $seen, $guard, $options) {
            $place = $this->find($key);
            if ($seen !== null && $seen !== self::revision($place)) {
                throw new BlockError('place.stale', 'Место «'.self::title($key).'» изменили после того, как вы его прочитали: '.($place && self::revision($place) !== '' ? $this->author($place) : 'на сайте его ещё нет').'. Ничего не изменено: прочитайте cms_view_place_list заново');
            }
            if ($view ? $place && $place->is_active && (int) $place->cms_site_view_id === (int) $view->id && self::optionsOf($place) === $options : !$place || !$place->is_active) {
                $view and $this->assertPlaceable($key, $view); // тот же шаблон мог перестать подходить
                return false;
            }
            $view and $this->assertPlaceable($key, $view);
            $before = $guard ? $this->scripts([$key]) : [];
            [$place, $version] = $this->draft($key, (int) ($view?->id ?? $place->cms_site_view_id), $view !== null, $view ? $options : self::optionsOf($place));
            $this->point($place, (int) $version->id);
            $guard and $this->judge($before, $guard);

            return true;
        });
    }

    /** @param array<string, list<string>> $before scripts() до правки @param callable(string): void $guard */
    public function judge(array $before, callable $guard): void
    {
        $added = self::added($before, $this->scripts());
        $added and $guard(implode("\n", $added));
    }

    /** То, что с публикацией шаблона не изменится: чей он, для чего, и не товары ли это. */
    public function assertKind(array|CmsSiteViewPlace $key, CmsSiteView $view): void
    {
        $content = self::contentOf($key);
        $source = self::sourceOf($key);
        if ((int) $view->cms_site_id !== $this->siteId) {
            throw new BlockError('view.unknown', 'Шаблон принадлежит другому сайту');
        }
        if (($insert = self::insertOf($key)) !== null) {
            SiteBlocks::areInsertsEnabled() || throw new BlockError('inserts_off', 'Вставки в штатные страницы на этом сайте не включены. Ничего не изменено');
            $about = $this->insertPlace($insert);
            $view->purpose === 'insert' || throw new BlockError('view.purpose', "Шаблон «{$view->code}» сделан как {$view->purpose}, а здесь нужна вставка: purpose=insert");
            $view->source === '' || $view->source === $about['source'] || throw new BlockError('view.source', "Вставка «{$view->code}» берёт поля записи (source={$view->source}), а у места «{$about['title']}» такой записи нет. Сделайте вставку без source: в ней есть page, section и site");
            (int) $key['scope_id'] === (int) $view->id || throw new BlockError('view.source', 'Место принадлежит другой вставке');
        } elseif ($content !== null) {
            SiteBlocks::arePagesEnabled() || throw new BlockError('pages_off', 'Свои страницы записей на этом сайте не включены. Ничего не изменено');
            $view->purpose === 'page' || throw new BlockError('view.purpose', "Шаблон «{$view->code}» — не страница записи");
            $view->source === 'content' || throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для страниц источника {$view->source}, а место — для записей содержимого");
            $type = CmsContent::findOne($content) ?? throw new BlockError('content.unknown', "Вида содержимого #$content уже нет");
            $type->base_role !== CmsContent::ROLE_PRODUCTS || throw new BlockError('place.products', "«{$type->name}» — товары: своя страница товара шаблоном пока не задаётся");
        } elseif (($page = self::pageOf($key)) !== null) {
            SiteBlocks::arePagesEnabled() || throw new BlockError('pages_off', 'Свои страницы записей на этом сайте не включены. Ничего не изменено');
            $this->blocks->pageSource($page) || throw new BlockError('place.page', self::noPages($page));
            $view->purpose === 'page' && $view->source === $page || throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для источника {$view->source} ({$view->purpose}), а место — ".self::PAGES[$page][0].": нужен шаблон с purpose=page и source=$page");
        } elseif (($area = self::areaOf($key)) !== null) {
            SiteBlocks::areAreasEnabled() || throw new BlockError('areas_off', 'Шаблоны шапки и подвала на этом сайте не включены. Ничего не изменено');
            $view->purpose === $area || throw new BlockError('view.purpose', "Шаблон «{$view->code}» — не ".self::AREAS[$area]);
        } elseif (($list = self::listOf($key)) !== null) {
            SiteBlocks::areListsEnabled() || throw new BlockError('lists_off', 'Своя карточка в списках магазина на этом сайте не включена. Ничего не изменено');
            $view->source === $list && $view->purpose === 'card' || throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для источника {$view->source} ({$view->purpose}), а место — для карточек $list");
        } elseif ($view->source !== $source || $view->purpose !== 'card') {
            throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для источника {$view->source} ({$view->purpose}), а место — для блоков $source");
        }
    }

    /** Подходит ли шаблон месту: назначение, источник, публикация, поля. С черновиками — каким всё станет. */
    public function assertPlaceable(array|CmsSiteViewPlace $key, CmsSiteView $view, bool $check = true): void
    {
        $this->assertKind($key, $view);
        $content = self::contentOf($key);
        // Заново: пока ждали очереди, шаблон могли снять или заменить.
        $row = CmsSiteView::findOne((int) $view->id) ?? throw new BlockError('view.unknown', 'Шаблона уже нет');
        $versionId = $this->views->versionOf($row);
        if (!$row->is_active || !$versionId) {
            throw new BlockError($row->is_active ? 'view.draft' : 'view.off', "Шаблон «{$row->code}» ".($row->is_active ? 'ещё не опубликован' : 'выключен').'. Место не назначено');
        }
        if (!$check) {
            return;
        }
        $version = CmsSiteViewVersion::findOne(['id' => $versionId, 'cms_site_view_id' => $row->id]) ?? throw new BlockError('view.version', 'Редакции шаблона нет');
        $with = $content !== null ? ['content' => (string) $content] : ($key['scope_type'] === 'content' ? ['content' => (string) $key['scope_id']] : []);
        if ($issues = $this->views->check($row, $version, $with, self::listOf($key) !== null)) {
            throw new BlockError('view.invalid', "Шаблон «{$row->code}» не подходит, ".self::title($key).': '.implode('; ', $issues));
        }
    }

    // ---------- что действует ----------

    /**
     * Места вместе с шаблонами; с черновиками — какими они станут. Без черновиков — один запрос: он идёт на каждой странице записи.
     *
     * @param array $where условие на место
     * @return list<array{id: int, place: string, scope_type: string, scope_id: int, on: bool, view: array{id: int, code: string, source: string, purpose: string, version: int, active: bool}}>
     */
    private function rows(array $where, bool $all = false, bool $hasOptions = false): array
    {
        $query = (new Query)->select(['p.id', 'p.place', 'p.scope_type', 'p.scope_id', 'p.is_active', 'view_id' => 'v.id', 'v.code', 'v.source', 'v.purpose', 'v.current_version_id', 'view_active' => 'v.is_active'])->from(['p' => CmsSiteViewPlace::tableName()])
            ->andWhere(['p.cms_site_id' => $this->siteId])->andWhere($where)->orderBy(['p.place' => SORT_ASC, 'p.scope_type' => SORT_ASC, 'p.scope_id' => SORT_ASC]);
        $view = ['v' => CmsSiteView::tableName()];
        $hasOptions and $query->addSelect(['p.options']);
        if (!$this->drafts) {
            $query->innerJoin($view, 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id');
            $all or $query->andWhere(['p.is_active' => 1]);
        } else {
            // Действует запись из набора, а у остальных мест — их собственная.
            $drafted = implode(',', array_map('intval', array_keys($this->drafts)));
            $versions = implode(',', array_map('intval', $this->drafts));
            $query->leftJoin(['d' => CmsSiteViewPlaceVersion::tableName()], "d.cms_site_view_place_id = p.id AND d.id IN ($versions)")
                ->innerJoin($view, "v.id = IF(p.id IN ($drafted) AND d.id IS NOT NULL, d.cms_site_view_id, p.cms_site_view_id) AND v.cms_site_id = p.cms_site_id")
                ->addSelect(['is_active' => new \yii\db\Expression("IF(p.id IN ($drafted), COALESCE(d.is_active, 0), p.is_active)")] + ($hasOptions ? ['options' => new \yii\db\Expression("IF(p.id IN ($drafted), d.options, p.options)")] : []));
        }
        $result = [];
        foreach ($query->all(CmsSiteView::getDb()) as $row) {
            if ($all || $row['is_active']) {
                $result[] = ['id' => (int) $row['id'], 'place' => $row['place'], 'scope_type' => $row['scope_type'], 'scope_id' => (int) $row['scope_id'], 'on' => (bool) $row['is_active'], 'options' => $row['options'] ?? null,
                    'view' => ['id' => (int) $row['view_id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'], 'active' => (bool) $row['view_active'],
                        'version' => $this->views->versionOf(['id' => (int) $row['view_id'], 'current_version_id' => $row['current_version_id']])]];
            }
        }

        return $result;
    }

    /**
     * Действующие вставки сайта по порядку показа. Без черновиков они обычно прочитаны вместе с шаблонами, и своего запроса у них нет.
     *
     * @return list<array{id: int, place: string, view: array, options: InsertOptions}>
     */
    public function inserts(): array
    {
        $result = [];
        foreach (($this->drafts ? null : $this->views->insertRows()) ?? (self::canInsert() ? $this->rows(self::insertWhere(), false, true) : []) as $row) {
            $result[] = ['place' => self::insertOf($row), 'options' => InsertOptions::read($row['options'])] + $row;
        }
        usort($result, fn ($a, $b) => [$a['options']->order, $a['id']] <=> [$b['options']->order, $b['id']]);

        return $result;
    }

    /** Есть ли у сайта хоть одна вставка. Помнится так же, как о шапке. $isAsked=false — только то, что уже помнится: «нет» тогда значит и «не знаю». */
    public static function hasInserts(int $siteId, CacheInterface $store, bool $isAsked = true): bool
    {
        return self::has('inserts', null, $siteId, $store, $isAsked);
    }

    /** @return list<array> все места сайта, и выключенные; то, что готовит только набор, — нет */
    public function all(): array
    {
        return array_values(array_filter($this->rows(['not', ['p.id' => null]], true), fn ($row) => $row['on'] || isset($this->drafts[$row['id']]) || self::revision(CmsSiteViewPlace::findOne($row['id'])) !== ''));
    }

    /**
     * Шаблон страницы записи: место ближайшего вверх раздела, затем место вида содержимого. Место решает раньше состояния шаблона: снятый с публикации
     * шаблон раздела общий шаблон не заменяет, у такой записи штатная страница.
     *
     * @param list<int> $treeIds раздел записи и все над ним, ближайший первым
     * @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool}|null
     */
    public function pageFor(int $contentId, array $treeIds): ?array
    {
        return self::nearest($this->rows(['and', ['p.place' => self::PAGE.$contentId], ['or', ['p.scope_type' => '', 'p.scope_id' => 0], ['p.scope_type' => 'tree', 'p.scope_id' => $treeIds]]]), $treeIds);
    }

    /**
     * Шаблон страницы бренда или коллекции: место самой записи, затем общее. Место решает раньше состояния шаблона, как у разделов: сломанный или снятый шаблон записи
     * общим не заменяется, у неё штатная страница.
     *
     * @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool}|null
     */
    public function recordPageFor(string $source, int $id): ?array
    {
        return self::ofRecord($this->rows(['and', ['p.place' => self::RECORD.$source], ['or', ['p.scope_type' => '', 'p.scope_id' => 0], ['p.scope_type' => 'record', 'p.scope_id' => $id]]]), $id);
    }

    /** То же для многих записей подряд: места читаются один раз. @return \Closure(int): ?array */
    public function recordResolver(string $source): \Closure
    {
        $rows = $this->rows(['p.place' => self::RECORD.$source]);

        return fn (int $id) => self::ofRecord($rows, $id);
    }

    /** @return list<int> записи, у которых есть своё действующее место */
    public function ownRecords(string $source): array
    {
        return array_values(array_map(fn ($row) => $row['scope_id'], array_filter($this->rows(['p.place' => self::RECORD.$source]), fn ($row) => $row['scope_type'] === 'record')));
    }

    private static function ofRecord(array $rows, int $id): ?array
    {
        $common = null;
        foreach ($rows as $row) {
            if ($row['view']['purpose'] !== 'page') {
                continue;
            }
            if ($row['scope_type'] === 'record' && $row['scope_id'] === $id) {
                return $row['view'];
            }
            $row['scope_type'] === '' and $common = $row['view'];
        }

        return $common;
    }

    /** Есть ли у сайта хоть одна своя страница бренда или коллекции. Помнится так же, как о шапке. */
    public static function hasPages(int $siteId, CacheInterface $store): bool
    {
        return self::has('pages', array_map(fn ($source) => self::RECORD.$source, array_keys(self::PAGES)), $siteId, $store);
    }

    /**
     * Есть ли у сайта хоть одно действующее место шапки или подвала. Помнит кеш, сбрасывает любая правка места; срок — запас для правок мимо кеша
     * сайта, например из консоли.
     */
    public static function hasAreas(int $siteId, CacheInterface $store): bool
    {
        return self::has('areas', array_keys(self::AREAS), $siteId, $store);
    }

    /** Есть ли у сайта хоть одна своя карточка в списках темы. Помнится так же. */
    public static function hasLists(int $siteId, CacheInterface $store): bool
    {
        return self::has('lists', self::lists(), $siteId, $store);
    }

    /** @param list<string>|null $places null — вставки: имена их мест знает не этот пакет */
    private static function has(string $kind, ?array $places, int $siteId, CacheInterface $store, bool $isAsked = true): bool
    {
        $cache = new BlockCache($store, 600);
        $key = ["has-$kind", $siteId];
        $value = $cache->get($key);
        if ($value === false && $isAsked) {
            $dependency = $cache->depend([DataTags::views($siteId)]);
            try {
                // С основного сервера, как общие CSS и JS: отставшая реплика отдала бы прежнее, а кеш держал бы его.
                $value = CmsSiteView::getDb()->useMaster(fn ($db) => (new Query)->from(CmsSiteViewPlace::tableName())->andWhere(['cms_site_id' => $siteId, 'is_active' => 1])->andWhere($places === null ? self::insertWhere('') : ['place' => $places])->exists($db)) ? 'yes' : 'no';
            } catch (\yii\db\Exception) {
                return false; // код обновили раньше, чем применили миграцию
            }
            $cache->set($key, $value, $dependency);
        }

        return $value === 'yes';
    }

    /**
     * Шаблоны шапки и подвала страницы: у каждого своё место ближайшего вверх раздела, затем место всего сайта. Место решает раньше состояния
     * шаблона, как и у страниц записей.
     *
     * @param list<int> $treeIds раздел страницы и все над ним, ближайший первым; пусто — у страницы раздела нет
     * @return array<string, array{id: int, code: string, source: string, purpose: string, version: int, active: bool}|null>
     */
    public function areasFor(array $treeIds): array
    {
        // Без черновиков они уже прочитаны вместе с шаблонами: своего запроса у шапки нет. Чужие разделы отбросит nearest().
        $rows = $this->drafts ? $this->rows(['p.place' => array_keys(self::AREAS)]) : $this->views->areaRows();
        $result = [];
        foreach (self::AREAS as $area => $name) {
            $result[$area] = self::nearest(array_filter($rows, fn ($row) => $row['place'] === $area), $treeIds, $area);
        }

        return $result;
    }

    /**
     * Шаблон карточки в списках темы: место ближайшего вверх раздела, затем всего сайта. Место решает раньше состояния шаблона, как и у шапки.
     *
     * @param list<int> $treeIds раздел страницы и все над ним, ближайший первым; пусто — у страницы раздела нет
     */
    public function listFor(string $source, array $treeIds): ?array
    {
        $rows = $this->drafts ? $this->rows(['p.place' => self::LIST.$source]) : $this->views->areaRows();

        return self::nearest(array_filter($rows, fn ($row) => $row['place'] === self::LIST.$source), $treeIds, 'card');
    }

    /**
     * То же для многих разделов подряд: места читаются один раз.
     *
     * @return \Closure(list<int>): ?array
     */
    public function pageResolver(int $contentId): \Closure
    {
        $rows = $this->rows(['p.place' => self::PAGE.$contentId]);

        return fn (array $treeIds) => self::nearest($rows, $treeIds);
    }

    /** То же для шапки или подвала. @return \Closure(list<int>): ?array */
    public function areaResolver(string $area): \Closure
    {
        $rows = $this->areaRows[$area] ??= $this->rows(['p.place' => $area]);

        return fn (array $treeIds) => self::nearest($rows, $treeIds, $area);
    }

    /** Есть ли у самого раздела действующее место шапки или подвала. */
    public function hasOwn(string $area, int $treeId): bool
    {
        return (bool) array_filter($this->areaRows[$area] ??= $this->rows(['p.place' => $area]), fn ($row) => $row['scope_type'] === 'tree' && $row['scope_id'] === $treeId);
    }

    private static function nearest(array $rows, array $treeIds, string $purpose = 'page'): ?array
    {
        $order = array_flip($treeIds);
        $best = null;
        foreach ($rows as $row) {
            $rank = $row['scope_type'] === 'tree' ? $order[$row['scope_id']] ?? null : ($row['scope_type'] === '' ? PHP_INT_MAX : null);
            if ($row['view']['purpose'] === $purpose && $rank !== null && ($best === null || $rank < $best[0])) {
                $best = [$rank, $row['view']];
            }
        }

        return $best[1] ?? null;
    }

    /** Код шаблона для блока без view. @param list<array{0: string, 1: int}> $scopes от узкого к общему */
    public function placed(string $source, array $scopes): ?string
    {
        $scopes[] = ['', 0];
        $rows = $this->rows(['and', ['p.place' => self::BLOCK.$source], ['or', ...array_map(fn ($scope) => ['p.scope_type' => $scope[0], 'p.scope_id' => $scope[1]], $scopes)]]);
        foreach ($scopes as [$type, $id]) {
            foreach ($rows as $row) {
                if ($row['view']['active'] && $row['scope_type'] === $type && $row['scope_id'] === $id) {
                    return $row['view']['code'];
                }
            }
        }

        return null;
    }

    /** @return list<int> виды содержимого, страницы которых выводит этот шаблон */
    public function contentsOf(int $viewId): array
    {
        $ids = [];
        foreach ($this->rows(['like', 'p.place', self::PAGE.'%', false]) as $row) {
            $row['view']['id'] === $viewId and $ids[self::contentOf($row)] = true;
        }

        // Вид содержимого удалили, а место осталось: проверять уже нечего.
        return array_map('intval', $ids ? CmsContent::find()->select('id')->andWhere(['id' => array_keys($ids)])->orderBy(['id' => SORT_ASC])->column() : []);
    }

    /** @return list<int> раздел и все над ним, ближайший первым */
    public static function above(?CmsTree $tree): array
    {
        return $tree ? array_reverse(array_map('intval', explode('/', (string) $tree->pids))) : [];
    }

    /**
     * Скрипты, которые видит посетитель в каждом месте: у шаблона, его фрагментов и карточек его блоков. Выключенное место отдаёт свои записи месту
     * выше, поэтому и выключение может вывести скрипт там, где его не было. Где шаблона шапки нет, посетитель видит свой HTML из настроек темы, а в нём
     * тоже бывает скрипт: пока стоял шаблон, он был скрыт.
     *
     * @param list<array> $also места, которых в базе ещё нет: у их записей сейчас то, что даёт место выше
     * @param array<string, string> $texts header_custom_html и footer_custom_html, какими они станут; нет — как на сайте
     * @return array<string, list<string>>
     */
    public function scripts(array $also = [], array $texts = []): array
    {
        $custom = [];
        $result = [];
        $inserts = null;
        foreach ([...(new Query)->select(['place', 'scope_type', 'scope_id'])->from(CmsSiteViewPlace::tableName())->andWhere(['cms_site_id' => $this->siteId])->all(CmsSiteView::getDb()), ...$also] as $key) {
            $content = self::contentOf($key);
            $area = self::areaOf($key);
            $list = self::listOf($key);
            $page = self::pageOf($key);
            if (self::insertOf($key) !== null) {
                $code = ($inserts ??= array_column(array_filter($this->rows(self::insertWhere()), fn ($row) => $row['view']['active'] && $row['view']['version']), 'view', 'scope_id'))[$key['scope_id']]['code'] ?? null;
            } elseif ($page !== null) {
                $view = $this->recordPageFor($page, (int) $key['scope_id']);
                $code = $view && $view['active'] && $view['version'] ? $view['code'] : null;
            } elseif ($content !== null || $area !== null || $list !== null) {
                $above = $key['scope_type'] === 'tree' ? self::above(CmsTree::findOne((int) $key['scope_id'])) : [];
                $view = match (true) {
                    $area !== null => $this->areasFor($above)[$area],
                    $list !== null => $this->listFor($list, $above),
                    default => $this->pageFor($content, $above),
                };
                $code = $view && $view['active'] && $view['version'] ? $view['code'] : null;
            } else {
                $code = $this->placed((string) self::sourceOf($key), $key['scope_type'] === '' ? [] : [[$key['scope_type'], (int) $key['scope_id']]]);
            }
            $result[implode('|', [$key['place'], $key['scope_type'], $key['scope_id']])] = match (true) {
                $code !== null => $this->scriptsOf([$code], $list === null),
                $area !== null => $custom[$area] ??= $this->customScripts($area, $texts["{$area}_custom_html"] ?? null),
                default => [],
            };
        }

        return $result;
    }

    /**
     * @param list<string> $codes
     * @param bool $isOwn вместе со скриптами самих этих шаблонов: в списке темы обёртки нет, и скрипт шаблона туда не попадает
     * @return list<string>
     */
    private function scriptsOf(array $codes, bool $isOwn = true): array
    {
        $shown = $this->views->reach($codes);

        return array_values(array_filter(array_map(fn ($pair) => (string) $pair[1]->js, $isOwn ? $shown : array_diff_key($shown, array_flip($codes))), fn ($js) => trim($js) !== ''));
    }

    /** Что выполняет код в своём HTML темы, если шапку выводит он: сам текст и карточки его блоков. @return list<string> */
    private function customScripts(string $area, ?string $html): array
    {
        $theme = SiteTheme::of($this->siteId);
        if ($theme->value($area) !== 'custom' || ($html ??= (string) $theme->value("{$area}_custom_html")) === '') {
            return [];
        }

        return [...Executable::added('', $html), ...$this->scriptsOf($this->views->cards(SiteBlocks::tagsOf($html)))];
    }

    /** @return list<string> скрипты, которых в своём месте не было */
    public static function added(array $before, array $after): array
    {
        $added = [];
        foreach ($after as $key => $scripts) {
            array_push($added, ...array_diff($scripts, $before[$key] ?? []));
        }

        return array_values(array_unique($added));
    }

    /**
     * Включённые места страниц, шапки, подвала и карточек в списках, которые не действуют: шаблон сняли, выключили или он не подходит. Посетитель видит то, что выводит тема.
     *
     * @return array<int, string> место => почему
     */
    public function idle(): array
    {
        $result = [];
        foreach ($this->rows(['or', ['like', 'p.place', self::RECORD.'%', false], ['p.place' => self::shared()]]) as $row) {
            if ($why = $this->whyIdle($row)) {
                $area = self::areaOf($row);
                $isPage = self::contentOf($row) !== null;
                $source = self::pageOf($row);
                $result[$row['id']] = 'место «'.self::title($row)."»: $why, ".match (true) {
                    $area !== null => self::AREAS[$area].' — по настройке темы',
                    $isPage => 'у этих записей штатная страница',
                    $source !== null => $row['scope_type'] === 'record' ? 'у этой записи штатная страница, а не общий шаблон' : self::PAGES[$source][0].' — штатные',
                    default => 'в списках карточка темы',
                }.($row['scope_type'] === 'tree' ? ', а не шаблон всего '.($isPage ? 'вида содержимого' : 'сайта') : '');
            }
        }

        foreach ($this->inserts() as $row) {
            if ($why = $this->whyInsertIdle($row)) {
                $result[$row['id']] = "вставка «{$row['view']['code']}» ({$row['place']}): $why, на странице её нет";
            }
        }

        return $result;
    }

    private function whyInsertIdle(array $row): ?string
    {
        $view = $row['view'];
        $places = $this->blocks->insertPlaces();
        $about = $places?->insertPlaces()[$row['place']] ?? null;

        return match (true) {
            !SiteBlocks::areInsertsEnabled() => 'вставки на этом сайте не включены',
            !$about => 'такого места у установленного магазина нет',
            $view['purpose'] !== 'insert' || $view['source'] !== '' && $view['source'] !== $about['source'] => 'шаблон этому месту не подходит',
            !$view['active'] => 'шаблон выключен',
            !$view['version'] => 'шаблон не опубликован',
            default => $row['options']->describe($places, $this->context())[1] ?? $this->insertEffect($row['place'])['off'],
        };
    }

    private function whyIdle(array $row): ?string
    {
        $view = $row['view'];
        $area = self::areaOf($row);
        $list = self::listOf($row);
        $page = self::pageOf($row);

        return match (true) {
            $area !== null && $view['purpose'] !== $area => "«{$view['code']}» — не ".self::AREAS[$area],
            $list !== null && ($view['purpose'] !== 'card' || $view['source'] !== $list) => "«{$view['code']}» — не карточка источника $list",
            $area === null && $list === null && $view['purpose'] !== 'page' => "«{$view['code']}» — не шаблон страницы",
            $page !== null && $view['source'] !== $page => "«{$view['code']}» — не шаблон страниц источника $page",
            !$view['active'] => "шаблон «{$view['code']}» выключен",
            !$view['version'] => "шаблон «{$view['code']}» не опубликован",
            $area !== null => SiteBlocks::areAreasEnabled() ? null : 'шаблоны шапки и подвала на этом сайте не включены',
            $list !== null => SiteBlocks::areListsEnabled() ? $this->listEffect($list)['off'] : 'своя карточка в списках на этом сайте не включена',
            $page !== null && !$this->blocks->pageSource($page) => self::noPages($page),
            $page === null && CmsContent::findOne((int) self::contentOf($row))?->base_role === CmsContent::ROLE_PRODUCTS => 'это товары',
            !SiteBlocks::arePagesEnabled() => 'свои страницы записей на этом сайте не включены',
            default => null,
        };
    }

    /** Одна строка для карточки вида содержимого в админке (Skeeks::$contentPageNotes); null — страницы записей выводит тема. */
    public static function note(CmsContent $content): ?string
    {
        if (!\Yii::$app->skeeks->site || !SiteBlocks::arePagesEnabled()) {
            return null;
        }
        $places = \Yii::$app->get('siteBlocks')->views()->places();
        $all = null;
        $sections = [];
        foreach ($places->rows(['p.place' => self::PAGE.(int) $content->id]) as $row) {
            if ($places->whyIdle($row) !== null) {
                $name = 'страница темы (шаблон «'.$row['view']['code'].'» не работает)';
            } else {
                $name = 'шаблон сайта «'.CmsSiteView::find()->select('name')->andWhere(['id' => $row['view']['id']])->scalar().'»';
            }
            $row['scope_type'] === '' ? $all = $name : $sections[] = 'в разделе «'.(CmsTree::findOne($row['scope_id'])->name ?? '#'.$row['scope_id']).'» — '.$name;
        }
        if ($all === null && !$sections) {
            return null;
        }

        return 'Страницу записей выводит '.($all ?? 'тема').($sections ? ', '.implode(', ', $sections) : '').'.';
    }

    /** Одна строка у выбора шапки или подвала в настройках темы (Skeeks::$siteAreaNotes); null — их выводит тема. */
    public static function areaNote(string $area): ?string
    {
        if (!isset(self::AREAS[$area]) || !\Yii::$app->skeeks->site || !SiteBlocks::areAreasEnabled()) {
            return null;
        }
        $places = \Yii::$app->get('siteBlocks')->views()->places();
        $all = null;
        $sections = [];
        foreach ($places->rows(['p.place' => $area]) as $row) {
            $name = CmsSiteView::find()->select('name')->andWhere(['id' => $row['view']['id']])->scalar();
            $name = $places->whyIdle($row) === null ? "шаблон сайта «{$name}»" : "тема (шаблон «{$name}» не работает)";
            $row['scope_type'] === '' ? $all = $name : $sections[] = 'в разделе «'.(CmsTree::findOne($row['scope_id'])->name ?? '#'.$row['scope_id'])."» — $name";
        }
        if ($all === null && !$sections) {
            return null;
        }
        $file = $places->projectFile($area);

        return $file !== null ? "Назначен шаблон сайта, но ".($area === 'header' ? 'шапку' : 'подвал')." выводит файл проекта $file."
            : ($area === 'header' ? 'Шапку' : 'Подвал').' выводит '.($all ?? 'тема').($sections ? ', '.implode(', ', $sections) : '').'.';
    }

    /**
     * Почему назначенная страница может не показаться, хотя место верное.
     *
     * @return list<string>
     */
    public function pageWarnings(string|int $content): array
    {
        return $this->blocks->pageSource('content')->pageWarnings($this->contentId((string) $content), null, $this->theme(), $this->context());
    }

    /** То же для страниц брендов и коллекций. @return list<string> */
    public function recordWarnings(array|CmsSiteViewPlace $key): array
    {
        $record = self::recordOf($key);
        if ($key['scope_type'] === 'record' && !$record) {
            return [self::title($key).': такой записи уже нет, место ни на что не влияет'];
        }

        return $this->blocks->pageSource((string) self::pageOf($key))?->pageWarnings(null, $record, $this->theme(), $this->context()) ?? [self::noPages((string) self::pageOf($key))];
    }

    public function context(): SourceContext
    {
        return new SourceContext(CmsSite::findOne($this->siteId), new BlockCache(new \yii\caching\ArrayCache, 60));
    }

    /**
     * Файл проекта, который выводит шапку или подвал этого сайта и точку Skeeks::siteArea() не спрашивает: шаблон там не подействует. Путь — от корня
     * проекта; null — спрашивает файл темы, шаблон подействует.
     */
    public function projectFile(string $area): ?string
    {
        $theme = $this->theme();
        $find = function (string $view) use ($theme): ?string {
            $file = \Yii::getAlias("@app/views/$view.php");
            $file = $theme ? $theme->applyTo($file) : $file;

            return is_file($file) ? $file : null;
        };
        // Без комментариев: упомянуть точку — ещё не спросить её.
        $asks = fn (string $file) => Pcre::match('~->\s*siteArea\s*\(~', php_strip_whitespace($file));
        $short = fn (string $file) => ltrim(str_replace([str_replace('\\', '/', ROOT_DIR), '\\'], ['', '/'], str_replace('\\', '/', $file)), '/');
        $layout = $find('layouts/main');
        if ($layout && !$asks($layout) && !Pcre::match("~['\"][@\\w/.-]*\\b$area(\\.php)?['\"]~", php_strip_whitespace($layout))) {
            return $short($layout); // макет проекта выводит шапку сам
        }
        $file = $find($area);

        return $file && !$asks($file) ? $short($file) : null;
    }

    /**
     * Почему назначенный шаблон шапки или подвала может не показаться, хотя место верное.
     *
     * @return list<string>
     */
    public function areaWarnings(string $area): array
    {
        $this->areaKey($area);
        try {
            $file = $this->projectFile($area);
        } catch (\Throwable $error) {
            return ['Не удалось узнать, чем сайт выводит '.($area === 'header' ? 'шапку' : 'подвал').': назначенный шаблон может не подействовать'];
        }

        return $file === null ? [] : [($area === 'header' ? 'Шапку' : 'Подвал')." этого сайта выводит файл проекта $file, шаблон не подействует. Чтобы подействовал, файл должен первым делом спросить \\Yii::\$app->skeeks->siteArea('$area') "
            .'и вывести ответ, если он не null, как это делает views/'.$area.'.php темы skeeks/cms-theme-unify-v2'];
    }

    /**
     * Почему назначенная карточка может не показаться, хотя место верное: какие списки выводит файл проекта.
     *
     * @return list<string>
     */
    public function listWarnings(string $source): array
    {
        $effect = $this->listEffect($source);

        return $effect['off'] !== null ? ["Шаблон не подействует: {$effect['off']}"] : $effect['partly'];
    }

    /** @return array{off: string|null, partly: list<string>} */
    private function listEffect(string $source): array
    {
        try {
            $owner = $this->blocks->source($source);

            return $owner instanceof RecordSource ? $owner->listWarnings($this->theme()) : ['off' => 'установленный магазин своих карточек в списках ещё не умеет, обновите его вместе с темой', 'partly' => []];
        } catch (\Throwable $error) {
            return ['off' => null, 'partly' => ['Не удалось узнать, чем сайт выводит списки: назначенный шаблон может не подействовать']];
        }
    }

    /** Почему вставка может не показаться, хотя место верное: какие страницы выводит файл проекта. @return list<string> */
    public function insertWarnings(string $place): array
    {
        $effect = $this->insertEffect($place);

        return $effect['off'] !== null ? ["Вставка не покажется: {$effect['off']}"] : $effect['partly'];
    }

    /** @return array{off: string|null, partly: list<string>} */
    private function insertEffect(string $place): array
    {
        try {
            return $this->blocks->insertPlaces()?->insertWarnings($place, $this->theme()) ?? ['off' => 'мест для вставок на этом сайте нет', 'partly' => []];
        } catch (\Throwable $error) {
            return ['off' => null, 'partly' => ['Не удалось узнать, чем сайт выводит страницу: вставка может не показаться']];
        }
    }

    /** Есть ли у самого раздела действующая своя карточка в списках. */
    public function hasOwnList(string $source, int $treeId): bool
    {
        return (bool) array_filter($this->rows(['p.place' => self::LIST.$source]), fn ($row) => $row['scope_type'] === 'tree' && $row['scope_id'] === $treeId);
    }

    /** Стоит ли шаблон карточкой в списках: к нему требований больше, чем к шаблону блока. */
    public function isListed(int $viewId): bool
    {
        return (bool) array_filter($this->rows(['p.place' => self::lists()]), fn ($row) => $row['view']['id'] === $viewId);
    }

    /** Тема, с которой посетитель видит страницы этого сайта: в админке и в API текущая тема другая. */
    public function theme(): ?Theme
    {
        $view = \Yii::$app->view;
        $current = $view->theme instanceof Theme ? $view->theme : null;
        if (!$view instanceof \skeeks\cms\web\View || !$view->themes) {
            return $current;
        }
        $code = $view->forceThemeId ?: (CmsTheme::findActiveForSite($this->siteId)?->code ?? $view->defaultThemeId);
        $config = $code ? $view->themes[$code] ?? null : null;
        $theme = $config ? \Yii::createObject($config) : null;

        return $theme instanceof Theme ? $theme : $current;
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new BlockError('place.save', implode(' ', $record->getFirstErrors()));
        }
    }
}
