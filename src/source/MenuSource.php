<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;

/**
 * Меню из разделов, до трёх уровней, с отметкой открытой ветки.
 *
 * Дерево пунктов хранится в кеше одно на сайт и раздел, а готовый HTML — по отметкам: страницы, на которых открыта
 * одна и та же ветка, получают один и тот же кусок, а не свой на каждый адрес.
 */
final class MenuSource implements SourceInterface
{
    private const LEVELS = 3;
    private const TOTAL = 500;

    public function title(): string
    {
        return 'Меню из разделов сайта';
    }

    public function params(): array
    {
        return [
            'root' => Param::section('Раздел, подразделы которого составляют меню: код, путь или current — открытый. Не указан — первый уровень сайта'),
            'limit' => Param::int('Пунктов на первом уровне', 60, 60),
        ];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $fields = function (int $level) use (&$fields): \Closure {
            return fn () => [
                'name' => Type::string()->about('Название'),
                'url' => Type::url()->about('Адрес'),
                'active' => Type::bool()->about('Открыта эта страница'),
                'open' => Type::bool()->about('Открыта эта страница или страница внутри'),
            ] + ($level < self::LEVELS ? ['items' => Type::list(Type::object('menu', $fields($level + 1)))->about('Вложенные пункты')] : []);
        };

        return Type::object('menu', $fields(1))->about('Пункт меню');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        $nodes = $this->nodes($params, $context);
        if (count($nodes) >= self::TOTAL) {
            $context->notice('limit.items', 'В меню больше '.self::TOTAL.' пунктов, остальные не выведены');
        }
        $marks = $this->marks($nodes);
        $children = [];
        foreach ($nodes as $id => $node) {
            $children[$node['pid']][] = $id;
        }
        $build = function (int $id) use (&$build, $nodes, $children, $marks): array {
            return ['name' => $nodes[$id]['name'], 'url' => $nodes[$id]['url'], 'active' => ($marks[$id] ?? '') === 'active', 'open' => isset($marks[$id]),
                'items' => array_map($build, $children[$id] ?? [])];
        };
        $top = array_keys(array_filter($nodes, fn ($node) => $node['top']));
        if (count($top) > $params['limit']) {
            $context->notice('limit.items', "На первом уровне меню больше {$params['limit']} пунктов, остальные не выведены");
            $top = array_slice($top, 0, $params['limit']);
        }

        return new ItemList(array_map($build, $top), array_map(fn ($id) => "tree:$id", $top));
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $marks = $this->marks($this->nodes($params, $context));

        return new CacheRule([DataTags::tree((int) $context->site->id)], implode(',', array_map(fn ($id, $mark) => "$id:$mark", array_keys($marks), $marks)));
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return isset($params['root']) ? [['tree', (int) Sections::find($params['root'], (int) $context->site->id)->id]] : [];
    }

    /**
     * Пункты в порядке меню, без отметок: они одни для всех страниц.
     *
     * @return array<int, array{pid: int, top: bool, name: string, url: ?string, target: int}>
     */
    private function nodes(array $params, SourceContext $context): array
    {
        $siteId = (int) $context->site->id;
        $key = ['menu', $siteId, $params['root'] ?? '', \Yii::$app->language, (string) \Yii::$app->urlManager->baseUrl, $context->site->url];

        return $context->cache->remember($key, [DataTags::tree($siteId), DataTags::site(), $context->site->getCacheTag()], function () use ($params, $siteId) {
            $root = isset($params['root']) ? Sections::find($params['root'], $siteId) : SectionSource::root($siteId);
            if (!$root) {
                return [];
            }
            $below = Sections::below($root, self::LEVELS);
            $trees = $below ? CmsTree::find()->select(['id', 'pid', 'name', 'code', 'dir', 'level', 'cms_site_id', 'redirect', 'redirect_tree_id'])
                ->andWhere(['id' => array_keys($below)])->orderBy(['level' => SORT_ASC, 'priority' => SORT_ASC, 'id' => SORT_ASC])->limit(self::TOTAL)->all() : [];
            $urls = Sections::urls($trees);
            $result = [];
            foreach ($trees as $tree) {
                $result[(int) $tree->id] = [
                    'pid' => (int) $tree->pid, 'top' => (int) $tree->pid === (int) $root->id, 'name' => (string) $tree->name,
                    'url' => $urls[(int) $tree->id], 'target' => (int) $tree->redirect_tree_id,
                ];
            }

            return $result;
        });
    }

    /** @return array<int, string> пункт => active или open */
    private function marks(array $nodes): array
    {
        $current = \Yii::$app->has('cms') ? \Yii::$app->cms->currentTree : null;
        if (!$current) {
            return [];
        }
        $path = array_fill_keys(array_map('intval', explode('/', (string) $current->pids)), true);
        $marks = [];
        foreach ($nodes as $id => $node) {
            // Пункт-ссылка отмечен, когда открыт раздел, на который он ведёт.
            if ($id === (int) $current->id || $node['target'] === (int) $current->id) {
                $marks[$id] = 'active';
            } elseif (isset($path[$id])) {
                $marks[$id] = 'open';
            }
        }
        // Родители отмеченного пункта-ссылки: в пути открытого раздела их нет.
        foreach (array_keys($marks) as $id) {
            for ($pid = $nodes[$id]['pid']; isset($nodes[$pid]) && !isset($marks[$pid]); $pid = $nodes[$pid]['pid']) {
                $marks[$pid] = 'open';
            }
        }
        ksort($marks);

        return $marks;
    }
}
