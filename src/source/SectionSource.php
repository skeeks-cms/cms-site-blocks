<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\base\Theme;

/** Разделы сайта карточками: услуги, направления, категории. Только действующие. */
final class SectionSource implements SourceInterface, CountedSource, CheckedParams, RecordSource, PagedSource
{
    use ListTrait;

    private const LEVELS = 3;
    /** Разделов в одном блоке вместе с вложенными. */
    private const TOTAL = 500;
    /** Одно поле на всех уровнях: item.intro и item.items[].intro читаются вместе. */
    private const PATHS = ['', 'items[]', 'items[].items[]'];

    public function title(): string
    {
        return 'Разделы сайта карточками';
    }

    public function params(): array
    {
        return ['parent' => Param::section('Откуда брать разделы: код, путь или current — открытый. Не указан — первый уровень сайта'),
            'subsections' => Param::bool('Вместе с подразделами, одним списком', false)]
            + $this->listParams(['own', 'name', 'name-desc'], 60);
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $fields = function (int $level) use (&$fields, $context): \Closure {
            return fn () => SectionRecords::fields($context)
                + ($level < self::LEVELS ? ['items' => Type::list(Type::object('section', $fields($level + 1)))->about('Вложенные разделы')] : []);
        };

        return Type::object('section', $fields(1))->about('Раздел');
    }

    public function check(array $params, SourceContext $context): array
    {
        return $this->checkFilters($params, Properties::tree($context), $context);
    }

    private function select(array $params, SourceContext $context): \skeeks\cms\query\CmsActiveQuery
    {
        $siteId = (int) $context->site->id;
        $table = CmsTree::tableName();
        $query = SectionRecords::visible($context);
        if (isset($params['parent']) || !isset($params['ids'])) {
            $parent = isset($params['parent']) ? Sections::find($params['parent'], $siteId) : self::root($siteId);
            // Нет ни одного раздела — нет и списка.
            $query->andWhere(["$table.id" => $parent ? array_keys(Sections::below($parent, $params['subsections'] ? 100 : 1)) : []]);
        }
        $this->filterList($query, $params, $table, Properties::tree($context), $context, $context->page->section?->id);
        $this->sortList($query, $params, $table, [
            'own' => ["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'name' => ["$table.name" => SORT_ASC, "$table.id" => SORT_ASC],
            'name-desc' => ["$table.name" => SORT_DESC, "$table.id" => SORT_DESC],
        ]);

        return $query;
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        return $this->listOf($this->cut($this->select($params, $context), $params)->select(SectionRecords::columns($context, self::PATHS))->all(), $context);
    }

    public function ids(array $params, SourceContext $context): array
    {
        return array_map('intval', $this->cut($this->select($params, $context), $params)->select(CmsTree::tableName().'.id')->column());
    }

    public function loadIds(array $ids, array $params, SourceContext $context): ItemList
    {
        $trees = $ids ? $this->select($params, $context)->andWhere([CmsTree::tableName().'.id' => $ids])->orderBy([])->select(SectionRecords::columns($context, self::PATHS))->indexBy('id')->all() : [];

        return $this->inOrder($ids, $trees, $context);
    }

    public function loadRecords(array $records, SourceContext $context): ItemList
    {
        // Записи темы — только номера и порядок: готовое хранится под метками, а прочитано ею всё раньше них.
        $ids = array_map(fn ($record) => (int) $record->id, $records);
        $trees = CmsTree::find()->andWhere([CmsTree::tableName().'.id' => $ids])->select(SectionRecords::columns($context, self::PATHS))->indexBy('id')->all();

        return $this->inOrder($ids, $trees, $context);
    }

    private function inOrder(array $ids, array $trees, SourceContext $context): ItemList
    {
        return $this->listOf(array_values(array_filter(array_map(fn ($id) => $trees[$id] ?? null, $ids))), $context);
    }

    public function listWarnings(?Theme $theme): array
    {
        return self::places()?->listWarnings($theme) ?? ['off' => 'тема этого сайта разделы карточками не выводит', 'partly' => []];
    }

    public function listPages(SourceContext $context, ?CmsTree $section): array
    {
        return self::places()?->listPages($context, $section) ?? [];
    }

    private static function places(): ?ListPlaces
    {
        $config = \Yii::$app->params['siteBlocks']['sectionLists'] ?? null;

        return $config ? \Yii::createObject($config) : null;
    }

    /** @param list<CmsTree> $top */
    private function listOf(array $top, SourceContext $context): ItemList
    {
        $table = CmsTree::tableName();
        $columns = SectionRecords::columns($context, self::PATHS);
        // Уровни вложенности — по одному запросу на каждый названный в шаблоне.
        $all = $children = [];
        $level = $top;
        for ($depth = 1; ; $depth++) {
            foreach ($level as $tree) {
                $all[(int) $tree->id] = $tree;
            }
            if (!$level || $depth >= self::LEVELS || !$context->uses(implode('[].', array_fill(0, $depth, 'items')))) {
                break;
            }
            $room = self::TOTAL - count($all);
            $next = SectionRecords::visible($context)->andWhere(["$table.pid" => array_map(fn ($tree) => $tree->id, $level)])
                ->orderBy(["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC])->select($columns)->limit($room + 1)->all();
            if (count($next) > $room) {
                array_pop($next);
                $context->notice('limit.items', 'Вложенных разделов больше '.self::TOTAL.', остальные не выведены');
            }
            foreach ($next as $tree) {
                $children[(int) $tree->pid][] = (int) $tree->id;
            }
            $level = $next;
        }
        $rows = SectionRecords::rows(array_values($all), $context, self::PATHS);
        $build = function (int $id) use (&$build, $rows, $children): array {
            return $rows[$id] + ['items' => array_map($build, $children[$id] ?? [])];
        };

        return new ItemList(array_map(fn ($tree) => $build((int) $tree->id), $top), array_map(fn ($tree) => 'tree:'.$tree->id, $top), ContentRecords::nextChange($context));
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $this->markFilters($params, Properties::tree($context), $context);
        $tags = [DataTags::files()];
        foreach (self::PATHS as $path) {
            $more = SectionRecords::tags($context, $path);
            if ($more === null) {
                return null;
            }
            array_push($tags, ...$more);
        }

        return new CacheRule($tags);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return isset($params['parent']) ? [['tree', (int) Sections::find($params['parent'], (int) $context->site->id)->id]] : [];
    }

    public static function root(int $siteId): ?CmsTree
    {
        return CmsTree::find()->select(['id', 'pid', 'pids', 'level', 'cms_site_id'])->andWhere(['cms_site_id' => $siteId, 'level' => 0])->orderBy(['id' => SORT_ASC])->limit(1)->one();
    }
}
