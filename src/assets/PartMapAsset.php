<?php
namespace skeeks\siteblocks\assets;

use yii\web\AssetBundle;

/** Карта ({% part "map" %}): служба карт загружается, когда до карты долистали. jQuery и Bootstrap не нужны. */
class PartMapAsset extends AssetBundle
{
    public $sourcePath = '@vendor/skeeks/cms-site-blocks/src/assets/parts';
    public $css = ['list.css'];
    public $js = ['map.js'];
}
