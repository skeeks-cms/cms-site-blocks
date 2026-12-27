<?php
namespace skeeks\siteblocks\js;

use skeeks\siteblocks\Pcre;
use yii\web\View;

/**
 * Быстрый сайт: точная метка, которую превращает в скрипт сам сайт (PageScripts пакета cms-quick-sites) — вместе с заголовками и
 * только посетителю. Любая другая запись — неизвестный браузеру тег.
 */
final class PageMark implements ScriptOutput
{
    private const MARK = '~<script type="text/sx-page" src="(/uploads/[\w/.-]{1,200}\.js)" integrity="sha384-[A-Za-z0-9+/]{64}"></script>~';

    public function limits(): ?array
    {
        return ['files' => 3, 'file' => 30 * 1024, 'total' => 60 * 1024];
    }

    public function placed(string $html): array
    {
        return Pcre::matchAll(self::MARK, $html, $m) ? $m[1] : [];
    }

    public function output(View $view, string $url, string $integrity): string
    {
        $mark = "<script type=\"text/sx-page\" src=\"$url\" integrity=\"$integrity\"></script>";

        return Pcre::match(self::MARK, $mark) ? $mark."\n" : throw new \RuntimeException("Адрес скрипта $url быстрый сайт не примет");
    }

    public function isGuarded(): bool
    {
        return true;
    }
}
