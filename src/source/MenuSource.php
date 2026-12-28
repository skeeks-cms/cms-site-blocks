<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;

/**
 * Меню из разделов, до трёх уровней, с отметкой открытой ветки: подразделы одного раздела (root) или разделы, названные по одному (items).
 *
 * Дерево пунктов хранится в кеше одно на сайт и набор пунктов, а готовый HTML — по отметкам: страницы, на которых открыта
 * одна и та же ветка, получают один и тот же кусок, а не свой на каждый адрес.
 */
final class MenuSource implements SourceInterface, CheckedParams, CountedSource
{
    private const LEVELS = 3;
    private const TOTAL = 500;
    /** Где в шаблоне стоят пункты каждого уровня. */
    private const PATHS = ['', 'items[]', 'items[].items[]'];

    public function title(): string
    {
        return 'Меню из разделов сайта';
    }

    public function params(): array
    {
        return [
            'root' => Param::section('Раздел, подразделы которого составляют меню: код, путь или current — открытый. Не указан — первый уровень сайта'),
            'items' => Param::sections('Пункты первого уровня по одному, вместо root: коды или пути разделов через «|», порядок — как перечислены', 60),
            'limit' => Param::int('Пунктов на первом уровне', 60, 60),
        ];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $fields = function (int $level) use (&$fields, $context): \Closure {
            return fn () => [
                'name' => Type::string()->about('Название'),
                'url' => Type::url()->about('Адрес'),
                'active' => Type::bool()->about('Открыта эта страница'),
                'open' => Type::bool()->about('Открыта эта страница или страница внутри'),
                'intro' => Type::html()->about('Краткий текст раздела'),
                'props' => Properties::tree($context)->type($context),
            ] + ($level < self::LEVELS ? ['items' => Type::list(Type::object('menu', $fields($level + 1)))->about('Вложенные пункты')] : []);
        };

        return Type::object('menu', $fields(1))->about('Пункт меню');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        ['nodes' => $nodes, 'top' => $top, 'missing' => $missing] = $this->tree($params, $context);
        // Одной строкой: у блока на каждый код — одно замечание.
        $missing and $context->notice('menu.item', 'Пунктов меню нет. '.implode('; ', $missing));
        if (count($nodes) >= self::TOTAL) {
            $context->notice('limit.items', 'В меню больше '.self::TOTAL.' пунктов, остальные не выведены');
        }
        if (count($top) > $params['limit']) {
            $context->notice('limit.items', "На первом уровне меню больше {$params['limit']} пунктов, остальные не выведены");
            $top = array_slice($top, 0, $params['limit']);
        }
        $marks = $this->marks($nodes);
        $children = [];
        foreach ($nodes as $id => $node) {
            $children[$node['pid']][] = $id;
        }
        $more = $this->more($top, $children, $context);
        $build = function (int $id, int $level = 1) use (&$build, $nodes, $children, $marks, $more): array {
            return ['name' => $nodes[$id]['name'], 'url' => $nodes[$id]['url'], 'active' => ($marks[$id] ?? '') === 'active', 'open' => isset($marks[$id])]
                + ($more[$level][$id] ?? ['intro' => null, 'props' => []])
                // Выбранный раздел бывает и сам по себе, и внутри другого выбранного: глубину держит счёт, а не выборка.
                + ['items' => $level < self::LEVELS ? array_map(fn ($child) => $build($child, $level + 1), $children[$id] ?? []) : []];
        };

        return new ItemList(array_map(fn ($id) => $build($id), $top), array_map(fn ($id) => "tree:$id", $top), ContentRecords::nextChange($context));
    }

    /**
     * Краткий текст и дополнительные поля — только названные в шаблоне и по запросу на уровень.
     *
     * @return array<int, array<int, array{intro: ?string, props: array}>> уровень => раздел => поля
     */
    private function more(array $ids, array $children, SourceContext $context): array
    {
        $result = [];
        foreach (self::PATHS as $i => $path) {
            [$intro, $props] = [ContentRecords::join($path, 'intro'), ContentRecords::join($path, 'props')];
            $texts = $ids && $context->uses($intro) ? CmsTree::find()->select(['id', 'description_short'])->andWhere(['id' => $ids])->indexBy('id')->all() : [];
            $values = $ids && $context->uses($props) ? Properties::tree($context)->values($ids, $context, $props) : [];
            foreach ($texts || $values ? $ids : [] as $id) {
                $result[$i + 1][$id] = ['intro' => isset($texts[$id]) ? $context->html($texts[$id]->description_short) : null, 'props' => $values[$id] ?? []];
            }
            $ids = array_merge(...array_map(fn ($id) => $children[$id] ?? [], array_values($ids)));
        }

        return $result;
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $tags = [DataTags::tree((int) $context->site->id)];
        foreach (self::PATHS as $path) {
            $props = ContentRecords::join($path, 'props');
            if ($context->uses($props)) {
                $more = Properties::tree($context)->tags($context, $props);
                if ($more === null) {
                    return null;
                }
                array_push($tags, DataTags::schema(), DataTags::files(), ...$more);
            }
        }

        return new CacheRule($tags, $this->branch($params, $context));
    }

