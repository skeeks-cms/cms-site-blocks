<?php
namespace skeeks\siteblocks\js;

use yii\web\View;

/**
 * Как скрипт страницы попадает к посетителю. Сайт с особыми правилами называет свой класс в params['siteBlocks']['scriptOutput'].
 */
interface ScriptOutput
{
    /** Пределы страницы, общие с чужими скриптами того же вида; null — их нет. @return array{files: int, file: int, total: int}|null */
    public function limits(): ?array;

    /** Скрипты этого вида, которые уже стоят в тексте: адреса файлов от корня сайта. @return list<string> */
    public function placed(string $html): array;

    /** Ставит файл на страницу. @return string что напечатать в конце страницы */
    public function output(View $view, string $url, string $integrity): string;

    /** Предпросмотр всегда в песочнице: вошедшего там не узнать, а скрипты ему не выдаются. */
    public function isGuarded(): bool;
}
