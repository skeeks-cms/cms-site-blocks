<?php
namespace skeeks\siteblocks\changes;

use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\preview\Drafts;
use skeeks\siteblocks\section\SectionStore;
use skeeks\siteblocks\services\ViewStore;

/** Секция страницы: на сайте меняется только указатель на редакцию. Страницу целиком и право на скрипт проверяет ChangeSets. */
final class SectionKind implements ItemKind
{
    public const TYPE = 'cms_site_section';

    public function __construct(private readonly SectionStore $sections) {}

    public function right(CmsSiteChangeSetItem $item, string $action): string
    {
        return "cms.tree.$action";
    }

    public function section(CmsSiteChangeSetItem $item): CmsSiteSection
    {
        return $this->sections->find((int) $item->object_id);
    }

    public function draft(CmsSiteChangeSetItem $item): CmsSiteSectionVersion
    {
        return $this->sections->version($this->section($item), (int) $item->draft_id);
    }

    public function title(CmsSiteChangeSetItem $item): string
    {
        try {
            $section = $this->section($item);

            return "секция «{$this->draft($item)->name}» (#{$section->code}), раздел «{$this->sections->tree((int) $section->cms_tree_id)->name}»";
        } catch (ChangeError) {
            return "секция «удалена» (#{$item->object_id})";
        }
    }

    public function describe(CmsSiteChangeSetItem $item): array
    {
        $section = $this->section($item);
        $draft = $this->draft($item);

        return ['id' => (int) $section->id, 'tree_id' => (int) $section->cms_tree_id, 'code' => $section->code, 'revision' => SectionStore::draftRevision($draft)] + ($section->current_version_id ? [] : ['is_new' => true]);
    }

    public function records(CmsSiteChangeSetItem $item): array
    {
        return [$this->sections->tree((int) $this->section($item)->cms_tree_id)];
    }

    public function state(CmsSiteChangeSetItem $item): string
    {
        return SectionStore::revision($this->section($item)->currentVersion) ?: '0';
    }

    public function isBase(CmsSiteChangeSetItem $item): bool
    {
        return $this->state($item) === $item->base_state;
    }

    public function isDraft(CmsSiteChangeSetItem $item): bool
    {
        return (int) $this->section($item)->current_version_id === (int) $item->draft_id;
    }

    public function author(CmsSiteChangeSetItem $item): string
    {
        $section = $this->section($item);
        $version = $section->currentVersion;

        return $version ? trim("на сайте редакция {$version->version}".ViewStore::author($section->updated_at, $section->updated_by).($version->client !== '' ? ", {$version->client}" : '')) : 'на сайте секции уже нет'.ViewStore::author($section->updated_at, $section->updated_by);
    }

    public function publish(CmsSiteChangeSetItem $item): void
    {
        $section = $this->sections->locked($this->section($item));
        $changed = (int) $section->current_version_id !== (int) $item->draft_id;
        $item->before_id = $changed ? $section->current_version_id : null;
        $item->after_id = $changed ? $item->draft_id : null;
        $changed and $this->sections->point($section, (int) $item->draft_id);
    }

    public function later(CmsSiteChangeSetItem $item): array
    {
        return !$item->after_id || (int) $this->section($item)->current_version_id === (int) $item->after_id ? [] : [$this->author($item)];
    }

    public function isReturned(CmsSiteChangeSetItem $item): bool
    {
        return !$item->after_id || (int) $this->section($item)->current_version_id === (int) $item->before_id;
    }

    public function revert(CmsSiteChangeSetItem $item): void
    {
        $this->sections->point($this->sections->locked($this->section($item)), (int) $item->before_id);
    }

    public function texts(CmsSiteChangeSetItem $item): array
    {
        $texts = static function (?CmsSiteSectionVersion $version): array {
            if (!$version) {
                return [];
            }
            $content = $version->content();
            $about = ['name' => $content['name'], 'is_shown' => (bool) $content['is_shown'], 'from' => $content['show_from'], 'until' => $content['show_until'], 'question' => $content['question']];

            return ['html' => $content['html'], 'css' => $content['css'], 'js' => $content['js'], 'settings' => json_encode($about, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)];
        };

        return ['published' => $texts($this->section($item)->currentVersion), 'draft' => $texts($this->draft($item))];
    }

    /** Считается для страницы целиком: ChangeSets::pages(). */
    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array
    {
        return [];
    }

    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void
    {
        $drafts->sections[(int) $item->object_id] = (int) $item->draft_id;
    }

    public function trusted(CmsSiteChangeSetItem $item): array
    {
        return ['html' => (string) $this->draft($item)->html];
    }

    public function page(CmsSiteChangeSetItem $item): ?array
    {
        return ['cms_tree', (int) $this->section($item)->cms_tree_id];
    }
}
