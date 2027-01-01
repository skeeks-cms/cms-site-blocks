<?php
namespace skeeks\siteblocks\assets;

use yii\web\AssetBundle;

/** Кнопка «Показать ещё» ({% part "more" %}). jQuery и Bootstrap не нужны. */
class PartMoreAsset extends AssetBundle
{
    public $sourcePath = '@vendor/skeeks/cms-site-blocks/src/assets/parts';
    public $css = ['list.css'];
    public $js = ['more.js'];
}
