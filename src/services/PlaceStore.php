<?php
namespace skeeks\siteblocks\services;

use skeeks\cms\controllers\ContentElementController;
use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewPlaceVersion;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\ContentTypes;
use skeeks\siteblocks\source\Sections;
use skeeks\siteblocks\source\SourceContext;
use yii\db\Query;

/**
 * Места одного сайта: какой шаблон выводит страницы записей и блоки без view. Что действует, стоит в самой строке места, а история — рядом:
 * публикация и возврат двигают указатель на запись истории. Место, которое готовит набор, выключено и ни на что не показывает.
 *
 * Прав служба не проверяет: их спрашивает тот, кто вызывает, а о скриптах — $guard под теми же замками, что и сама правка.
 *
 * Ключ места — ['place' => 'page.content.5', 'scope_type' => 'tree', 'scope_id' => 12].
 */
final class PlaceStore
{
    /** Дальше — номер вида содержимого, поэтому место у вида на сайте одно, а условие остаётся разделу. */
    private const PAGE = 'page.content.';
    private const BLOCK = 'block.';

    /** Программа, которая меняет места: пишется в историю. */
    public string $client = '';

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

    /** Вид содержимого у места страниц; null — это место блоков. */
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
        $title = $content === null ? 'блоки «'.self::sourceOf($key).'» без view' : 'страницы записей '.$name(CmsContent::findOne($content), $content);

