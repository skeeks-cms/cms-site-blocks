<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;

/** Разделы сайта: поиск по коду, действующие подразделы, адреса без запроса на каждый. */
final class Sections
{
    private const REDIRECTS = 5;

    /** Раздел по пути (uslugi/seo), коду или номеру. Только этот сайт и только действующий. */
    public static function find(string $ref, int $siteId): CmsTree
    {
        $rows = CmsTree::find()->select(['id', 'pid', 'pids', 'level', 'code', 'dir', 'name', 'cms_site_id', 'active'])
            ->andWhere(['cms_site_id' => $siteId, 'active' => 'Y'])
            ->andWhere(['or', ['dir' => $ref], ['code' => $ref], ctype_digit($ref) ? ['id' => (int) $ref] : '0=1'])
            ->limit(20)->all();

        return self::pick($rows, $ref) ?? throw new BlockError('section.unknown', "Действующего раздела «{$ref}» на сайте нет");
    }

    /** Что нужно меню от раздела, кроме места в дереве. */
    private const MENU = ['id', 'pid', 'pids', 'level', 'priority', 'code', 'dir', 'name', 'cms_site_id', 'active', 'redirect', 'redirect_tree_id'];

    /** Раздел среди прочитанных: сначала по пути, затем по коду и номеру. @param list<CmsTree> $rows */
    private static function pick(array $rows, string $ref): ?CmsTree
    {
        foreach (['dir', 'code', 'id'] as $by) {
            $found = array_values(array_filter($rows, fn ($tree) => mb_strtolower((string) $tree->$by) === mb_strtolower($ref)));
            if (count($found) > 1) {
                throw new BlockError('section.ambiguous', "Разделов с кодом «{$ref}» несколько, укажите путь: ".implode(', ', array_map(fn ($tree) => $tree->dir, $found)));
            }
            if ($found) {
                return $found[0];
            }
        }

        return null;
    }

    /**
     * То же для многих разделов одним запросом. Вместо раздела, который вывести нельзя, — причина: section.off — он выключен.
     *
     * @param list<string> $refs
     * @return array<string, CmsTree|BlockError> в том порядке, в каком названы
     */
    public static function named(array $refs, int $siteId): array
    {
        $rows = CmsTree::find()->select(self::MENU)->andWhere(['cms_site_id' => $siteId])
            ->andWhere(['or', ['dir' => $refs], ['code' => $refs], ['id' => array_map('intval', array_filter($refs, 'ctype_digit'))]])->limit(20 * count($refs))->all();
        $active = array_filter($rows, fn ($tree) => $tree->active === 'Y');
        $result = [];
        foreach ($refs as $ref) {
            try {
                $result[$ref] = self::pick($active, $ref) ?? (self::pick($rows, $ref) ? new BlockError('section.off', "Раздел «{$ref}» выключен") : new BlockError('section.unknown', "Раздела «{$ref}» на сайте нет"));
            } catch (BlockError $error) {
                $result[$ref] = $error;
            }
        }

        return $result;
    }

    /**
     * Подразделы, до которых от раздела ведут только действующие. Ключ — номер, сначала верхние.
     *
     * @return array<int, array{id: int, pid: int, level: int}>
     */
    public static function below(CmsTree $tree, int $levels = 100): array
    {
        $result = [];
        foreach (self::open([$tree], self::inside([$tree], $levels)->select(['id', 'pid', 'level'])->asArray()->all()) as $id => $row) {
            $result[$id] = ['id' => $id, 'pid' => (int) $row['pid'], 'level' => (int) $row['level']];
        }

        return $result;
    }

    /**
     * То же для нескольких разделов одного сайта, сразу моделями для меню: одним запросом.
     *
     * @param list<CmsTree> $trees @return array<int, CmsTree>
     */
    public static function treesBelow(array $trees, int $levels): array
    {
        return $trees ? self::open($trees, self::inside($trees, $levels)->select(self::MENU)->all()) : [];
    }

    /** @param list<CmsTree> $trees */
    private static function inside(array $trees, int $levels): \skeeks\cms\query\CmsActiveQuery
    {
        return CmsTree::find()->andWhere(['cms_site_id' => $trees[0]->cms_site_id, 'active' => 'Y'])
            ->andWhere(['or', ...array_map(fn ($tree) => ['and', ['like', 'pids', $tree->pids.'/%', false], ['<=', 'level', $tree->level + $levels]], $trees)])
            ->orderBy(['level' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /** Только те, до которых ведут действующие. @param list<CmsTree> $trees @param list<array|CmsTree> $rows сначала верхние */
    private static function open(array $trees, array $rows): array
    {
        $open = array_fill_keys(array_map(fn ($tree) => (int) $tree->id, $trees), true);
        $result = [];
        foreach ($rows as $row) {
            if (isset($open[(int) $row['pid']])) {
                $open[(int) $row['id']] = true;
                $result[(int) $row['id']] = $row;
            }
        }

        return $result;
    }

    /**
     * Адреса разделов. Раздел-ссылка ведёт на другой раздел: их модели читаются разом, иначе это запрос на каждый.
     *
     * @param array<int, CmsTree> $trees
     * @return array<int, string|null> null — ссылки разделов замкнулись в круг, штатный адрес зациклился бы
     */
    public static function urls(array $trees): array
    {
        $known = [];
        foreach ($trees as $tree) {
            $known[(int) $tree->id] = $tree;
        }
        for ($i = 0; $i < self::REDIRECTS; $i++) {
            $missing = [];
            foreach ($known as $tree) {
                if ($tree->redirect_tree_id && !isset($known[(int) $tree->redirect_tree_id])) {
                    $missing[(int) $tree->redirect_tree_id] = true;
                }
            }
            if (!$missing) {
                break;
            }
            $found = CmsTree::find()->select(['id', 'code', 'dir', 'level', 'cms_site_id', 'redirect', 'redirect_tree_id'])->andWhere(['id' => array_keys($missing)])->all();
            if (!$found) {
                break;
            }
            foreach ($found as $tree) {
                $known[(int) $tree->id] = $tree;
            }
        }
        $urls = [];
        foreach ($trees as $tree) {
            $target = $tree;
            $seen = [];
            while ($target && !$target->redirect && $target->redirect_tree_id) {
                if (isset($seen[(int) $target->id]) || count($seen) > self::REDIRECTS) {
                    $target = null;
                    break;
                }
                $seen[(int) $target->id] = true;
                $target = $known[(int) $target->redirect_tree_id] ?? null;
            }
            $urls[(int) $tree->id] = $target ? (string) $target->getUrl() : null;
        }

        return $urls;
    }
}
