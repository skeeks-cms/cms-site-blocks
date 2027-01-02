<?php
namespace skeeks\siteblocks\changes;

use skeeks\cms\revision\RevisionException;
use skeeks\cms\revision\Revisions;
use skeeks\cms\revision\TextPatch;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\js\PageScript;
use skeeks\siteblocks\section\PageSnapshot;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\PageView;
use skeeks\siteblocks\section\SectionSplit;
use skeeks\siteblocks\section\SectionStore;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\theme\Palette;
use skeeks\siteblocks\theme\SharedAssets;
use skeeks\siteblocks\theme\SiteTheme;
use skeeks\siteblocks\template\Issue;
use yii\caching\TagDependency;
use yii\db\Connection;
use yii\db\Query;

/**
 * Наборы изменений одного сайта. Правки идут в черновики; публикация и возврат — одна транзакция на весь набор.
 *
 * Порядок замков один для всех: именованные замки текстов → строки текстов → строка набора → строки шаблонов сайта → строки секций.
 * Секции и порядок страницы держит строка её раздела. Правка черновика берёт строку набора, а у секции — ещё и её строку.
 */
final class ChangeSets
{
    public const MAX_ITEMS = 100;
    public const SCRIPT = 'cms.view.script';

    /** @var array<string, ItemKind> */
    private array $kinds;
    private readonly Revisions $revisions;
    private readonly SectionStore $sections;
    private readonly Connection $db;