        return $title.match ($key['scope_type']) {
            'tree' => ', раздел '.$name(CmsTree::findOne((int) $key['scope_id']), (int) $key['scope_id']),
            'content' => ', записи '.$name(CmsContent::findOne((int) $key['scope_id']), (int) $key['scope_id']),
            default => '',
        };
    }

    public function contentId(string $content): int
    {
        // Без общего кеша: место назначают один раз, а вид содержимого могли только что создать или выключить.
        return ContentTypes::get($content, new SourceContext(CmsSite::findOne($this->siteId), new BlockCache(new \yii\caching\ArrayCache, 60)))['id'];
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
            $place->current_version_id = $this->insert($place, (int) $place->cms_site_view_id, true, '')->id;
            $this->save($place);
        }
    }

    private function insert(CmsSiteViewPlace $place, int $viewId, bool $active, ?string $client = null): CmsSiteViewPlaceVersion
    {
        $version = new CmsSiteViewPlaceVersion(['cms_site_view_place_id' => $place->id, 'cms_site_view_id' => $viewId, 'is_active' => (int) $active, 'client' => $client ?? $this->client,
            'version' => 1 + (int) CmsSiteViewPlaceVersion::find()->andWhere(['cms_site_view_place_id' => $place->id])->max('version')]);
        $this->save($version);

        return $version;
    }

    /**
     * Запись истории, которая ещё не действует. Нового места на сайте от этого не появляется.
     *
     * @return array{0: CmsSiteViewPlace, 1: CmsSiteViewPlaceVersion}
     */
    public function draft(array $key, int $viewId, bool $active): array
    {
        $place = $this->find($key);
        if (!$place) {
            $place = new CmsSiteViewPlace(['cms_site_id' => $this->siteId, 'cms_site_view_id' => $viewId, 'is_active' => 0] + $key);
            $this->save($place);
        }
        $this->baseline($place);

        return [$place, $this->insert($place, $viewId, $active)];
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
        $place->current_version_id = $version?->id;
        $this->save($place);
        $place->populateRelation('currentVersion', $version);
        $this->views->forget();
    }

    // ---------- правка сразу на сайте ----------

    /**
     * Назначить, заменить или выключить. Удаления нет.
     *
     * @param CmsSiteView|null $view null — выключить: действует место раздела выше, затем общее, затем штатный вид
     * @param string|null $seen состояние, которое видел тот, кто меняет (revision()); null — не сверять
     * @param callable(string): void|null $guard отказывает тому, кому добавлять скрипт нельзя; получает скрипт, которого в этих местах не было
     * @return bool false — так уже и было
     */
    public function set(array $key, ?CmsSiteView $view, ?string $seen = null, ?callable $guard = null): bool
    {
        return $this->views->inTurn(function () use ($key, $view, $seen, $guard) {
            $place = $this->find($key);
            if ($seen !== null && $seen !== self::revision($place)) {
                throw new BlockError('place.stale', 'Место «'.self::title($key).'» изменили после того, как вы его прочитали: '.($place && self::revision($place) !== '' ? $this->author($place) : 'на сайте его ещё нет').'. Ничего не изменено: прочитайте cms_view_place_list заново');
            }
            if ($view ? $place && $place->is_active && (int) $place->cms_site_view_id === (int) $view->id : !$place || !$place->is_active) {
                $view and $this->assertPlaceable($key, $view); // тот же шаблон мог перестать подходить
                return false;
            }
            $view and $this->assertPlaceable($key, $view);
            $before = $guard ? $this->scripts([$key]) : [];
            [$place, $version] = $this->draft($key, (int) ($view?->id ?? $place->cms_site_view_id), $view !== null);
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
        if ($content !== null) {
            SiteBlocks::arePagesEnabled() || throw new BlockError('pages_off', 'Свои страницы записей на этом сайте не включены. Ничего не изменено');
            $view->purpose === 'page' || throw new BlockError('view.purpose', "Шаблон «{$view->code}» — не страница записи");
            $type = CmsContent::findOne($content) ?? throw new BlockError('content.unknown', "Вида содержимого #$content уже нет");
            $type->base_role !== CmsContent::ROLE_PRODUCTS || throw new BlockError('place.products', "«{$type->name}» — товары: своя страница товара шаблоном пока не задаётся");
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
        if ($issues = $this->views->check($row, $version, $with)) {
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
    private function rows(array $where, bool $all = false): array
    {
        $query = (new Query)->select(['p.id', 'p.place', 'p.scope_type', 'p.scope_id', 'p.is_active', 'view_id' => 'v.id', 'v.code', 'v.source', 'v.purpose', 'v.current_version_id', 'view_active' => 'v.is_active'])->from(['p' => CmsSiteViewPlace::tableName()])
            ->andWhere(['p.cms_site_id' => $this->siteId])->andWhere($where)->orderBy(['p.place' => SORT_ASC, 'p.scope_type' => SORT_ASC, 'p.scope_id' => SORT_ASC]);
        $view = ['v' => CmsSiteView::tableName()];
        if (!$this->drafts) {
            $query->innerJoin($view, 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id');
            $all or $query->andWhere(['p.is_active' => 1]);
        } else {
            // Действует запись из набора, а у остальных мест — их собственная.
            $drafted = implode(',', array_map('intval', array_keys($this->drafts)));
            $versions = implode(',', array_map('intval', $this->drafts));
            $query->leftJoin(['d' => CmsSiteViewPlaceVersion::tableName()], "d.cms_site_view_place_id = p.id AND d.id IN ($versions)")
                ->innerJoin($view, "v.id = IF(p.id IN ($drafted) AND d.id IS NOT NULL, d.cms_site_view_id, p.cms_site_view_id) AND v.cms_site_id = p.cms_site_id")
                ->addSelect(['is_active' => new \yii\db\Expression("IF(p.id IN ($drafted), COALESCE(d.is_active, 0), p.is_active)")]);
        }
        $result = [];
        foreach ($query->all(CmsSiteView::getDb()) as $row) {
            if ($all || $row['is_active']) {
                $result[] = ['id' => (int) $row['id'], 'place' => $row['place'], 'scope_type' => $row['scope_type'], 'scope_id' => (int) $row['scope_id'], 'on' => (bool) $row['is_active'],
                    'view' => ['id' => (int) $row['view_id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'], 'active' => (bool) $row['view_active'],
                        'version' => $this->views->versionOf(['id' => (int) $row['view_id'], 'current_version_id' => $row['current_version_id']])]];
            }
        }

        return $result;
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
     * То же для многих разделов подряд: места читаются один раз.
     *
     * @return \Closure(list<int>): ?array
     */
    public function pageResolver(int $contentId): \Closure
    {
        $rows = $this->rows(['p.place' => self::PAGE.$contentId]);

        return fn (array $treeIds) => self::nearest($rows, $treeIds);
    }

    private static function nearest(array $rows, array $treeIds): ?array
    {
        $order = array_flip($treeIds);
        $best = null;
        foreach ($rows as $row) {
            $rank = $row['scope_type'] === 'tree' ? $order[$row['scope_id']] ?? null : ($row['scope_type'] === '' ? PHP_INT_MAX : null);
            if ($row['view']['purpose'] === 'page' && $rank !== null && ($best === null || $rank < $best[0])) {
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
     * выше, поэтому и выключение может вывести скрипт там, где его не было.
     *
     * @param list<array> $also места, которых в базе ещё нет: у их записей сейчас то, что даёт место выше
     * @return array<string, list<string>>
     */
    public function scripts(array $also = []): array
    {
        $result = [];
        foreach ([...(new Query)->select(['place', 'scope_type', 'scope_id'])->from(CmsSiteViewPlace::tableName())->andWhere(['cms_site_id' => $this->siteId])->all(CmsSiteView::getDb()), ...$also] as $key) {
            $content = self::contentOf($key);
            if ($content !== null) {
                $view = $this->pageFor($content, $key['scope_type'] === 'tree' ? self::above(CmsTree::findOne((int) $key['scope_id'])) : []);
                $code = $view && $view['active'] && $view['version'] ? $view['code'] : null;
            } else {
                $code = $this->placed((string) self::sourceOf($key), $key['scope_type'] === '' ? [] : [[$key['scope_type'], (int) $key['scope_id']]]);
            }
            $result[implode('|', [$key['place'], $key['scope_type'], $key['scope_id']])] = $code === null ? [] : array_values(array_filter(array_map(fn ($pair) => (string) $pair[1]->js, $this->views->reach([$code])), fn ($js) => trim($js) !== ''));
        }

        return $result;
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
     * Включённые места страниц, у записей которых всё равно штатная страница: шаблон сняли, выключили или он не подходит.
     *
     * @return array<int, string> место => почему
     */
    public function idle(): array
    {
        $result = [];
        foreach ($this->rows(['like', 'p.place', self::PAGE.'%', false]) as $row) {
            if ($why = $this->whyIdle($row)) {
                $result[$row['id']] = 'место «'.self::title($row)."»: $why, у этих записей штатная страница".($row['scope_type'] === 'tree' ? ', а не шаблон всего вида содержимого' : '');
            }
        }

        return $result;
    }

    private function whyIdle(array $row): ?string
    {
        $view = $row['view'];

        return match (true) {
            $view['purpose'] !== 'page' => "«{$view['code']}» — не шаблон страницы",
            !$view['active'] => "шаблон «{$view['code']}» выключен",
            !$view['version'] => "шаблон «{$view['code']}» не опубликован",
            CmsContent::findOne((int) self::contentOf($row))?->base_role === CmsContent::ROLE_PRODUCTS => 'это товары',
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

    /**
     * Почему назначенная страница может не показаться, хотя место верное.
     *
     * @return list<string>
     */
    public function pageWarnings(string|int $content): array
    {
        $type = CmsContent::findOne($this->contentId((string) $content));
        $result = $type->is_have_page ? [] : ["У вида содержимого «{$type->name}» отключены собственные страницы: ссылок на них на сайте нет"];
        try {
            $module = \Yii::$app->getModule('cms');
            $class = $module?->controllerMap['content-element'] ?? ContentElementController::class;
            $class = is_array($class) ? $class['class'] ?? $class['__class'] ?? '' : $class;
            $owner = (new \ReflectionMethod($class, 'actionView'))->getDeclaringClass()->getName();
            if ($owner !== ContentElementController::class) {
                $result[] = "Страницы записей на этом сайте выводит свой код проекта ($owner): назначенный шаблон может не действовать";
            }
        } catch (\Throwable) {
            $result[] = 'Не удалось узнать, чем сайт выводит страницы записей: назначенный шаблон может не действовать';
        }

        return $result;
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new BlockError('place.save', implode(' ', $record->getFirstErrors()));
        }
    }
}
