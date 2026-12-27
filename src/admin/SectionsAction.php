<?php
namespace skeeks\siteblocks\admin;

use skeeks\cms\backend\actions\BackendModelAction;
use skeeks\cms\models\CmsTree;
use skeeks\cms\models\Tree;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;

/** Вкладка «Секции» в карточке раздела: есть у страницы из секций и у той, где секции уже опубликованы. */
class SectionsAction extends BackendModelAction
{
    public $name = 'Секции';
    public $icon = 'fa fa-th-list';
    public $priority = 90;

    public function init()
    {
        // Своей привилегии у вкладки нет: её открывает право править этот раздел.
        $this->generateAccess = false;
        $this->accessCallback = fn () => self::isFor($this->controller->model);
        parent::init();
    }

    public static function isFor(mixed $tree): bool
    {
        return $tree instanceof Tree && !$tree->isNewRecord && ($tree->view_file === PageState::VIEW && SectionStore::isEnabled() || PageState::of((int) $tree->id)->sections) && SectionAccess::canEdit($tree);
    }

    public function run()
    {
        return $this->controller->renderContent(SectionsPage::render('list', ['page' => new SectionsPage(CmsTree::findOne($this->controller->model->id))]));
    }
}
