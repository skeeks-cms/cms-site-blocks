<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\RecordSource;
use skeeks\siteblocks\source\SourceContext;

/** В каких списках темы сменится карточка и на каких страницах это посмотреть: два состояния сайта, до и после. Сами страницы не показываются. */
final class ListEffect
{
    /** @return array{changes: list<array{list: string, where: string, section: ?string, except: list<string>, view: ?string, published_view: ?string}>, look: list<array>}|null null — карточки списков это не меняет */
    public static function of(SiteBlocks $blocks, ViewStore $before, ViewStore $after, CmsSite $site): ?array
    {
        $scopes = [];
        foreach ([$before, $after] as $store) {
            foreach ($store->places()->all() as $row) {
                $source = $row['on'] ? PlaceStore::listOf($row) : null;
                $source === null or $scopes[$source][$row['scope_id']] = true;
            }
        }
        $changes = $look = [];
        $works = fn (?array $view) => $view && $view['active'] && $view['version'] ? $view['code'] : null;
        foreach ($scopes as $source => $treeIds) {
            ksort($treeIds);
            foreach (array_keys($treeIds) as $treeId) {
                $tree = $treeId ? CmsTree::findOne(['id' => $treeId, 'cms_site_id' => $site->id]) : null;
                if ($treeId && !$tree) {
                    continue; // раздел удалили, а место осталось
                }
                $above = PlaceStore::above($tree);
                [$old, $new] = [$before->places()->listFor($source, $above), $after->places()->listFor($source, $above)];
                if ($before->fingerprint($old) === $after->fingerprint($new)) {
                    continue;
                }
                $inside = array_filter(array_keys($treeIds), fn ($id) => $id && $id !== $treeId && $after->places()->hasOwnList($source, $id));
                $except = array_filter($inside ? CmsTree::find()->andWhere(['id' => $inside, 'cms_site_id' => $site->id])->all() : [], fn ($other) => !$tree || in_array($treeId, PlaceStore::above($other), true));
                $changes[] = ['list' => $source, 'where' => $tree ? "раздел «{$tree->name}» с подразделами".($source === 'product' ? ' и страницы его товаров: «похожие», «просмотренные»' : '') : 'все списки сайта', 'section' => $tree ? (string) $tree->dir : null,
                    'except' => array_values(array_map(fn ($other) => (string) $other->name, $except)), 'view' => $works($new), 'published_view' => $works($old)];
                try {
                    $owner = $blocks->source($source);
                } catch (BlockError) {
                    continue; // пакет источника с сайта убрали
                }
                foreach ($owner instanceof RecordSource ? $owner->listPages(new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60)), $tree) : [] as $page) {
                    $look[$page['url']] ??= $page;
                }
            }
        }

        return $changes ? ['changes' => $changes, 'look' => array_values($look)] : null;
    }
}
