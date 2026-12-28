<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\mcp\services\PageTemplates;
use skeeks\cms\models\CmsSiteRevision;
use skeeks\cms\models\CmsTree;
use skeeks\cms\revision\Revisions;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeError;
use skeeks\siteblocks\changes\ChangeSets;
use yii\db\ActiveRecord;

/** Вид страницы раздела (CmsTree::$view_file): какой можно поставить. Одни правила для набора, возврата истории и правки через API. */
final class PageView
{
    public const FIELD = 'view_file';
    /** Поля раздела и записи, у которых есть история и которые входят в набор изменений. */
    public const RECORD_TEXTS = ['description_short', 'description_full', 'meta_title', 'meta_description'];

    /** Набор всё уже проверил сам и меняет вид вместе с секциями: посреди публикации страница ещё не та, какой станет. */
    private static int $trusted = 0;

    /** @template T @param callable(): T $call @return T */
    public static function trusted(callable $call): mixed
    {
        self::$trusted++;
        try {
            return $call();
        } finally {
            self::$trusted--;
        }
    }

    /** Предлагать ли вид секций в форме раздела. */
    public static function isOffered(): bool
    {
        return SectionStore::isEnabled();
    }

    public static function assertName(?string $view, int $siteId): void
    {
        $view = (string) $view;
        if ($view === '') {
            return;
        }
        $view === PageState::VIEW and SectionStore::assertEnabled();
        $known = isset(\Yii::$app->skeeks->treeViews[$view]) || !class_exists(PageTemplates::class) || (new PageTemplates)->exists($view, $siteId) !== false;
        if (!$known) {
            throw new ChangeError('no_view', "Шаблона страницы «{$view}» у темы сайта нет. Ничего не изменено");
        }
    }

    /** Станет ли страница такой: есть что показать и нет ли кода, которого посетитель сейчас не видит. */
    public static function assertChange(PageSnapshot $before, PageSnapshot $after, Access $access): void
    {
        if ($after->view === PageState::VIEW && !$after->state->sections) {
            throw new ChangeError('no_sections', 'На странице ещё нет опубликованных секций, показывать этому виду нечего. Соберите секции и вид в одном наборе: cms_section_save или cms_section_split, затем cms_tree_update с view_file и change_set_id');
        }
        if ($added = PageSnapshot::added($before, $after)) {
            $access->assert(ChangeSets::SCRIPT, 'на странице появится то, что выполняет код: '.mb_substr(mb_scrub($added[0]), 0, 120));
        }
    }

    /** Revisions::$guards: возврат прежнего вида из истории проходит те же проверки, что набор. */
    public static function guard(ActiveRecord $model, string $field, ?string $value, string $kind = CmsSiteRevision::KIND_CHANGE): void
    {
        // Правка прежнего текста куском: вид страницы мог смениться уже после того, как правку разрешили. Возврат текста разрешён всегда.
        if (!self::$trusted && $model instanceof CmsTree && $field === 'description_full' && $kind === CmsSiteRevision::KIND_CHANGE && PageState::isPage($model)) {
            throw new ChangeError('sections', ChangeSets::TEXT_HIDDEN);
        }
        if (self::$trusted || !$model instanceof CmsTree || $field !== self::FIELD || (string) $value === (string) $model->view_file) {
            return;
        }
        self::assertName($value, (int) $model->cms_site_id);
        $now = PageSnapshot::now($model);
        self::assertChange($now, new PageSnapshot((string) $value, $now->text, $now->state), Access::current());
    }

    /** @return list<string> */
    public static function historyFields(): array
    {
        return [...self::RECORD_TEXTS, self::FIELD];
    }
}
