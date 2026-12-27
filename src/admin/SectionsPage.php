<?php
namespace skeeks\siteblocks\admin;

use skeeks\cms\backend\helpers\BackendUrlHelper;
use skeeks\cms\models\CmsTree;
use skeeks\cms\models\CmsUser;
use skeeks\siteblocks\changes\SectionKind;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;
use yii\db\Query;

/** Данные экрана «Секции» одного раздела. */
final class SectionsPage
{
    public readonly PageState $state;

    public function __construct(public readonly CmsTree $tree)
    {
        $this->state = PageState::of((int) $tree->id);
    }

    public static function store(): SectionStore
    {
        return \Yii::$app->get('siteBlocks')->sections(null, '', SectionAccess::access());
    }

    /** Экран выглядит одинаково при любой теме: файл — всегда из этого пакета. */
    public static function render(string $view, array $params): string
    {
        return \Yii::$app->view->renderFile(dirname(__DIR__)."/views/admin/$view.php", $params, \Yii::$app->controller);
    }

    /** Адрес окна или запроса этого экрана. */
    public static function url(string $action, array $params, bool $window = false): string
    {
        $url = BackendUrlHelper::createByParams(["/cmsSiteBlocks/admin-section/$action"] + $params);
        $window and $url->enableEmptyLayout()->enableNoActions();

        return $url->url;
    }

    /** @return list<array> секции по порядку страницы */
    public function rows(): array
    {
        $now = Period::now();
        $versions = CmsSiteSectionVersion::find()->andWhere(['id' => array_column($this->state->sections, 'version_id')])->indexBy('cms_site_section_id')->all();
        $rows = [];
        foreach ($this->state->sections as $id => $section) {
            $rows[] = ['id' => $id, 'code' => $section['code'], 'name' => (string) $section['name'], 'question' => $section['question'], 'is_shown' => $section['is_shown'], 'status' => PageState::status($section, $now), 'from' => $section['show_from'], 'until' => $section['show_until'],
                'anchor' => $this->state->anchor($id), 'has_scripts' => (bool) $section['facts']['scripts'], 'revision' => SectionStore::revision($versions[$id]), 'author' => self::who($versions[$id])];
        }

        return $rows;
    }

    /** «Анна Иванова, 27.12.2026 15:40» — и программа, если правил не человек в админке. */
    public static function who(object $record): string
    {
        $user = $record->created_by ? CmsUser::findOne((int) $record->created_by) : null;

        return implode(', ', array_filter([$user ? (string) $user->shortDisplayName : null, (string) $record->client !== '' ? "через «{$record->client}»" : null, \Yii::$app->formatter->asDatetime($record->created_at, 'php:d.m.Y H:i')]));
    }

    /**
     * Чем отличаются два куска: одинаковое начало, само отличие, одинаковый конец. От длинного одинакового остаётся то, что рядом с отличием.
     *
     * @return array{array{string, string, string}, array{string, string, string}} было и стало
     */
    public static function marked(string $before, string $after, int $around = 120): array
    {
        [$a, $b] = [mb_str_split($before, 1, 'UTF-8'), mb_str_split($after, 1, 'UTF-8')];
        $least = min(count($a), count($b));
        for ($start = 0; $start < $least && $a[$start] === $b[$start]; $start++);
        for ($end = 0; $end < $least - $start && $a[count($a) - 1 - $end] === $b[count($b) - 1 - $end]; $end++);
        $cut = static function (array $chars) use ($start, $end, $around): array {
            $tail = count($chars) - $end;

            return [($start > $around ? '…' : '').implode('', array_slice($chars, max(0, $start - $around), min($start, $around))), implode('', array_slice($chars, $start, $tail - $start)), implode('', array_slice($chars, $tail, $around)).($end > $around ? '…' : '')];
        };

        return [$cut($a), $cut($b)];
    }

    /** @return list<array{name: string, author: string, items: int}> наборы, которые готовят изменения этой страницы и ещё не опубликованы */
    public function drafts(): array
    {
        $treeId = (int) $this->tree->id;
        $rows = (new Query)->select(['s.name', 's.client', 's.created_by', 'created_at' => 's.updated_at', 'items' => 'COUNT(*)'])->from(['i' => CmsSiteChangeSetItem::tableName()])->innerJoin(['s' => CmsSiteChangeSet::tableName()], 's.id = i.cms_site_change_set_id')
            ->andWhere(['s.status' => CmsSiteChangeSet::OPEN, 's.cms_site_id' => (int) $this->tree->cms_site_id])
            ->andWhere(['or', ['i.object_type' => 'cms_tree', 'i.object_id' => $treeId], ['i.kind' => 'section', 'i.object_type' => SectionKind::TYPE, 'i.object_id' => CmsSiteSection::find()->select('id')->andWhere(['cms_tree_id' => $treeId])]])
            ->groupBy(['s.id', 's.name', 's.client', 's.created_by', 's.updated_at'])->orderBy(['s.id' => SORT_DESC])->limit(5)->all(CmsSiteChangeSet::getDb());

        return array_map(fn ($row) => ['name' => $row['name'], 'author' => self::who((object) $row), 'items' => (int) $row['items']], $rows);
    }
}
