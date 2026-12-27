<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\mcp\tools\PageTextsInterface;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeError;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\section\PageSnapshot;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\PageView;

/** Прежние инструменты cms-mcp и страница из секций: что она такое, можно ли писать её текст, правка и история самих секций. */
final class PageTexts implements PageTextsInterface
{
    public function describe(CmsTree $tree): array
    {
        return (int) $tree->cms_site_id === (int) \Yii::$app->skeeks->site?->id ? Service::guarded(fn () => (new SectionService)->about($tree)) : [];
    }

    public function assertWrite(CmsTree $tree, array $changed): void
    {
        // Раздел читали раньше, чем взяли замок: вид, которого этот вызов не меняет, берётся нынешний.
        $saved = $tree->isNewRecord ? null : CmsTree::findOne($tree->id);
        $view = (string) (in_array(PageView::FIELD, $changed, true) || !$saved ? $tree : $saved)->view_file;
        if ($view === PageState::VIEW && in_array('description_full', $changed, true)) {
            throw new ChangeError('sections', ChangeSets::TEXT_HIDDEN);
        }
        if (in_array(PageView::FIELD, $changed, true)) {
            PageView::assertName($view, (int) $tree->cms_site_id);
            $now = $saved ? PageSnapshot::now($saved) : new PageSnapshot('', '', PageState::of(0));
            if ($view === PageState::VIEW || $now->view === PageState::VIEW) { // остальные виды — как раньше
                PageView::assertChange($now, new PageSnapshot($view, (string) $tree->description_full, $now->state), Access::current());
            }
        }
    }

    public function objects(): array
    {
        return ['cms_site_section' => ['patch' => true, 'fields' => ['html', 'css', 'js'], 'description' => 'секция страницы: tree_id и code или id, поле — html, css или js, revision из cms_section_get обязателен'],
            'cms_site_section_order' => ['patch' => false, 'fields' => [], 'description' => 'порядок секций страницы: tree_id']];
    }

    public function arguments(): array
    {
        return ['tree_id' => ['type' => 'integer', 'description' => 'Для секции: номер раздела.'], 'code' => ['type' => 'string', 'description' => 'Для секции: её код на этой странице.']];
    }

    public function patch(array $arguments): array
    {
        return Service::guarded(fn () => (new SectionService)->patch($arguments));
    }

    public function revisionList(array $arguments): array
    {
        return Service::guarded(fn () => (new SectionService)->revisions($arguments));
    }

    public function revisionRestore(array $arguments): array
    {
        return Service::guarded(fn () => (new SectionService)->restore($arguments));
    }
}
