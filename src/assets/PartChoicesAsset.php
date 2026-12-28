<?php
namespace skeeks\siteblocks\assets;

use yii\web\AssetBundle;

/** Кнопки выбора ({% part "choices" %}): прячут карточки в браузере. jQuery и Bootstrap не нужны. */
class PartChoicesAsset extends AssetBundle
{
    public $sourcePath = '@vendor/skeeks/cms-site-blocks/src/assets/parts';
    public $css = ['list.css'];
    public $js = ['choices.js'];
}
