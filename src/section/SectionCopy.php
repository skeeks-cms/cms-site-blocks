<?php
namespace skeeks\siteblocks\section;

use skeeks\cms\models\events\TreeCopyEvent;
use skeeks\siteblocks\admin\SectionAccess;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\models\CmsSiteSectionVersion;

/** Копия раздела получает копии его секций: те же коды, порядок и содержание. Черновики наборов и история остаются у прежнего. */
final class SectionCopy
{
    /** Внутри транзакции копирования: отказ отменяет и сам раздел. */
    public static function onCopy(TreeCopyEvent $event): void
    {
        [$from, $to] = [$event->sender, $event->copy];
        $state = PageState::of((int) $from->id);
        if (!$state->sections) {
            return;
        }
        $access = \Yii::$app instanceof \yii\web\Application && !Access::hasKey() ? SectionAccess::access() : Access::current();
        $versions = CmsSiteSectionVersion::find()->andWhere(['id' => array_column($state->sections, 'version_id')])->indexBy('cms_site_section_id')->all();
        $store = \Yii::$app->get('siteBlocks')->sections((int) $to->cms_site_id, '', $access);
        // Пока порядок не меняли, секции стоят в порядке создания: создаются они в порядке страницы.
        foreach ($state->sections as $id => $section) {
            if ($section['facts']['scripts']) {
                $access->assert(ChangeSets::SCRIPT, 'на странице есть скрипт, а копия поставила бы его ещё раз. Копию страницы со скриптом делает тот, у кого есть право «Скрипты на страницах сайта»');
            }
            $copy = $store->claim((int) $to->id, $section['code']);
            $content = $versions[$id]->content();
            $store->point($copy, (int) $store->insert($copy, $content, json_decode((string) $versions[$id]->facts, true, 16, JSON_THROW_ON_ERROR), "Копия страницы «{$from->name}»")->id);
        }
    }
}
