<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsSite;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\services\ViewStore;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\SourceContext;

/** Какие вставки появятся, изменятся и пропадут и на каких страницах это посмотреть: два состояния сайта, до и после. Сами страницы не показываются. */
final class InsertEffect
{
    /** @return array{changes: list<array>, look: list<array>}|null null — вставок это не меняет */
    public static function of(SiteBlocks $blocks, ViewStore $before, ViewStore $after, CmsSite $site): ?array
    {
        $places = $blocks->insertPlaces();
        if (!$places) {
            return null;
        }
        $context = new SourceContext($site, new BlockCache(new \yii\caching\ArrayCache, 60));
        $read = fn (ViewStore $store) => array_column(array_map(fn ($row) => $row + ['print' => $store->fingerprint($row['view'])], $store->places()->inserts()), null, 'id');
        [$old, $new] = [$read($before), $read($after)];
        $changes = $look = [];
        foreach ($old + $new as $id => $any) {
            [$was, $will] = [$old[$id] ?? null, $new[$id] ?? null];
            $isShown = fn (?array $row) => $row && $row['print'] !== '';
            if (!$isShown($was) && !$isShown($will) || $was && $will && $was['print'] === $will['print'] && $was['options']->json() === $will['options']->json()) {
                continue;
            }
            $row = $isShown($will) ? $will : $was;
            $changes[] = ['place' => $row['place'], 'view' => $row['view']['code'], 'change' => !$isShown($was) ? 'появится' : ($isShown($will) ? 'изменится' : 'пропадёт')] + $row['options']->describe($places, $context)[0];
            foreach ($places->insertPages($row['place'], $row['options']->when, $context) as $page) {
                $look[$page['url']] ??= $page;
            }
        }

        return $changes ? ['changes' => $changes, 'look' => array_values($look)] : null;
    }
}