    /** @param string $client программа, которая меняет набор */
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId, private readonly Access $access, private readonly string $client = '')
    {
        $this->revisions = Revisions::instance() ?? throw new ChangeError('no_history', 'История текстов на этом сайте выключена, без неё набор нельзя вернуть');
        $this->sections = $blocks->sections($siteId, $client, $access);
        $places = $blocks->views($siteId)->places();
        $places->client = $client;
        $this->kinds = ['view' => new ViewKind($blocks->views($siteId)), 'view_place' => new PlaceKind($places), 'text' => new TextKind($this->revisions, $siteId), 'section' => new SectionKind($this->sections), 'section_order' => new SectionOrderKind($this->sections)];
        $this->db = CmsSiteChangeSet::getDb();
    }

    public function kind(CmsSiteChangeSetItem $item): ItemKind
    {
        return $this->kinds[$item->kind] ?? throw new ChangeError('no_kind', "Вид предмета «{$item->kind}» не подключён");
    }

    private function texts(): TextKind
    {
        return $this->kinds['text'];
    }

    // ---------- сам набор ----------

    public function find(int $id): CmsSiteChangeSet
    {
        return CmsSiteChangeSet::find()->andWhere(['id' => $id, 'cms_site_id' => $this->siteId])->one() ?? throw new ChangeError('no_set', "Набора #$id на этом сайте нет");
    }

    /** @return array{0: CmsSiteChangeSet, 1: bool} набор и «такой пустой уже есть»: повтор вызова второго не создаёт */
    public function create(string $name): array
    {
        $userId = (int) (\Yii::$app->has('user') && !\Yii::$app->user->isGuest ? \Yii::$app->user->id : 0);
        $same = CmsSiteChangeSet::find()->alias('s')->leftJoin(['i' => CmsSiteChangeSetItem::tableName()], 'i.cms_site_change_set_id = s.id')
            ->andWhere(['s.cms_site_id' => $this->siteId, 's.name' => trim($name), 's.status' => CmsSiteChangeSet::OPEN, 's.created_by' => $userId ?: null, 's.client' => $this->client, 'i.id' => null])->limit(1)->one();
        if ($same) {
            return [$same, true];
        }
        $set = new CmsSiteChangeSet(['cms_site_id' => $this->siteId, 'name' => $name, 'client' => $this->client, 'status' => CmsSiteChangeSet::OPEN, 'draft_state' => 1, 'preview_key' => bin2hex(random_bytes(32))]);
        $this->save($set);

        return [$set, false];
    }

    public function rename(int $setId, int $state, string $name): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($name) {
            $changed = $set->name !== trim($name);
            $set->name = $name;

            return $changed;
        });
    }

    /** Черновики остаются в истории набора, публиковать его уже нельзя. */
    public function close(int $setId, int $state): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) {
            $this->assertRights($set->items, 'write');
            $set->status = CmsSiteChangeSet::CLOSED;

            return true;
        });
    }

    public function removeItem(int $setId, int $state, int $itemId): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($itemId) {
            $item = $this->item($set, $itemId);
            $this->assertRight($item, 'write');

            return (bool) $item->delete();
        });
    }

    /** Черновик верен и поверх нынешнего состояния сайта: его видели. */
    public function accept(int $setId, int $state, int $itemId, string $live): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($itemId, $live) {
            $item = $this->item($set, $itemId);
            $this->assertRight($item, 'write');
            $now = $this->kind($item)->state($item);
            if ($now !== $live) {
                throw new ChangeError('stale', $this->label($item).' на сайте с тех пор изменили ещё раз. Прочитайте отличия заново через cms_change_set_diff');
            }
            $item->base_state = $now;
            $this->save($item);

            return true;
        });
    }

    // ---------- черновики ----------

    /**
     * @param callable(): array{0: CmsSiteView, 1: CmsSiteViewVersion} $draft создаёт редакцию уже под замком набора: отказ набора не оставит лишней
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem}
     */
    public function putView(int $setId, callable $draft): array
    {
        $this->access->assert('cms.view.write', 'шаблон или фрагмент');
        $item = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($draft, &$item) {
            [$view, $version] = $draft();
            if ((int) $view->cms_site_id !== $this->siteId || (int) $version->cms_site_view_id !== (int) $view->id) {
                throw new ChangeError('gone', 'Шаблон или редакция принадлежит другому сайту');
            }
            $item = $this->itemOf($set, 'view', ViewKind::TYPE, (int) $view->id, '');
            if (!$item->isNewRecord && (int) $item->draft_id === (int) $version->id) {
                return false;
            }
            if ($item->isNewRecord) {
                $item->base_state = $this->kind($item)->state($item);
            }
            $item->draft_id = $version->id;
            $item->client = $this->client;
            $this->save($item);

            return true;
        });

        return ['set' => $set, 'item' => $item];
    }

    /**
     * Черновик места: назначить, заменить или выключить.
     *
     * @param array $key PlaceStore::pageKey(), blockKey(), areaKey() или listKey()
     * @param string|null $code шаблон; null — выключить
     * @param string $revision состояние места, которое читали: сайта или черновика этого набора
     * @param string|null $options настройки вставки: InsertOptions::json(); null — место другое
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem|null, changed: bool}
     */
    public function putPlace(int $setId, array $key, ?string $code, string $revision, ?string $options = null): array
    {
        $this->access->assert('cms.view.write', 'место шаблона');
        $item = null;
        $changed = false;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($key, $code, $revision, $options, &$item, &$changed) {
            $views = $this->blocks->views($this->siteId);
            $views->lock();
            $places = $views->places();
            $place = $places->find($key);
            $item = $place ? CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set->id, 'kind' => 'view_place', 'object_id' => $place->id]) : null;
            $now = $item ? PlaceKind::draftRevision($item) : PlaceStore::revision($place);
            if ($revision !== $now) {
                throw new ChangeError('stale', $item ? "В наборе уже есть черновик места «".PlaceStore::title($key)."», и он не такой, какой вы читали. Ничего не изменено: прочитайте cms_view_place_list с этим набором заново"
                    : 'Место «'.PlaceStore::title($key).'» на сайте изменили после того, как вы его прочитали'.($place && $now !== '' ? ': '.$places->author($place) : '').'. Ничего не изменено: прочитайте cms_view_place_list заново');
            }
            $view = $code === null ? null : ($views->find($code) ?? throw new BlockError('view.unknown', 'На этом сайте нет шаблона «'.mb_substr(mb_scrub($code), 0, 64).'». Какие есть — cms_view_list'));
            $was = $item ? $this->kinds['view_place']->draft($item) : ($place && $place->is_active ? $place : null);
            if ($view ? $was && $was->is_active && (int) $was->cms_site_view_id === (int) $view->id && PlaceStore::optionsOf($was) === $options : !$was || !$was->is_active) {
                return false;
            }
            // Сам шаблон может ждать публикации в этом же наборе: подходит ли он, решает проверка набора. А то, что не изменится, — отказ сразу.
            $view and $places->assertKind($key, $view);
            [$place, $version] = $places->draft($key, (int) ($view?->id ?? $was->cms_site_view_id), $view !== null, $view ? $options : PlaceStore::optionsOf($was));
            $item = $this->itemOf($set, 'view_place', PlaceKind::TYPE, (int) $place->id, '');
            if ($item->isNewRecord) {
                $item->base_state = $this->kind($item)->state($item);
            }
            $item->draft_id = $version->id;
            $item->client = $this->client;
            $this->save($item);

            return $changed = true;
        });

        return ['set' => $set, 'item' => $item, 'changed' => $changed];
    }

    /**
     * Кусок текста: old => new. Ищется в черновике, если он есть, иначе в тексте сайта.
     *
     * @param string|null $revision состояние, которое читал вызывающий: сайта или черновика
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem, repeated: bool}
     */
    public function patch(int $setId, string $type, int $id, string $field, array $edits, ?string $revision): array
    {
        $this->access->assert(TextKind::rightOf($type, 'write'), "$type #$id");
        $record = $this->texts()->record($type, $id, $field);
        $request = md5(serialize([$type, $id, $field, $edits, $revision]));
        $repeated = false;
        $item = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($type, $id, $field, $edits, $revision, $record, $request, &$item, &$repeated) {
            $item = $this->itemOf($set, 'text', $type, $id, $field);
            if (!$item->isNewRecord && $item->request_hash === $request) {
                $repeated = true;

                return false;
            }
            $live = $this->revisions->state($record)[$field]['revision'];
            $now = $item->isNewRecord ? $live : self::draftRevision($item);
            if ($revision !== null && $revision !== $now) {
                throw new ChangeError('stale', $item->isNewRecord
                    ? 'Текст на сайте изменился после того, как вы его прочитали. Ничего не изменено: прочитайте его заново'
                    : 'В наборе уже есть черновик этого текста, и он не такой, какой вы читали. Ничего не изменено: возьмите текст и revision из cms_change_set_diff с item='.$item->id);
            }
            $text = $item->isNewRecord ? $this->revisions->shown($record, $field) : (string) $item->content;
            $value = TextPatch::apply($text, $edits);
            TextKind::assertValue($type, $field, $value);
            $type === Revisions::TREE && $this->assertPageText($set, $id, [$field => $value]);
            $this->assertSize($value);
            $this->assertNoNewScript($item, $text, $value);
            $this->putText($item, $value, $live, $request);

            return true;
        });

        return ['set' => $set, 'item' => $item, 'repeated' => $repeated];
    }

    /**
     * Тексты целиком, все или ни одного.
     *
     * @param array<string, string|null> $values поле => текст; null — у темы убрать своё значение
     * @param int|null $state состояние набора; нужно, когда черновик такого текста уже есть
     * @return array{set: CmsSiteChangeSet, items: list<CmsSiteChangeSetItem>}
     */
    public function put(int $setId, string $type, int $id, array $values, ?int $state): array
    {
        $this->access->assert(TextKind::rightOf($type, 'write'), "$type #$id");
        if (!$values) {
            throw new ChangeError('nothing', 'Не передано ни одного текста');
        }
        $records = [];
        foreach ($values as $field => $value) {
            $records[$field] = $this->texts()->record($type, $id, (string) $field);
            if ($value !== null && !is_string($value)) {
                throw new ChangeError('no_field', "$field — строка");
            }
            TextKind::assertValue($type, (string) $field, $value);
        }
        $items = [];
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($type, $id, $values, $state, $records, &$items) {
            $changed = false;
            $type === Revisions::TREE && $this->assertPageText($set, $id, $values);
            $before = isset($values[PageView::FIELD]) ? $this->inSet($set, $id) : null;
            foreach ($values as $field => $value) {
                $items[] = $item = $this->itemOf($set, 'text', $type, $id, (string) $field);
                $value = $value === null && $type !== Revisions::THEME ? '' : $value;
                if (!$item->isNewRecord && $item->content === $value) {
                    continue;
                }
                if (!$item->isNewRecord && $state !== (int) $set->draft_state) {
                    throw new ChangeError('stale', "В наборе уже есть черновик $field, а change_set_state ".($state === null ? 'не передан' : 'старый').'. Ничего не изменено: посмотрите черновик через cms_change_set_diff с item='.$item->id.' и передайте change_set_state='.$set->draft_state);
                }
                $this->assertSize($value);
                $this->assertNoNewScript($item, $item->isNewRecord ? $this->revisions->shown($records[$field], $field) : $item->content, $value);
                $this->putText($item, $value, $this->revisions->state($records[$field])[$field]['revision'], '');
                $changed = true;
            }
            if ($before && $changed) {
                $this->assertPageScripts($before, $this->inSet($set, $id), 'вид страницы');
            }

            return $changed;
        });

        return ['set' => $set, 'items' => $items];
    }

    // ---------- секции ----------

    /**
     * Черновик секции: новая, правка, копия.
     *
     * @param array<string, mixed>|callable(array): array<string, mixed> $fields
     * @param string|null $revision прочитанное состояние, сайта или черновика; null — новая секция
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem|null, section: \skeeks\siteblocks\models\CmsSiteSection, version: \skeeks\siteblocks\models\CmsSiteSectionVersion, same: bool}
     */
    public function putSection(int $setId, int $treeId, ?string $code, array|callable $fields, ?string $revision, ?string $copyFrom, string $note): array
    {
        $this->access->assert('cms.tree.write', 'секция страницы');
        SectionStore::assertEnabled();
        $answer = [];
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($treeId, $code, $fields, $revision, $copyFrom, $note, &$answer) {
            $this->sections->tree($treeId);
            $before = $this->inSet($set, $treeId);
            [$section, $version, $same] = $this->sections->compose($treeId, $code, $fields, $revision, $copyFrom, $note, fn ($section) => $this->sectionNow($set, $section)[0], fn ($section, $version) => $this->sectionNow($set, $section)[1]);
            $item = $same ? CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set->id, 'kind' => 'section', 'object_type' => SectionKind::TYPE, 'object_id' => $section->id]) : $this->putSectionItem($set, $section, $version);
            $answer = ['item' => $item, 'section' => $section, 'version' => $version, 'same' => $same];
            $same or $this->assertPageScripts($before, $this->inSet($set, $treeId), "секция «{$section->code}»");

            return !$same;
        });

        return ['set' => $set] + $answer;
    }

    private function putSectionItem(CmsSiteChangeSet $set, \skeeks\siteblocks\models\CmsSiteSection $section, \skeeks\siteblocks\models\CmsSiteSectionVersion $version): CmsSiteChangeSetItem
    {
        $item = $this->itemOf($set, 'section', SectionKind::TYPE, (int) $section->id, '');
        if ($item->isNewRecord) {
            $item->base_state = $this->kind($item)->state($item);
        }
        $item->draft_id = $version->id;
        $item->client = $this->client;
        $this->save($item);

        return $item;
    }

    /** Секция, какой её видят в этом наборе, и её состояние для следующей правки. @return array{0: \skeeks\siteblocks\models\CmsSiteSectionVersion|null, 1: string} */
    public function sectionNow(CmsSiteChangeSet $set, \skeeks\siteblocks\models\CmsSiteSection $section): array
    {
        $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set->id, 'kind' => 'section', 'object_type' => SectionKind::TYPE, 'object_id' => $section->id]);
        $version = $item ? $this->sections->version($section, (int) $item->draft_id) : $section->currentVersion;

        return [$version, $item ? SectionStore::draftRevision($version) : SectionStore::revision($version)];
    }

    /**
     * @param list<string> $codes весь список: и новые секции набора
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem}
     */
    public function putOrder(int $setId, int $treeId, array $codes, string $revision): array
    {
        $this->access->assert('cms.tree.write', 'порядок секций');
        SectionStore::assertEnabled();
        $item = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($treeId, $codes, $revision, &$item) {
            $this->sections->tree($treeId);
            $ids = $this->sections->listed($this->inSet($set, $treeId)->state, $codes);
            $item = $this->itemOf($set, 'section_order', SectionOrderKind::TYPE, $treeId, '');
            if (!$item->isNewRecord && SectionOrderKind::ids($item) === $ids) {
                return false;
            }
            if ($revision !== $this->orderNow($set, $treeId)) {
                throw new ChangeError('stale', 'Порядок секций изменился после того, как вы его прочитали. Ничего не изменено: прочитайте cms_section_list с этим набором заново');
            }
            $this->putOrderItem($item, $ids);

            return true;
        });

        return ['set' => $set, 'item' => $item];
    }

    /** @param list<int> $ids */
    private function putOrderItem(CmsSiteChangeSetItem $item, array $ids): void
    {
        if ($item->isNewRecord) {
            $item->base_state = $this->kind($item)->state($item);
        }
        $item->content = implode(',', $ids);
        $item->client = $this->client;
        $this->save($item);
    }

    /** Состояние порядка в этом наборе: черновик или сайт. */
    public function orderNow(CmsSiteChangeSet $set, int $treeId): string
    {
        $item = CmsSiteChangeSetItem::findOne(['cms_site_change_set_id' => $set->id, 'kind' => 'section_order', 'object_type' => SectionOrderKind::TYPE, 'object_id' => $treeId]);

        return $item ? SectionOrderKind::draftRevision($item) : PageState::of($treeId)->orderState();
    }

    /**
     * Текст страницы — секциями, одним действием: секции, порядок и вид. Сам текст раздела не меняется и остаётся для возврата. Он тоже
     * предмет набора, без отличий: изменят его на сайте до публикации — набор откажет, а не выложит секции из старого текста.
     *
     * @param string $shown отпечаток деления, которое показали
     * @return array{set: CmsSiteChangeSet, split: SectionSplit}
     */
    public function split(int $setId, int $treeId, string $by, array $names, string $shown): array
    {
        $this->access->assert('cms.tree.write', 'секции страницы');
        $this->access->assert('cms.tree.read', 'деление показывает текст страницы');
        SectionStore::assertEnabled();
        $split = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($treeId, $by, $names, $shown, &$split) {
            $tree = $this->sections->tree($treeId);
            foreach ($set->items as $item) {
                if ($this->kind($item)->page($item) === [Revisions::TREE, $treeId] && !in_array($item->field, ['description_short', ...SiteBlocks::META], true)) {
                    throw new ChangeError('split', "В наборе уже есть черновик этой страницы: {$this->label($item)}. Делить можно только нынешний текст сайта: уберите черновик или возьмите новый набор");
                }
            }
            $this->sections->assertSplittable($tree);
            $split = $this->blocks->split((string) $tree->description_full, $by, $names);
            if ($split->problem !== null) {
                throw new ChangeError('split', $split->problem.'. Ничего не изменено');
            }
            if ($split->state() !== $shown) {
                throw new ChangeError('stale', 'Текст страницы или параметры деления не те, что были показаны. Ничего не изменено: посмотрите деление заново без confirm');
            }
            $before = $this->inSet($set, $treeId);
            $ids = [];
            foreach ($split->pieces as $piece) {
                [$section, $version] = $this->sections->compose($treeId, $piece['code'], array_diff_key($piece, ['code' => 1, 'wrapped' => 1]), null, null, 'Из текста страницы', fn () => null, fn () => '');
                if ($version->html !== $piece['html']) {
                    throw new ChangeError('split', "HTML секции «{$piece['code']}» при сохранении изменился бы. Ничего не изменено");
                }
                $this->putSectionItem($set, $section, $version);
                $ids[] = (int) $section->id;
            }
            $this->putOrderItem($this->itemOf($set, 'section_order', SectionOrderKind::TYPE, $treeId, ''), $ids);
            $state = $this->revisions->state($tree);
            foreach ([PageView::FIELD => PageState::VIEW, 'description_full' => (string) $tree->description_full] as $field => $value) {
                TextKind::assertValue(Revisions::TREE, $field, $value);
                $this->putText($this->itemOf($set, 'text', Revisions::TREE, $treeId, $field), $value, $state[$field]['revision'], '');
            }
            $after = $this->inSet($set, $treeId);
            if ($errors = $this->sections->errors($after->state)) {
                throw new ChangeError('page', 'Ничего не изменено', $errors);
            }
            $this->assertPageScripts($before, $after, 'секции страницы');

            return true;
        });

        return ['set' => $set, 'split' => $split];
    }

    /** Страница раздела со всеми черновиками набора. */
    public function inSet(CmsSiteChangeSet $set, int $treeId): PageSnapshot
    {
        unset($set->items);

        return $this->pages($set->items, false, $treeId)[$treeId][1] ?? PageSnapshot::now($this->sections->tree($treeId));
    }

    private function assertPageScripts(PageSnapshot $before, PageSnapshot $after, string $what): void
    {
        if ($added = PageSnapshot::added($before, $after)) {
            $this->access->assert(self::SCRIPT, "$what: появляется или меняется то, что выполняет код".($this->access->has('cms.tree.read') ? ': '.mb_substr(mb_scrub($added[0]), 0, 120) : ''));
        }
    }

    /** Прежний текст страницы из секций посетителю не виден: написанное туда пропало бы молча. Судим по виду, каким он станет в наборе. */
    private function assertPageText(CmsSiteChangeSet $set, int $treeId, array $values): void
    {
        $now = $this->inSet($set, $treeId);
        $view = array_key_exists(PageView::FIELD, $values) ? (string) $values[PageView::FIELD] : $now->view;
        $text = array_key_exists('description_full', $values) ? (string) $values['description_full'] : $now->text;
        if ($view === PageState::VIEW && $text !== (string) $this->sections->tree($treeId)->description_full) {
            throw new ChangeError('sections', self::TEXT_HIDDEN);
        }
    }

    public const TEXT_HIDDEN = 'Страница собрана из секций, её description_full посетителю не виден. Ничего не изменено: правьте секции — cms_section_list, cms_section_get, cms_section_save или cms_html_patch с object=cms_site_section';

    /**
     * Страницы, которые меняет набор: какие они сейчас и какими станут — после публикации, а с $return после возврата.
     *
     * @param CmsSiteChangeSetItem[] $items
     * @param int|null $only только этот раздел
     * @return array<int, array{0: PageSnapshot, 1: PageSnapshot, order: list<int>|null, view: bool, sections: bool}>
     */
    private function pages(array $items, bool $return, ?int $only = null): array
    {
        $changes = [];
        foreach ($items as $item) {
            $kind = $this->kind($item);
            $isText = $kind instanceof TextKind;
            if ($isText && ($item->object_type !== Revisions::TREE || !in_array($item->field, [PageView::FIELD, 'description_full'], true)) || $kind instanceof ViewKind || $kind instanceof PlaceKind || $return && !$item->after_id) {
                continue;
            }
            try {
                $treeId = $kind->page($item)[1];
            } catch (ChangeError) {
                continue; // удалено: об этом скажет сам предмет
            }
            if ($only !== null && $only !== $treeId) {
                continue;
            }
            $changes[$treeId] ??= ['versions' => [], 'order' => null, 'texts' => []];
            if ($isText) {
                $changes[$treeId]['texts'][$item->field] = $return ? $kind->former($item) : (string) $item->content;
            } elseif ($kind instanceof SectionKind) {
                $changes[$treeId]['versions'][(int) $item->object_id] = (int) ($return ? $item->before_id : $item->draft_id);
            } else {
                $changes[$treeId]['order'] = $return ? \skeeks\siteblocks\models\CmsSiteSectionOrder::findOne($item->before_id)?->ids() : SectionOrderKind::ids($item);
            }
        }
        $pages = [];
        foreach ($changes as $treeId => ['versions' => $versions, 'order' => $order, 'texts' => $texts]) {
            try {
                $now = PageSnapshot::now($this->sections->tree($treeId));
            } catch (ChangeError) {
                continue;
            }
            $after = new PageSnapshot($texts[PageView::FIELD] ?? $now->view, $texts['description_full'] ?? $now->text, $versions || $order !== null ? PageState::of($treeId, $versions, $order) : $now->state);
            $pages[$treeId] = [$now, $after, 'order' => $order, 'view' => $after->view !== $now->view, 'sections' => (bool) $versions];
        }

        return $pages;
    }

    /** С чем страницы набора выйти на сайт не могут. @param array<int, array> $pages @return list<string> */
    private function pageErrors(array $pages, bool $return): array
    {
        $errors = [];
        foreach ($pages as $treeId => $page) {
            [$now, $after] = $page;
            $title = $this->access->has('cms.tree.read') ? "раздел «{$this->sections->tree($treeId)->name}»" : "раздел #$treeId";
            $found = $page['sections'] ? $this->sections->errors($after->state) : [];
            if ($after->view === PageState::VIEW && !$after->state->sections) {
                $found[] = $return ? 'возврат уберёт все секции, а вид страницы останется прежним: верните и его, не перечисляя в except' : 'вид — секции, а ни одной секции на странице не будет. Добавьте их в этот же набор: cms_section_save или cms_section_split';
            }
            if (!$return && $after->view === PageState::VIEW && $after->text !== $now->text) {
                $found[] = 'в наборе есть новый description_full, а страница собрана из секций: посетитель его не увидит. Уберите этот предмет: remove_item';
            }
            if (!$return && $page['order'] !== null && (array_diff($page['order'], $after->state->ids()) || array_diff($after->state->ids(), $page['order']))) {
                $found[] = 'в порядке секций названы не все секции страницы. Задайте его заново: cms_section_order с этим набором';
            }
            if ($page['view']) {
                try {
                    PageView::assertName($after->view, $this->siteId);
                } catch (ChangeError $error) {
                    $found[] = $error->getMessage();
                }
            }
            array_push($errors, ...array_map(fn ($error) => "$title: $error", $found));
        }

        return $errors;
    }

    /** Страницы, где меняются секции или вид: их код судят целиком. @param array<int, array> $pages */
    private static function isWhole(array $page): bool
    {
        return $page['sections'] || $page['view'];
    }

    /** Предмет, код которого уже рассудила его страница. @param array<int, array> $pages */
    private function isJudged(CmsSiteChangeSetItem $item, array $pages): bool
    {
        return $item->object_type === Revisions::TREE && $item->field === 'description_full' && isset($pages[(int) $item->object_id]) && self::isWhole($pages[(int) $item->object_id]);
    }

    /** Черновик сравнивается с тем, что правят: скрипт, который уже стоял, правке рядом не мешает. */
    private function assertNoNewScript(CmsSiteChangeSetItem $item, ?string $before, ?string $after): void
    {
        // Из заголовка и описания берётся только текст: код там не выполняется.
        if (!in_array($item->field, SiteBlocks::META, true) && $added = Executable::added($before, $after, $item->field)) {
            // Кусок бывает из чужого текста рядом с правкой: он виден тому, кто вправе его читать.
            $this->access->assert(self::SCRIPT, 'в тексте появляется или меняется то, что выполняет код'.($this->canRead($item) ? ': '.mb_substr(mb_scrub($added[0]), 0, 120) : ''));
        }
    }

    /** До разбора: слишком большой текст незачем и читать. */
    private function assertSize(?string $text): void
    {
        if (strlen((string) $text) > $this->revisions->maxTextBytes) {
            throw new ChangeError('too_long', 'Текст больше '.intdiv($this->revisions->maxTextBytes, 1024).' КБ');
        }
    }

    /** @param CmsSiteChangeSetItem[] $items */
    private function assertScripts(array $items, bool $return): void
    {
        if ($this->access->has(self::SCRIPT)) {
            return;
        }
        $pages = $this->pages($items, $return);
        foreach ($pages as $treeId => $page) {
            if (self::isWhole($page) && ($added = PageSnapshot::added($page[0], $page[1]))) {
                $this->access->assert(self::SCRIPT, ($return ? 'возврат снова поставит на сайт' : 'набор добавляет или меняет').' скрипт'.($this->access->has('cms.tree.read') ? ", раздел «{$this->sections->tree($treeId)->name}»: ".mb_substr(mb_scrub($added[0]), 0, 120) : " в разделе #$treeId"));
            }
        }
        foreach ($items as $item) {
            if (!$this->isJudged($item, $pages) && $this->kind($item)->addedScripts($item, $return)) {
                $this->access->assert(self::SCRIPT, ($return ? 'возврат снова поставит на сайт' : 'набор добавляет или меняет').' скрипт: '.$this->label($item));
            }
        }
        if ($this->placeScripts($items, $return)) {
            $this->access->assert(self::SCRIPT, 'после '.($return ? 'возврата' : 'публикации').' на страницах, которые выводят шаблоны по местам, появится скрипт, которого там сейчас нет');
        }
    }

    /**
     * Скрипты, которые придут на страницы через места: шаблон без своего скрипта мог получить готовый фрагмент, а место — готовый шаблон.
     *
     * @param CmsSiteChangeSetItem[] $items
     * @return list<string>
     */
    private function placeScripts(array $items, bool $return): array
    {
        [$views, $places] = $this->pointers($items, $return);

        return $views || $places ? PlaceStore::added($this->blocks->views($this->siteId)->places()->scripts(), $this->blocks->withDrafts($views, $places)->views($this->siteId)->places()->scripts([], $this->areaTexts($items, $return))) : [];
    }

    /** Свой HTML шапки и подвала темы, каким он станет вместе с набором: его мог поменять этот же набор. @param CmsSiteChangeSetItem[] $items @return array<string, string> */
    private function areaTexts(array $items, bool $return): array
    {
        $themeId = (int) SiteTheme::of($this->siteId)->record?->id;
        $result = [];
        foreach ($items as $item) {
            if ($item->kind === 'text' && $item->object_type === Revisions::THEME && (int) $item->object_id === $themeId && in_array($item->field, ['header_custom_html', 'footer_custom_html'], true) && (!$return || !$this->kind($item)->isReturned($item))) {
                $result[$item->field] = $return ? $this->texts()->former($item) : (string) $item->content;
            }
        }

        return $result;
    }

    /**
     * Куда укажут шаблоны и места: после публикации — на черновики, после возврата — на прежнее. То, чего набор не менял, при возврате остаётся.
     *
     * @param CmsSiteChangeSetItem[] $items
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function pointers(array $items, bool $return): array
    {
        $result = ['view' => [], 'view_place' => []];
        foreach ($items as $item) {
            if (isset($result[$item->kind]) && (!$return || !$this->kind($item)->isReturned($item))) {
                $result[$item->kind][(int) $item->object_id] = (int) ($return ? $item->before_id : $item->draft_id);
            }
        }

        return array_values($result);
    }

    /** Есть ли в наборе скрипт, которого на сайте нет: такой просмотр идёт в песочнице. */
    public function hasNewScripts(CmsSiteChangeSet $set): bool
    {
        $pages = $this->pages($set->items, false);
        foreach ($pages as $page) {
            if (self::isWhole($page) && PageSnapshot::added($page[0], $page[1])) {
                return true;
            }
        }
        foreach ($set->items as $item) {
            if (!$this->isJudged($item, $pages) && $this->kind($item)->addedScripts($item)) {
                return true;
            }
        }

        return (bool) $this->placeScripts($set->items, false);
    }

    /**
     * Скрипты, которые на странице не появятся, и шрифты, которых тема не подключает. Без этого автор не узнает, почему их нет.
     *
     * @return list<string>
     */
    public function assetWarnings(CmsSiteChangeSet $set): array
    {
        $after = $this->after($set);
        $views = $after->views($this->siteId);
        $result = $sections = [];
        $codes = fn (string $html) => array_filter(array_map(fn ($tag) => $tag->attributes['view'] ?? null, SiteBlocks::tagsOf($html)));
        $shared = isset($after->shared()['js']) ? $views->scripts([SharedAssets::CODES['js']]) : [];
        $pages = [];
        foreach ($set->items as $item) {
            if ($item->kind === 'text' && in_array($item->object_type, [Revisions::TREE, Revisions::ELEMENT], true)) {
                $pages[$this->label($item)] = [$codes((string) $item->content), (string) $item->content];
            } elseif ($item->kind === 'view') {
                $code = CmsSiteView::find()->select('code')->andWhere(['id' => $item->object_id])->scalar();
                $pages[$this->label($item)] = [[$code], ''];
            }
        }
        foreach ($this->pages($set->items, false) as $treeId => [, $page]) {
            if ($page->isSectioned()) {
                $texts = $page->state->texts($page->state->ids(), ['html', 'js']);
                $name = "раздел «{$this->sections->tree($treeId)->name}»";
                $html = implode('', array_column($texts, 'html'));
                $pages[$name] = [$codes($html), $html];
                $sections[$name] = array_combine(array_map(fn ($id) => 'section:'.$page->state->sections[$id]['code'], array_keys($texts)), array_column($texts, 'js'));
            }
        }
        $output = $after->scriptOutput();
        foreach ($pages as $name => [$codes, $html]) {
            $text = PageScript::compose($shared + $views->scripts(array_values($codes)) + ($sections[$name] ?? []));
            if ($text === '') {
                continue;
            }
            $problem = $output ? SiteBlocks::overLimit($output, strlen($text), $html) : 'в настройке scriptOutput сайта указан неверный класс';
            $problem and $result[] = "$name: скрипты на странице не появятся — $problem";
        }
        foreach ($set->items as $item) {
            if ($item->object_type === Revisions::THEME && in_array($item->field, ['font_headers', 'font_texts'], true) && (string) $item->content !== '') {
                $theme = \skeeks\cms\models\CmsTheme::findOne($item->object_id)?->objectTheme;
                $theme && !Palette::isFontLoaded((string) $item->content, $theme) and $result[] = $this->label($item).": шрифт «{$item->content}» тема не подключает (font_css), у посетителя будет запасной";
            }
        }

        return $result;
    }

    private function putText(CmsSiteChangeSetItem $item, ?string $text, string $live, string $request): void
    {
        if ($text !== null && !mb_check_encoding($text, 'UTF-8')) {
            throw new ChangeError('encoding', 'Текст не в UTF-8');
        }
        if ($item->isNewRecord) {
            $item->base_state = $live;
        }
        $item->content = $text;
        $item->request_hash = $request;
        $item->client = $this->client;
        $this->save($item);
    }

    /** Состояние черновика текста: передаётся как revision со следующей правкой куска. */
    public static function draftRevision(CmsSiteChangeSetItem $item): string
    {
        return 'draft-'.($item->content === null ? 'none' : substr(hash('sha256', $item->content), 0, 16));
    }

    // ---------- проверка ----------

    /** @return array<int, int> номер шаблона => редакция из набора */
    public function drafts(CmsSiteChangeSet $set): array
    {
        $drafts = [];
        foreach ($set->items as $item) {
            $item->kind === 'view' and $drafts[(int) $item->object_id] = (int) $item->draft_id;
        }

        return $drafts;
    }

    /** @return array<int, int> место => запись его истории из набора */
    public function placeDrafts(CmsSiteChangeSet $set): array
    {
        return $this->pointers($set->items, false)[1];
    }

    /** Сайт, каким он станет с этим набором: шаблоны и места вместе. */
    public function after(CmsSiteChangeSet $set): SiteBlocks
    {
        return $this->blocks->withDrafts($this->drafts($set), $this->placeDrafts($set));
    }

    /** @return list<array{item: int, title: string, author: string}> что на сайте изменили с начала черновика */
    public function conflicts(CmsSiteChangeSet $set): array
    {
        $result = [];
        foreach ($set->items as $item) {
            $kind = $this->kind($item);
            try {
                if (!$kind->isBase($item) && !$kind->isDraft($item)) {
                    $result[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'author' => $this->canRead($item) ? $kind->author($item) : 'изменён на сайте'];
                }
            } catch (ChangeError $error) {
                $result[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'author' => $this->canRead($item) ? $error->getMessage() : 'на сайте его уже нет'];
            }
        }

        return $result;
    }

    /**
     * Шаблоны и фрагменты, какими они станут все вместе: порядок предметов ничего не решает.
     *
     * @param array<int, int> $drafts номер шаблона => редакция, 0 — снимается с публикации
     * @param array<int, int> $places место => запись истории
     * @return list<array{code: string, issue: Issue}|string>
     */
    private function viewErrors(array $drafts, array $places): array
    {
        $errors = [];
        if (!$drafts) {
            return $errors;
        }
        $after = $this->blocks->withDrafts($drafts, $places)->views($this->siteId);
        $versions = CmsSiteViewVersion::find()->andWhere(['id' => array_values(array_filter($drafts))])->indexBy('id')->all();
        foreach (CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'id' => array_keys($drafts)])->all() as $view) {
            $version = $versions[$drafts[(int) $view->id]] ?? null;
            foreach ($version ? $after->check($view, $version) : [] as $issue) {
                $errors[] = ['code' => $view->code, 'issue' => $issue];
            }
        }

        return [...$errors, ...$this->blocks->views($this->siteId)->broken($drafts)];
    }

    /**
     * Назначения, которые на сайт выйти не могут: шаблон не опубликован и в наборе его нет, это товары, поля другого вида содержимого.
     *
     * @param array<int, int> $views
     * @param array<int, int> $places место => запись истории
     * @return list<string>
     */
    private function placeErrors(array $views, array $places): array
    {
        $errors = [];
        $after = $places ? $this->blocks->withDrafts($views, $places)->views($this->siteId)->places() : null;
        foreach ($places as $placeId => $versionId) {
            try {
                $place = $after->byId($placeId);
                $version = $versionId ? $after->version($place, $versionId) : null;
                if ($version?->is_active) {
                    $view = CmsSiteView::findOne((int) $version->cms_site_view_id) ?? throw new BlockError('view.unknown', 'шаблона уже нет');
                    // Шаблон из набора проверит сам набор, вместе с видами содержимого его мест.
                    $after->assertPlaceable($place, $view, !isset($views[(int) $view->id]));
                }
            } catch (BlockError $error) {
                $errors[] = $this->access->has('cms.view.read') ? (isset($place) ? 'место «'.PlaceStore::title($place).'»: ' : '').$error->getMessage() : 'место шаблона назначить нельзя, причину можно прочитать с правом cms.view.read';
            }
        }

        return $errors;
    }

    /** @param list<array{code: string, issue: Issue}|string> $errors @return list<string> */
    private function lines(array $errors): array
    {
        if (!$this->access->has('cms.view.read')) {
            return ['ошибок: '.count($errors).', прочитать их можно с правом cms.view.read'];
        }

        return array_map(fn ($error) => is_string($error) ? $error : "«{$error['code']}» — {$error['issue']}", $errors);
    }

    /** @return array{conflicts: list<array>, errors: list<array{code: string, issue: Issue}|string>, warnings: list<string>} */
    public function validate(CmsSiteChangeSet $set): array
    {
        $this->assertRights($set->items, 'read');
        [$drafts, $places] = $this->pointers($set->items, false);
        $after = $this->after($set);
        $warnings = $this->placeWarnings($set, $after);
        foreach ($set->items as $item) {
            if ($item->kind !== 'section') { // о секциях скажет их страница
                foreach ($this->kind($item)->trusted($item) as $field => $text) {
                    foreach ($after->checkText($text, $field) as $issue) {
                        $warnings[] = $this->kind($item)->title($item).' — '.$issue;
                    }
                }
                foreach ($item->kind === 'text' ? $this->texts()->meta($item, $after)['warnings'] : [] as $issue) {
                    $warnings[] = $this->kind($item)->title($item).' — '.$issue;
                }
            }
        }
        $pages = $this->pages($set->items, false);
        foreach ($pages as $treeId => $page) {
            if ($page['sections'] || $page['order'] !== null || $page['view'] && $page[1]->isSectioned()) {
                foreach ($this->sections->warnings($page[1]->state, $after) as $warning) {
                    $warnings[] = "раздел «{$this->sections->tree($treeId)->name}»: $warning";
                }
                if ($page[1]->isSectioned()) {
                    // Родительская страница в этом же наборе переходит на секции: тексты подразделов она больше не выводит.
                    $tree = $this->sections->tree($treeId);
                    $parent = $pages[(int) $tree->pid][1] ?? null;
                    $parent && $parent->isSectioned() or array_push($warnings, ...$this->sections->leaks($tree));
                }
            }
        }

        $overflow = $this->texts()->overflow($set->items);
        array_push($warnings, ...$this->assetWarnings($set));

        return ['conflicts' => $this->conflicts($set), 'errors' => [...($overflow ? [$overflow] : []), ...$this->textErrors($set, $after), ...$this->pageErrors($pages, false), ...$this->placeErrors($drafts, $places), ...$this->viewErrors($drafts, $places)], 'warnings' => $warnings];
    }

    /** Блоки, с которыми тексты набора на сайт выйти не могут: форма внутри формы. @return list<string> */
    private function textErrors(CmsSiteChangeSet $set, SiteBlocks $after): array
    {
        $errors = [];
        foreach ($set->items as $item) {
            foreach ($item->kind === 'section' ? [] : $this->kind($item)->trusted($item) as $field => $text) {
                foreach ($after->textErrors($text, $field) as $issue) {
                    $errors[] = $this->label($item).($this->canRead($item) ? ' — '.$issue : ': форма внутри формы');
                }
            }
            foreach ($item->kind === 'text' ? $this->texts()->meta($item, $after)['errors'] : [] as $issue) {
                $errors[] = $this->label($item).($this->canRead($item) ? ' — '.$issue : ': ошибка в блоке');
            }
        }

        return $errors;
    }

    /** Что с местами и шаблонами страниц не так, хотя выйти на сайт это может. @return list<string> */
    private function placeWarnings(CmsSiteChangeSet $set, SiteBlocks $after): array
    {
        $views = $after->views($this->siteId);
        $result = array_values($views->places()->idle());
        foreach ($set->items as $item) {
            if ($item->kind === 'view_place') {
                $place = $this->kind($item)->place($item);
                $content = PlaceStore::contentOf($place);
                $area = PlaceStore::areaOf($place);
                $list = PlaceStore::listOf($place);
                $page = PlaceStore::pageOf($place);
                $insert = PlaceStore::insertOf($place);
                if ($this->kind($item)->draft($item)->is_active) {
                    array_push($result, ...match (true) {
                        $insert !== null => $views->places()->insertWarnings($insert),
                        $area !== null => $views->areaWarnings($area),
                        $list !== null => $views->places()->listWarnings($list),
                        $content !== null => $views->pageWarnings((string) $content),
                        $page !== null => $views->places()->recordWarnings($place),
                        default => [],
                    });
                }
            } elseif ($item->kind === 'view') {
                $view = $this->kind($item)->view($item);
                foreach ($views->advice($view, $this->kind($item)->draft($item)) as $issue) {
                    $result[] = "«{$view->code}» — {$issue->message}";
                }
                if ($view->purpose === 'insert' && !array_filter($views->places()->all(), fn ($row) => $row['on'] && $row['view']['id'] === (int) $view->id)) {
                    $result[] = "Вставка «{$view->code}» никуда не поставлена, поэтому на сайте её не будет: cms_view_place_set с её местом и этим же набором";
                }
                if (isset(PlaceStore::AREAS[$view->purpose]) && !array_filter($views->places()->all(), fn ($row) => $row['on'] && $row['view']['id'] === (int) $view->id)) {
                    $result[] = "«{$view->code}» никуда не назначен, поэтому на сайте его не будет: cms_view_place_set с place={$view->purpose} и этим же набором";
                }
            }
        }

        return array_values(array_unique($result));
    }

    /** Предпросмотр покажет то же, что выйдет после публикации, — если это помещается в базу. */
    public function assertFits(CmsSiteChangeSet $set): void
    {
        if ($overflow = $this->texts()->overflow($set->items)) {
            throw new ChangeError('too_long', $overflow);
        }
    }

    // ---------- публикация и возврат ----------

    /**
     * @param int $state состояние набора, которое видел тот, кто публикует
     * @return array{0: CmsSiteChangeSet, 1: bool} набор и «уже опубликован этим же вызовом»
     */
    public function publish(int $setId, int $state): array
    {
        $set = $this->find($setId);
        if ($set->status === CmsSiteChangeSet::PUBLISHED && (int) $set->draft_state === $state) {
            return [$set, true];
        }
        $this->open($set);
        if (!$set->items) {
            throw new ChangeError('empty', "В наборе «{$set->name}» ничего нет");
        }
        $this->assertRights($set->items, 'write');
        $this->assertAlive($set->items, 'Набор не опубликован. Уберите их из набора: cms_change_set_save с remove_item');
        $set = $this->together($set, $set->items, $state, function (CmsSiteChangeSet $set) {
            $this->open($set);
            $this->assertRights($set->items, 'write');
            if ($conflicts = $this->conflicts($set)) {
                throw new ChangeError('conflict', "Набор «{$set->name}» не опубликован: на сайте уже изменили то, что в нём меняется. Сайт остался прежним. Посмотрите отличия через cms_change_set_diff, затем уберите предмет из набора или подтвердите его через cms_change_set_save (accept)",
                    array_map(fn ($conflict) => "{$conflict['title']}: {$conflict['author']}", $conflicts));
            }
            [$views, $places] = $this->pointers($set->items, false);
            if ($errors = $this->viewErrors($views, $places)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не опубликован, сайт остался прежним. Ошибки в шаблонах", $this->lines($errors));
            }
            if ($errors = $this->textErrors($set, $this->blocks->withDrafts($views, $places))) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не опубликован, сайт остался прежним", $errors);
            }
            if ($errors = $this->placeErrors($views, $places)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не опубликован, сайт остался прежним", $errors);
            }
            if ($errors = $this->pageErrors($this->pages($set->items, false), false)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не опубликован, сайт остался прежним", $errors);
            }
            // Под теми же замками, что и состояние: сравнивается то, что на сайте в эту минуту.
            $this->assertScripts($set->items, false);
            PageView::trusted(function () use ($set) {
                foreach ($this->ordered($set->items) as $item) {
                    $this->kind($item)->publish($item);
                    $this->save($item);
                }
            });
            $set->status = CmsSiteChangeSet::PUBLISHED;
            $set->published_at = time();
            $set->published_by = $this->userId();
        });

        return [$set, false];
    }

    /**
     * Возврат всего набора. Меняли после публикации — сначала список; продолжить можно только с тем состоянием, которое в нём показано.
     *
     * @param list<int> $except предметы, которые остаются как есть: их ручную правку сохраняют
     * @param string|null $state состояние из ответа со списком
     * @return array{set: CmsSiteChangeSet, returned: bool, later: list<array{item: int, title: string, changes: list<string>}>, warnings: list<string>, state: string}
     */
    public function revert(int $setId, array $except = [], ?string $state = null, bool $confirm = false): array
    {
        $set = $this->find($setId);
        if ($set->status === CmsSiteChangeSet::RETURNED) {
            return ['set' => $set, 'returned' => true, 'later' => [], 'warnings' => [], 'state' => ''];
        }
        if ($set->status !== CmsSiteChangeSet::PUBLISHED) {
            throw new ChangeError('not_published', "Набор «{$set->name}» не опубликован, возвращать нечего");
        }
        foreach ($except as $id) {
            $this->item($set, $id);
        }
        $this->assertRights($set->items, 'write');
        $answer = null;
        $returning = fn (CmsSiteChangeSet $set) => array_values(array_filter($set->items, fn ($item) => !in_array((int) $item->id, $except, true)));
        // Удалённое вернуть нельзя, но и остальному набору оно не мешает: его называют в except.
        $this->assertAlive($returning($set), 'Ничего не возвращено. Чтобы вернуть остальное, перечислите их в except');
        $set = $this->together($set, $returning($set), null, function (CmsSiteChangeSet $set) use ($except, $returning, $state, $confirm, &$answer) {
            if ($set->status !== CmsSiteChangeSet::PUBLISHED) {
                throw new ChangeError('stale', "Набор «{$set->name}» за это время уже вернули");
            }
            $this->assertRights($set->items, 'write');
            $items = $returning($set);
            $later = $states = [];
            foreach ($items as $item) {
                $kind = $this->kind($item);
                $states[] = [(int) $item->id, $kind->state($item)];
                if (!$kind->isReturned($item)) {
                    $changes = $kind->later($item);
                    $changes and $later[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'changes' => $this->canRead($item) ? $changes : ['изменён после публикации']];
                }
            }
            $now = substr(hash('sha256', serialize([$set->id, $except, $states])), 0, 32);
            [$drafts, $places] = $this->pointers($items, true);
            $warnings = $this->left($drafts, $places, $items);
            $answer = ['returned' => false, 'later' => $later, 'warnings' => $warnings, 'state' => $now];
            if (($later || $warnings) && !($confirm && $state === $now)) {
                return false;
            }
            if ($state !== null && $state !== $now) {
                throw new ChangeError('stale', 'Сайт с тех пор изменился ещё раз. Ничего не возвращено: повторите без confirm и посмотрите список заново');
            }
            if ($errors = $this->viewErrors($drafts, $places)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не возвращён, сайт остался прежним. С прежними редакциями сломались бы шаблоны", $this->lines($errors));
            }
            if ($errors = $this->pageErrors($this->pages($items, true), true)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не возвращён, сайт остался прежним", $errors);
            }
            $this->assertScripts($items, true);
            PageView::trusted(function () use ($items) {
                foreach ($this->ordered($items) as $item) {
                    if (!$this->kind($item)->isReturned($item)) {
                        $this->kind($item)->revert($item);
                    }
                    $item->returned_at = time();
                    $this->save($item);
                }
            });
            $set->status = CmsSiteChangeSet::RETURNED;
            $set->returned_at = time();
            $set->returned_by = $this->userId();
            $answer['returned'] = true;

            return true;
        });

        return ['set' => $set] + $answer;
    }

    /**
     * Шаблоны, которых до набора не было: возврат снимет их с сайта, и блоки на страницах вне набора покажут запасной текст.
     *
     * @param array<int, int> $drafts
     * @param array<int, int> $places
     * @param list<CmsSiteChangeSetItem> $items
     * @return list<string>
     */
    private function left(array $drafts, array $places, array $items): array
    {
        $gone = array_keys(array_filter($drafts, fn ($version) => $version === 0));
        // Места, которые этот возврат оставит без страницы; те, что стоят так и сейчас, предупреждения не требуют.
        $idle = $drafts || $places ? array_diff_key($this->blocks->withDrafts($drafts, $places)->views($this->siteId)->places()->idle(), $this->blocks->views($this->siteId)->places()->idle()) : [];
        $result = $this->access->has('cms.view.read') ? array_values($idle) : array_map(fn () => 'одно из мест останется без своего шаблона, там будет то, что выводит тема: название места видно с правом cms.view.read', array_values($idle));
        foreach ($gone ? CmsSiteView::find()->andWhere(['id' => $gone, 'purpose' => 'card'])->all() : [] as $view) {
            foreach ((new Usage($this->blocks, $this->siteId))->texts([$view]) as $place) {
                $inside = array_filter($items, fn ($item) => $item->kind !== 'view' && [$item->object_type, (int) $item->object_id, $item->kind === 'section' ? 'html' : $item->field] === [$place['object'], $place['id'], $place['field']]);
                $inside or $result[] = ($this->access->has('cms.view.read') ? "шаблон «{$view->code}»" : 'шаблон из набора (его код виден с правом cms.view.read)')." снимется с сайта, а он стоит вне набора: ".($this->access->has($place['object'] === SectionKind::TYPE ? 'cms.tree.read' : TextKind::rightOf($place['object'], 'read')) ? "{$place['title']}, {$place['field']}" : 'на странице, читать которую у вас нет права');
            }
        }

        return $result;
    }

    /**
     * Общая транзакция: замки всех текстов, строка набора, строки шаблонов — и только потом чтение.
     *
     * @param CmsSiteChangeSetItem[] $items предметы, которые меняются: только их замки и берутся
     * @param callable(CmsSiteChangeSet): mixed $change false — ничего не изменено
     */
    private function together(CmsSiteChangeSet $set, array $items, ?int $state, callable $change): CmsSiteChangeSet
    {
        $records = [];
        foreach ($items as $item) {
            array_push($records, ...$this->kind($item)->records($item));
        }
        $seen = (int) $set->draft_state;
        $changed = false;
        $set = $this->revisions->together($records, function () use ($set, $state, $seen, $change, &$changed) {
            $set = $this->locked((int) $set->id);
            if ($state !== null && (int) $set->draft_state !== $state || (int) $set->draft_state !== $seen) {
                throw $this->stale($set);
            }
            $this->blocks->views($this->siteId)->lock();
            $changed = $change($set) !== false;
            $changed and $this->save($set);

            return $set;
        });
        if ($changed) {
            // Кеш сайта — после завершения: до него другие ещё читали прежнее.
            $this->blocks->views($this->siteId)->forget();
            \Yii::$app->skeeks->site && TagDependency::invalidate(\Yii::$app->cache, \Yii::$app->skeeks->site->cacheTag);
        }

        return $set;
    }

    /** Порядок записи не зависит от порядка добавления. @param CmsSiteChangeSetItem[] $items @return CmsSiteChangeSetItem[] */
    private function ordered(array $items): array
    {
        usort($items, fn ($a, $b) => [$a->kind, $a->object_type, (int) $a->object_id, $a->field] <=> [$b->kind, $b->object_type, (int) $b->object_id, $b->field]);

        return $items;
    }

    // ---------- внутреннее ----------

    /** Правка набора под замком его строки. @param callable(CmsSiteChangeSet): bool $change меняется ли что-нибудь */
    private function change(int $setId, ?int $state, callable $change): CmsSiteChangeSet
    {
        try {
            return $this->db->transaction(function () use ($setId, $state, $change) {
                $set = $this->locked($setId);
                $this->open($set);
                if ($state !== null && (int) $set->draft_state !== $state) {
                    throw $this->stale($set);
                }
                if ($change($set)) {
                    $set->draft_state = (int) $set->draft_state + 1;
                    $this->save($set);
                }

                return $set;
            });
        } catch (\yii\db\Exception $error) {
            throw in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1205, 1213], true) ? new ChangeError('busy', 'Набор сейчас меняют. Ничего не изменено, повторите через несколько секунд') : $error;
        }
    }

    private function locked(int $setId): CmsSiteChangeSet
    {
        return CmsSiteChangeSet::findBySql('SELECT * FROM '.CmsSiteChangeSet::tableName().' WHERE [[id]] = :id AND [[cms_site_id]] = :site FOR UPDATE', [':id' => $setId, ':site' => $this->siteId])->one()
            ?? throw new ChangeError('no_set', "Набора #$setId на этом сайте нет");
    }

    private function open(CmsSiteChangeSet $set): void
    {
        if ($set->status !== CmsSiteChangeSet::OPEN) {
            throw new ChangeError('not_open', "Набор «{$set->name}» ".CmsSiteChangeSet::STATUSES[$set->status].', менять его нельзя. Создайте новый: cms_change_set_save с name');
        }
    }

    private function stale(CmsSiteChangeSet $set): ChangeError
    {
        $last = CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set->id])->orderBy(['updated_at' => SORT_DESC, 'id' => SORT_DESC])->limit(1)->one();

        return new ChangeError('stale', "Набор «{$set->name}» изменили после того, как вы его прочитали".($last ? ': '.$this->label($last).($last->client !== '' && $this->canRead($last) ? ", {$last->client}" : '') : '')
            .". Ничего не изменено. Прочитайте его через cms_change_set_diff, сейчас состояние {$set->draft_state}");
    }

    private function item(CmsSiteChangeSet $set, int $id): CmsSiteChangeSetItem
    {
        foreach ($set->items as $item) {
            if ((int) $item->id === $id) {
                return $item;
            }
        }
        throw new ChangeError('no_item', "Предмета #$id в наборе «{$set->name}» нет");
    }

    private function itemOf(CmsSiteChangeSet $set, string $kind, string $type, int $id, string $field): CmsSiteChangeSetItem
    {
        $key = ['cms_site_change_set_id' => $set->id, 'kind' => $kind, 'object_type' => $type, 'object_id' => $id, 'field' => $field];
        $item = CmsSiteChangeSetItem::find()->andWhere($key)->one();
        if (!$item && CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set->id])->count() >= self::MAX_ITEMS) {
            throw new ChangeError('limit', 'В наборе не больше '.self::MAX_ITEMS.' предметов');
        }

        return $item ?? new CmsSiteChangeSetItem($key);
    }

    /** @param CmsSiteChangeSetItem[] $items */
    public function assertRights(array $items, string $action): void
    {
        foreach ($items as $item) {
            $this->assertRight($item, $action);
        }
    }

    public function assertRight(CmsSiteChangeSetItem $item, string $action): void
    {
        $this->access->assert($this->kind($item)->right($item, $action), "оно нужно предмету набора #{$item->id}");
    }

    /** Название предмета тому, кто вправе его читать; остальным — только его номер в наборе. */
    private function label(CmsSiteChangeSetItem $item): string
    {
        return $this->canRead($item) ? $this->kind($item)->title($item) : "предмет #{$item->id} (чтобы его назвать, нужно право ".$this->kind($item)->right($item, 'read').')';
    }

    /** @param CmsSiteChangeSetItem[] $items */
    private function assertAlive(array $items, string $advice): void
    {
        $gone = [];
        foreach ($items as $item) {
            try {
                $this->kind($item)->state($item);
            } catch (ChangeError $error) {
                if ($error->reason !== 'gone') {
                    throw $error;
                }
                $gone[] = "item {$item->id}: ".$this->label($item);
            }
        }
        if ($gone) {
            throw new ChangeError('gone', "Этого на сайте уже нет. $advice", $gone);
        }
    }

    public function canRead(CmsSiteChangeSetItem $item): bool
    {
        return $this->access->has($this->kind($item)->right($item, 'read'));
    }

    private function userId(): ?int
    {
        return \Yii::$app->has('user') && !\Yii::$app->user->isGuest ? (int) \Yii::$app->user->id : null;
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new ChangeError('not_valid', implode(' ', $record->getFirstErrors()));
        }
    }

    /**
     * Редакции истории, к которым набор ещё может вернуть сайт: пределы истории их не трогают (Revisions::$keepers).
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function keep(array $ids): array
    {
        $rows = (new Query)->select(['i.before_id', 'i.after_id'])->from(['i' => CmsSiteChangeSetItem::tableName()])->innerJoin(['s' => CmsSiteChangeSet::tableName()], 's.id = i.cms_site_change_set_id')
            ->andWhere(['s.status' => CmsSiteChangeSet::PUBLISHED, 'i.kind' => 'text'])->andWhere(['or', ['i.before_id' => $ids], ['i.after_id' => $ids]])->all(CmsSiteChangeSet::getDb());

        return array_values(array_unique(array_map('intval', array_filter(array_merge(array_column($rows, 'before_id'), array_column($rows, 'after_id'))))));
    }
}
