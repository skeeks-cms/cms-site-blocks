<?php
namespace skeeks\siteblocks\js;

use yii\web\View;

/** Обычный сайт: штатно, внизу страницы, после скриптов темы. */
final class RegisterFile implements ScriptOutput
{
    public function limits(): ?array
    {
        return null;
    }

    public function placed(string $html): array
    {
        return [];
    }

    public function output(View $view, string $url, string $integrity): string
    {
        $view->registerJsFile($url, ['depends' => array_keys(array_filter($view->assetBundles)), 'appendTimestamp' => false, 'integrity' => $integrity], 'site-blocks-page');

        return '';
    }

    public function isGuarded(): bool
    {
        return false;
    }
}
