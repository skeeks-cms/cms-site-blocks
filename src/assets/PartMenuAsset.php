<?php
namespace skeeks\siteblocks\assets;

use yii\web\AssetBundle;

/** Меню для телефона ({% part "mobile-menu" %}): вид панели и то, чего не умеет сам HTML. jQuery и Bootstrap не нужны. */
class PartMenuAsset extends AssetBundle
{
    public $sourcePath = '@vendor/skeeks/cms-site-blocks/src/assets/parts';
    public $css = ['menu.css'];
    public $js = ['menu.js'];
}