    /** Пунктов первого уровня. */
    public function total(array $params, SourceContext $context): int
    {
        return count($this->tree($params, $context)['top']);
    }

    /** Какая ветка меню открыта: чем одна страница отличается для него от другой. */
    public function branch(array $params, SourceContext $context): string
    {
        $marks = $this->marks($this->tree($params, $context)['nodes']);

        return implode(',', array_map(fn ($id, $mark) => "$id:$mark", array_keys($marks), $marks));
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return isset($params['root']) ? [['tree', (int) Sections::find($params['root'], (int) $context->site->id)->id]] : [];
    }

    public function check(array $params, SourceContext $context): array
    {
        self::assertOne($params);
        $advice = [];
        foreach (isset($params['items']) ? Sections::named($params['items'], (int) $context->site->id) : [] as $ref => $found) {
            if ($found instanceof BlockError && $found->issueCode !== 'section.off') {
                throw $found;
            }
            $found instanceof BlockError and $advice[] = ['menu.item', $found->getMessage().': такого пункта в меню не будет'];
        }

        return $advice;
    }

    private static function assertOne(array $params): void
    {
        if (isset($params['items'], $params['root'])) {
            throw new BlockError('param.value', 'items и root вместе не ставятся: пункты или перечислены, или берутся из подразделов root');
        }
    }

    /**
     * Пункты без отметок: они одни для всех страниц.
     *
     * @return array{nodes: array<int, array{pid: int, name: string, url: ?string, target: int}>, top: list<int>, missing: list<string>}
     *     nodes — в порядке меню, top — первый уровень, missing — почему нет названных разделов
     */
    private function tree(array $params, SourceContext $context): array
    {
        self::assertOne($params);
        $siteId = (int) $context->site->id;
        $key = ['menu', $siteId, $params['root'] ?? '', $params['items'] ?? [], \Yii::$app->language, (string) \Yii::$app->urlManager->baseUrl, $context->site->url];

        return $context->cache->remember($key, [DataTags::tree($siteId), DataTags::site(), $context->site->getCacheTag()], function () use ($params, $siteId) {
            $missing = $top = [];
            if (isset($params['items'])) {
                foreach (Sections::named($params['items'], $siteId) as $found) {
                    if ($found instanceof BlockError) {
                        $missing[] = $found->getMessage();
                    } else {
                        $top[(int) $found->id] = $found;
                    }
                }
                $below = Sections::belowAll(array_values($top), self::LEVELS - 1);
            } else {
                $root = isset($params['root']) ? Sections::find($params['root'], $siteId) : SectionSource::root($siteId);
                $below = $root ? Sections::below($root, self::LEVELS) : [];
            }
            $ids = array_keys($top + $below);
            $trees = $ids ? CmsTree::find()->select(['id', 'pid', 'name', 'code', 'dir', 'level', 'cms_site_id', 'redirect', 'redirect_tree_id'])
                ->andWhere(['id' => $ids])->orderBy(['level' => SORT_ASC, 'priority' => SORT_ASC, 'id' => SORT_ASC])->limit(self::TOTAL)->all() : [];
            $urls = Sections::urls($trees);
            $nodes = [];
            foreach ($trees as $tree) {
                $nodes[(int) $tree->id] = ['pid' => (int) $tree->pid, 'name' => (string) $tree->name, 'url' => $urls[(int) $tree->id], 'target' => (int) $tree->redirect_tree_id];
            }

            return ['nodes' => $nodes, 'missing' => $missing,
                'top' => isset($params['items']) ? array_values(array_filter(array_keys($top), fn ($id) => isset($nodes[$id]))) : array_keys(array_filter($nodes, fn ($node) => $node['pid'] === (int) $root?->id))];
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
