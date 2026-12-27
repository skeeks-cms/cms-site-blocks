<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\models\CmsTree;
use skeeks\cms\search\services\PageTextInterface;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Period;
use yii\db\Query;

/**
 * Поиск по страницам из секций. Условия стоят в самом запросе: сменился день или секцию скрыли — пересчитывать нечего.
 *
 * Тексты блоков внутри секций сюда не входят: записи, которые они показывают, поиск находит сам.
 */
final class SectionSearch implements PageTextInterface
{
    /** Посетителю — только то, что на странице сейчас: params['cmsSearch']['pageTexts']. */
    public static function texts(): ?Query
    {
        return self::published()->select(['tree_id' => 's.cms_tree_id', 'text' => 'v.search_text'])
            ->innerJoin(['p' => CmsTree::tableName()], 'p.id = s.cms_tree_id')->andWhere(['p.view_file' => PageState::VIEW, 'v.is_shown' => 1])
            ->andWhere(['or', ['v.show_from' => null], ['<=', 'v.show_from', $now = Period::now()]])->andWhere(['or', ['v.show_until' => null], ['>', 'v.show_until', $now]]);
    }

    /**
     * Сотруднику в списке разделов — все опубликованные секции, и скрытые тоже: components.skeeks.treeSearch. Прежний текст такой страницы
     * посетитель не видит, поэтому по нему страница не находится.
     */
    public static function inAdmin(string $id, string $text, array $inText): array
    {
        $pages = CmsTree::find()->select('id')->andWhere(['view_file' => PageState::VIEW, 'id' => self::published()->select('s.cms_tree_id')]);

        return ['or', ['and', $inText, ['not in', $id, $pages]], ['in', $id, self::published()->select('s.cms_tree_id')->andWhere(['or', ['like', 'v.search_text', $text], ['like', 'v.name', $text]])]];
    }

    private static function published(): Query
    {
        return (new Query)->from(['s' => CmsSiteSection::tableName()])->innerJoin(['v' => CmsSiteSectionVersion::tableName()], 'v.id = s.current_version_id');
    }
}
