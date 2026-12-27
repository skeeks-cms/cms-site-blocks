<?php
namespace skeeks\siteblocks\changes;

use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\theme\SharedAssets;
use skeeks\siteblocks\preview\Drafts;

/** Шаблон или фрагмент: на сайте меняется только указатель на редакцию. Проверку всех редакций вместе делает ChangeSets. */
final class ViewKind implements ItemKind
{
    public const TYPE = 'cms_site_view';

    public function __construct(private readonly ViewStore $views) {}

    public function right(CmsSiteChangeSetItem $item, string $action): string
    {
        return "cms.view.$action";
    }

    public function view(CmsSiteChangeSetItem $item): CmsSiteView
    {
        return CmsSiteView::find()->andWhere(['id' => $item->object_id, 'cms_site_id' => $this->views->siteId()])->one() ?? throw new ChangeError('gone', "Шаблона #{$item->object_id} на этом сайте уже нет");
    }

    public function draft(CmsSiteChangeSetItem $item): CmsSiteViewVersion
    {
        return CmsSiteViewVersion::find()->andWhere(['id' => $item->draft_id, 'cms_site_view_id' => $item->object_id])->one() ?? throw new ChangeError('gone', "Редакции шаблона #{$item->object_id} уже нет");
    }

    public function title(CmsSiteChangeSetItem $item): string
    {
        try {
            $view = $this->view($item);

            if ($view->purpose === 'shared') {
                return ($view->code === SharedAssets::CODES['js'] ? 'общий JS сайта' : 'общий CSS сайта').", редакция {$this->draft($item)->version}";
            }

            return ($view->purpose === 'fragment' ? 'фрагмент' : 'шаблон')." «{$view->code}», редакция {$this->draft($item)->version}";
        } catch (ChangeError) {
            return "шаблон #{$item->object_id} (удалён)";
        }
    }

    public function describe(CmsSiteChangeSetItem $item): array
    {
        $view = $this->view($item);

        return ['code' => $view->code, 'purpose' => $view->purpose, 'version' => (int) $this->draft($item)->version, 'published_version' => (int) $view->currentVersion?->version];
    }

    public function records(CmsSiteChangeSetItem $item): array
    {
        return [];
    }

    public function state(CmsSiteChangeSetItem $item): string
    {
        return (string) (int) $this->view($item)->current_version_id;
    }

    public function isBase(CmsSiteChangeSetItem $item): bool
    {
        return $this->state($item) === $item->base_state;
    }

    public function isDraft(CmsSiteChangeSetItem $item): bool
    {
        return (int) $this->state($item) === (int) $item->draft_id;
    }

    public function author(CmsSiteChangeSetItem $item): string
    {
        $view = $this->view($item);

        return trim('на сайте редакция '.(int) $view->currentVersion?->version.ViewStore::author($view->updated_at, $view->updated_by));
    }

    public function publish(CmsSiteChangeSetItem $item): void
    {
        $view = $this->view($item);
        $changed = (int) $view->current_version_id !== (int) $item->draft_id;
        $item->before_id = $changed ? $view->current_version_id : null;
        $item->after_id = $changed ? $item->draft_id : null;
        $changed and $this->views->point($view, (int) $item->draft_id);
    }

    public function later(CmsSiteChangeSetItem $item): array
    {
        return !$item->after_id || (int) $this->state($item) === (int) $item->after_id ? [] : [$this->author($item)];
    }

    public function isReturned(CmsSiteChangeSetItem $item): bool
    {
        return !$item->after_id || (int) $this->state($item) === (int) $item->before_id;
    }

    public function revert(CmsSiteChangeSetItem $item): void
    {
        $this->views->point($this->view($item), (int) $item->before_id);
    }

    public function texts(CmsSiteChangeSetItem $item): array
    {
        $texts = fn (?CmsSiteViewVersion $version) => $version ? $version->parts() + ($version->params ? ['params' => (string) $version->params] : []) : [];

        return ['published' => $texts($this->view($item)->currentVersion), 'draft' => $texts($this->draft($item))];
    }

    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array
    {
        if ($return && !$item->after_id) {
            return [];
        }
        $version = $return ? ($item->before_id ? CmsSiteViewVersion::findOne($item->before_id) : null) : $this->draft($item);
        $js = (string) $version?->js;

        // Первая публикация и возврат, который снова ставит скрипт, — тоже добавление. Параметры и данные блока — нет.
        return trim($js) === '' || $js === (string) $this->view($item)->currentVersion?->js ? [] : [$js];
    }

    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void
    {
        $drafts->views[(int) $item->object_id] = (int) $item->draft_id;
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
