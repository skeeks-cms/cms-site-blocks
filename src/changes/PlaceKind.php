<?php
namespace skeeks\siteblocks\changes;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewPlaceVersion;
use skeeks\siteblocks\preview\Drafts;
use skeeks\siteblocks\services\PlaceStore;

/** Место шаблона: на сайте меняется указатель на запись его истории. Подходит ли шаблон и какие скрипты появятся, судит ChangeSets по всему набору. */
final class PlaceKind implements ItemKind
{
    public const TYPE = 'cms_site_view_place';
    /** Состояние места, которого на сайте ещё не было. */
    public const NEW = 'none';

    public function __construct(private readonly PlaceStore $places) {}

    public function right(CmsSiteChangeSetItem $item, string $action): string
    {
        return "cms.view.$action";
    }

    public function place(CmsSiteChangeSetItem $item): CmsSiteViewPlace
    {
        try {
            return $this->places->byId((int) $item->object_id);
        } catch (BlockError) {
            throw new ChangeError('gone', "Места #{$item->object_id} на этом сайте уже нет");
        }
    }

    public function draft(CmsSiteChangeSetItem $item): CmsSiteViewPlaceVersion
    {
        try {
            $version = $this->places->version($this->place($item), (int) $item->draft_id);
        } catch (BlockError $error) {
            throw new ChangeError('gone', $error->getMessage());
        }

        return $version->cms_site_view_id ? $version : throw new ChangeError('gone', PlaceStore::title($this->place($item)).': шаблона, который назначает набор, уже нет');
    }

    public function title(CmsSiteChangeSetItem $item): string
    {
        try {
            return 'место «'.PlaceStore::title($this->place($item)).'»';
        } catch (ChangeError) {
            return "место #{$item->object_id} (удалено)";
        }
    }

    private static function code(?int $viewId, bool $active): ?string
    {
        return $active ? (string) CmsSiteView::find()->select('code')->andWhere(['id' => $viewId])->scalar() : null;
    }

    public function describe(CmsSiteChangeSetItem $item): array
    {
        $place = $this->place($item);
        $draft = $this->draft($item);

        return ['view' => self::code((int) $draft->cms_site_view_id, (bool) $draft->is_active), 'is_active' => (bool) $draft->is_active, 'published_view' => self::code((int) $place->cms_site_view_id, (bool) $place->is_active), 'revision' => self::draftRevision($item)]
            + (PlaceStore::insertOf($place) === null ? [] : ['options' => $this->options($draft), 'published_options' => $place->is_active ? $this->options($place) : null]);
    }

    /** Порядок и условия вставки словами API. */
    private function options(CmsSiteViewPlace|CmsSiteViewPlaceVersion $record): array
    {
        return \skeeks\siteblocks\services\InsertOptions::read(PlaceStore::optionsOf($record))->describe(\Yii::$app->get('siteBlocks')->insertPlaces(), $this->places->context())[0];
    }

    /** Состояние черновика: передаётся как revision со следующей правкой этого места в том же наборе. */
    public static function draftRevision(CmsSiteChangeSetItem $item): string
    {
        return "draft-{$item->draft_id}";
    }

    public function records(CmsSiteChangeSetItem $item): array
    {
        return [];
    }

    public function state(CmsSiteChangeSetItem $item): string
    {
        return PlaceStore::revision($this->place($item)) ?: self::NEW;
    }

    public function isBase(CmsSiteChangeSetItem $item): bool
    {
        return $this->state($item) === $item->base_state;
    }

    /** Место, которого на сайте не было, и черновик «выключить» — одно и то же. */
    public function isDraft(CmsSiteChangeSetItem $item): bool
    {
        $place = $this->place($item);
        $draft = $this->draft($item);

        return $draft->is_active ? $place->is_active && (int) $place->cms_site_view_id === (int) $draft->cms_site_view_id && PlaceStore::optionsOf($place) === PlaceStore::optionsOf($draft) : !$place->is_active;
    }

    public function author(CmsSiteChangeSetItem $item): string
    {
        return $this->places->author($this->place($item));
    }

    public function publish(CmsSiteChangeSetItem $item): void
    {
        if ($this->isDraft($item)) {
            $item->before_id = $item->after_id = null;

            return;
        }
        $place = $this->place($item);
        $item->before_id = $place->current_version_id;
        $item->after_id = $item->draft_id;
        $this->places->point($place, (int) $item->draft_id);
    }

    public function later(CmsSiteChangeSetItem $item): array
    {
        return !$item->after_id || (int) $this->place($item)->current_version_id === (int) $item->after_id ? [] : [$this->author($item)];
    }

    public function isReturned(CmsSiteChangeSetItem $item): bool
    {
        return !$item->after_id || (int) $this->place($item)->current_version_id === (int) $item->before_id;
    }

    public function revert(CmsSiteChangeSetItem $item): void
    {
        try {
            $this->places->point($this->place($item), $item->before_id ? (int) $item->before_id : null);
        } catch (BlockError $error) {
            throw new ChangeError('gone', $error->getMessage().'. Ничего не возвращено. Чтобы вернуть остальное, назовите место в except');
        }
    }

    public function texts(CmsSiteChangeSetItem $item): array
    {
        $place = $this->place($item);
        $draft = $this->draft($item);

        return ['published' => ['view' => self::code((int) $place->cms_site_view_id, (bool) $place->is_active) ?? ''], 'draft' => ['view' => self::code((int) $draft->cms_site_view_id, (bool) $draft->is_active) ?? '']];
    }

    /** Скрипт приносит не место, а то, что за ним: ChangeSets::placeScripts() сравнивает все места до и после. */
    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array
    {
        return [];
    }

    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void
    {
        $drafts->places[(int) $item->object_id] = (int) $item->draft_id;
    }

    public function trusted(CmsSiteChangeSetItem $item): array
    {
        return [];
    }

    public function page(CmsSiteChangeSetItem $item): ?array
    {
        return null;
    }
}
