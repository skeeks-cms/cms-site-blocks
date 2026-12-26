<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;

/** Разделы сайта карточками: услуги, направления, категории. Только действующие. */
final class SectionSource implements SourceInterface
{
    use ListTrait;

    private const IMAGES = 20;
    private const LEVELS = 3;
    /** Разделов в одном блоке вместе с вложенными. */
    private const TOTAL = 500;

    public function title(): string
    {
        return 'Разделы сайта карточками';
    }

    public function params(): array
    {
        return ['parent' => Param::code('Откуда брать разделы: код или путь. Не указан — первый уровень сайта'),
            'subsections' => Param::bool('Вместе с подразделами, одним списком', false)]
            + $this->listParams(['own', 'name', 'name-desc'], 60);
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $props = Properties::tree($context)->type();
        $fields = function (int $level) use (&$fields, $props): \Closure {
            return fn () => [
                'id' => Type::int()->about('Номер'),
                'code' => Type::string()->about('Код'),
                'name' => Type::string()->about('Название'),
                'url' => Type::url()->about('Адрес'),
                'intro' => Type::html()->about('Краткий текст'),
                'text' => Type::html()->about('Полный текст'),
                'image' => Type::image()->about('Главная картинка'),
                'image_full' => Type::image()->about('Вторая картинка'),
                'images' => Type::list(Type::image())->about('Фотографии'),
                'props' => $props,
            ] + ($level < self::LEVELS ? ['items' => Type::list(Type::object('section', $fields($level + 1)))->about('Вложенные разделы')] : []);
        };

        return Type::object('section', $fields(1))->about('Раздел');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        $siteId = (int) $context->site->id;
        $properties = Properties::tree($context);
        $table = CmsTree::tableName();
        $query = $this->query($siteId);
        if (isset($params['parent']) || !isset($params['ids'])) {
            $parent = isset($params['parent']) ? Sections::find($params['parent'], $siteId) : self::root($siteId);
            if (!$parent) {
                return new ItemList([]);
            }
            $query->andWhere(["$table.id" => array_keys(Sections::below($parent, $params['subsections'] ? 100 : 1))]);
        }
        $this->filterList($query, $params, $table, $properties);
        $this->sortList($query, $params, $table, [
            'own' => ["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'name' => ["$table.name" => SORT_ASC, "$table.id" => SORT_ASC],
            'name-desc' => ["$table.name" => SORT_DESC, "$table.id" => SORT_DESC],
        ]);
        $columns = ['id', 'pid', 'code', 'dir', 'level', 'name', 'cms_site_id', 'redirect', 'redirect_tree_id', 'image_id', 'image_full_id'];
        // Одно поле на всех уровнях: item.intro и item.items[].intro читаются вместе.
        $uses = fn (string $field) => $context->uses($field) || $context->uses("items[].$field") || $context->uses("items[].items[].$field");
        foreach (['intro' => 'description_short', 'text' => 'description_full'] as $field => $column) {
            if ($uses($field)) {
                $columns[] = $column;
            }
        }
        $columns = array_map(fn ($column) => "$table.$column", $columns);
        $top = $query->select($columns)->limit($params['limit'])->all();

        // Уровни вложенности — по одному запросу на каждый названный в шаблоне.
        $all = $children = [];
        $level = $top;
        for ($depth = 1; ; $depth++) {
            foreach ($level as $tree) {
                $all[(int) $tree->id] = $tree;
            }
            if (!$level || $depth >= self::LEVELS || !$context->uses(self::path($depth))) {
                break;
            }
            $room = self::TOTAL - count($all);
            $next = $this->query($siteId)->andWhere(["$table.pid" => array_map(fn ($tree) => $tree->id, $level)])
                ->orderBy(["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC])->select($columns)->limit($room + 1)->all();
            if (count($next) > $room) {
                array_pop($next);
                $context->notice('limit.items', 'Вложенных разделов больше '.self::TOTAL.', остальные не выведены');
            }
            foreach ($next as $tree) {
                $children[(int) $tree->pid][] = $tree;
            }
            $level = $next;
        }

        $ids = array_keys($all);
        $images = $uses('images') ? Files::linked('{{%cms_tree_image}}', 'tree_id', $ids, self::IMAGES, $context) : [];
        $files = Files::load([
            ...($uses('image') ? array_map(fn ($tree) => $tree->image_id, array_values($all)) : []),
            ...($uses('image_full') ? array_map(fn ($tree) => $tree->image_full_id, array_values($all)) : []),
            ...array_merge(...array_values($images)),
        ]);
        $urls = $uses('url') ? Sections::urls($all) : [];
        $values = [];
        foreach (['props', 'items[].props', 'items[].items[].props'] as $prefix) {
            foreach ($properties->values($ids, $context, $prefix) as $id => $row) {
                $values[$id] = ($values[$id] ?? []) + $row;
            }
        }

        $build = function (CmsTree $tree) use (&$build, $children, $images, $files, $urls, $values, $uses, $context): array {
            $id = (int) $tree->id;
            $image = fn ($fileId) => $context->image($files[(int) $fileId] ?? null, (string) $tree->name, (string) $tree->code);

            return [
                'id' => $id, 'code' => $tree->code, 'name' => (string) $tree->name, 'url' => $urls[$id] ?? null,
                'intro' => $uses('intro') ? $context->html($tree->description_short) : null,
                'text' => $uses('text') ? $context->html($tree->description_full) : null,
                'image' => $image($tree->image_id), 'image_full' => $image($tree->image_full_id),
                'images' => array_values(array_filter(array_map($image, $images[$id] ?? []))),
                'props' => $values[$id] ?? [],
                'items' => array_map($build, $children[$id] ?? []),
            ];
        };

        return new ItemList(array_map($build, $top), array_map(fn ($tree) => 'tree:'.$tree->id, $top));
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        return new CacheRule([DataTags::tree((int) $context->site->id), DataTags::schema(), DataTags::files()]);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return isset($params['parent']) ? [['tree', (int) Sections::find($params['parent'], (int) $context->site->id)->id]] : [];
    }

    public static function root(int $siteId): ?CmsTree
    {
        return CmsTree::find()->select(['id', 'pid', 'pids', 'level', 'cms_site_id'])->andWhere(['cms_site_id' => $siteId, 'level' => 0])->orderBy(['id' => SORT_ASC])->limit(1)->one();
    }

    private static function path(int $depth): string
    {
        return implode('[].', array_fill(0, $depth, 'items'));
    }

    private function query(int $siteId): \skeeks\cms\query\CmsActiveQuery
    {
        $table = CmsTree::tableName();

        return CmsTree::find()->andWhere(["$table.cms_site_id" => $siteId, "$table.active" => 'Y']);
    }
}
