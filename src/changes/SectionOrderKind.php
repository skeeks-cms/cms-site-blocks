<?php
namespace skeeks\siteblocks\changes;

use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionOrder;
use skeeks\siteblocks\preview\Drafts;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;
use skeeks\siteblocks\services\ViewStore;

/** Порядок секций страницы: черновик — весь список номеров. Публикуется и возвращается после самих секций (ChangeSets::ordered()). */
final class SectionOrderKind implements ItemKind
{
    public const TYPE = 'cms_tree';

    public function __construct(private readonly SectionStore $sections) {}

    public function right(CmsSiteChangeSetItem $item, string $action): string
    {
        return "cms.tree.$action";
    }

    /** @return list<int> */
    public static function ids(CmsSiteChangeSetItem $item): array
    {
        return array_map('intval', array_filter(explode(',', (string) $item->content)));
    }

    public function title(CmsSiteChangeSetItem $item): string
    {
        try {
            return 'порядок секций, раздел «'.$this->sections->tree((int) $item->object_id)->name.'»';
        } catch (ChangeError) {
            return "порядок секций, раздел «удалён» (#{$item->object_id})";
        }
    }

    public function describe(CmsSiteChangeSetItem $item): array
    {
        return ['tree_id' => (int) $item->object_id, 'codes' => self::codes(self::ids($item)), 'revision' => self::draftRevision($item)];
    }

    public static function draftRevision(CmsSiteChangeSetItem $item): string
    {
        return 'draft-'.PageState::orderPrint(self::ids($item));
    }

    /** @param list<int> $ids @return list<string> */
    private static function codes(array $ids): array
    {
        $codes = CmsSiteSection::find()->select(['code', 'id'])->andWhere(['id' => $ids])->indexBy('id')->column();

        return array_values(array_filter(array_map(fn ($id) => $codes[$id] ?? null, $ids)));
    }

    public function records(CmsSiteChangeSetItem $item): array
    {
        return [$this->sections->tree((int) $item->object_id)];
    }

    private function now(CmsSiteChangeSetItem $item): PageState
    {
        return PageState::of((int) $this->sections->tree((int) $item->object_id)->id);
    }

    public function state(CmsSiteChangeSetItem $item): string
    {
        return $this->now($item)->orderState();
    }

    public function isBase(CmsSiteChangeSetItem $item): bool
    {
        return $this->state($item) === $item->base_state;
    }

    public function isDraft(CmsSiteChangeSetItem $item): bool
    {
        return $this->now($item)->ids() === self::ids($item);
    }

    private static function last(int $treeId): ?CmsSiteSectionOrder
    {
        return CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $treeId])->orderBy(['id' => SORT_DESC])->limit(1)->one();
    }

    public function author(CmsSiteChangeSetItem $item): string
    {
        $last = self::last((int) $item->object_id);

        return $last ? trim('секции переставлены'.ViewStore::author($last->created_at, $last->created_by).($last->client !== '' ? ", {$last->client}" : '').' или их состав изменился') : 'состав секций на сайте изменился';
    }

    /** Секции набора уже на сайте: список обязан назвать все, что есть на странице. */
    public function publish(CmsSiteChangeSetItem $item): void
    {
        $treeId = (int) $item->object_id;
        $state = PageState::of($treeId);
        $ids = self::ids($item);
        if (array_diff($ids, $state->ids()) || array_diff($state->ids(), $ids)) {
            throw new ChangeError('order', $this->title($item).': в списке не те секции, что на странице после публикации. Задайте порядок заново через cms_section_order с этим набором');
        }
        $before = self::last($treeId);
        if ($before && $before->ids() === $ids) {
            return;
        }
        $before ??= $this->sections->order($treeId, $state->ids());
        $item->before_id = $before->id;
        $item->after_id = $this->sections->order($treeId, $ids)->id;
    }

    public function later(CmsSiteChangeSetItem $item): array
    {
        $after = $item->after_id ? CmsSiteSectionOrder::findOne($item->after_id) : null;
        if (!$after) {
            return [];
        }
        $last = self::last((int) $item->object_id);

        return (int) $last->id === (int) $after->id && !array_diff($this->now($item)->ids(), $after->ids()) ? [] : [$this->author($item)];
    }

    public function isReturned(CmsSiteChangeSetItem $item): bool
    {
        return !$item->after_id || self::last((int) $item->object_id)?->ids() === $this->before($item);
    }

    /** @return list<int> */
    private function before(CmsSiteChangeSetItem $item): array
    {
        return CmsSiteSectionOrder::findOne($item->before_id)?->ids() ?? [];
    }

    public function revert(CmsSiteChangeSetItem $item): void
    {
        $this->sections->order((int) $item->object_id, $this->before($item));
    }

    public function texts(CmsSiteChangeSetItem $item): array
    {
        return ['published' => ['codes' => implode("\n", $this->now($item)->codes())], 'draft' => ['codes' => implode("\n", self::codes(self::ids($item)))]];
    }

    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array
    {
        return [];
    }

    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void
    {
        $drafts->orders[(int) $item->object_id] = self::ids($item);
    }

    public function trusted(CmsSiteChangeSetItem $item): array
    {
        return [];
    }

    public function page(CmsSiteChangeSetItem $item): ?array
    {
        return ['cms_tree', (int) $item->object_id];
    }
}
