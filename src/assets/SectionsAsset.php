<?php
namespace skeeks\siteblocks\assets;

use skeeks\cms\backend\assets\BackendConfirmAsset;
use skeeks\cms\backend\assets\BackendUiAsset;
use skeeks\cms\backend\widgets\assets\ControllerActionsWidgetAsset;
use skeeks\cms\base\AssetBundle;

/** Экран «Секции» в админке: список, окна правки и истории. Перетаскивание подключает сам список. */
class SectionsAsset extends AssetBundle
{
    public $sourcePath = '@vendor/skeeks/cms-site-blocks/src/assets/admin';
    public $css = ['sections.css'];
    public $js = ['sections.js'];
    public $depends = [BackendUiAsset::class, BackendConfirmAsset::class, ControllerActionsWidgetAsset::class];
}
