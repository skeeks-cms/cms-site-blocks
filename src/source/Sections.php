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
        foreach (['dir', 'code', 'id'] as $by) {
            $found = array_values(array_filter($rows, fn ($tree) => mb_strtolower((string) $tree->$by) === mb_strtolower($ref)));
            if (count($found) > 1) {
                throw new BlockError('section.ambiguous', "Разделов с кодом «{$ref}» несколько, укажите путь: ".implode(', ', array_map(fn ($tree) => $tree->dir, $found)));
            }
            if ($found) {
                return $found[0];
            }
        }
        throw new BlockError('section.unknown', "Действующего раздела «{$ref}» на сайте нет");
    }

    /**
     * Подразделы, до которых от раздела ведут только действующие. Ключ — номер, сначала верхние.
     *
     * @return array<int, array{id: int, pid: int, level: int}>
     */
    public static function below(CmsTree $tree, int $levels = 100): array
    {
        $rows = CmsTree::find()->select(['id', 'pid', 'level'])->andWhere(['cms_site_id' => $tree->cms_site_id, 'active' => 'Y'])
            ->andWhere(['like', 'pids', $tree->pids.'/%', false])->andWhere(['<=', 'level', $tree->level + $levels])
            ->orderBy(['level' => SORT_ASC, 'id' => SORT_ASC])->asArray()->all();
        $open = [(int) $tree->id => true];
        $result = [];
        foreach ($rows as $row) {
            if (isset($open[(int) $row['pid']])) {
                $open[(int) $row['id']] = true;
                $result[(int) $row['id']] = ['id' => (int) $row['id'], 'pid' => (int) $row['pid'], 'level' => (int) $row['level']];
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
